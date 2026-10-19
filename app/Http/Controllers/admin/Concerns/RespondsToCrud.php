<?php

namespace App\Http\Controllers\admin\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Yajra\DataTables\DataTableAbstract;

/**
 * Piezas compartidas por los CRUD del panel: los formularios se cargan en un
 * modal por AJAX y las operaciones responden JSON (mismo patrón que Marcas).
 */
trait RespondsToCrud
{
    protected function ok(string $message): JsonResponse
    {
        return response()->json(['message' => $message]);
    }

    protected function conflict(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 409);
    }

    /**
     * Elimina el registro; si otra tabla lo referencia, responde 409 en lugar de un error 500.
     */
    protected function destroyModel(Model $model, string $deleted, string $inUse): JsonResponse
    {
        try {
            $model->delete();
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return $this->conflict($inUse);
            }

            throw $e;
        }

        return $this->ok($deleted);
    }

    /**
     * Agrega a una tabla DataTables la columna "actions" (editar, eliminar y botones extra)
     * y da formato de dos líneas (fecha y hora) a "created_at" y "updated_at".
     *
     * @param  string  $routeName  Prefijo de ruta, p. ej. "admin.brands"
     * @param  array<int, string>  $rawColumns  Otras columnas que devuelven HTML
     * @param  Closure|null  $extraButtons  fn ($row): string con botones adicionales (p. ej. imágenes)
     * @param  Closure|null  $canDelete  fn ($row): bool; si es falso se muestra un botón bloqueado
     * @param  bool  $withDelete  false si el módulo no elimina registros (p. ej. los contratos se desactivan)
     */
    protected function withActionColumns(
        DataTableAbstract $table,
        string $routeName,
        array $rawColumns = [],
        ?Closure $extraButtons = null,
        ?Closure $canDelete = null,
        bool $withDelete = true,
    ): DataTableAbstract {
        return $this->withDateColumns($table)
            ->addColumn('actions', function ($row) use ($routeName, $extraButtons, $canDelete, $withDelete) {
                $delete = match (true) {
                    ! $withDelete => '',
                    $canDelete === null || $canDelete($row) => $this->deleteForm(route($routeName . '.destroy', $row->id)),
                    default => '<span class="btn-icon btn-icon-locked" title="Registro predefinido: no se puede eliminar">'
                        . '<i class="bi bi-lock"></i></span>',
                };

                return '<div class="actions">'
                    . '<button type="button" class="btn-icon btn-icon-edit btnEditar" data-id="' . $row->id . '" title="Editar">'
                    . '<i class="bi bi-pencil"></i></button>'
                    . ($extraButtons ? $extraButtons($row) : '')
                    . $delete
                    . '</div>';
            })
            ->rawColumns(array_merge(['actions', 'created_at', 'updated_at'], $rawColumns));
    }

    /** Da formato de dos líneas (fecha y hora) a «created_at» y «updated_at» y las declara como HTML. */
    protected function withDateColumns(DataTableAbstract $table): DataTableAbstract
    {
        return $table
            ->editColumn('created_at', fn ($row) => $this->dateCell($row->created_at))
            ->editColumn('updated_at', fn ($row) => $this->dateCell($row->updated_at))
            ->rawColumns(['created_at', 'updated_at']);
    }

    /** Fecha legible con la hora atenuada debajo (01 oct 2026 / 21:39). */
    protected function dateCell(?Carbon $date): string
    {
        return $date
            ? '<span class="when">' . e($date->translatedFormat('d M Y')) . '<small>' . $date->format('H:i') . '</small></span>'
            : '—';
    }

    /** Formulario con el botón de eliminar; el JS del listado lo intercepta (clase "frmEliminar"). */
    protected function deleteForm(string $url): string
    {
        return '<form action="' . $url . '" method="POST" class="frmEliminar d-inline">'
            . csrf_field() . method_field('DELETE')
            . '<button type="submit" class="btn-icon btn-icon-delete" title="Eliminar"><i class="bi bi-trash3"></i></button></form>';
    }
}
