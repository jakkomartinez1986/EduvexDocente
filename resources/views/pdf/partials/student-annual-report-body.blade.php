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
