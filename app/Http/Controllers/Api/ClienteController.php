<?php

namespace App\Http\Controllers\Api;

use App\Models\Cliente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ClienteController extends ApiController
{
    /**
     * Lista de clientes registrados con opción de búsqueda.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Cliente::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                  ->orWhere('documento', 'like', "%{$search}%")
                  ->orWhere('telefono', 'like', "%{$search}%")
                  ->orWhere('correo', 'like', "%{$search}%");
            });
        }

        if ($request->boolean('todos')) {
            $clientes = $query->orderBy('nombre')->get();
        } else {
            $perPage = (int) $request->input('per_page', 20);
            $clientes = $query->orderBy('nombre')->paginate($perPage);
        }

        return $this->sendResponse($clientes);
    }

    /**
     * Detalle de un cliente específico.
     */
    public function show($id): JsonResponse
    {
        $cliente = Cliente::find($id);

        if (! $cliente) {
            return $this->sendError('Cliente no encontrado.', [], 404);
        }

        return $this->sendResponse($cliente);
    }

    /**
     * Registra un nuevo cliente para ventas o facturación.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre'    => 'required|string|max:150',
            'documento' => 'nullable|string|max:50',
            'telefono'  => 'nullable|string|max:20',
            'correo'    => 'nullable|email|max:100|unique:clientes,correo',
            'direccion' => 'nullable|string|max:255',
        ], [
            'nombre.required' => 'El nombre completo del cliente es obligatorio.',
            'correo.email'    => 'Ingresa un correo electrónico válido.',
            'correo.unique'   => 'Este correo electrónico ya está registrado para otro cliente.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $cliente = Cliente::create($request->only([
            'nombre', 'documento', 'telefono', 'correo', 'direccion',
        ]));

        return $this->sendResponse($cliente, 'Cliente registrado exitosamente.', 201);
    }

    /**
     * Actualiza los datos de un cliente.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $cliente = Cliente::find($id);

        if (! $cliente) {
            return $this->sendError('Cliente no encontrado.', [], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre'    => 'required|string|max:150',
            'documento' => 'nullable|string|max:50',
            'telefono'  => 'nullable|string|max:20',
            'correo'    => "nullable|email|max:100|unique:clientes,correo,{$id},id_cliente",
            'direccion' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $cliente->update($request->only([
            'nombre', 'documento', 'telefono', 'correo', 'direccion',
        ]));

        return $this->sendResponse($cliente, 'Datos del cliente actualizados exitosamente.');
    }
}

