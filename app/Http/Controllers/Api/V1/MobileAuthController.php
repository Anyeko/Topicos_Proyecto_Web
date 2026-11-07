<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MobileAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::with('usertype')->personnel()->where('email', strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Correo o contraseña incorrectos.'], 422);
        }
        if (! $user->status) {
            return response()->json(['message' => 'El usuario está inactivo.'], 403);
        }
        if ($user->usertype?->name !== \App\Models\UserType::DRIVER) {
            return response()->json(['message' => 'La aplicación móvil está disponible para conductores.'], 403);
        }

        $token = $user->createToken('mobile-driver', ['driver:read', 'driver:route'])->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->userData($user)]);
    }

    public function me(Request $request): JsonResponse { return response()->json(['user' => $this->userData($request->user()->load('usertype'))]); }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['message' => 'Sesión cerrada.']);
    }

    private function userData(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->full_name, 'email' => $user->email, 'dni' => $user->dni, 'role' => $user->usertype?->name, 'photo_url' => $user->photo_url];
    }
}
