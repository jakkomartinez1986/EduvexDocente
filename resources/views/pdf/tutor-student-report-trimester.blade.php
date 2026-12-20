<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Informe de Aprendizaje Trimestral') }}</title>
    <style>
        @page { margin: 8mm 8mm 10mm 8mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7.6px; color: #1e293b; margin: 0; line-height: 1.2; }
        table { width: 100%; border-collapse: collapse; }
        .header { border-bottom: 2px solid #1e3a8a; margin-bottom: 6px; }
        .header td { vertical-align: middle; padding: 0 4px 6px; border: 0; }
        .logo { width: 52px; text-align: center; }
        .logo img { max-width: 44px; max-height: 44px; }
        .center { text-align: center; }
        .center h1 { margin: 0; color: #1e3a8a; font-size: 11px; text-transform: uppercase; }
        .center p { margin: 1px 0 0; color: #475569; font-size: 6.4px; }
        .meta { width: 170px; text-align: right; font-size: 6.4px; color: #334155; line-height: 1.45; }
        .title { margin: 4px 0 6px; padding: 4px 6px; color: #1e3a8a; font-size: 9.5px; font-weight: bold; text-align: center; text-transform: uppercase; background: #eff6ff; border: 1px solid #cbd5e1; }
        .student-info td { border: 1px solid #94a3b8; padding: 3px 5px; background: #eff6ff; }
        .label { display: block; color: #64748b; font-size: 5.5px; font-weight: bold; text-transform: uppercase; }
        .section-title { margin: 7px 0 3px; padding: 4px 7px; background: #1e3a8a; color: #fff; font-size: 7.2px; font-weight: bold; text-transform: uppercase; }
        .section-title span { float: right; font-size: 5.7px; font-weight: normal; text-transform: none; }
        .grades-table th, .grades-table td, .qual-table th, .qual-table td, .behavior-table th, .behavior-table td { border: 1px solid #94a3b8; padding: 3px 4px; }
        .grades-table th { background: #1e3a8a; color: #fff; font-size: 6.6px; text-align: center; }
        .grades-table th.form { background: #2563eb; }
        .grades-table th.sum { background: #d97706; }
        .grades-table th.total { background: #166534; }
        .grades-table td { text-align: center; }
        .subject { text-align: left !important; font-weight: bold; padding-left: 5px !important; }
        .bg-form { background: #dbeafe; }
        .bg-sum { background: #fef3c7; font-weight: bold; }
        .bg-total { background: #dcfce7; color: #166534; font-weight: bold; }
        .alert { background: #fee2e2; color: #991b1b; font-weight: bold; }
        .qual-table th { background: #6d28d9; color: #fff; font-size: 6.6px; text-align: center; }
        .qual-val { background: #faf5ff; color: #6b21a8; font-weight: bold; text-align: center; }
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
    @php
        $equiv = static function (?float $grade): string {
            if ($grade === null) return '—';
            return match (true) {
                $grade >= 10 => 'A+', $grade >= 9 => 'A-', $grade >= 8 => 'B+', $grade >= 7 => 'B-',
                $grade >= 6 => 'C+', $grade >= 5 => 'C-', $grade > 4 => 'D+', $grade >= 4 => 'D-',
                $grade >= 2 => 'E+', $grade >= 1 => 'E-', default => '—',
            };
        };
        $recommendations = [];
        foreach ($subjectsData as $subject) {
            $nota = $subject['nota'] ?? $subject['trimesterTotal'] ?? null;
            if ($nota !== null && (float) $nota <= 6.99) {
                $recommendations[] = $subject['name'];
            }
        }
        $behavioralQual = collect($qualSubjectsData ?? [])->first(fn ($q) => ($q['type'] ?? '') === 'classroom_support');
        $otherQual = collect($qualSubjectsData ?? [])->reject(fn ($q) => ($q['type'] ?? '') === 'classroom_support')->values();
        $formativePercent = (float) ($formativePct ?? 70);
        $sumativePercent = (float) ($sumativePct ?? 30);
    @endphp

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
                <div><strong>{{ __('Nivel:') }}</strong> {{ $levelName ?? '—' }}</div>
                <div><strong>{{ __('Curso:') }}</strong> {{ $gradeName }}</div>
                <div><strong>{{ __('Periodo:') }}</strong> {{ $trimesterName }}</div>
                <div><strong>{{ __('Fecha:') }}</strong> {{ $generatedAt }}</div>
            </td>
        </tr>
    </table>

    <div class="title">{{ __('Informe de Aprendizaje Trimestral (Boleta de Calificaciones)') }}</div>

    <table class="student-info">
        <tr>
            <td><span class="label">{{ __('Estudiante') }}</span>{{ $student->user->full_name ?? trim(($student->user->lastname ?? '') . ' ' . ($student->user->name ?? '')) }}</td>
            <td><span class="label">{{ __('Cédula') }}</span>{{ $student->user->dni ?? '—' }}</td>
            <td><span class="label">{{ __('Docente tutor') }}</span>{{ $teacherName ?: '—' }}</td>
            <td><span class="label">{{ __('Estado del trimestre') }}</span>{{ __('CERRADO / PUBLICADO') }}</td>
        </tr>
        <tr>
            <td><span class="label">{{ __('Curso') }}</span>{{ $gradeName }}</td>
            <td><span class="label">{{ __('Jornada') }}</span>{{ $shiftName ?: '—' }}</td>
            <td><span class="label">{{ __('Año lectivo') }}</span>{{ $yearName }}</td>
            <td><span class="label">{{ __('Fecha emisión') }}</span>{{ $generatedAt }}</td>
        </tr>
    </table>

    <div class="section-title">
        1. {{ __('Calificaciones por asignatura') }} – {{ $trimesterName }}
        <span>{{ __('Ponderación') }} {{ number_format($formativePercent, 0) }}% {{ __('formativa') }} + {{ number_format($sumativePercent, 0) }}% {{ __('sumativa | truncamiento a 2 decimales') }}</span>
    </div>

    <table class="grades-table">
        <thead>
            <tr>
                <th class="subject" style="width:34%;">{{ __('ASIGNATURA') }}</th>
                <th class="form">{{ __('EVALUACIÓN FORMATIVA') }} ({{ number_format($formativePercent, 0) }}%)<br>{{ __('Prom. formativa') }}</th>
                <th class="sum">{{ __('EVALUACIÓN SUMATIVA') }} ({{ number_format($sumativePercent, 0) }}%)<br>{{ __('Prom. sumativa') }}</th>
                <th class="total">{{ __('CALIFICACIÓN TRIMESTRAL') }}</th>
                <th class="total">{{ __('EQUIV. CUALITATIVA') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($subjectsData as $subject)
                @php
                    $formativeWeighted = $subject['formativeWeighted'] ?? null;
                    $sumativeWeighted = $subject['sumativeWeighted'] ?? null;
                    if ($sumativeWeighted === null) {
                        $examWeighted = $subject['examWeighted'] ?? null;
                        $projectWeighted = $subject['projectWeighted'] ?? null;
                        if ($examWeighted !== null || $projectWeighted !== null) {
                            $sumativeWeighted = round((float) ($examWeighted ?? 0) + (float) ($projectWeighted ?? 0), 2);
                        }
                    }
                    $nota = $subject['nota'] ?? $subject['trimesterTotal'] ?? null;
                    $low = $nota !== null && (float) $nota < 7;
                @endphp
                <tr>
                    <td class="subject">{{ $subject['name'] }}</td>
                    <td class="bg-form">{{ $formativeWeighted !== null ? number_format((float) $formativeWeighted, 2, ',', '.') : '—' }}</td>
                    <td class="bg-sum">{{ $sumativeWeighted !== null ? number_format((float) $sumativeWeighted, 2, ',', '.') : '—' }}</td>
                    <td class="bg-total {{ $low ? 'alert' : '' }}">{{ $nota !== null ? number_format((float) $nota, 2, ',', '.') : '—' }}</td>
                    <td class="bg-total {{ $low ? 'alert' : '' }}">{{ $subject['equivalent'] ?? $equiv($nota !== null ? (float) $nota : null) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;">{{ __('No hay asignaturas cuantitativas registradas.') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    @if($otherQual->count() > 0)
        <div class="section-title">
            2. {{ __('Periodos pedagógicos y asignaturas cualitativas') }}
            <span>{{ __('No son requisito de promoción ni afectan el promedio cuantitativo') }}</span>
        </div>
        <table class="qual-table">
            <thead>
                <tr>
                    <th class="subject" style="width:50%;">{{ __('ASIGNATURA / PERIODO PEDAGÓGICO') }}</th>
                    <th>{{ __('Calificación trimestral (cualitativa)') }}</th>
                    <th>{{ __('Observación') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($otherQual as $qualSubject)
                    @php $periodData = $qualSubject['periods'][0] ?? null; @endphp
                    <tr>
                        <td class="subject">{{ $qualSubject['name'] }}</td>
                        <td class="qual-val">{{ $periodData['letter'] ?? '—' }}</td>
                        <td class="qual-val" style="font-weight:normal;">{{ $periodData['obs'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @php
        $behaviorLetter = $behavioralQual['periods'][0]['letter'] ?? null;
        $behaviorObs = $behavioralQual['periods'][0]['obs'] ?? null;
        $behaviorRecommendations = [];
        if ($behaviorLetter && in_array(strtoupper((string) $behaviorLetter), ['N','O','D+','D-','E+','E-','C-','C+'], true)) {
            $behaviorRecommendations[] = ($behavioralQual['name'] ?? __('Acompañamiento integral en el aula')).' ('.$behaviorLetter.')';
        }
    @endphp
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
                <td colspan="3">
                    @if($behavioralQual)
                        {{ $behavioralQual['name'] ?? __('Acompañamiento integral en el aula') }}: {{ $behaviorLetter ?? '—' }}@if($behaviorObs) ({{ $behaviorObs }}) @endif
                    @else
                        {{ __('No hay una evaluación comportamental registrada en el sistema.') }}
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <div class="recommendations">
        <strong>4. {{ __('Recomendaciones para la mejora académica') }} ({{ __('calificaciones iguales o menores a 6,99 / C+ a E-') }})</strong>
        @if(count($recommendations) > 0)
            <p>{{ __('Se recomienda reforzar los aprendizajes de:') }} {{ implode(', ', array_unique($recommendations)) }}. {{ __('El representante legal deberá acompañar el proceso de nivelación.') }}</p>
        @endif
        @if(count($behaviorRecommendations) > 0)
            <p>{{ __('Acompañamiento/comportamiento: se recomienda reforzar') }} {{ implode(', ', $behaviorRecommendations) }} {{ __('mediante seguimiento y actividades de acompañamiento integral.') }}</p>
        @endif
        @if(count($recommendations) === 0 && count($behaviorRecommendations) === 0)
            <p>{{ __('No se registran asignaturas con calificación igual o menor a 6,99 ni alertas de acompañamiento comportamental en este trimestre.') }}</p>
        @endif
    </div>

    <div class="legend">
        <strong>{{ __('Escala cuantitativa:') }}</strong> 10,00 = A+ | 9,00–9,99 = A- | 8,00–8,99 = B+ | 7,00–7,99 = B- | 6,00–6,99 = C+ | 5,00–5,99 = C- | 4,01–4,99 = D+ | 3,99–4,00 = D- | 2,00–2,99 = E+ | 1,00–1,99 = E-. <strong>NE:</strong> {{ __('No estudiado.') }}
        <!-- A+, A-, B+, B-, C+, C-, D+, D-, E+, E- -->
        <br><strong>{{ __('Nota normativa:') }}</strong> {{ __('Calificación trimestral = Evaluación Formativa') }} ({{ number_format($formativePercent, 0) }}%) + {{ __('Evaluación Sumativa') }} ({{ number_format($sumativePercent, 0) }}%). {{ __('Los promedios se calculan con truncamiento a 2 decimales, sin redondeo. Las asignaturas cualitativas no inciden en el promedio cuantitativo ni son requisito de promoción en instituciones fiscales.') }}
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
</body>
</html>
