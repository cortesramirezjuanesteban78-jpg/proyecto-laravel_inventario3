<?php

namespace App\Http\Controllers\Api;

use App\Models\Cliente;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class UsuarioController extends ApiController
{
    /**
     * Listado de usuarios con filtros y conteos (Solo Administrador).
     */
    public function index(Request $request): JsonResponse
    {
        $q   = $request->get('q');
        $rol = $request->get('rol');

        $query = Usuario::with('rolRelacion')
            ->when($q, function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('nombres', 'like', "%$q%")
                        ->orWhere('apellidos', 'like', "%$q%")
                        ->orWhere('email', 'like', "%$q%");
                });
            })
            ->when($rol, function ($query) use ($rol) {
                $query->where('rol', $rol);
            });

        $perPage  = (int) $request->input('per_page', 15);
        $usuarios = $query->orderBy('id_usuario', 'desc')->paginate($perPage);

        $stats = [
            'total'     => Usuario::count(),
            'admins'    => Usuario::where('rol', 'administrador')->count(),
            'empleados' => Usuario::where('rol', 'empleado')->count(),
            'clientes'  => Usuario::where('rol', 'cliente')->count(),
        ];

        return $this->sendResponse([
            'usuarios' => $usuarios,
            'stats'    => $stats,
        ]);
    }

    /**
     * Detalle de un usuario.
     */
    public function show($id): JsonResponse
    {
        $usuario = Usuario::with('rolRelacion')->find($id);

        if (! $usuario) {
            return $this->sendError('Usuario no encontrado.', [], 404);
        }

        $cliente = null;
        if ($usuario->rol === 'cliente') {
            $cliente = Cliente::where('correo', $usuario->email)->first();
        }

        return $this->sendResponse([
            'usuario' => $usuario,
            'cliente' => $cliente,
        ]);
    }

    /**
     * Crea un nuevo usuario en el sistema (Solo Administrador).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombres'   => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'email'     => 'required|email|max:150|unique:usuarios,email',
            'telefono'  => 'nullable|string|max:30',
            'rol'       => 'required|in:administrador,empleado,cliente',
            'password'  => 'required|min:6',
        ], [
            'nombres.required'  => 'El nombre es obligatorio.',
            'apellidos.required'=> 'El apellido es obligatorio.',
            'email.unique'      => 'Este correo electrónico ya está registrado.',
            'rol.required'      => 'Debes asignar un rol al usuario.',
            'password.required' => 'La contraseña es obligatoria.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $rolMap = ['administrador' => 1, 'empleado' => 2, 'cliente' => 3];
        $idRol = Rol::where('nombre', $request->rol)->value('id_rol') ?? ($rolMap[$request->rol] ?? 3);

        $usuario = Usuario::create([
            'id_rol'        => $idRol,
            'nombres'       => $request->nombres,
            'apellidos'     => $request->apellidos,
            'email'         => $request->email,
            'telefono'      => $request->telefono,
            'rol'           => $request->rol,
            'password_hash' => Hash::make($request->password),
            'estado'        => 1,
        ]);

        if ($request->rol === 'cliente') {
            Cliente::updateOrCreate(
                ['correo' => $usuario->email],
                [
                    'nombre'    => trim($usuario->nombres . ' ' . $usuario->apellidos),
                    'telefono'  => $usuario->telefono,
                    'documento' => 'CLI-' . str_pad($usuario->id_usuario, 4, '0', STR_PAD_LEFT),
                ]
            );
        }

        return $this->sendResponse($usuario->load('rolRelacion'), 'Usuario creado exitosamente.', 201);
    }

    /**
     * Actualiza la información de un usuario.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $usuario = Usuario::find($id);

        if (! $usuario) {
            return $this->sendError('Usuario no encontrado.', [], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombres'   => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'email'     => "required|email|max:150|unique:usuarios,email,{$id},id_usuario",
            'telefono'  => 'nullable|string|max:30',
            'rol'       => 'required|in:administrador,empleado,cliente',
            'password'  => 'nullable|min:6',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        if ($usuario->id_usuario === $request->user()->id_usuario && $request->rol !== 'administrador') {
            return $this->sendError('No puedes revocar tu propio rol de administrador.', [], 400);
        }

        $rolMap = ['administrador' => 1, 'empleado' => 2, 'cliente' => 3];
        $idRol = Rol::where('nombre', $request->rol)->value('id_rol') ?? ($rolMap[$request->rol] ?? 3);

        $update = [
            'id_rol'    => $idRol,
            'nombres'   => $request->nombres,
            'apellidos' => $request->apellidos,
            'email'     => $request->email,
            'telefono'  => $request->telefono,
            'rol'       => $request->rol,
        ];

        if ($request->filled('password')) {
            $update['password_hash'] = Hash::make($request->password);
        }

        $usuario->update($update);

        if ($request->rol === 'cliente') {
            Cliente::updateOrCreate(
                ['correo' => $usuario->email],
                [
                    'nombre'    => trim($usuario->nombres . ' ' . $usuario->apellidos),
                    'telefono'  => $usuario->telefono,
                    'documento' => 'CLI-' . str_pad($usuario->id_usuario, 4, '0', STR_PAD_LEFT),
                ]
            );
        }

        return $this->sendResponse($usuario->load('rolRelacion'), 'Usuario actualizado correctamente.');
    }

    /**
     * Permite al Administrador cambiar exclusivamente el rol de un usuario.
     */
    public function cambiarRol(Request $request, $id): JsonResponse
    {
        $usuario = Usuario::find($id);

        if (! $usuario) {
            return $this->sendError('Usuario no encontrado.', [], 404);
        }

        if ($usuario->id_usuario === $request->user()->id_usuario) {
            return $this->sendError('No puedes cambiar tu propio rol de administrador.', [], 400);
        }

        $validator = Validator::make($request->all(), [
            'rol' => 'required|in:administrador,empleado,cliente',
        ], [
            'rol.required' => 'El nuevo rol es obligatorio.',
            'rol.in'       => 'El rol seleccionado no es válido.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $rolMap = ['administrador' => 1, 'empleado' => 2, 'cliente' => 3];
        $nuevoRol = $request->rol;
        $idRol = Rol::where('nombre', $nuevoRol)->value('id_rol') ?? ($rolMap[$nuevoRol] ?? 3);

        $usuario->update([
            'rol'    => $nuevoRol,
            'id_rol' => $idRol,
        ]);

        if ($nuevoRol === 'cliente') {
            Cliente::updateOrCreate(
                ['correo' => $usuario->email],
                [
                    'nombre'    => trim($usuario->nombres . ' ' . $usuario->apellidos),
                    'telefono'  => $usuario->telefono,
                    'documento' => 'CLI-' . str_pad($usuario->id_usuario, 4, '0', STR_PAD_LEFT),
                ]
            );
        }

        return $this->sendResponse(
            $usuario->load('rolRelacion'),
            "Se actualizó el rol de {$usuario->nombres} a '" . ucfirst($nuevoRol) . "' exitosamente."
        );
    }

    /**
     * Alterna el estado activo / inactivo de la cuenta.
     */
    public function toggleEstado(Request $request, $id): JsonResponse
    {
        $usuario = Usuario::find($id);

        if (! $usuario) {
            return $this->sendError('Usuario no encontrado.', [], 404);
        }

        if ($usuario->id_usuario === $request->user()->id_usuario) {
            return $this->sendError('No puedes desactivar tu propia cuenta.', [], 400);
        }

        $nuevoEstado = $usuario->estado ? 0 : 1;
        $usuario->update(['estado' => $nuevoEstado]);

        return $this->sendResponse([
            'id_usuario'   => $usuario->id_usuario,
            'estado'       => $nuevoEstado,
            'estado_label' => $nuevoEstado ? 'Activo' : 'Inactivo',
        ], 'Estado del usuario actualizado.');
    }

    /**
     * Elimina un usuario del sistema.
     */
    public function destroy(Request $request, $id): JsonResponse
    {
        $usuario = Usuario::find($id);

        if (! $usuario) {
            return $this->sendError('Usuario no encontrado.', [], 404);
        }

        if ($usuario->id_usuario === $request->user()->id_usuario) {
            return $this->sendError('No puedes eliminar tu propia cuenta.', [], 400);
        }

        $usuario->delete();

        return $this->sendResponse(null, 'Usuario eliminado exitosamente.');
    }
}

