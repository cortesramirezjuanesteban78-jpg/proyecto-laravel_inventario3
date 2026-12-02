<?php

namespace App\Http\Controllers\Api;

use App\Models\Categoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CategoriaController extends ApiController
{
    /**
     * Lista todas las categorías con el conteo de productos.
     */
    public function index(): JsonResponse
    {
        $categorias = Categoria::withCount('productos')
            ->orderBy('nombre')
            ->get();

        return $this->sendResponse($categorias);
    }

    /**
     * Detalle de una categoría específica con sus productos.
     */
    public function show($id): JsonResponse
    {
        $categoria = Categoria::with(['productos' => function ($q) {
            $q->where('estado', 1)->orderBy('nombre');
        }])->find($id);

        if (! $categoria) {
            return $this->sendError('Categoría no encontrada.', [], 404);
        }

        return $this->sendResponse($categoria);
    }

    /**
     * Registra una nueva categoría (Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre'      => 'required|string|max:100|unique:categorias,nombre',
            'descripcion' => 'nullable|string|max:255',
        ], [
            'nombre.required' => 'El nombre de la categoría es obligatorio.',
            'nombre.unique'   => 'Ya existe una categoría con este nombre.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $categoria = Categoria::create([
            'nombre'      => $request->nombre,
            'descripcion' => $request->descripcion,
        ]);

        return $this->sendResponse($categoria, 'Categoría creada exitosamente.', 201);
    }

    /**
     * Actualiza una categoría existente (Admin).
     */
    public function update(Request $request, $id): JsonResponse
    {
        $categoria = Categoria::find($id);

        if (! $categoria) {
            return $this->sendError('Categoría no encontrada.', [], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre'      => "required|string|max:100|unique:categorias,nombre,{$id},id_categoria",
            'descripcion' => 'nullable|string|max:255',
        ], [
            'nombre.required' => 'El nombre de la categoría es obligatorio.',
            'nombre.unique'   => 'Ya existe una categoría con este nombre.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $categoria->update([
            'nombre'      => $request->nombre,
            'descripcion' => $request->descripcion,
        ]);

        return $this->sendResponse($categoria, 'Categoría actualizada correctamente.');
    }

    /**
     * Elimina una categoría (Admin).
     */
    public function destroy($id): JsonResponse
    {
        $categoria = Categoria::find($id);

        if (! $categoria) {
            return $this->sendError('Categoría no encontrada.', [], 404);
        }

        if ($categoria->productos()->count() > 0) {
            return $this->sendError('No se puede eliminar la categoría porque contiene productos asociados.', [], 400);
        }

        $categoria->delete();

        return $this->sendResponse(null, 'Categoría eliminada exitosamente.');
    }
}

