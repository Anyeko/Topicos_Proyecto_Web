<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserIsCitizen;
use App\Http\Middleware\EnsureUserIsStaff;
use App\Http\Resources\Api\CitizenResource;
use App\Http\Resources\Api\DriverResource;
use App\Models\Citizen;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Ingreso y cierre de sesión de la app móvil. Hay una sola pantalla de ingreso para los tres tipos de cuenta: el conductor, el
 * ayudante (cuentas del personal, que crea la municipalidad) y el ciudadano (que se registra solo, ver {@see CitizenAuthController}).
 * La respuesta dice cuál es («role») y la app muestra la navegación que le corresponde.
 */
class AuthController extends Controller
{
    public const WRONG_CREDENTIALS = 'Correo o contraseña incorrectos.';

    public const NO_CONTRACT = 'Su contrato no está vigente. Consulte con la municipalidad.';

    /** Nombre del dispositivo (del token) cuando la app no lo manda. */
    public const DEFAULT_DEVICE = 'app-rsu';

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [], ['email' => 'correo', 'password' => 'contraseña', 'device_name' => 'dispositivo']);

        $email = Str::lower(trim($data['email']));
        $user = User::where('email', $data['email'])->first();
        $citizen = Citizen::where('email', $email)->first();

        // Primero la contraseña: quien no la sabe no averigua si el correo es de un conductor, un ciudadano, está inactivo o sin contrato.
        // El correo no se repite entre las dos tablas (el registro lo impide), pero si pasara gana la cuenta cuya contraseña coincide.
        $isUser = $user !== null && Hash::check($data['password'], $user->password);
        $isCitizen = ! $isUser && $citizen !== null && Hash::check($data['password'], $citizen->password);

        if (! $isUser && ! $isCitizen) {
            throw ValidationException::withMessages(['email' => self::WRONG_CREDENTIALS]);
        }

        $device = $data['device_name'] ?? self::DEFAULT_DEVICE;

        return $isUser ? $this->staffSession($request, $user, $device) : $this->citizenSession($request, $citizen, $device);
    }

    public function logout(Request $request): JsonResponse
    {
        // La casa que el vecino marcó para el aviso «se acerca el camión» no debe quedar guardada sin una sesión que la use.
        if ($request->user() instanceof Citizen) {
            $request->user()->truckAlert()->delete();
        }

        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(null, 204);
    }

    /** La sesión del conductor o del ayudante: necesita una cuenta activa del personal de calle y un contrato vigente. */
    private function staffSession(Request $request, User $user, string $device): JsonResponse
    {
        $problem = EnsureUserIsStaff::problemWith($user);

        if ($problem === null && $user->contractOn() === null) {
            $problem = self::NO_CONTRACT;
        }

        if ($problem !== null) {
            return response()->json(['message' => $problem], 403);
        }

        $role = (string) EnsureUserIsStaff::roleOf($user);

        // Un solo token por dispositivo: al volver a ingresar se reemplaza el anterior.
        $user->tokens()->where('name', $device)->delete();

        return response()->json([
            'token' => $user->createToken($device, [$role])->plainTextToken,
            'role' => $role,
            // La clave «driver» se conserva con los datos de cualquier cuenta del personal (la app la lee así desde el Avance 08).
            'driver' => (new DriverResource($user))->resolve($request),
        ]);
    }

    /** La sesión del ciudadano. */
    private function citizenSession(Request $request, Citizen $citizen, string $device): JsonResponse
    {
        $problem = EnsureUserIsCitizen::problemWith($citizen);

        if ($problem !== null) {
            return response()->json(['message' => $problem], 403);
        }

        $citizen->tokens()->where('name', $device)->delete();

        return response()->json([
            'token' => $citizen->createToken($device, ['citizen'])->plainTextToken,
            'role' => 'citizen',
            'citizen' => (new CitizenResource($citizen->load('zone.district', 'zone.province')))->resolve($request),
        ]);
    }
}
