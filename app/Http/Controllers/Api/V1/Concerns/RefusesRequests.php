<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use Illuminate\Http\Exceptions\HttpResponseException;

/** Rechazos de la API: un JSON limpio con el mensaje que la app muestra tal cual (sin el rastro de una excepción). */
trait RefusesRequests
{
    /** Corta la solicitud (y deshace la transacción en curso) con un mensaje para el conductor. */
    protected function refuse(string $message, int $status = 422): never
    {
        throw new HttpResponseException(response()->json(['message' => $message], $status));
    }

    protected function refuseIf(bool $condition, string $message, int $status = 422): void
    {
        if ($condition) {
            $this->refuse($message, $status);
        }
    }
}
