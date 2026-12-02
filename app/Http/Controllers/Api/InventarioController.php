<?php

namespace App\Http\Controllers\Api;

use App\Models\MovimientoInventario;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class InventarioController extends ApiController
{
    /**
     * Resumen general del inventario y listado de existencias.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Producto::with('categoria')->where('estado', 1);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                  ->orWhere('codigo', 'like', "%{$search}%");
            });
        }

        $perPage = (int) $request->input('per_page', 15);
        $productos = $query->orderBy('nombre')->paginate($perPage);

        $stats = [
            'productosActivos' => Producto::where('estado', 1)->count(),
            'totalUnidades'    => (int) Producto::where('estado', 1)->sum('stock_actual'),
            'stockBajo'        => Producto::where('estado', 1)
                                      ->whereColumn('stock_actual', '<=', 'stock_minimo')
                                      ->where('stock_actual', '>', 0)
                                      ->count(),
            'agotados'         => Producto::where('estado', 1)->where('stock_actual', 0)->count(),
            'valorTotal'       => (float) (Producto::where('estado', 1)
                                      ->selectRaw('SUM(stock_actual * precio) as valor')
                                      ->value('valor') ?? 0),
        ];

        return $this->sendResponse([
            'stats'     => $stats,
            'productos' => $productos,
        ]);
    }

    /**
     * Monitor de stock en tiempo real con semáforo de alerta para app móvil.
     */
    public function stockLive(Request $request): JsonResponse
    {
        $query = Producto::with('categoria')->where('estado', 1);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                  ->orWhere('codigo', 'like', "%{$search}%");
            });
        }

        $perPage = (int) $request->input('per_page', 20);
        $productos = $query->orderBy('stock_actual', 'asc')->paginate($perPage);

        $stats = [
            'productosActivos' => Producto::where('estado', 1)->count(),
            'totalUnidades'    => (int) Producto::where('estado', 1)->sum('stock_actual'),
            'stockBajo'        => Producto::where('estado', 1)
                                      ->whereColumn('stock_actual', '<=', 'stock_minimo')
                                      ->where('stock_actual', '>', 0)
                                      ->count(),
            'agotados'         => Producto::where('estado', 1)->where('stock_actual', 0)->count(),
            'valorTotal'       => (float) (Producto::where('estado', 1)
                                      ->selectRaw('SUM(stock_actual * precio) as valor')
                                      ->value('valor') ?? 0),
        ];

        $items = collect($productos->items())->map(function ($p) {
            if ($p->stock_actual == 0) {
                $level = 'agotado';
                $label = 'AGOTADO';
            } elseif ($p->stock_actual <= $p->stock_minimo) {
                $level = 'bajo';
                $label = 'STOCK BAJO';
            } else {
                $level = 'ok';
                $label = 'NORMAL';
            }

            $pct = $p->stock_minimo > 0
                ? min(100, ($p->stock_actual / ($p->stock_minimo * 2)) * 100)
                : min(100, $p->stock_actual * 5);

            return [
                'id_producto'   => $p->id_producto,
                'codigo'        => $p->codigo,
                'nombre'        => $p->nombre,
                'categoria'     => $p->categoria?->nombre,
                'stock_actual'  => $p->stock_actual,
                'stock_minimo'  => $p->stock_minimo,
                'precio'        => (float) $p->precio,
                'valor_stock'   => round($p->stock_actual * $p->precio, 2),
                'imagen_url'    => $p->imagen_url,
                'level'         => $level,
                'level_label'   => $label,
                'porcentaje'    => round($pct),
            ];
        });

        return $this->sendResponse([
            'stats'        => $stats,
            'productos'    => $items,
            'current_page' => $productos->currentPage(),
            'last_page'    => $productos->lastPage(),
            'total'        => $productos->total(),
            'timestamp'    => now()->toIso8601String(),
        ]);
    }

    /**
     * Historial de movimientos de almacén.
     */
    public function movimientos(Request $request): JsonResponse
    {
        $query = MovimientoInventario::with(['producto', 'usuario']);

        if ($request->filled('id_producto')) {
            $query->where('id_producto', $request->id_producto);
        }

        if ($request->filled('tipo_movimiento')) {
            $query->where('tipo_movimiento', $request->tipo_movimiento);
        }

        $perPage = (int) $request->input('per_page', 20);
        $movimientos = $query->orderBy('id_movimiento', 'desc')->paginate($perPage);

        return $this->sendResponse($movimientos);
    }

    /**
     * Registra un movimiento de entrada, salida o ajuste en bodega.
     */
    public function mover(Request $request, $id): JsonResponse
    {
        $producto = Producto::find($id);

        if (! $producto) {
            return $this->sendError('Producto no encontrado.', [], 404);
        }

        $validator = Validator::make($request->all(), [
            'tipo_movimiento' => 'required|in:entrada,salida,ajuste',
            'cantidad'        => 'required|integer|min:1',
            'observacion'     => 'nullable|string|max:255',
        ], [
            'tipo_movimiento.required' => 'El tipo de movimiento es obligatorio (entrada, salida o ajuste).',
            'cantidad.required'        => 'La cantidad es obligatoria.',
            'cantidad.min'             => 'La cantidad debe ser de al menos 1 unidad.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $cantidad = (int) $request->cantidad;
        $tipo = $request->tipo_movimiento;

        if ($tipo === 'entrada') {
            $producto->stock_actual += $cantidad;
        } elseif ($tipo === 'salida') {
            if ($producto->stock_actual < $cantidad) {
                return $this->sendError('Stock insuficiente. Existencias actuales: ' . $producto->stock_actual, [], 400);
            }
            $producto->stock_actual -= $cantidad;
        } elseif ($tipo === 'ajuste') {
            $producto->stock_actual = $cantidad;
        }

        $producto->save();

        $movimiento = MovimientoInventario::create([
            'id_producto'      => $producto->id_producto,
            'id_usuario'       => $request->user()->id_usuario,
            'tipo_movimiento'  => $tipo,
            'cantidad'         => $cantidad,
            'fecha_movimiento' => now()->toDateTimeString(),
            'observacion'      => $request->observacion,
        ]);

        $alerta = null;
        if ($producto->stock_actual <= $producto->stock_minimo) {
            $alerta = $producto->stock_actual == 0
                ? '¡Alerta! Producto completamente AGOTADO.'
                : "¡Alerta de Stock Crítico! Quedan {$producto->stock_actual} unidades (mínimo {$producto->stock_minimo}).";
        }

        return $this->sendResponse([
            'producto'   => $producto,
            'movimiento' => $movimiento,
            'alerta'     => $alerta,
        ], 'Movimiento de inventario registrado correctamente.');
    }
}

