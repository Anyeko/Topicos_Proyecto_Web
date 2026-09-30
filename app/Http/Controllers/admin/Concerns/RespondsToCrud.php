<?php

namespace App\Http\Controllers\admin\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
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
     * Agrega las columnas "edit" y "delete" a una tabla DataTables.
     *
     * @param  string  $routeName  Prefijo de ruta, p. ej. "admin.brands"
     * @param  array<int, string>  $rawColumns  Otras columnas que devuelven HTML
     */
    protected function withActionColumns(DataTableAbstract $table, string $routeName, array $rawColumns = []): DataTableAbstract
    {
        return $table
            ->addColumn('edit', fn ($row) => '<button type="button" class="btn btn-sm btn-primary btnEditar" data-id="' . $row->id . '">'
                . '<i class="bi bi-pencil-square"></i></button>')
            ->addColumn('delete', fn ($row) => $this->deleteForm(route($routeName . '.destroy', $row->id)))
            ->rawColumns(array_merge(['edit', 'delete'], $rawColumns));
    }

    /** Formulario con el botón de eliminar; el JS del listado lo intercepta (clase "frmEliminar"). */
    protected function deleteForm(string $url): string
    {
        return '<form action="' . $url . '" method="POST" class="frmEliminar">'
            . csrf_field() . method_field('DELETE')
            . '<button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash3-fill"></i></button></form>';
    }
}
