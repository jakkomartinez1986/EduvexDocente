<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Informe de progreso de aprendizaje') }}</title>
    <style>
        @page { margin: 8mm 8mm 10mm 8mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7.8px; color: #1e293b; margin: 0; line-height: 1.2; }
        table { width: 100%; border-collapse: collapse; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .header { border-bottom: 2px solid #1e3a8a; margin-bottom: 6px; }
        .header td { vertical-align: middle; padding: 0 4px 6px; border: 0; }
        .logo { width: 52px; text-align: center; }
        .logo img { max-width: 44px; max-height: 44px; }
        .center { text-align: center; }
        .center h1 { margin: 0; color: #1e3a8a; font-size: 11px; text-transform: uppercase; }
        .center p { margin: 1px 0 0; color: #475569; font-size: 6.5px; }
        .meta { width: 150px; text-align: right; font-size: 6.5px; color: #334155; line-height: 1.45; }
        .title { margin: 4px 0 6px; padding: 4px 6px; color: #1e3a8a; font-size: 9.5px; font-weight: bold; text-align: center; text-transform: uppercase; background: #eff6ff; border: 1px solid #cbd5e1; }
        .student-info td { border: 1px solid #94a3b8; padding: 3px 5px; background: #f8fafc; }
        .label { display: block; color: #64748b; font-size: 5.6px; font-weight: bold; text-transform: uppercase; }
        .section-title { margin: 7px 0 3px; padding: 4px 7px; background: #1e3a8a; color: #fff; font-size: 7.2px; font-weight: bold; text-transform: uppercase; }
        .section-title span { float: right; font-size: 5.8px; font-weight: normal; text-transform: none; }
        .grades-table th, .grades-table td, .behavior-table th, .behavior-table td { border: 1px solid #94a3b8; padding: 3px 4px; }
        .grades-table th { background: #1e3a8a; color: #fff; font-size: 6.8px; text-align: center; }
        .grades-table td { text-align: center; }
        .subject { text-align: left !important; font-weight: bold; padding-left: 5px !important; }
        .grade { font-weight: bold; font-size: 8px; }
        .equiv { font-weight: bold; color: #1e40af; }
        .alert { background: #fee2e2; color: #991b1b; font-weight: bold; }
        .qual { background: #faf5ff; color: #6b21a8; font-weight: bold; text-align: center; }
        .behavior-table th { background: #334155; color: #fff; font-size: 6px; text-align: center; }
        .behavior-table td { background: #f8fafc; text-align: center; padding: 5px; font-weight: bold; }
        .recommendations { margin-top: 7px; padding: 6px 8px; border-left: 4px solid #d97706; background: #fffbeb; }
        .recommendations strong { color: #92400e; font-size: 6.8px; text-transform: uppercase; }
        .recommendations p { margin: 3px 0 0; font-size: 6.8px; }
        .legend { margin-top: 6px; padding-top: 4px; border-top: 1px dashed #94a3b8; color: #475569; font-size: 5.5px; text-align: justify; }
        .signature-wrap { margin-top: 16px; width: 100%; }
        .signature-wrap td { border: 0; text-align: center; }
        .signature-line { width: 35%; margin: 0 auto; }
        .line { border-top: 1px solid #334155; padding-top: 4px; font-weight: bold; font-size: 7px; }
        .role { color: #475569; font-size: 6px; padding-top: 2px; }
        .footer { position: fixed; bottom: 0; left: 0; right: 0; border-top: .5px solid #cbd5e1; padding-top: 3px; color: #64748b; text-align: center; font-size: 5.2px; }
    </style>
</head>
<body>
    @forelse($students as $student)
        @php
            $studentQualitative = $qualitativeByStudent[$student->id] ?? [];
            $studentBehavior = $behaviorByStudent[$student->id] ?? [];
            $studentRecommendations = $recommendationsByStudent[$student->id] ?? [];
            $hasPartialGrades = false;
            foreach ($subjectsData as $subjectInfo) {
                if (($subjectInfo['averages'][$student->id] ?? null) !== null) {
                    $hasPartialGrades = true;
                    break;
                }
            }
        @endphp
        <div class="page">
            <table class="header">
                <tr>
                    <td class="logo">
                        @if ($school && $school->report_logo_path)
                            <img src="{{ $school->report_logo_url }}" alt="Logo institucional">
                        @endif
                    </td>
                    <td class="center">
                        <h1>{{ $school->name_school ?? 'UNIDAD EDUCATIVA' }}</h1>
                        <p>{{ trim(($school->location ?? '') . ' ' . ($school->address ?? '')) }}</p>
                        @if($school && $school->distrit)
                            <p>{{ $school->distrit }}</p>
                        @endif
                        <p>{{ __('Sostenimiento:') }} {{ $school->sostenimiento ?? '—' }} | {{ __('Régimen:') }} {{ $school->regimen ?? '—' }} | {{ __('Año Lectivo:') }} {{ $yearName }}</p>
                    </td>
                    <td class="meta">
                        <div><strong>{{ __('Nivel:') }}</strong> {{ $levelName ?: '—' }}</div>
                        <div><strong>{{ __('Curso:') }}</strong> {{ $gradeName }}</div>
                        <div><strong>{{ __('Periodo:') }}</strong> {{ $trimesterName }} - {{ __('Parcial') }} {{ $partialNumber }}</div>
                        <div><strong>{{ __('Fecha:') }}</strong> {{ $generatedAt }}</div>
                    </td>
                </tr>
            </table>

            <div class="title">{{ __('INFORME DE PROGRESO DE APRENDIZAJE (BOLETA POR PARCIAL)') }}</div>

            <table class="student-info">
                <tr>
                    <td><span class="label">{{ __('Estudiante') }}</span>{{ $student->user?->fullname ?? trim(($student->user?->lastname ?? '') . ' ' . ($student->user?->name ?? '')) }}</td>
                    <td><span class="label">{{ __('Cédula') }}</span>{{ $student->user?->dni ?? '—' }}</td>
                    <td><span class="label">{{ __('Docente tutor') }}</span>{{ $teacherName ?: '—' }}</td>
                    <td><span class="label">{{ __('Estado del parcial') }}</span>{{ __('REGISTRADO') }}</td>
                </tr>
                <tr>
                    <td><span class="label">{{ __('Nivel / curso') }}</span>{{ $levelName ? $levelName.' · ' : '' }}{{ $gradeName }}</td>
                    <td><span class="label">{{ __('Jornada') }}</span>{{ $shiftName ?: '—' }}</td>
                    <td><span class="label">{{ __('Año lectivo') }}</span>{{ $yearName }}</td>
                    <td><span class="label">{{ __('Fecha emisión') }}</span>{{ $generatedAt }}</td>
                </tr>
            </table>

            <div class="section-title">
                1. {{ __('Calificaciones por asignatura – parcial') }} {{ $partialNumber }} ({{ __('evaluación formativa') }})
                <span>{{ __('Registro cuantitativo con equivalencia cualitativa automática') }}</span>
            </div>

            <table class="grades-table">
                <thead>
                    <tr>
                        <th class="subject" style="width:40%;">{{ __('ASIGNATURA') }}</th>
                        <th style="width:18%;">{{ __('Calificación del parcial (1,00–10,00)') }}</th>
                        <th style="width:18%;">{{ __('Equivalencia cualitativa') }}</th>
                        <th>{{ __('Observación / alerta') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($subjectsData as $subjectInfo)
                        @php
                            $partialAverage = $subjectInfo['averages'][$student->id] ?? null;
                            $equivalent = $subjectInfo['equivalents'][$student->id] ?? null;
                            $requiresSupport = $partialAverage !== null && $partialAverage < 7;
                        @endphp
                        <tr>
                            <td class="subject">{{ $subjectInfo['name'] }}</td>
                            <td class="grade {{ $requiresSupport ? 'alert' : '' }}">{{ $partialAverage !== null ? number_format((float) $partialAverage, 2, ',', '.') : 'NE' }}</td>
                            <td class="equiv {{ $requiresSupport ? 'alert' : '' }}">{{ $equivalent ?? '—' }}</td>
                            <td class="{{ $requiresSupport ? 'alert' : '' }}" style="text-align:left;">{{ $requiresSupport ? __('Requiere refuerzo pedagógico') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="text-align:center;">{{ __('No hay asignaturas cuantitativas registradas para este parcial.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>

            @if ($studentQualitative !== [])
                <div class="section-title">
                    2. {{ __('Periodos pedagógicos y asignaturas cualitativas') }}
                    <span>{{ __('No son requisito de promoción ni afectan el promedio cuantitativo') }}</span>
                </div>
                <table class="grades-table">
                    <thead>
                        <tr>
                            <th class="subject" style="width:50%;">{{ __('ASIGNATURA / PERIODO PEDAGÓGICO') }}</th>
                            <th>{{ __('Calificación del parcial (cualitativa)') }}</th>
                            <th>{{ __('Promedio / escala de registro') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($studentQualitative as $qualitative)
                            <tr>
                                <td class="subject">{{ $qualitative['name'] }}</td>
                                <td class="qual">{{ $qualitative['averageLetter'] ?? '—' }}</td>
                                <td class="qual">{{ $qualitative['averageNumeric'] !== null ? number_format((float) $qualitative['averageNumeric'], 2, ',', '.') : __('Escala cualitativa') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @if ($studentBehavior !== [])
                <div class="section-title">
                    3. {{ __('Evaluación comportamental / acompañamiento integral') }}
                    <span>{{ __('Valoración trimestral · escala S / F / O / N') }}</span>
                </div>
                @foreach ($studentBehavior as $behavior)
                    <table class="grades-table" style="margin-bottom:4px;">
                        <thead>
                            <tr>
                                <th class="subject">{{ $behavior['name'] }}</th>
                                <th style="width:25%;">{{ __('Valoración') }}{{ $behavior['averageLetter'] ? ' · '.$behavior['averageLetter'] : '' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($behavior['indicators'] as $indicator)
                                <tr>
                                    <td class="subject" style="font-weight:normal;">{{ $indicator['name'] }}</td>
                                    <td class="qual">{{ $indicator['value'] ? $indicator['value'].' · '.$indicator['label'] : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" style="text-align:center;">{{ __('No hay indicadores configurados.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                @endforeach
            @else
                <div class="section-title">3. {{ __('Evaluación comportamental') }}</div>
                <table class="behavior-table">
                    <thead>
                        <tr>
                            <th>{{ __('TRANSFORMA LOS DESACUERDOS EN OPORTUNIDADES DE CRECIMIENTO Y COOPERACIÓN') }}</th>
                            <th>{{ __('SE INVOLUCRA Y PARTICIPA EN INICIATIVAS QUE FAVORECEN LA CONVIVENCIA PACÍFICA') }}</th>
                            <th>{{ __('DEMUESTRA HABILIDADES PARA LLEGAR A ACUERDOS Y ASUMIR COMPROMISOS') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="3">{{ __('No hay una evaluación comportamental registrada en el sistema.') }}</td>
                        </tr>
                    </tbody>
                </table>
            @endif

            <div class="recommendations">
                <strong>4. {{ __('Recomendaciones para la mejora académica') }} ({{ __('calificaciones del parcial inferiores a 7,00') }})</strong>
                @if ($studentRecommendations !== [])
                    <p>{{ __('Fortalecer los aprendizajes en:') }} {{ implode(', ', array_unique($studentRecommendations)) }}. {{ __('Se recomienda realizar actividades de refuerzo y asistir a las tutorías programadas.') }}</p>
                @elseif ($hasPartialGrades)
                    <p>{{ __('No se registran calificaciones inferiores a 7,00 en este parcial.') }}</p>
                @else
                    <p>{{ __('Aún no hay calificaciones registradas para este parcial.') }}</p>
                @endif
            </div>

            <div class="legend">
                <strong>{{ __('Escala cuantitativa:') }}</strong>
                10,00 = A+ | 9,00–9,99 = A- | 8,00–8,99 = B+ | 7,00–7,99 = B- | 6,00–6,99 = C+ | 5,00–5,99 = C- | 4,01–4,99 = D+ | 3,99–4,00 = D- | 2,00–2,99 = E+ | 1,00–1,99 = E-. <strong>NE:</strong> {{ __('No evaluado.') }}
                <br><strong>{{ __('Nota normativa:') }}</strong> {{ __('En el Primer y Segundo Parcial la evaluación es de carácter formativo. La Evaluación Sumativa (30%) se registra en el Tercer Parcial (cierre del trimestre). Los promedios se calculan con truncamiento a 2 decimales, sin redondeo.') }}
            </div>

            <table class="signature-wrap">
                <tr>
                    <td>
                        <div class="signature-line">
                            <div class="line">{{ $teacherName ?: __('Docente tutor') }}</div>
                            <div class="role">{{ __('Docente tutor') }}</div>
                        </div>
                    </td>
                </tr>
            </table>

            <div class="footer">
                {{ config('app.name') }} · {{ $generatedAt }} · {{ $trimesterName }} · {{ $gradeName }} · {{ $student->student_code }}
            </div>
        </div>
    @empty
        <p style="text-align:center;">{{ __('No hay estudiantes matriculados en este paralelo.') }}</p>
    @endforelse
</body>
</html>
