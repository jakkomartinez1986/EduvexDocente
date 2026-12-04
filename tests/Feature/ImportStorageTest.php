<?php

declare(strict_types=1);

use App\Exports\StudentsTemplateExport;
use App\Imports\StudentsImport;
use App\Support\ImportStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

it('usa el disco por defecto configurado', function (): void {
    config(['filesystems.default' => 's3', 'filesystems.import_disk' => null]);

    expect(ImportStorage::diskName())->toBe('s3');
});

it('usa un disco de importación dedicado cuando está configurado', function (): void {
    config(['filesystems.default' => 's3', 'filesystems.import_disk' => 'r2']);

    expect(ImportStorage::diskName())->toBe('r2');
});

it('guarda el archivo temporal en el disco configurado', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);

    $path = ImportStorage::store(UploadedFile::fake()->create('estudiantes.xlsx', 10));

    expect($path)->toStartWith('imports/')
        ->and(Storage::disk('s3')->exists($path))->toBeTrue();
});

it('genera rutas únicas y cifra el contenido en el disco', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);

    $read = function (string $path): string {
        $local = ImportStorage::localCopy($path);
        $contents = (string) file_get_contents($local);
        @unlink($local);

        return $contents;
    };

    $first = ImportStorage::store(UploadedFile::fake()->createWithContent('estudiantes.xlsx', 'primero'));
    $second = ImportStorage::store(UploadedFile::fake()->createWithContent('estudiantes.xlsx', 'segundo'));

    expect($first)->not->toBe($second)
        ->and(Storage::disk('s3')->get($first))->not->toBe('primero')
        ->and(Storage::disk('s3')->get($second))->not->toBe('segundo')
        ->and($read($first))->toBe('primero')
        ->and($read($second))->toBe('segundo');
});

it('lee archivos temporales guardados en texto plano por compatibilidad', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);
    Storage::disk('s3')->put('imports/legacy.xlsx', 'contenido-legacy');

    $local = ImportStorage::localCopy('imports/legacy.xlsx');

    expect(file_get_contents($local))->toBe('contenido-legacy');

    @unlink($local);
});

it('elimina la copia local descifrada al terminar', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);

    $path = ImportStorage::store(UploadedFile::fake()->createWithContent('estudiantes.xlsx', 'contenido'));
    $seen = null;

    ImportStorage::withLocalCopy($path, function (string $local) use (&$seen): void {
        $seen = $local;
        expect(is_file($local))->toBeTrue();
    });

    expect($seen)->not->toBeNull()
        ->and(is_file((string) $seen))->toBeFalse();
});

it('no depende de hashName al guardar subidas de Livewire en un disco remoto', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);

    $tmp = tempnam(sys_get_temp_dir(), 'import');
    file_put_contents($tmp, 'contenido remoto');

    $file = new class($tmp, 'estudiantes.xlsx', null, null, true) extends UploadedFile
    {
        public function hashName($path = null)
        {
            throw new RuntimeException('hash_file() no funciona con una clave remota');
        }

        public function readStream()
        {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, 'contenido remoto');
            rewind($stream);

            return $stream;
        }
    };

    $path = ImportStorage::store($file);

    $local = ImportStorage::localCopy($path);

    expect($path)->toStartWith('imports/')
        ->and(Storage::disk('s3')->exists($path))->toBeTrue()
        ->and(Storage::disk('s3')->get($path))->not->toBe('contenido remoto')
        ->and(file_get_contents($local))->toBe('contenido remoto');

    @unlink($local);
    @unlink($tmp);
});

it('elimina el archivo del disco configurado y tolera rutas vacías', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);
    Storage::disk('s3')->put('imports/estudiantes.xlsx', 'contenido');

    ImportStorage::delete('imports/estudiantes.xlsx');
    ImportStorage::delete(null);
    ImportStorage::delete('imports/no-existe.xlsx');

    expect(Storage::disk('s3')->exists('imports/estudiantes.xlsx'))->toBeFalse();
});

it('importa el archivo guardado y cifrado en un disco que no es local', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);

    $binary = Excel::raw(new StudentsTemplateExport, ExcelWriter::XLSX);
    $path = ImportStorage::store(UploadedFile::fake()->createWithContent('estudiantes.xlsx', $binary));

    $import = new StudentsImport(previewOnly: true, gradeId: academicContext()['grade']->id);
    ImportStorage::withLocalCopy($path, fn (string $localPath) => Excel::import($import, $localPath));

    expect($import->getValidRows())->toBe(2)
        ->and($import->getErrorRows())->toBe(0);
});
