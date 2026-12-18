<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
        return (string) (config('filesystems.import_disk') ?: config('filesystems.default', 'local'));
    }

    public static function store(UploadedFile $file): string
    {
        $diskName = self::diskName();
        $path = self::DIRECTORY.'/'.Str::uuid()->toString().'.'.self::extension($file);

        try {
            $stream = self::stream($file);

            try {
                $contents = stream_get_contents($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! is_string($contents)) {
                throw new RuntimeException('No se pudo leer el archivo Excel cargado.');
            }

            // Cifrado en reposo: aunque el bucket de Cloud sea público, el Excel
            // con datos personales queda como texto cifrado.
            $stored = Storage::disk($diskName)->put($path, Crypt::encryptString($contents));
        } catch (Throwable $e) {
            self::logStoreFailure($diskName, $file, $path, $e);

            throw new RuntimeException("No se pudo guardar el archivo temporal de importación en el disco [{$diskName}]: {$e->getMessage()}", 0, $e);
        }

        // Do not use $file->store(): on S3-backed Livewire uploads, hashName()
        // calls hash_file() on a remote key and Laravel turns that warning into
        // an ErrorException. Write the stream ourselves and verify the object.
        if ($stored === false || ! Storage::disk($diskName)->exists($path)) {
            self::logStoreFailure($diskName, $file, $path);

            throw new RuntimeException("No se pudo guardar el archivo temporal de importación en el disco [{$diskName}].");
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

    /**
     * Descifra el archivo del disco a un temporal local para que la librería
     * de Excel pueda leerlo sin exponer los datos personales en el bucket.
     */
    public static function localCopy(string $path): string
    {
        $payload = Storage::disk(self::diskName())->get($path);

        if (! is_string($payload)) {
            throw new RuntimeException('No se encontró el archivo temporal de importación.');
        }

        $contents = self::decrypt($payload);
        $extension = pathinfo($path, PATHINFO_EXTENSION) ?: 'xlsx';
        $localPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR.'eduimport_'.Str::uuid()->toString().'.'.$extension;

        if (file_put_contents($localPath, $contents) === false) {
            throw new RuntimeException('No se pudo preparar el archivo temporal de importación.');
        }

        return $localPath;
    }

    /**
     * Ejecuta el callback con una copia local descifrada y la elimina al terminar.
     *
     * @template T
     *
     * @param  callable(string): T  $callback
     * @return T
     */
    public static function withLocalCopy(string $path, callable $callback): mixed
    {
        $localPath = self::localCopy($path);

        try {
            return $callback($localPath);
        } finally {
            @unlink($localPath);
        }
    }

    private static function decrypt(string $payload): string
    {
        try {
            return Crypt::decryptString($payload);
        } catch (DecryptException) {
            // Archivos guardados antes del cifrado: se leen tal cual para no
            // romper previsualizaciones en curso durante el despliegue.
            return $payload;
        }
    }

    /**
     * @return resource
     */
    private static function stream(UploadedFile $file)
    {
        $stream = method_exists($file, 'readStream')
            ? $file->readStream()
            : @fopen($file->getRealPath(), 'rb');

        if (! is_resource($stream)) {
            throw new RuntimeException('No se pudo leer el archivo Excel cargado.');
        }

        return $stream;
    }

    private static function extension(UploadedFile $file): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if ($extension === '') {
            $extension = strtolower((string) $file->guessExtension());
        }

        return $extension !== '' ? $extension : 'xlsx';
    }

    private static function logStoreFailure(string $disk, UploadedFile $file, string $path, ?Throwable $exception = null): void
    {
        try {
            Log::error('No se pudo guardar el archivo temporal de importación.', [
                'disk' => $disk,
                'disk_config' => self::diskDiagnostics($disk),
                'path' => $path,
                'size' => rescue(fn () => $file->getSize(), null, false),
                'exception' => $exception,
            ]);
        } catch (Throwable) {
            // El logging nunca debe enmascarar el error original.
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function diskDiagnostics(string $disk): array
    {
        $config = (array) config("filesystems.disks.{$disk}", []);

        return [
            'driver' => $config['driver'] ?? null,
            'bucket' => $config['bucket'] ?? null,
            'region' => $config['region'] ?? null,
            'endpoint' => $config['endpoint'] ?? null,
            'visibility' => $config['visibility'] ?? null,
            'root' => $config['root'] ?? null,
        ];
    }
}
