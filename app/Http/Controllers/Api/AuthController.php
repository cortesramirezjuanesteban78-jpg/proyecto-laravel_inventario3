<?php

namespace App\Http\Controllers\Api;

use App\Models\Cliente;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends ApiController
{
    /**
     * Registro público de clientes desde la aplicación móvil.
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombres'   => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'email'     => 'required|email|max:150|unique:usuarios,email',
            'telefono'  => 'nullable|string|max:30',
            'password'  => 'required|min:6|confirmed',
        ], [
            'nombres.required'   => 'El nombre es obligatorio.',
            'apellidos.required' => 'El apellido es obligatorio.',
            'email.required'     => 'El correo es obligatorio.',
            'email.email'        => 'Ingresa un correo electrónico válido.',
            'email.unique'       => 'Este correo ya se encuentra registrado.',
            'password.required'  => 'La contraseña es obligatoria.',
            'password.min'       => 'La contraseña debe tener al menos 6 caracteres.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        // Regla de Negocio: Todo usuario registrado públicamente tiene rol 'cliente'
        $rolCliente = Rol::where('nombre', 'cliente')->value('id_rol') ?? 3;

        $usuario = Usuario::create([
            'id_rol'        => $rolCliente,
            'nombres'       => $request->nombres,
            'apellidos'     => $request->apellidos,
            'email'         => $request->email,
            'password_hash' => Hash::make($request->password),
            'telefono'      => $request->telefono,
            'rol'           => 'cliente',
            'estado'        => 1,
        ]);

        // Sincronizar en la tabla de clientes para compras y facturación
        $cliente = Cliente::updateOrCreate(
            ['correo' => $usuario->email],
            [
                'nombre'    => trim($usuario->nombres . ' ' . $usuario->apellidos),
                'telefono'  => $usuario->telefono,
                'documento' => 'CLI-' . str_pad($usuario->id_usuario, 4, '0', STR_PAD_LEFT),
            ]
        );

        $token = $usuario->createToken('flutter_mobile_app')->plainTextToken;

        return $this->sendResponse([
            'user'    => $usuario->load('rolRelacion'),
            'cliente' => $cliente,
            'token'   => $token,
            'token_type' => 'Bearer',
        ], '¡Registro exitoso! Bienvenido a SuperFresco.', 201);
    }

    /**
     * Inicio de sesión para la aplicación móvil (Flutter).
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email'       => 'required|email',
            'password'    => 'required|min:6',
            'device_name' => 'nullable|string|max:100',
        ], [
            'email.required'    => 'El correo es obligatorio.',
            'email.email'       => 'Ingresa un correo electrónico válido.',
            'password.required' => 'La contraseña es obligatoria.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $usuario = Usuario::where('email', $request->email)->first();

        if (! $usuario || ! Hash::check($request->password, $usuario->password_hash)) {
            return $this->sendError('Credenciales incorrectas.', [
                'email' => ['El correo o la contraseña son incorrectos.'],
            ], 401);
        }

        if ((int) $usuario->estado !== 1) {
            return $this->sendError('Tu cuenta se encuentra inactiva. Contacta al administrador.', [], 403);
        }

        $deviceName = $request->input('device_name', 'flutter_mobile_app');
        $token = $usuario->createToken($deviceName)->plainTextToken;

        $cliente = null;
        if ($usuario->rol === 'cliente') {
            $cliente = Cliente::where('correo', $usuario->email)->first();
        }

        return $this->sendResponse([
            'user'       => $usuario->load('rolRelacion'),
            'cliente'    => $cliente,
            'token'      => $token,
            'token_type' => 'Bearer',
        ], 'Inicio de sesión exitoso.');
    }

    /**
     * Obtiene los datos del usuario autenticado actual.
     */
    public function me(Request $request): JsonResponse
    {
        $usuario = $request->user()->load('rolRelacion');
        $cliente = null;

        if ($usuario->rol === 'cliente') {
            $cliente = Cliente::where('correo', $usuario->email)->first();
        }

        return $this->sendResponse([
            'user'    => $usuario,
            'cliente' => $cliente,
        ]);
    }

    /**
     * Actualiza el perfil del usuario autenticado.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $usuario = $request->user();

        $validator = Validator::make($request->all(), [
            'nombres'   => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'telefono'  => 'nullable|string|max:30',
            'password'  => 'nullable|min:6|confirmed',
        ], [
            'nombres.required'   => 'El nombre es obligatorio.',
            'apellidos.required' => 'El apellido es obligatorio.',
            'password.min'       => 'La contraseña debe tener al menos 6 caracteres.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Errores de validación.', $validator->errors(), 422);
        }

        $usuario->nombres   = $request->nombres;
        $usuario->apellidos = $request->apellidos;
        $usuario->telefono  = $request->telefono ?? null;

        if ($request->filled('password')) {
            $usuario->password_hash = Hash::make($request->password);
        }

        $usuario->save();

        if ($usuario->rol === 'cliente') {
            Cliente::updateOrCreate(
                ['correo' => $usuario->email],
                [
                    'nombre'   => trim($usuario->nombres . ' ' . $usuario->apellidos),
                    'telefono' => $usuario->telefono,
                ]
            );
        }

        return $this->sendResponse($usuario->load('rolRelacion'), 'Perfil actualizado exitosamente.');
    }

    /**
     * Cierra la sesión revocando el token actual.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->sendResponse(null, 'Sesión cerrada exitosamente.');
    }

    /**
     * Cierra todas las sesiones del usuario en todos los dispositivos.
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return $this->sendResponse(null, 'Todas las sesiones fueron cerradas.');
    }
}

