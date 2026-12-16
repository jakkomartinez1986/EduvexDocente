<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $reinforcement ? 'Alerta temprana y plan de refuerzo' : 'Informe '.$report->code }}</title>
    <style>
        @page { margin: 18mm 14mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10pt; color: #1f2937; line-height: 1.45; }
        .header { text-align: center; border-bottom: 2px solid #0a2c5e; padding-bottom: 8px; margin-bottom: 14px; }
        .header h1 { font-size: 14pt; color: #0a2c5e; margin: 0; text-transform: uppercase; }
        .header h2 { font-size: 10.5pt; font-weight: 700; margin: 4px 0 0; color: #0a2c5e; }
        .meta { width:100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta td { border:1px solid #d1d5db; padding:6px 8px; vertical-align: top; font-size:9pt; }
        .meta strong { display:block; font-size:7.5pt; color:#6b7280; text-transform:uppercase; margin-bottom:2px; }
        .section { margin-bottom: 14px; }
        .section h3 { font-size: 10pt; color: #0a2c5e; border-bottom: 1px solid #d1d5db; padding-bottom: 3px; margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; font-size: 9pt; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f8fafc; font-weight: 600; }
        ul { margin: 4px 0 0 16px; padding:0; }
        .muted { color:#6b7280; }
        .footer { margin-top: 26px; display: table; width:100%; }
        .firma { display: table-cell; width:50%; text-align:center; padding:0 18px; }
        .firma .line { border-bottom: 1px solid #111827; height: 34px; margin-bottom: 4px; }
        .firma p { font-size: 9pt; font-weight: 600; margin: 0; }
    </style>
</head>
<body>
    @php
        $student = $report->student;
        $teacher = $report->teacher;
        $alert = $reinforcement?->alert;
        $yearName = $alert?->year?->year_name ?? $report->year?->year_name ?? '-';
        $trimesterName = $alert?->trimester?->trimester_name ?? $report->trimester?->trimester_name ?? '-';
        $subjectName = $alert?->subject?->subject_name ?? $report->subject?->subject_name ?? '-';
        $gradeName = $alert?->grade?->grade_name ?? $report->grade?->grade_name ?? '-';
        $teacherName = $alert?->teacher?->user?->fullname ?? $teacher?->user?->fullname ?? '-';
        $situations = is_array($alert?->situations) ? $alert->situations : [];
        $inputs = is_array($alert?->inputs) ? $alert->inputs : [];
    @endphp

    <div class="header">
        <h1>{{ $school->name_school ?? 'UNIDAD EDUCATIVA' }}</h1>
        <h2>{{ $reinforcement ? 'ALERTA TEMPRANA DE BAJOS DESEMPENOS DE APRENDIZAJE Y PLAN DE REFUERZO PEDAGOGICO' : 'INFORME AL DOCENTE TUTOR' }}</h2>
    </div>

    <table class="meta">
        <tr>
            <td><strong>A?o lectivo</strong>{{ $yearName }}</td>
            <td><strong>Trimestre</strong>{{ $trimesterName }}</td>
            <td><strong>Fecha</strong>{{ $report->date?->format('d/m/Y') ?? now()->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td><strong>Docente</strong>{{ $teacherName }}</td>
            <td><strong>Estudiante</strong>{{ $student?->user?->fullname ?? '-' }}</td>
            <td><strong>Codigo</strong>{{ $report->code }}</td>
        </tr>
        <tr>
            <td><strong>Asignatura</strong>{{ $subjectName }}</td>
            <td><strong>Grado / paralelo</strong>{{ $gradeName }}</td>
            <td><strong>Estado</strong>{{ strtoupper($report->status) }}</td>
        </tr>
    </table>

    @if($reinforcement)
        <div class="section">
            <h3>MOTIVO DE ACTIVACIÓN</h3>
            <table class="meta" style="margin-bottom:8px;">
                <tr>
                    <td><strong>Promedio formativo</strong>{{ $reinforcement->detected_average !== null ? number_format((float)$reinforcement->detected_average, 2) : '-' }}</td>
                    <td><strong>Nivel cualitativo</strong>{{ $reinforcement->detected_label ?? '-' }}</td>
                    <td><strong>Tipo</strong>{{ $alert->type === 'group'  'Grupal (informe individual)' : 'Individual' }}</td>
                </tr>
            </table>
            <p>Se activa el proceso de Alerta Temprana de Bajos Desempenos de Aprendizaje y Mejora de Calificaciones, al evidenciarse resultados formativos que requieren acciones de refuerzo pedagogico orientadas a fortalecer los aprendizajes del estudiante.</p>
        </div>

        <div class="section">
            <h3>SITUACIONES IDENTIFICADAS</h3>
            @if(count($situations))
                <ul>
                    @foreach($situations as $situation)
                        <li>{{ $situation }}</li>
                    @endforeach
                </ul>
            @else
                <p class="muted">No se registraron situaciones específicas.</p>
            @endif
        </div>

        <div class="section">
            <h3>PLAN DE REFUERZO PEDAGÓGICO</h3>
            <table class="meta">
                <tr>
                    <td><strong>Modalidad</strong>{{ $alert->reinforcement_type ?? 'Clases de refuerzo' }}</td>
                    <td><strong>Inicio</strong>{{ $alert->start_date->format('d/m/Y') ?? $report->date?->format('d/m/Y') ?? '-' }}</td>
                    <td><strong>Finalizacion</strong>{{ $alert->end_date?->format('d/m/Y') ?? '-' }}</td>
                </tr>
            </table>
            <p><strong>Insumos previstos:</strong></p>
            @if(count($inputs))
                <ul>
                    @foreach($inputs as $input)
                        <li>{{ $input }}</li>
                    @endforeach
                </ul>
            @else
                <p>{{ $alert?->description ?: $report->conclusion ?: 'Ficha de recuperacion y actividades de refuerzo segun planificacion docente.' }}</p>
            @endif
            @if($alert?->description)
                <p style="margin-top:8px;"><strong>Detalle:</strong> {{ $alert->description }}</p>
            @endif
        </div>

        <div class="section">
            <h3>RESPONSABILIDADES DEL REPRESENTANTE</h3>
            <p>Es responsabilidad de madres, padres, representantes legales o adultos cuidadores realizar seguimiento y acompañamiento en las actividades y evaluaciones determinadas por la institución educativa. Se recomienda supervisar el cumplimiento de las actividades de refuerzo, procurar condiciones adecuadas de estudio y mantener comunicación con el docente durante el proceso.</p>
        </div>
    @else
        @if($notifications->count() > 0)
        <div class="section">
            <h3>Notificaciones Generadas</h3>
            <table>
                <thead><tr><th>Codigo</th><th>Fecha</th><th>Canales</th><th>Asistencia Representante</th></tr></thead>
                <tbody>
                    @foreach($notifications as $notif)
                    <tr>
                        <td>{{ $notif->code }}</td>
                        <td>{{ $notif->generated_date?->format('d/m/Y') ?? '-' }}</td>
                        <td>{{ $notif->channels?->pluck('channel')->implode(', ') ?: $notif->channel }}</td>
                        <td>{{ $notif->parent_attended ? 'Si' : ($notif->parent_attended === false ? 'No' : 'Pendiente') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        @if($letters->count() > 0)
        <div class="section">
            <h3>Actas de Compromiso Generadas</h3>
            <table>
                <thead><tr><th>Codigo</th><th>Fecha</th><th>Estado</th></tr></thead>
                <tbody>
                    @foreach($letters as $letter)
                    <tr>
                        <td>{{ $letter->code }}</td>
                        <td>{{ $letter->date?->format('d/m/Y') }}</td>
                        <td>{{ strtoupper($letter->status) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        @if($report->conclusion)
        <div class="section">
            <h3>Conclusion</h3>
            <p>{{ $report->conclusion }}</p>
        </div>
        @endif
    @endif

    <div class="footer">
        <div class="firma">
            <div class="line"></div>
            <p>Elaborado por: {{ $teacherName }}<br><small>{{ $reinforcement ? 'Docente de '.$subjectName : 'DOCENTE DE LA MATERIA' }}</small></p>
        </div>
        <div class="firma">
            <div class="line"></div>
            <p>{{ $reinforcement ? 'Revisado por: '.($alert?->reviewer_name ?: 'Autoridad institucional') : 'TUTOR' }}<br><small>{{ $reinforcement ? ($alert?->reviewer_role ?: 'Cargo') : '(Recibio Conforme)' }}</small></p>
        </div>
    </div>
</body>
</html>
