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
    config(['filesystems.default' => 's3']);

    expect(ImportStorage::diskName())->toBe('s3');
});

it('guarda el archivo temporal en el disco configurado', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);

    $path = ImportStorage::store(UploadedFile::fake()->create('estudiantes.xlsx', 10));

    expect($path)->toStartWith('imports/')
        ->and(Storage::disk('s3')->exists($path))->toBeTrue();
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

it('importa el archivo guardado en un disco que no es local', function (): void {
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);

    $binary = Excel::raw(new StudentsTemplateExport, ExcelWriter::XLSX);
    Storage::disk('s3')->put('imports/estudiantes.xlsx', $binary);

    $import = new StudentsImport(previewOnly: true, gradeId: academicContext()['grade']->id);
    Excel::import($import, 'imports/estudiantes.xlsx', ImportStorage::diskName());

    expect($import->getValidRows())->toBe(2)
        ->and($import->getErrorRows())->toBe(0);
});
