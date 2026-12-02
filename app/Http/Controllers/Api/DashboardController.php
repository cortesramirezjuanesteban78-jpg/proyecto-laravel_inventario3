<?php

namespace App\Http\Controllers\Api;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends ApiController
{
    /**
     * Retorna estadísticas e información personalizada para el Dashboard en Flutter.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $rol = $user->rol;

        // ── DASHBOARD ADMINISTRADOR ──
        if ($rol === 'administrador') {
            $totalVentas      = (float) DB::table('ventas')->where('estado', '!=', 'cancelada')->sum('total');
            $totalCompras     = (float) (DB::table('compras')->where('estado', '!=', 'cancelada')->sum('total') ?? 0);
            $gananciasTotales = $totalVentas - $totalCompras;
            $ventasHoy        = (float) DB::table('ventas')->whereDate('fecha_venta', today())->where('estado', '!=', 'cancelada')->sum('total');
            $valorInventario  = (float) (DB::table('productos')->where('estado', 1)->selectRaw('SUM(stock_actual * precio) as val')->value('val') ?? 0);

            $stats = [
                'usuarios'         => DB::table('usuarios')->where('estado', 1)->count(),
                'productos'        => DB::table('productos')->where('estado', 1)->count(),
                'categorias'       => DB::table('categorias')->count(),
                'proveedores'      => DB::table('proveedores')->where('estado', 1)->count(),
                'totalVentas'      => $totalVentas,
                'totalCompras'     => $totalCompras,
                'gananciasTotales' => $gananciasTotales,
                'ventasHoy'        => $ventasHoy,
                'valorInventario'  => $valorInventario,
            ];

            $stockBajoCount = DB::table('productos')
                ->where('estado', 1)
                ->whereColumn('stock_actual', '<=', 'stock_minimo')
                ->count();

            $productosStockBajo = Producto::with('categoria')
                ->where('estado', 1)
                ->whereColumn('stock_actual', '<=', 'stock_minimo')
                ->orderBy('stock_actual')
                ->limit(6)
                ->get();

            $ultimasVentas = Venta::with(['cliente', 'usuario'])
                ->orderBy('id_venta', 'desc')
                ->limit(5)
                ->get();

            return $this->sendResponse([
                'rol'                => $rol,
                'stats'              => $stats,
                'stockBajoCount'     => $stockBajoCount,
                'productosStockBajo' => $productosStockBajo,
                'ultimasVentas'      => $ultimasVentas,
            ]);
        }

        // ── DASHBOARD EMPLEADO ──
        if ($rol === 'empleado') {
            $totalProductos   = DB::table('productos')->where('estado', 1)->count();
            $stockBajo        = DB::table('productos')
                                  ->where('estado', 1)
                                  ->whereColumn('stock_actual', '<=', 'stock_minimo')
                                  ->where('stock_actual', '>', 0)
                                  ->count();
            $agotados         = DB::table('productos')->where('estado', 1)->where('stock_actual', 0)->count();
            $valorInventario  = (float) (DB::table('productos')
                                  ->where('estado', 1)
                                  ->selectRaw('SUM(stock_actual * precio) as valor')
                                  ->value('valor') ?? 0);

            $productosStockBajo = Producto::with('categoria')
                ->where('estado', 1)
                ->whereColumn('stock_actual', '<=', 'stock_minimo')
                ->orderBy('stock_actual')
                ->limit(8)
                ->get();

            return $this->sendResponse([
                'rol'                => $rol,
                'stats' => [
                    'totalProductos'  => $totalProductos,
                    'stockBajo'       => $stockBajo,
                    'agotados'        => $agotados,
                    'valorInventario' => $valorInventario,
                ],
                'productosStockBajo' => $productosStockBajo,
            ]);
        }

        // ── DASHBOARD CLIENTE ──
        $cliente = Cliente::where('correo', $user->email)->first();
        $pedidosQuery = Venta::where('id_usuario', $user->id_usuario);
        if ($cliente) {
            $pedidosQuery->orWhere('id_cliente', $cliente->id_cliente);
        }

        $totalPedidos = $pedidosQuery->count();
        $ultimosPedidos = (clone $pedidosQuery)->with(['detalles.producto'])
            ->orderBy('id_venta', 'desc')
            ->limit(5)
            ->get();

        $productosDestacados = Producto::with('categoria')
            ->where('estado', 1)
            ->where('stock_actual', '>', 0)
            ->orderBy('id_producto', 'desc')
            ->limit(8)
            ->get();

        $categorias = Categoria::withCount('productos')->orderBy('nombre')->get();

        return $this->sendResponse([
            'rol'                 => $rol,
            'totalPedidos'        => $totalPedidos,
            'ultimosPedidos'      => $ultimosPedidos,
            'productosDestacados' => $productosDestacados,
            'categorias'          => $categorias,
        ]);
    }
}

