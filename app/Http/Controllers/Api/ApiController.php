<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class ApiController extends Controller
{
    /**
     * Devuelve una respuesta JSON exitosa estandarizada.
     */
    public function sendResponse(mixed $data = null, ?string $message = null, int $code = 200): JsonResponse
    {
        $response = [
            'success' => true,
        ];

        if ($message !== null) {
            $response['message'] = $message;
        }

        if ($data !== null) {
            $response['data'] = $data;
        }

        return response()->json($response, $code);
    }

    /**
     * Devuelve una respuesta JSON de error estandarizada.
     */
    public function sendError(string $error, mixed $errorMessages = [], int $code = 400): JsonResponse
    {
        $response = [
            'success' => false,
            'message' => $error,
        ];

        if (! empty($errorMessages)) {
            $response['errors'] = $errorMessages;
        }

        return response()->json($response, $code);
    }

    /**
     * Devuelve una respuesta JSON de no autorizado.
     */
    public function unauthorizedResponse(string $message = 'No autenticado o credenciales inválidas.'): JsonResponse
    {
        return $this->sendError($message, [], 401);
    }

    /**
     * Devuelve una respuesta JSON de acceso denegado.
     */
    public function forbiddenResponse(string $message = 'No tienes permiso para acceder a este recurso.'): JsonResponse
    {
        return $this->sendError($message, [], 403);
    }
}

