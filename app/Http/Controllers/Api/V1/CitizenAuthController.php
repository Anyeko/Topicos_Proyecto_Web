<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CitizenResource;
use App\Models\Citizen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Registro del ciudadano desde la app: sus datos, un correo, una contraseña y la zona donde vive. Al terminar ya tiene la sesión abierta. */
class CitizenAuthController extends Controller
{
    /** Letras (con tildes y ñ), espacios, apóstrofo, guion y punto: lo que lleva un nombre o un apellido. */
    private const NAME_PATTERN = "/^[\\pL][\\pL\\s'.\\-]*$/u";

    public const MIN_PASSWORD = 8;

    public function register(Request $request): JsonResponse
    {
        // El correo se compara siempre en minúsculas y los nombres sin espacios de más.
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
            'dni' => trim((string) $request->input('dni')),
            'name' => Str::squish((string) $request->input('name')),
            'lastname' => Str::squish((string) $request->input('lastname')),
        ]);

        $data = $request->validate([
            'dni' => ['required', 'digits:8', 'unique:citizens,dni'],
            'name' => ['required', 'string', 'max:100', 'regex:' . self::NAME_PATTERN],
            'lastname' => ['required', 'string', 'max:100', 'regex:' . self::NAME_PATTERN],
            // El correo no puede estar en uso ni por otro ciudadano ni por una cuenta del sistema: el ingreso es el mismo para todos.
            'email' => ['required', 'string', 'email', 'max:255', 'unique:citizens,email', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:' . self::MIN_PASSWORD, 'max:72'],
            'zone_id' => ['required', 'integer', Rule::exists('zones', 'id')->where('status', true)],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'dni.digits' => 'El DNI debe tener 8 dígitos.',
            'dni.unique' => 'Ya existe una cuenta con ese DNI.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'name.regex' => 'Los nombres solo pueden llevar letras.',
            'lastname.regex' => 'Los apellidos solo pueden llevar letras.',
            'password.min' => 'La contraseña debe tener al menos ' . self::MIN_PASSWORD . ' caracteres.',
            'zone_id.exists' => 'La zona elegida no está disponible. Elija otra.',
        ], [
            'dni' => 'DNI', 'name' => 'nombres', 'lastname' => 'apellidos', 'email' => 'correo', 'password' => 'contraseña',
            'zone_id' => 'zona', 'device_name' => 'dispositivo',
        ]);

        $citizen = Citizen::create([
            'dni' => $data['dni'],
            'name' => $data['name'],
            'lastname' => $data['lastname'],
            'email' => $data['email'],
            'password' => $data['password'],
            'zone_id' => $data['zone_id'],
        ]);

        return response()->json([
            'token' => $citizen->createToken($data['device_name'] ?? AuthController::DEFAULT_DEVICE, ['citizen'])->plainTextToken,
            'role' => 'citizen',
            'citizen' => (new CitizenResource($citizen->load('zone.district', 'zone.province')))->resolve($request),
        ], 201);
    }
}
