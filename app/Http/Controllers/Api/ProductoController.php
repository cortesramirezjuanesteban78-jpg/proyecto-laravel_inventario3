<?php

namespace App\Http\Controllers\Api;

use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ProductoController extends ApiController
{
    /**
     * Catálogo de productos con filtros, búsqueda y paginación.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $isCliente = ! $user || $user->rol === 'cliente';

        $query = Producto::with(['categoria', 'proveedor']);

        // Clientes y visitantes solo ven productos activos
        if ($isCliente) {
            $query->where('estado', 1);
        } elseif ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        // Búsqueda por texto (nombre o código de barras)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                  ->orWhere('codigo', 'like', "%{$search}%");
            });
        }

        // Filtrar por categoría
        if ($request->filled('categoria_id') || $request->filled('id_categoria')) {
            $catId = $request->input('categoria_id', $request->input('id_categoria'));
            $query->where('id_categoria', $catId);
        }

        // Filtrar solo productos con stock disponible
        if ($request->boolean('solo_con_stock')) {
            $query->where('stock_actual', '>', 0);
        }

        // Filtrar por stock bajo (útil para panel de empleados en app móvil)
        if ($request->boolean('stock_bajo') && ! $isCliente) {
            $query->whereColumn('stock_actual', '<=', 'stock_minimo');
        }

        $perPage = (int) $request->input('per_page', 15);
        $productos = $query->orderBy('id_producto', 'desc')->paginate($perPage);

        return $this->sendResponse($productos);
    }

    /**
     * Detalle de un producto específico.
     */
    public function show(Request $request, $id): JsonResponse
    {
        $user = $request->user('sanctum');
        $isCliente = ! $user || $user->rol === 'cliente';

        $producto = Producto::with(['categoria', 'proveedor'])->find($id);

        if (! $producto) {
            return $this->sendError('Producto no encontrado.', [], 404);
        }

        if ($isCliente && (int) $producto->estado !== 1) {
            return $this->sendError('Este producto no se encuentra disponible actualmente.', [], 404);
        }

        return $this->sendResponse($producto);
    }

    /**
     * Registra un nuevo producto (Administrador o Empleado).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre'         => 'required|string|max:150',
            'codigo'         => 'required|string|max:50|unique:productos,codigo',
            'descripcion'    => 'nullable|string',
            'precio'         => 'required|numeric|min:0',
            'stock_actual'   => 'required|integer|min:0',
            'stock_minimo'   => 'required|integer|min:0',
            'id_categoria'   => 'required|exists:categorias,id_categoria',
            'id_proveedor'   => 'nullable|exists:proveedores,id_proveedor',
            'estado'         => 'required|in:0,1',
            'imagen_archivo' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
            'imagen_url'     => 'nullable|string|max:500',
        ], [
            'nombre.required'       => 'El nombre del producto es obligatorio.',
            'codigo.required'       => 'El código de barras es obligatorio.',
            'codigo.unique'         => 'El código ingresado ya está asignado a otro producto.',
            'precio.required'       => 'El precio es obligatorio.',
            'id_categoria.required' => 'La categoría es obligatoria.',
            'id_categoria.exists'   => 'La categoría seleccionada no existe.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $data = $request->only([
            'nombre', 'codigo', 'descripcion', 'precio',
            'stock_actual', 'stock_minimo', 'id_categoria',
            'id_proveedor', 'estado',
        ]);

        // Manejo de imagen (subida directa de archivo o enlace URL)
        if ($request->hasFile('imagen_archivo') && $request->file('imagen_archivo')->isValid()) {
            $file = $request->file('imagen_archivo');
            $fileName = 'prod_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(public_path('uploads/productos'), $fileName);
            $data['imagen'] = 'uploads/productos/' . $fileName;
        } elseif ($request->filled('imagen_url')) {
            $data['imagen'] = trim($request->imagen_url);
        }

        $producto = Producto::create($data);

        return $this->sendResponse(
            $producto->load(['categoria', 'proveedor']),
            'Producto creado exitosamente.',
            201
        );
    }

    /**
     * Actualiza los datos de un producto (Administrador o Empleado).
     */
    public function update(Request $request, $id): JsonResponse
    {
        $producto = Producto::find($id);

        if (! $producto) {
            return $this->sendError('Producto no encontrado.', [], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre'          => 'required|string|max:150',
            'codigo'          => "required|string|max:50|unique:productos,codigo,{$id},id_producto",
            'descripcion'     => 'nullable|string',
            'precio'          => 'required|numeric|min:0',
            'stock_actual'    => 'required|integer|min:0',
            'stock_minimo'    => 'required|integer|min:0',
            'id_categoria'    => 'required|exists:categorias,id_categoria',
            'id_proveedor'    => 'nullable|exists:proveedores,id_proveedor',
            'estado'          => 'required|in:0,1',
            'imagen_archivo'  => 'nullable|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
            'imagen_url'      => 'nullable|string|max:500',
            'eliminar_imagen' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $data = $request->only([
            'nombre', 'codigo', 'descripcion', 'precio',
            'stock_actual', 'stock_minimo', 'id_categoria',
            'id_proveedor', 'estado',
        ]);

        if ($request->boolean('eliminar_imagen')) {
            if ($producto->imagen && file_exists(public_path($producto->imagen))) {
                @unlink(public_path($producto->imagen));
            }
            $data['imagen'] = null;
        } elseif ($request->hasFile('imagen_archivo') && $request->file('imagen_archivo')->isValid()) {
            if ($producto->imagen && file_exists(public_path($producto->imagen))) {
                @unlink(public_path($producto->imagen));
            }
            $file = $request->file('imagen_archivo');
            $fileName = 'prod_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(public_path('uploads/productos'), $fileName);
            $data['imagen'] = 'uploads/productos/' . $fileName;
        } elseif ($request->filled('imagen_url')) {
            if ($producto->imagen && file_exists(public_path($producto->imagen))) {
                @unlink(public_path($producto->imagen));
            }
            $data['imagen'] = trim($request->imagen_url);
        }

        $producto->update($data);

        $alertaStock = null;
        if ($producto->stock_actual <= $producto->stock_minimo) {
            $alertaStock = $producto->stock_actual == 0
                ? '¡Agotado! (0 unidades restantes)'
                : "Stock bajo ({$producto->stock_actual} de {$producto->stock_minimo} mín.)";
        }

        return $this->sendResponse([
            'producto'     => $producto->fresh(['categoria', 'proveedor']),
            'alerta_stock' => $alertaStock,
        ], 'Producto actualizado exitosamente.');
    }

    /**
     * Elimina un producto (Administrador o Empleado).
     */
    public function destroy($id): JsonResponse
    {
        $producto = Producto::find($id);

        if (! $producto) {
            return $this->sendError('Producto no encontrado.', [], 404);
        }

        if ($producto->imagen && file_exists(public_path($producto->imagen))) {
            @unlink(public_path($producto->imagen));
        }

        $producto->delete();

        return $this->sendResponse(null, 'Producto eliminado exitosamente.');
    }

    /**
     * Alterna el estado activo / inactivo del producto.
     */
    public function toggleEstado($id): JsonResponse
    {
        $producto = Producto::find($id);

        if (! $producto) {
            return $this->sendError('Producto no encontrado.', [], 404);
        }

        $nuevoEstado = $producto->estado ? 0 : 1;
        $producto->update(['estado' => $nuevoEstado]);

        return $this->sendResponse([
            'id_producto' => $producto->id_producto,
            'estado'      => $nuevoEstado,
            'estado_label'=> $nuevoEstado ? 'Activo' : 'Inactivo',
        ], 'Estado del producto actualizado.');
    }
}

