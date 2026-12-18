<?php

namespace App\Imports\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;

trait GeneratesSequentialCodes
{
    /**
     * Genera el siguiente codigo secuencial libre para el modelo y columna dados.
     *
     * Considera el mayor entre el ultimo id y el mayor sufijo numerico de la
     * columna, incluyendo registros eliminados logicamente: sus codigos siguen
     * ocupando el indice unico y no se pueden reutilizar.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function nextSequentialCode(
        string $modelClass,
        string $column,
        string $prefix,
        int $padding,
        int &$currentNumber,
    ): string {
        $query = $modelClass::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        $lastCode = (clone $query)
            ->where($column, 'like', $prefix.'%')
            ->orderByDesc($column)
            ->value($column);

        $lastCodeNumber = is_string($lastCode)
            ? (int) substr($lastCode, strlen($prefix))
            : 0;

        $lastId = (int) ((clone $query)->max('id') ?? 0);

        $currentNumber = max($currentNumber, $lastCodeNumber, $lastId);

        do {
            $currentNumber++;
            $code = $prefix.str_pad((string) $currentNumber, $padding, '0', STR_PAD_LEFT);
        } while ((clone $query)->where($column, $code)->exists());

        return $code;
    }
}
