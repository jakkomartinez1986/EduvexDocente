<?php

it('no muestra la escala numerica equivalente en los reportes pdf', function (string $view): void {
    $source = file_get_contents(resource_path('views/pdf/'.$view));

    expect($source)
        ->not->toContain('35-36')
        ->not->toContain('33-34')
        ->not->toContain('30-32')
        ->not->toContain('27-29')
        ->not->toContain('20-26')
        ->not->toContain('18-19')
        ->not->toContain('15-17')
        ->not->toContain('13-14')
        ->not->toContain('11-12')
        ->not->toContain('10 o menos')
        ->toContain('A+, A-, B+, B-, C+, C-, D+, D-, E+, E-');
})->with([
    'qualitative-report' => ['qualitative-report.blade.php'],
    'student-annual-report' => ['student-annual-report.blade.php'],
    'student-trimester-report' => ['student-trimester-report.blade.php'],
]);

it('mantiene la escala equivalente en la tabla cualitativa del gradebook', function (): void {
    $source = file_get_contents(resource_path('views/pages/system/teachers-management/teachers/gradebook/⚡qualitative-grade-table.blade.php'));

    expect($source)
        ->toContain('Escala equivalente')
        ->toContain('A+</span> = 35-36')
        ->toContain('E-</span> = 10 o menos');
});
