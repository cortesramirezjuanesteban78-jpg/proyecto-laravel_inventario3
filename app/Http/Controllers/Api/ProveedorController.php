<?php

namespace App\Http\Controllers\Api;

use App\Models\Proveedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ProveedorController extends ApiController
{
    /**
     * Lista de proveedores con filtros y paginación.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Proveedor::withCount('productos');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                  ->orWhere('documento', 'like', "%{$search}%")
                  ->orWhere('correo', 'like', "%{$search}%");
            });
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->boolean('todos')) {
            $proveedores = $query->orderBy('nombre')->get();
        } else {
            $perPage = (int) $request->input('per_page', 15);
            $proveedores = $query->orderBy('id_proveedor', 'desc')->paginate($perPage);
        }

        return $this->sendResponse($proveedores);
    }

    /**
     * Detalle de un proveedor específico.
     */
    public function show($id): JsonResponse
    {
        $proveedor = Proveedor::with('productos')->find($id);

        if (! $proveedor) {
            return $this->sendError('Proveedor no encontrado.', [], 404);
        }

        return $this->sendResponse($proveedor);
    }

    /**
     * Crea un nuevo proveedor (Administrador).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre'    => 'required|string|max:150',
            'documento' => 'nullable|string|max:50',
            'telefono'  => 'nullable|string|max:20',
            'correo'    => 'nullable|email|max:100',
            'direccion' => 'nullable|string|max:255',
        ], [
            'nombre.required' => 'El nombre del proveedor es obligatorio.',
            'correo.email'    => 'Ingresa un correo electrónico válido.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $proveedor = Proveedor::create([
            'nombre'    => $request->nombre,
            'documento' => $request->documento,
            'telefono'  => $request->telefono,
            'correo'    => $request->correo,
            'direccion' => $request->direccion,
            'estado'    => 1,
        ]);

        return $this->sendResponse($proveedor, 'Proveedor registrado exitosamente.', 201);
    }

    /**
     * Actualiza los datos de un proveedor (Administrador).
     */
    public function update(Request $request, $id): JsonResponse
    {
        $proveedor = Proveedor::find($id);

        if (! $proveedor) {
            return $this->sendError('Proveedor no encontrado.', [], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre'    => 'required|string|max:150',
            'documento' => 'nullable|string|max:50',
            'telefono'  => 'nullable|string|max:20',
            'correo'    => 'nullable|email|max:100',
            'direccion' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $proveedor->update($request->only([
            'nombre', 'documento', 'telefono', 'correo', 'direccion',
        ]));

        return $this->sendResponse($proveedor, 'Proveedor actualizado correctamente.');
    }

    /**
     * Elimina un proveedor si no tiene productos asociados (Administrador).
     */
    public function destroy($id): JsonResponse
    {
        $proveedor = Proveedor::find($id);

        if (! $proveedor) {
            return $this->sendError('Proveedor no encontrado.', [], 404);
        }

        if ($proveedor->productos()->count() > 0) {
            return $this->sendError('No se puede eliminar el proveedor porque tiene productos asociados en catálogo.', [], 400);
        }

        $proveedor->delete();

        return $this->sendResponse(null, 'Proveedor eliminado exitosamente.');
    }

    /**
     * Alterna el estado activo / inactivo del proveedor.
     */
    public function toggleEstado($id): JsonResponse
    {
        $proveedor = Proveedor::find($id);

        if (! $proveedor) {
            return $this->sendError('Proveedor no encontrado.', [], 404);
        }

        $nuevoEstado = $proveedor->estado ? 0 : 1;
        $proveedor->update(['estado' => $nuevoEstado]);

        return $this->sendResponse([
            'id_proveedor' => $proveedor->id_proveedor,
            'estado'       => $nuevoEstado,
            'estado_label' => $nuevoEstado ? 'Activo' : 'Inactivo',
        ], 'Estado del proveedor actualizado.');
    }
}

