<?php

namespace App\Http\Controllers\Api\V1\Citizen;

use App\Http\Controllers\Api\V1\Concerns\RefusesRequests;
use App\Http\Controllers\Controller;
use App\Models\Citizen;
use App\Models\CitizenComment;
use App\Models\CitizenCommentImage;
use App\Support\CommentContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comentarios de los vecinos (texto, hasta tres fotos y, si quieren, su ubicación) para la municipalidad. Contra el spam: a lo más cinco
 * por hora y vecino. Al enviar, el sistema anota qué programación y recorrido tenía la zona a esa hora; el vecino no ve esos datos (ni el
 * personal), solo los ve la municipalidad en el panel. El vecino sí vuelve a ver sus propias fotos y la ubicación que adjuntó.
 */
class CommentController extends Controller
{
    use RefusesRequests;

    /** Los últimos comentarios del vecino con su estado de seguimiento, y cuántos puede enviar todavía. */
    public function index(Request $request): JsonResponse
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $comments = CitizenComment::query()->where('citizen_id', $citizen->id)->with('images')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get();

        return response()->json([
            'data' => $comments->map(fn (CitizenComment $comment) => $comment->toApi())->values(),
            'quota' => CitizenComment::quota($citizen),
        ]);
    }

    /**
     * Envía un comentario. Va como formulario con archivos (multipart). «client_uuid» lo genera la app por comentario: si reintenta el
     * envío, el servidor responde con el que ya guardó y no lo duplica ni lo cuenta dos veces. La ubicación («latitude», «longitude» y
     * «accuracy» en metros) es opcional: el vecino decide en cada comentario si la adjunta.
     */
    public function store(Request $request): JsonResponse
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $this->refuseIf($citizen->zone_id === null, ProgrammingController::NO_ZONE);

        $request->merge(['body' => trim((string) $request->input('body'))]);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:' . CitizenComment::MIN_BODY, 'max:' . CitizenComment::MAX_BODY],
            'images' => ['nullable', 'array', 'max:' . CitizenComment::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpeg,png,jpg', 'max:' . CitizenComment::MAX_IMAGE_KB],
            'client_uuid' => ['nullable', 'uuid'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:65535'],
        ], [
            'body.required' => 'Escriba su comentario.',
            'body.min' => 'El comentario debe tener al menos ' . CitizenComment::MIN_BODY . ' caracteres.',
            'body.max' => 'El comentario no puede pasar de ' . CitizenComment::MAX_BODY . ' caracteres.',
            'images.max' => 'Puede adjuntar hasta ' . CitizenComment::MAX_IMAGES . ' fotos.',
            'images.*.image' => 'Cada foto debe ser una imagen JPG o PNG.',
            'images.*.mimes' => 'Cada foto debe ser una imagen JPG o PNG.',
            'images.*.max' => 'Cada foto puede pesar hasta ' . intdiv(CitizenComment::MAX_IMAGE_KB, 1024) . ' MB.',
        ], ['body' => 'comentario', 'images' => 'fotos', 'client_uuid' => 'identificador', 'latitude' => 'latitud', 'longitude' => 'longitud', 'accuracy' => 'precisión']);

        if (! empty($data['client_uuid'])) {
            $sent = CitizenComment::query()->where('citizen_id', $citizen->id)->where('client_uuid', $data['client_uuid'])->with('images')->first();

            if ($sent) {
                return response()->json(['data' => $sent->toApi(), 'quota' => CitizenComment::quota($citizen)]);
            }
        }

        $quota = CitizenComment::quota($citizen);

        if ($quota['remaining'] === 0) {
            $minutes = (int) ceil($quota['retry_after'] / 60);

            return response()->json([
                'message' => 'Ya envió ' . $quota['limit'] . ' comentarios en la última hora. Podrá enviar otro en ' . $minutes . ($minutes === 1 ? ' minuto.' : ' minutos.'),
                'retry_after' => $quota['retry_after'],
                'quota' => $quota,
            ], 429)->header('Retry-After', (string) $quota['retry_after']);
        }

        [$programming, $tour] = CommentContext::at($citizen->zone_id, now());

        $comment = DB::transaction(function () use ($citizen, $data, $request, $programming, $tour) {
            $comment = CitizenComment::create([
                'citizen_id' => $citizen->id,
                'zone_id' => $citizen->zone_id,
                'programming_id' => $programming?->id,
                'tour_id' => $tour?->id,
                'body' => $data['body'],
                'context' => CommentContext::snapshot($programming, $tour),
                'status' => CitizenComment::PENDING,
                'client_uuid' => $data['client_uuid'] ?? null,
                // Seis decimales (≈ 0,1 m) bastan: el GPS no da más. Sin ubicación los tres quedan vacíos.
                'latitude' => isset($data['latitude']) ? round((float) $data['latitude'], 6) : null,
                'longitude' => isset($data['longitude']) ? round((float) $data['longitude'], 6) : null,
                'location_accuracy' => isset($data['latitude'], $data['accuracy']) ? (int) ceil((float) $data['accuracy']) : null,
            ]);

            foreach ($request->file('images', []) as $file) {
                $comment->images()->create(['path' => $file->store("citizen_comments/{$comment->id}", 'local')]);
            }

            return $comment;
        });

        return response()->json([
            'data' => $comment->load('images')->toApi(),
            'quota' => CitizenComment::quota($citizen),
        ], 201);
    }

    /**
     * La foto de un comentario del propio vecino. Está en un disco privado: solo la entrega a su dueño (la de otro vecino responde
     * 404, igual que una que no existe).
     */
    public function image(Request $request, int $comment, int $image): Response
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $photo = CitizenCommentImage::query()
            ->whereKey($image)->where('citizen_comment_id', $comment)
            ->whereHas('comment', fn ($query) => $query->where('citizen_id', $citizen->id))
            ->first();

        abort_unless($photo && Storage::disk('local')->exists($photo->path), 404);

        return Storage::disk('local')->response($photo->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
