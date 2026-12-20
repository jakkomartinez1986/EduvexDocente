<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Informe Final Anual de Aprendizaje</title>
    <style>
        @page { margin: 10mm 9mm 12mm 9mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7.5px; color: #1e293b; margin: 0; padding: 0; line-height: 1.25; }
        table { width: 100%; border-collapse: collapse; }
        .header { border-bottom: 2px solid #1e3a8a; margin-bottom: 6px; }
        .header td { border: 0; padding: 0 4px 6px; vertical-align: middle; }
        .logo { width: 52px; text-align: center; }
        .logo img { max-width: 44px; max-height: 44px; }
        .institution { text-align: center; }
        .institution h1 { margin: 0; color: #1e3a8a; font-size: 12px; font-weight: bold; text-transform: uppercase; }
        .institution p { margin: 1px 0 0; color: #475569; font-size: 6.8px; }
        .report-title { margin: 5px 0 6px; padding: 4px 6px; color: #1e3a8a; font-size: 10px; font-weight: bold; text-align: center; text-transform: uppercase; background: #eff6ff; border: 1px solid #cbd5e1; }
        .student-info { margin-bottom: 7px; }
        .student-info td { border: 1px solid #94a3b8; padding: 3px 5px; background: #f8fafc; }
        .student-info .label { width: 12%; color: #64748b; font-size: 5.8px; font-weight: bold; text-transform: uppercase; }
        .student-info .value { font-size: 7.2px; color: #1e293b; }
        .status { color: #166534; font-weight: bold; }
        .section-title { margin: 7px 0 3px; padding: 4px 7px; color: #fff; font-size: 7.5px; font-weight: bold; text-transform: uppercase; }
        .section-title span { float: right; font-size: 6px; font-weight: normal; text-transform: none; }
        .blue { background: #1e3a8a; }
        .violet { background: #6d28d9; }
        .green { background: #166534; }
        .amber { background: #92400e; }
        .slate { background: #334155; }
        .grades-table th, .grades-table td, .qual-table th, .qual-table td, .behavior-table th, .behavior-table td, .attendance-table th, .attendance-table td { border: 1px solid #94a3b8; padding: 3px 3px; text-align: center; vertical-align: middle; }
        .grades-table th { color: #fff; background: #1e3a8a; font-size: 6.8px; }
        .grades-table .subhead { background: #2563eb; }
        .grades-table .supplementary { background: #d97706; }
        .grades-table .final { background: #166534; }
        .subject { text-align: left !important; font-weight: bold; padding-left: 5px !important; }
        .bg-tri { background: #f8fafc; }
        .bg-total { color: #166534; background: #dcfce7; font-weight: bold; }
        .bg-suple { background: #fef9c3; font-weight: bold; color: #854d0e; }
        .average-row td { background: #dbeafe; font-weight: bold; }
        .grade-status { display: block; margin-top: 2px; color: #854d0e; font-size: 5.3px; font-weight: normal; }
        .qual-table th { color: #fff; background: #6d28d9; font-size: 6.8px; }
        .qual-table .annual { color: #6b21a8; background: #faf5ff; font-weight: bold; }
        .qual-val { background: #faf5ff; color: #6b21a8; font-weight: bold; }
        .behavior-table th { background: #334155; color: #fff; font-size: 6.3px; }
        .behavior-table td { background: #f8fafc; padding: 5px; }
        .notice { margin: 5px 0; padding: 6px 8px; border: 1px solid #d6b66e; border-left: 4px solid #d97706; background: #fefce8; }
        .notice h3 { margin: 0 0 3px; color: #854d0e; font-size: 7px; text-transform: uppercase; }
        .notice p { margin: 2px 0; font-size: 6.8px; }
        .legend { margin: 4px 0; color: #475569; font-size: 5.6px; text-align: justify; border-top: 1px dashed #cbd5e1; padding-top: 4px; }
        .attendance-table th { background: #475569; color: #fff; font-size: 6.8px; }
        .signature-wrap { margin-top: 18px; width: 100%; }
        .signature-wrap td { border: 0; text-align: center; padding: 0 20px; }
        .signature-line { width: 38%; margin: 0 auto; }
        .line { border-top: 1px solid #334155; padding-top: 4px; font-weight: bold; font-size: 7px; }
        .role { color: #475569; font-size: 6px; padding-top: 2px; }
        .footer { position: fixed; right: 0; bottom: 0; left: 0; border-top: 0.5px solid #cbd5e1; padding-top: 3px; color: #64748b; font-size: 5.2px; text-align: center; }
    </style>
</head>
<body>
<table class="header">
        <tr>
            <td class="logo">
                @if ($school && $school->report_logo_path)
                    <img src="{{ $school->report_logo_url }}" alt="Logo institucional">
                @endif
            </td>
            <td class="institution">
                <h1>{{ $school->name_school ?? 'UNIDAD EDUCATIVA' }}</h1>
                <p>{{ trim(($school->location ?? '') . ' ' . ($school->address ?? '')) }}</p>
                @if($school && $school->distrit)
                    <p>{{ $school->distrit }}</p>
                @endif
                <p>{{ __('Sostenimiento:') }} {{ $school->sostenimiento ?? '—' }} | {{ __('Régimen:') }} {{ $school->regimen ?? '—' }} | {{ __('Año Lectivo:') }} {{ $yearName }}</p>
            </td>
            <td class="logo">
                @if ($school && $school->logo_path)
                    <img src="{{ $school->logo_url }}" alt="Escudo institucional">
                @endif
            </td>
        </tr>
    </table>

    <div class="report-title">{{ __('Informe Final Anual de Aprendizaje') }}</div>

    <table class="student-info">
        <tr>
            <td class="label">{{ __('Estudiante') }}</td>
            <td class="value" colspan="3">{{ $student->user->full_name ?? trim(($student->user->lastname ?? '') . ' ' . ($student->user->name ?? '')) }}</td>
            <td class="label">{{ __('Cédula') }}</td>
            <td class="value">{{ $student->user->dni ?? '—' }}</td>
            <td class="label">{{ __('Código') }}</td>
            <td class="value">{{ $student->student_code }}</td>
        </tr>
        <tr>
            <td class="label">{{ __('Nivel') }}</td>
            <td class="value">{{ $levelName ?: '—' }}</td>
            <td class="label">{{ __('Curso') }}</td>
            <td class="value">{{ $gradeName }}</td>
            <td class="label">{{ __('Jornada') }}</td>
            <td class="value">{{ $shiftName ?: '—' }}</td>
            <td class="label">{{ __('Estado final') }}</td>
            <td class="value status">{{ $promotionStatus }}</td>
        </tr>
        <tr>
            <td class="label">{{ __('Docente tutor') }}</td>
            <td class="value" colspan="3">{{ $teacherName ?: '—' }}</td>
            <td class="label">{{ __('Año lectivo') }}</td>
            <td class="value">{{ $yearName }}</td>
            <td class="label">{{ __('Fecha') }}</td>
            <td class="value">{{ $generatedAt }}</td>
        </tr>
    </table>

    <div class="section-title blue">
        {{ __('Calificaciones cuantitativas por asignatura (ponderación 70% formativa + 30% sumativa)') }}
        <span>{{ __('Promedios truncados a 2 decimales (sin redondeo)') }}</span>
    </div>

    <table class="grades-table">
        <thead>
            <tr>
                <th rowspan="2" class="subject" style="width: 28%;">{{ __('ASIGNATURAS') }}</th>
                <th colspan="3">{{ __('TRIMESTRES') }}</th>
                <th rowspan="2" class="supplementary">{{ __('SUPLETORIO') }}</th>
                <th rowspan="2" class="final">{{ __('PROMEDIO FINAL') }}</th>
                <th rowspan="2" class="final">{{ __('EQUIV. CUALITATIVA') }}</th>
            </tr>
            <tr>
                <th class="subhead">{{ __('I Trimestre') }}</th>
                <th class="subhead">{{ __('II Trimestre') }}</th>
                <th class="subhead">{{ __('III Trimestre') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($subjectsData as $subject)
                <tr>
                    <td class="subject">{{ $subject['name'] }}</td>
                    @for($i = 0; $i < 3; $i++)
                        <td class="bg-tri">{{ isset($subject['periods'][$i]['total']) && $subject['periods'][$i]['total'] !== null ? number_format($subject['periods'][$i]['total'], 2, ',', '.') : '—' }}</td>
                    @endfor
                    <td class="bg-suple">{{ $subject['supletorio'] !== null ? number_format((float) $subject['supletorio'], 2, ',', '.') : '—' }}</td>
                    <td class="bg-total">
                        {{ $subject['final'] !== null ? number_format($subject['final'], 2, ',', '.') : '—' }}
                        @if(in_array($subject['status'], ['Supletorio pendiente', 'Aprobado por supletorio', 'No alcanza 7,00 en supletorio', 'Requiere revisión de promoción'], true))
                            <span class="grade-status">{{ $subject['status'] }}</span>
                        @endif
                    </td>
                    <td class="bg-total">{{ $subject['equivalent'] ?? '—' }}</td>
                </tr>
            @endforeach
            <tr class="average-row">
                <td class="subject">{{ __('PROMEDIO ANUAL') }}</td>
                @for($i = 0; $i < 3; $i++)
                    <td>{{ $annualSummary['periodAverages'][$i] !== null ? number_format($annualSummary['periodAverages'][$i], 2, ',', '.') : '—' }}</td>
                @endfor
                <td>—</td>
                <td>{{ $annualSummary['annualAverage'] !== null ? number_format($annualSummary['annualAverage'], 2, ',', '.') : '—' }}</td>
                <td>{{ $annualSummary['annualAverage'] !== null ? ($annualSummary['annualEquivalent'] ?? '—') : '—' }}</td>
            </tr>
        </tbody>
    </table>

    @if(count($qualSubjectsData) > 0)
        <div class="section-title violet">
            {{ __('Periodos pedagógicos y asignaturas cualitativas') }}
            <span>{{ __('No son requisito de promoción ni afectan el promedio cuantitativo') }}</span>
        </div>
        <table class="qual-table">
            <thead>
                <tr>
                    <th class="subject" style="width: 34%;">{{ __('ASIGNATURA / PERIODO PEDAGÓGICO') }}</th>
                    <th>{{ __('I TRIMESTRE') }}</th>
                    <th>{{ __('II TRIMESTRE') }}</th>
                    <th>{{ __('III TRIMESTRE') }}</th>
                    <th>{{ __('PROMEDIO FINAL') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($qualSubjectsData as $qualSubject)
                    <tr>
                        <td class="subject">{{ $qualSubject['name'] }}</td>
                        @for($i = 0; $i < 3; $i++)
                            <td class="qual-val">{{ $qualSubject['periods'][$i]['letter'] ?? '—' }}</td>
                        @endfor
                        <td class="annual">{{ $qualSubject['annualLetter'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @php
        $behavioralQual = collect($qualSubjectsData ?? [])->first(fn ($q) => ($q['type'] ?? '') === 'classroom_support');
        $behaviorRecommendations = [];
        if ($behavioralQual) {
            $annualLetter = strtoupper((string) ($behavioralQual['annualLetter'] ?? ''));
            if (in_array($annualLetter, ['N', 'O', 'D+', 'D-', 'E+', 'E-', 'C-', 'C+'], true)) {
                $behaviorRecommendations[] = ($behavioralQual['name'] ?? __('Acompañamiento integral en el aula')).' ('.$annualLetter.')';
            }
        }
    @endphp
    <div class="section-title slate">{{ __('Evaluación comportamental') }}</div>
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
                <td colspan="3">
                    @if($behavioralQual)
                        {{ $behavioralQual['name'] ?? __('Acompañamiento integral en el aula') }}: {{ __('Promedio final') }} {{ $behavioralQual['annualLetter'] ?? '—' }}
                    @else
                        {{ __('No hay una evaluación comportamental registrada en el sistema.') }}
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <div class="notice">
        <h3>{{ __('Recomendaciones para la mejora académica (calificaciones iguales o menores a 6,99)') }}</h3>
        @if(count($recommendations) > 0)
            <p>{{ __('Asignaturas que requieren refuerzo:') }} {{ implode(', ', $recommendations) }}.</p>
            <p>{{ __('Se recomienda completar el refuerzo pedagógico planificado por la institución y dar seguimiento al progreso del estudiante.') }}</p>
        @endif
        @if(count($behaviorRecommendations) > 0)
            <p>{{ __('Acompañamiento/comportamiento: se recomienda reforzar') }} {{ implode(', ', $behaviorRecommendations) }} {{ __('mediante seguimiento y actividades de acompañamiento integral.') }}</p>
        @endif
        @if(count($recommendations) === 0 && count($behaviorRecommendations) === 0)
            <p>{{ __('No se registran asignaturas cuantitativas con promedio final igual o menor a 6,99 ni alertas de acompañamiento comportamental.') }}</p>
        @endif
    </div>
    <div class="section-title amber">{{ __('Asistencia anual') }}</div>
    <table class="attendance-table">
        <thead>
            <tr>
                <th>{{ __('FALTAS JUSTIFICADAS') }}</th>
                <th>{{ __('FALTAS INJUSTIFICADAS') }}</th>
                <th>{{ __('TOTAL FALTAS') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $attendanceSummary['justified'] }}</td>
                <td>{{ $attendanceSummary['unjustified'] }}</td>
                <td><strong>{{ $attendanceSummary['total'] }}</strong></td>
            </tr>
        </tbody>
    </table>

    <div class="legend">
        <strong>{{ __('NE:') }}</strong> {{ __('No estudiado.') }} &nbsp;|&nbsp;
        A+ = 10,00; A- = 9,00–9,99; B+ = 8,00–8,99; B- = 7,00–7,99;
        C+ = 6,00–6,99; C- = 5,00–5,99; D+ = 4,01–4,99; D- = 3,99–4,00;
        E+ = 2,00–2,99; E- = 1,00–1,99. &nbsp;|&nbsp;
        {{ __('Los promedios se calculan con truncamiento a 2 decimales, sin redondeo.') }} &nbsp;|&nbsp;
        {{ __('La calificación supletoria aprobada se registra como 7,00.') }}
        {{ __('Ponderación aplicada:') }} {{ number_format($formativePercentage, 0) }}% {{ __('formativa') }} + {{ number_format($summativePercentage, 0) }}% {{ __('sumativa.') }}
        {{ __('La promoción excepcional requiere validación institucional.') }}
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
        {{ __('Generado por') }} {{ config('app.name') }} {{ __('el') }} {{ $generatedAt }} · {{ $gradeName }} · {{ $shiftName }} · {{ $yearName }} · {{ $student->student_code }}
    </div>
</body>
</html>
