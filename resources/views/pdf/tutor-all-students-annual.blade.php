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
@foreach($studentsReports as $report)
    @php
        extract($report, EXTR_SKIP);
    @endphp
    @include('pdf.partials.student-annual-report-body', $report)
    @if(! $loop->last)
        <div style="page-break-after: always;"></div>
    @endif
@endforeach
</body>
</html>
