<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Persistencia temporal de los archivos Excel de importación.
 *
 * Se guardan en el disco configurado por FILESYSTEM_DISK (local en desarrollo,
 * Object Storage en Laravel Cloud) para que sobrevivan entre la previsualización
 * y la confirmación, que pueden ejecutarse en contenedores distintos.
 */
final class ImportStorage
{
    public const DIRECTORY = 'imports';

    public static function diskName(): string
    {
        return (string) config('filesystems.default', 'local');
    }

    public static function store(UploadedFile $file): string
    {
        $path = $file->store(self::DIRECTORY, self::diskName());

        if ($path === false) {
            throw new RuntimeException('No se pudo guardar el archivo temporal de importación.');
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path === null || trim($path) === '') {
            return;
        }

        try {
            Storage::disk(self::diskName())->delete(ltrim($path, '/'));
        } catch (Throwable) {
            // Un fallo al borrar el temporal no debe romper la importación.
        }
    }
}
