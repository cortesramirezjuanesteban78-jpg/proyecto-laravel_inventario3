<?php

namespace App\Http\Controllers\Api;

use App\Models\Cliente;
use App\Models\DetalleVenta;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Venta;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class VentaController extends ApiController
{
    /**
     * Lista de ventas / compras.
     * Si el usuario es 'cliente', solo obtiene su historial de pedidos.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Venta::with(['usuario', 'cliente', 'detalles.producto']);

        if ($user->rol === 'cliente') {
            $cliente = Cliente::where('correo', $user->email)->first();
            if ($cliente) {
                $query->where('id_cliente', $cliente->id_cliente);
            } else {
                $query->where('id_usuario', $user->id_usuario);
            }
        } else {
            if ($request->filled('estado')) {
                $query->where('estado', $request->estado);
            }

            if ($request->filled('fecha_desde')) {
                $query->whereDate('fecha_venta', '>=', $request->fecha_desde);
            }

            if ($request->filled('fecha_hasta')) {
                $query->whereDate('fecha_venta', '<=', $request->fecha_hasta);
            }

            if ($request->filled('metodo_pago')) {
                $query->where('metodo_pago', $request->metodo_pago);
            }
        }

        $perPage = (int) $request->input('per_page', 15);
        $ventas = $query->orderBy('id_venta', 'desc')->paginate($perPage);

        $extra = [];
        if ($user->rol === 'administrador') {
            $extra = [
                'totalVentas'   => Venta::where('estado', '!=', 'cancelada')->count(),
                'ventasHoy'     => Venta::whereDate('fecha_venta', today())->where('estado', '!=', 'cancelada')->count(),
                'ingresosHoy'   => (float) Venta::whereDate('fecha_venta', today())->where('estado', '!=', 'cancelada')->sum('total'),
                'totalIngresos' => (float) Venta::where('estado', '!=', 'cancelada')->sum('total'),
            ];
        }

        return $this->sendResponse([
            'ventas'  => $ventas,
            'metricas'=> $extra,
        ]);
    }

    /**
     * Detalle completo de una venta.
     */
    public function show(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        $venta = Venta::with(['usuario', 'cliente', 'detalles.producto.categoria'])->find($id);

        if (! $venta) {
            return $this->sendError('Venta no encontrada.', [], 404);
        }

        // Si es cliente, validar pertenencia
        if ($user->rol === 'cliente') {
            $cliente = Cliente::where('correo', $user->email)->first();
            $esDuenio = ($cliente && $venta->id_cliente == $cliente->id_cliente) || ($venta->id_usuario == $user->id_usuario);
            if (! $esDuenio) {
                return $this->forbiddenResponse('No tienes permiso para ver esta orden.');
            }
        }

        return $this->sendResponse($venta);
    }

    /**
     * Registra una nueva venta (caja POS para empleado/admin o carrito de compras para clientes).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        // Normalizar estructura de items: permite tanto 'items' como arreglos 'productos' y 'cantidades'
        $items = [];
        if ($request->has('items') && is_array($request->items)) {
            $items = $request->items;
        } elseif ($request->has('productos') && is_array($request->productos)) {
            foreach ($request->productos as $idx => $idProd) {
                $items[] = [
                    'id_producto' => $idProd,
                    'cantidad'    => $request->cantidades[$idx] ?? 1,
                ];
            }
        }

        $request->merge(['items' => $items]);

        $validator = Validator::make($request->all(), [
            'metodo_pago'        => 'required|in:efectivo,tarjeta,transferencia',
            'estado'             => 'nullable|in:pendiente,completada,cancelada',
            'id_cliente'         => 'nullable|exists:clientes,id_cliente',
            'items'              => 'required|array|min:1',
            'items.*.id_producto'=> 'required|exists:productos,id_producto',
            'items.*.cantidad'   => 'required|integer|min:1',
        ], [
            'metodo_pago.required' => 'El método de pago es obligatorio (efectivo, tarjeta, transferencia).',
            'items.required'       => 'Debes incluir al menos un producto en la venta.',
            'items.*.cantidad.min' => 'La cantidad mínima por producto es 1.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        // Si el usuario es un cliente realizando un pedido móvil
        $idCliente = $request->id_cliente;
        if ($user->rol === 'cliente') {
            $cliente = Cliente::firstOrCreate(
                ['correo' => $user->email],
                [
                    'nombre'    => trim($user->nombres . ' ' . $user->apellidos),
                    'telefono'  => $user->telefono,
                    'documento' => 'CLI-' . str_pad($user->id_usuario, 4, '0', STR_PAD_LEFT),
                ]
            );
            $idCliente = $cliente->id_cliente;
        }

        DB::beginTransaction();

        try {
            $total = 0;
            $detallesAProcesar = [];

            // 1. Validar existencias de todos los productos antes de alterar nada
            foreach ($request->items as $item) {
                $producto = Producto::lockForUpdate()->find($item['id_producto']);
                $cantidad = (int) $item['cantidad'];

                if (! $producto || (int) $producto->estado !== 1) {
                    DB::rollBack();
                    return $this->sendError("El producto '{$producto?->nombre}' no está disponible.", [], 400);
                }

                if ($producto->stock_actual < $cantidad) {
                    DB::rollBack();
                    return $this->sendError(
                        "Stock insuficiente para '{$producto->nombre}'. Solicitado: {$cantidad}, disponible: {$producto->stock_actual}.",
                        ['id_producto' => $producto->id_producto, 'stock_disponible' => $producto->stock_actual],
                        400
                    );
                }

                $subtotal = $producto->precio * $cantidad;
                $total += $subtotal;

                $detallesAProcesar[] = [
                    'producto'    => $producto,
                    'id_producto' => $producto->id_producto,
                    'cantidad'    => $cantidad,
                    'precio'      => $producto->precio,
                    'subtotal'    => $subtotal,
                ];
            }

            $estadoVenta = $request->input('estado', 'completada');

            // 2. Crear cabecera de la venta
            $venta = Venta::create([
                'id_usuario'  => $user->id_usuario,
                'id_cliente'  => $idCliente ?: null,
                'fecha_venta' => now()->toDateTimeString(),
                'metodo_pago' => $request->metodo_pago,
                'estado'      => $estadoVenta,
                'total'       => $total,
            ]);

            // 3. Crear detalles y descontar stock
            $alertasStock = [];

            foreach ($detallesAProcesar as $item) {
                DetalleVenta::create([
                    'id_venta'    => $venta->id_venta,
                    'id_producto' => $item['id_producto'],
                    'cantidad'    => $item['cantidad'],
                    'precio'      => $item['precio'],
                    'subtotal'    => $item['subtotal'],
                ]);

                // Descontar inventario
                $prod = $item['producto'];
                $prod->stock_actual -= $item['cantidad'];
                $prod->save();

                // Registrar auditoría de movimiento
                MovimientoInventario::create([
                    'id_producto'      => $item['id_producto'],
                    'id_usuario'       => $user->id_usuario,
                    'tipo_movimiento'  => 'salida',
                    'cantidad'         => $item['cantidad'],
                    'fecha_movimiento' => now()->toDateTimeString(),
                    'observacion'      => 'Venta #' . $venta->id_venta . ($user->rol === 'cliente' ? ' (App Móvil)' : ' (Caja)'),
                ]);

                if ($prod->stock_actual <= $prod->stock_minimo) {
                    $alertasStock[] = [
                        'id_producto'  => $prod->id_producto,
                        'nombre'       => $prod->nombre,
                        'stock_actual' => $prod->stock_actual,
                        'stock_minimo' => $prod->stock_minimo,
                        'nivel'        => $prod->stock_actual == 0 ? 'AGOTADO' : 'BAJO',
                    ];
                }
            }

            DB::commit();

            return $this->sendResponse([
                'venta'         => $venta->load(['detalles.producto', 'cliente', 'usuario']),
                'total'         => (float) $total,
                'alertas_stock' => $alertasStock,
            ], 'Venta #' . $venta->id_venta . ' registrada exitosamente.', 201);

        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->sendError('Error al procesar la venta: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Información formateada de la factura digital para mostrar directamente en Flutter.
     */
    public function factura($id): JsonResponse
    {
        $venta = Venta::with(['usuario', 'cliente', 'detalles.producto.categoria'])->find($id);

        if (! $venta) {
            return $this->sendError('Venta no encontrada.', [], 404);
        }

        $facturaData = [
            'numero_factura' => 'FAC-' . str_pad($venta->id_venta, 6, '0', STR_PAD_LEFT),
            'id_venta'       => $venta->id_venta,
            'fecha'          => $venta->fecha_venta,
            'metodo_pago'    => strtoupper($venta->metodo_pago),
            'estado'         => strtoupper($venta->estado),
            'empresa' => [
                'nombre'    => 'SuperFresco Supermercado',
                'slogan'    => 'Frescura, higiene y alimentos gourmet',
                'direccion' => 'Av. Principal #123, Zona Centro',
                'telefono'  => '+57 (601) 555-0199',
                'email'     => 'contacto@superfresco.com',
            ],
            'cajero' => [
                'id'     => $venta->usuario?->id_usuario,
                'nombre' => trim(($venta->usuario?->nombres ?? '') . ' ' . ($venta->usuario?->apellidos ?? '')),
                'email'  => $venta->usuario?->email,
            ],
            'cliente' => [
                'id'        => $venta->cliente?->id_cliente,
                'nombre'    => $venta->cliente?->nombre ?? 'Público General',
                'documento' => $venta->cliente?->documento ?? 'N/A',
                'telefono'  => $venta->cliente?->telefono ?? 'N/A',
                'correo'    => $venta->cliente?->correo ?? 'N/A',
                'direccion' => $venta->cliente?->direccion ?? 'N/A',
            ],
            'items' => $venta->detalles->map(function ($det) {
                return [
                    'id_producto' => $det->id_producto,
                    'codigo'      => $det->producto?->codigo,
                    'nombre'      => $det->producto?->nombre,
                    'categoria'   => $det->producto?->categoria?->nombre,
                    'cantidad'    => (int) $det->cantidad,
                    'precio_unit' => (float) $det->precio,
                    'subtotal'    => (float) $det->subtotal,
                ];
            }),
            'totales' => [
                'subtotal' => (float) $venta->total,
                'iva'      => 0.0,
                'total'    => (float) $venta->total,
            ],
        ];

        return $this->sendResponse($facturaData);
    }

    /**
     * Descarga / emisión de la factura en formato PDF (DomPDF).
     */
    public function facturaPdf($id): Response
    {
        $venta = Venta::with(['usuario', 'cliente', 'detalles.producto.categoria'])->find($id);

        if (! $venta) {
            return response()->json(['success' => false, 'message' => 'Venta no encontrada.'], 404);
        }

        $pdf = Pdf::loadView('ventas.factura_pdf', compact('venta'))
            ->setPaper('a4', 'portrait')
            ->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true]);

        return $pdf->download("factura_superfresco_{$venta->id_venta}.pdf");
    }

    /**
     * Cancela o elimina una venta (Administrador).
     */
    public function destroy($id): JsonResponse
    {
        $venta = Venta::find($id);

        if (! $venta) {
            return $this->sendError('Venta no encontrada.', [], 404);
        }

        $venta->delete();

        return $this->sendResponse(null, 'Venta eliminada exitosamente.');
    }
}

