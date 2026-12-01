<?php

namespace App\Http\Controllers\Api\V1\Citizen;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CitizenResource;
use App\Models\Citizen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Los datos del ciudadano y el cambio de su zona (si se muda o la eligió mal). */
class ProfileController extends Controller
{
    private const NAME_PATTERN = "/^[\\pL][\\pL\\s'.\\-]*$/u";

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->resource($request)]);
    }

    /** Cambia la zona y, si se envían, los nombres y apellidos. El DNI y el correo no se cambian desde la app. */
    public function update(Request $request): JsonResponse
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        foreach (['name', 'lastname'] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => Str::squish((string) $request->input($field))]);
            }
        }

        $data = $request->validate([
            'zone_id' => ['sometimes', 'required', 'integer', Rule::exists('zones', 'id')->where('status', true)],
            'name' => ['sometimes', 'required', 'string', 'max:100', 'regex:' . self::NAME_PATTERN],
            'lastname' => ['sometimes', 'required', 'string', 'max:100', 'regex:' . self::NAME_PATTERN],
        ], [
            'name.regex' => 'Los nombres solo pueden llevar letras.',
            'lastname.regex' => 'Los apellidos solo pueden llevar letras.',
            'zone_id.exists' => 'La zona elegida no está disponible. Elija otra.',
        ], ['zone_id' => 'zona', 'name' => 'nombres', 'lastname' => 'apellidos']);

        $citizen->update($data);

        // Su aviso «se acerca el camión» era de la zona y la casa anteriores: al cambiar de zona se quita (el vecino lo activa de nuevo).
        if ($citizen->wasChanged('zone_id')) {
            $citizen->truckAlert()->delete();
        }

        return response()->json(['data' => $this->resource($request)]);
    }

    private function resource(Request $request): array
    {
        return (new CitizenResource($request->user()->load('zone.district', 'zone.province')))->resolve($request);
    }
}
