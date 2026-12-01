<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\CitizenComment;
use App\Models\CitizenCommentImage;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seguimiento de los comentarios que los vecinos envían desde la app: agrupados por zona, con la programación, el conductor y el vehículo
 * que había cuando escribieron, sus fotos y su estado de atención (pendiente, en revisión, atendido).
 */
class CommentController extends Controller
{
    /** Cuántos comentarios (los más recientes) se muestran por zona; el resto se alcanza acotando el rango de fechas. */
    public const PER_ZONE = 30;

    public function index(Request $request)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'zone' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(CitizenComment::STATUSES))],
        ]);

        $from = $filters['from'] ?? now()->subDays(30)->toDateString();
        $to = $filters['to'] ?? now()->toDateString();

        $base = fn (): Builder => CitizenComment::query()
            ->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)
            ->when($request->filled('zone'), fn (Builder $query) => $query->where('zone_id', (int) $request->input('zone')))
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->input('status')));

        $summary = $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $perZone = $base()->selectRaw("zone_id, count(*) as total, sum(case when status = 'pending' then 1 else 0 end) as pending")
            ->groupBy('zone_id')->get();

        $zones = Zone::query()->whereIn('id', $perZone->pluck('zone_id')->filter())->get()->keyBy('id');

        $groups = $perZone->map(fn ($row) => [
            'zone' => $zones->get($row->zone_id),
            'total' => (int) $row->total,
            'pending' => (int) $row->pending,
            'comments' => $base()->with(['citizen', 'images', 'reviewer'])
                ->when($row->zone_id === null, fn (Builder $query) => $query->whereNull('zone_id'), fn (Builder $query) => $query->where('zone_id', $row->zone_id))
                ->orderByDesc('created_at')->orderByDesc('id')->limit(self::PER_ZONE)->get(),
        ])->sortBy(fn (array $group) => [$group['zone'] === null ? 1 : 0, -$group['pending'], $group['zone']?->name])->values();

        $data = [
            'groups' => $groups,
            'summary' => $summary,
            'total' => $summary->sum(),
        ];

        if ($request->boolean('fragment')) {
            return view('admin.comments.partials.groups', $data);
        }

        return view('admin.comments.index', $data + [
            'zones' => Zone::orderBy('name')->pluck('name', 'id'),
            'statuses' => CitizenComment::STATUSES,
            'from' => $from,
            'to' => $to,
        ]);
    }

    /** Cambia el estado de seguimiento; queda anotado quién lo hizo y cuándo (al volver a «pendiente» se borra esa anotación). */
    public function status(Request $request, CitizenComment $comment): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(CitizenComment::STATUSES))]]);
        $pending = $data['status'] === CitizenComment::PENDING;

        $comment->update([
            'status' => $data['status'],
            'reviewed_by' => $pending ? null : $request->user()->id,
            'reviewed_at' => $pending ? null : now(),
        ]);

        return response()->json([
            'message' => 'Comentario marcado como «' . $comment->status_label . '»',
            'status' => $comment->status,
            'label' => $comment->status_label,
            'reviewer' => $pending ? null : $request->user()->full_name,
            'reviewed_at' => $pending ? null : $comment->reviewed_at->format('d/m/Y H:i'),
        ]);
    }

    /** La foto de un comentario: está en un disco privado y solo se entrega a quien tiene permiso para ver los comentarios. */
    public function image(CitizenComment $comment, CitizenCommentImage $image): Response
    {
        abort_unless($image->citizen_comment_id === $comment->id && Storage::disk('local')->exists($image->path), 404);

        return Storage::disk('local')->response($image->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
