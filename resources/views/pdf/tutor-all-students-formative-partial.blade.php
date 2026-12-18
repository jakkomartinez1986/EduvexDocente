<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ __('Reporte formativo por parcial') }}</title>
    <style>
        @page { margin: 8mm; }
        body { font-family: sans-serif; font-size: 8px; color: #000; margin: 0; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .header { width: 100%; border-bottom: 2px solid #000; padding-bottom: 5px; margin-bottom: 6px; }
        .header table, .info table, .student-info table { width: 100%; }
        .header td { vertical-align: middle; }
        .header-logo { width: 50px; }
        .header-logo img { max-height: 42px; max-width: 42px; }
        .header-center { text-align: center; }
        .header-center h1 { font-size: 11px; margin: 0 0 1px; text-transform: uppercase; }
        .header-center p { font-size: 7px; margin: 0; }
        .title { text-align: center; font-size: 10px; font-weight: bold; margin: 5px 0; text-transform: uppercase; }
        .info, .student-info { margin-bottom: 5px; }
        .info td, .student-info td { padding: 2px 4px; }
        .label { font-weight: bold; }
        .student-info { padding: 4px 8px; background: #f3f4f6; border: 1px solid #d1d5db; }
        .subject-block { margin: 6px 0; page-break-inside: avoid; }
        .subject-title { padding: 4px 7px; background: #1e40af; color: #fff; font-weight: bold; }
        .matrix { width: 100%; border-collapse: collapse; font-size: 7px; }
        .matrix th, .matrix td { border: 1px solid #d1d5db; padding: 3px 5px; }
        .matrix th { background: #e5e7eb; }
        .matrix .grade { width: 70px; text-align: center; }
        .signatures { margin-top: 20px; page-break-inside: avoid; }
        .signatures td { width: 33%; text-align: center; }
        .signature-line { border-top: 1px solid #000; padding-top: 3px; font-weight: bold; }
        .footer { position: fixed; bottom: 0; left: 0; right: 0; text-align: center; font-size: 5.5px; color: #666; border-top: .5px solid #ccc; padding-top: 3px; }
    </style>
</head>
<body>
    @forelse($students as $student)
        <div class="page">
            <div class="header">
                <table>
                    <tr>
                        <td class="header-logo">
                            @if ($school && $school->report_logo_path)
                                <img src="{{ $school->report_logo_url }}" alt="Logo">
                            @endif
                        </td>
                        <td class="header-center">
                            <h1>{{ $school->name_school ?? 'UNIDAD EDUCATIVA' }}</h1>
                            <p>{{ trim(($school->location ?? '') . ' ' . ($school->address ?? '')) }}</p>
                            @if($school && $school->distrit)
                                <p>{{ $school->distrit }}</p>
                            @endif
                        </td>
                        <td class="header-logo" style="text-align:right;">
                            @if ($school && $school->logo_path)
                                <img src="{{ $school->logo_url }}" alt="Logo">
                            @endif
                        </td>
                    </tr>
                </table>
            </div>

            <div class="title">{{ __('REPORTE FORMATIVO DEL PARCIAL') }} {{ $partialNumber }}</div>

            <div class="info">
                <table>
                    <tr>
                        <td class="label">{{ __('Trimestre:') }}</td>
                        <td>{{ $trimesterName }}</td>
                        <td class="label">{{ __('Grado / Curso:') }}</td>
                        <td>{{ $gradeName }}</td>
                        <td class="label">{{ __('Jornada:') }}</td>
                        <td>{{ $shiftName }}</td>
                    </tr>
                    <tr>
                        <td class="label">{{ __('Año lectivo:') }}</td>
                        <td>{{ $yearName }}</td>
                        <td class="label">{{ __('Tutor(a):') }}</td>
                        <td>{{ $teacherName }}</td>
                        <td colspan="2"></td>
                    </tr>
                </table>
            </div>

            <div class="student-info">
                <table>
                    <tr>
                        <td class="label">{{ __('Estudiante:') }}</td>
                        <td>{{ $student->user?->fullname ?? trim(($student->user?->lastname ?? '') . ' ' . ($student->user?->name ?? '')) }}</td>
                        <td class="label">{{ __('Código:') }}</td>
                        <td>{{ $student->student_code }}</td>
                        <td class="label">{{ __('DNI:') }}</td>
                        <td>{{ $student->user?->dni ?? '—' }}</td>
                    </tr>
                </table>
            </div>

            @forelse($subjectsData as $subjectInfo)
                @php $partialAverage = $subjectInfo['averages'][$student->id] ?? null; @endphp
                <div class="subject-block">
                    <div class="subject-title">
                        {{ $subjectInfo['name'] }}
                        <span style="float:right;">{{ __('Promedio del parcial:') }} {{ $partialAverage !== null ? number_format($partialAverage, 2) : '—' }}</span>
                    </div>
                    <table class="matrix">
                        <thead>
                            <tr>
                                <th>{{ __('Bloque') }}</th>
                                <th>{{ __('Actividad') }}</th>
                                <th class="grade">{{ __('Calificación') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($subjectInfo['blocks'] as $block)
                                @forelse($block->activities as $activity)
                                    @php $grade = $activity->grades->firstWhere('student_id', $student->id); @endphp
                                    <tr>
                                        <td>{{ $block->name }}</td>
                                        <td>{{ $activity->name }}</td>
                                        <td class="grade">{{ $grade?->grade !== null ? number_format($grade->grade, 2) : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td>{{ $block->name }}</td>
                                        <td colspan="2">{{ __('Sin actividades registradas.') }}</td>
                                    </tr>
                                @endforelse
                            @empty
                                <tr>
                                    <td colspan="3">{{ __('No hay bloques de evaluación para este parcial.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @empty
                <p style="text-align:center;">{{ __('No hay asignaturas cuantitativas con bloques registrados para este parcial.') }}</p>
            @endforelse

            <div class="signatures">
                <table>
                    <tr>
                        <td><div class="signature-line">{{ $teacherName }}</div>{{ __('Tutor(a)') }}</td>
                        <td></td>
                        <td><div class="signature-line">{{ __('Representante') }}</div>{{ __('Firma') }}</td>
                    </tr>
                </table>
            </div>

            <div class="footer">
                {{ config('app.name') }} · {{ $generatedAt }} · {{ $trimesterName }} · {{ $gradeName }} · {{ $student->student_code }}
            </div>
        </div>
    @empty
        <p style="text-align:center;">{{ __('No hay estudiantes matriculados en este paralelo.') }}</p>
    @endforelse
</body>
</html>
