<?php

namespace App\Http\Controllers\Api;

use App\Models\Producto;
use App\Models\Usuario;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ReporteController extends ApiController
{
    /**
     * Compila los datos estadísticos y métricas del año seleccionado.
     */
    private function getReportData(int $year): array
    {
        $totalUsuarios  = Usuario::count();
        $totalProductos = Producto::count();
        $totalVentas    = (float) DB::table('ventas')
            ->whereYear('fecha_venta', $year)
            ->where('estado', '!=', 'cancelada')
            ->sum('total');
        $totalCompras   = (float) (DB::table('compras')
            ->whereYear('fecha_compra', $year)
            ->where('estado', '!=', 'cancelada')
            ->sum('total') ?? 0);
        $ganancias      = $totalVentas - $totalCompras;
        $margenGanancia = $totalVentas > 0 ? round(($ganancias / $totalVentas) * 100, 1) : 0;

        $ventasPorMes = DB::table('ventas')
            ->selectRaw('MONTH(fecha_venta) as mes, SUM(total) as total, COUNT(*) as cantidad')
            ->whereYear('fecha_venta', $year)
            ->where('estado', '!=', 'cancelada')
            ->groupByRaw('MONTH(fecha_venta)')
            ->orderBy('mes')
            ->get()
            ->keyBy('mes');

        $comprasPorMes = DB::table('compras')
            ->selectRaw('MONTH(fecha_compra) as mes, SUM(total) as total')
            ->whereYear('fecha_compra', $year)
            ->where('estado', '!=', 'cancelada')
            ->groupByRaw('MONTH(fecha_compra)')
            ->get()
            ->keyBy('mes');

        $meses = [];
        $mesesNombres = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
        $maxVenta = 0;
        for ($m = 1; $m <= 12; $m++) {
            $valV = $ventasPorMes->get($m);
            $valC = $comprasPorMes->get($m);
            $totV = $valV ? (float)$valV->total : 0;
            $totC = $valC ? (float)$valC->total : 0;
            $ganM = $totV - $totC;
            if ($totV > $maxVenta) $maxVenta = $totV;
            $meses[] = [
                'mes_numero'=> $m,
                'nombre'    => $mesesNombres[$m - 1],
                'total'     => $totV,
                'compras'   => $totC,
                'ganancia'  => $ganM,
                'cantidad'  => $valV ? (int)$valV->cantidad : 0,
            ];
        }

        $topProductos = DB::table('detalle_ventas')
            ->join('productos', 'detalle_ventas.id_producto', '=', 'productos.id_producto')
            ->join('ventas', 'detalle_ventas.id_venta', '=', 'ventas.id_venta')
            ->whereYear('ventas.fecha_venta', $year)
            ->where('ventas.estado', '!=', 'cancelada')
            ->selectRaw('productos.id_producto, productos.codigo, productos.nombre, SUM(detalle_ventas.cantidad) as total_vendido, SUM(detalle_ventas.subtotal) as ingresos')
            ->groupBy('detalle_ventas.id_producto', 'productos.id_producto', 'productos.codigo', 'productos.nombre')
            ->orderByDesc('total_vendido')
            ->limit(10)
            ->get();

        $productosStockBajo = Producto::with('categoria')
            ->where('estado', 1)
            ->whereColumn('stock_actual', '<=', 'stock_minimo')
            ->orderBy('stock_actual')
            ->get();

        $comprasPorProveedor = DB::table('compras')
            ->join('proveedores', 'compras.id_proveedor', '=', 'proveedores.id_proveedor')
            ->whereYear('fecha_compra', $year)
            ->where('compras.estado', '!=', 'cancelada')
            ->selectRaw('proveedores.id_proveedor, proveedores.nombre, COUNT(*) as total_compras, SUM(compras.total) as total_gastado')
            ->groupBy('compras.id_proveedor', 'proveedores.id_proveedor', 'proveedores.nombre')
            ->orderByDesc('total_gastado')
            ->get();

        $totalTransaccionesVentas = (int) DB::table('ventas')
            ->whereYear('fecha_venta', $year)
            ->where('estado', '!=', 'cancelada')
            ->count();

        $totalTransaccionesCompras = (int) DB::table('compras')
            ->whereYear('fecha_compra', $year)
            ->where('estado', '!=', 'cancelada')
            ->count();

        $tieneDatos = ($totalTransaccionesVentas > 0)
            || ($totalTransaccionesCompras > 0)
            || ($totalVentas > 0)
            || ($totalCompras > 0)
            || ($topProductos->isNotEmpty())
            || ($comprasPorProveedor->isNotEmpty());

        $tiene_datos = $tieneDatos;
        $total_transacciones_ventas = $totalTransaccionesVentas;
        $total_transacciones_compras = $totalTransaccionesCompras;

        return compact(
            'year', 'totalUsuarios', 'totalProductos', 'totalVentas', 'totalCompras',
            'ganancias', 'margenGanancia',
            'meses', 'maxVenta', 'topProductos', 'productosStockBajo', 'comprasPorProveedor',
            'tiene_datos', 'total_transacciones_ventas', 'total_transacciones_compras'
        );
    }

    /**
     * Datos del reporte anual en formato JSON para gráficos en Flutter (fl_chart, etc.).
     */
    public function index(Request $request): JsonResponse
    {
        $year = (int) $request->input('year', now()->year);
        $data = $this->getReportData($year);

        return $this->sendResponse($data);
    }

    /**
     * Descarga del reporte en formato PDF.
     */
    public function exportPdf(Request $request): Response
    {
        $year = (int) $request->input('year', now()->year);
        $data = $this->getReportData($year);

        if (! $data['tiene_datos']) {
            return response()->json([
                'success' => false,
                'message' => "No se puede generar el reporte en PDF: No existen transacciones ni datos registrados para el año {$year}.",
            ], 422);
        }

        $pdf = Pdf::loadView('reportes.pdf', $data)
                  ->setPaper('a4', 'portrait')
                  ->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true]);

        return $pdf->download("reporte_superfresco_{$year}.pdf");
    }
}

