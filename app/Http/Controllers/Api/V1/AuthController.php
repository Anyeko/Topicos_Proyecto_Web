<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserIsDriver;
use App\Http\Resources\Api\DriverResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/** Ingreso y cierre de sesión del conductor en la app móvil. */
class AuthController extends Controller
{
    public const WRONG_CREDENTIALS = 'Correo o contraseña incorrectos.';

    public const NO_CONTRACT = 'Su contrato no está vigente. Consulte con la municipalidad.';

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [], ['email' => 'correo', 'password' => 'contraseña', 'device_name' => 'dispositivo']);

        $user = User::where('email', $data['email'])->first();

        // Primero la contraseña: quien no la sabe no averigua si el correo es de un conductor, está inactivo o sin contrato.
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => self::WRONG_CREDENTIALS]);
        }

        $problem = EnsureUserIsDriver::problemWith($user);

        if ($problem === null && $user->contractOn() === null) {
            $problem = self::NO_CONTRACT;
        }

        if ($problem !== null) {
            return response()->json(['message' => $problem], 403);
        }

        // Un solo token por dispositivo: al volver a ingresar se reemplaza el anterior.
        $device = $data['device_name'] ?? 'app-conductor';
        $user->tokens()->where('name', $device)->delete();

        return response()->json([
            'token' => $user->createToken($device, ['driver'])->plainTextToken,
            'driver' => (new DriverResource($user))->resolve($request),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(null, 204);
    }
}
