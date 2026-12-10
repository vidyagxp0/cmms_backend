<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $header['report_title'] ?? 'Equipment Master Report' }} - {{ $instrument['id_no'] ?? ($instrument['id'] ?? '') }}</title>
    <style>
        /* Page configuration */
        @page {
            size: A4 landscape;
            margin: 85px 40px 65px 40px;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            width: 100%;
            margin: 0;
            padding: 0;
            background: #ffffff;
            color: #2a3a4d;
            font-family: DejaVu Sans, sans-serif;
            font-size: 8.5px;
            line-height: 1.35;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Report layout */
        .page-wrap {
            width: 100%;
            margin: 0;
            padding: 0;
        }
        .report-banner {
            width: 100%;
            background: #ffffff;
            color: #15375b;
            border: 1px solid #d5deea;
            text-align: center;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .4px;
            text-transform: uppercase;
            padding: 10px 8px;
            margin: 0 0 12px;
            page-break-after: avoid;
            break-after: avoid;
        }

        /* Section headings */
        .section {
            margin: 0 0 12px;
            padding: 0;
            page-break-inside: auto;
            break-inside: auto;
        }
        .section-heading {
            background: #eaf1f8;
            color: #1e4268;
            border: 1px solid #d4e0ed;
            border-left: 4px solid #3674a5;
            border-radius: 5px;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: .4px;
            text-transform: uppercase;
            margin: 12px 0 10px;
            padding: 8px 10px;
            page-break-after: avoid;
            break-after: avoid;
        }

        /* Field tables */
        .data-table, .grid-table {
            width: 100%;
            margin: 0;
            padding: 0;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .data-table td {
            border: 1px solid #d3dfec;
            font-size: 8.5px;
            padding: 8px 10px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .data-table .field-name {
            width: 24%;
            background: #f4f8fc;
            color: #1f3f66;
            font-weight: bold;
        }
        .data-table .field-value {
            width: 26%;
            background: #ffffff;
            color: #2a3a4d;
        }

        /* Full-width review comments */
        .full-width-table .field-name {
            width: 24%;
        }
        .full-width-table .field-value {
            width: 76%;
            white-space: pre-wrap;
        }

        /* Checklist grid */
        .grid-table th, .grid-table td {
            border: 1px solid #d3dfec;
            font-size: 7.5px;
            text-align: center;
            vertical-align: middle;
            padding: 8px 5px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .grid-table th {
            background: #254870;
            color: #ffffff;
            font-weight: bold;
        }
        .grid-table td {
            background: #ffffff;
            color: #2a3a4d;
        }
        .grid-table td.left {
            text-align: left;
        }
        .grid-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }
        .grid-legend {
            margin: 5px 0 0;
            font-size: 7.5px;
            color: #5b6b7e;
        }
        .empty-grid {
            color: #5b6b7e;
            background: #f4f8fc;
            border: 1px dashed #c5d3e3;
            padding: 12px;
            font-size: 8.5px;
            text-align: center;
        }

        /* Activity history table */
        .activity-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .activity-table th,
        .activity-table td {
            border: 1px solid #d3dfec;
            font-size: 8px;
            padding: 8px 6px;
            text-align: center;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .activity-table th {
            background: #254870;
            color: #ffffff;
            font-weight: bold;
        }
        .activity-table td {
            background: #ffffff;
            color: #2a3a4d;
        }
        .activity-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }
        .activity-table .activity-comment {
            text-align: left;
            white-space: pre-wrap;
        }

        /* PDF pagination */
        table {
            page-break-inside: auto;
            break-inside: auto;
        }
        thead {
            display: table-header-group;
        }
        tbody {
            display: table-row-group;
        }
        tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        th, td {
            overflow-wrap: break-word;
        }
    </style>
</head>
<body>
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Equipment Master' }}
        </div>

        {{-- Report sections --}}
        @foreach($sections ?? [] as $section)
            @php
                $sectionType = $section['type'] ?? 'fields';
                $sectionTitle = $section['title'] ?? null;
                $fullWidth = $section['full_width'] ?? false;
            @endphp

            {{-- Field section --}}
            @if($sectionType === 'fields')
                <div class="section">
                    @if(!empty($sectionTitle))
                        <div class="section-heading">{{ $sectionTitle }}</div>
                    @endif

                    <table class="data-table {{ $fullWidth ? 'full-width-table' : '' }}">
                        <tbody>
                            @if($fullWidth)
                                {{-- Full-width review fields --}}
                                @foreach($section['fields'] ?? [] as $field)
                                    <tr>
                                        <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                        <td class="field-value">{{ $field['value'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            @else
                                {{-- Standard field pairs --}}
                                @foreach(array_chunk($section['fields'] ?? [], 2) as $fieldPair)
                                    <tr>
                                        @foreach($fieldPair as $field)
                                            <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                            <td class="field-value">{{ $field['value'] ?? '-' }}</td>
                                        @endforeach

                                        @if(count($fieldPair) === 1)
                                            <td class="field-name"></td>
                                            <td class="field-value"></td>
                                        @endif
                                    </tr>
                                @endforeach
                            @endif
                        </tbody>
                    </table>
                </div>

            {{-- Checklist section --}}
            @elseif($sectionType === 'checklist')
                @php
                    $checklist = $section['checklist'] ?? [];
                    $checklistRows = $checklist['rows'] ?? [];
                    $questionHeaders = $checklist['question_headers'] ?? [];
                    $dataHeaders = $checklist['data_headers'] ?? [];
                    $showSerial = $checklist['include_serial_number'] ?? true;
                    $showFrequency = $checklist['show_frequency'] ?? false;

                    /* Calculate dynamic column widths */
                    $srWidth = $showSerial ? 5 : 0;
                    $frequencyWidth = $showFrequency ? 9 : 0;
                    $questionWeight = 2;
                    $dataWeight = 1.2;
                    $totalWeight = max(
                        (count($questionHeaders) * $questionWeight) +
                        (count($dataHeaders) * $dataWeight),
                        1
                    );
                    $remainingWidth = 100 - $srWidth - $frequencyWidth;
                    $questionWidth = round($remainingWidth * $questionWeight / $totalWeight, 2);
                    $dataWidth = round($remainingWidth * $dataWeight / $totalWeight, 2);
                @endphp

                <div class="section">
                    <div class="section-heading">{{ $sectionTitle ?: 'Checklist' }}</div>

                    @if(count($checklistRows) === 0)
                        <div class="empty-grid">No checklist configured.</div>
                    @else
                        <table class="grid-table">
                            <thead>
                                <tr>
                                    @if($showSerial)
                                        <th style="width: {{ $srWidth }}%">Sr. No.</th>
                                    @endif

                                    @foreach($questionHeaders as $columnHeader)
                                        <th style="width: {{ $questionWidth }}%">{{ $columnHeader }}</th>
                                    @endforeach

                                    @foreach($dataHeaders as $columnHeader)
                                        <th style="width: {{ $dataWidth }}%">{{ $columnHeader }}</th>
                                    @endforeach

                                    @if($showFrequency)
                                        <th style="width: {{ $frequencyWidth }}%">Frequency</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($checklistRows as $rowIndex => $row)
                                    <tr>
                                        @if($showSerial)
                                            <td>{{ $rowIndex + 1 }}</td>
                                        @endif

                                        @foreach(($row['questions'] ?? []) as $text)
                                            <td class="left">{{ $text }}</td>
                                        @endforeach

                                        @foreach(($row['cells'] ?? []) as $text)
                                            <td>{{ $text }}</td>
                                        @endforeach

                                        @if($showFrequency)
                                            <td>{{ $row['frequency'] ?? '-' }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="grid-legend">* Required field</div>
                    @endif
                </div>

            {{-- Notes section --}}
            @elseif($sectionType === 'notes')
                <div class="section">
                    <div class="section-heading">{{ $sectionTitle ?: 'Notes' }}</div>

                    <table class="data-table">
                        <tbody>
                            @foreach(($section['items'] ?? []) as $noteIndex => $item)
                                <tr>
                                    @if($section['include_serial_number'] ?? true)
                                        <td class="field-name" style="width: 5%; text-align: center;">
                                            {{ $noteIndex + 1 }}
                                        </td>
                                    @endif

                                    <td style="background: #ffffff;">{{ $item }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

            {{-- Activity history section --}}
            @elseif($sectionType === 'activity')
                <div class="section">
                    <div class="section-heading">
                        {{ $sectionTitle ?: 'Activity History' }}
                    </div>

                    @if(empty($section['rows']))
                        <div class="empty-grid">
                            No activity history available.
                        </div>
                    @else
                        <table class="activity-table">
                            <thead>
                                <tr>
                                    <th style="width: 5%;">Sr. No.</th>
                                    <th style="width: 15%;">Activity</th>
                                    <th style="width: 14%;">Performed By</th>
                                    <th style="width: 17%;">Performed On</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($section['rows'] as $index => $activity)
                                    <tr>
                                        <td>{{ $index + 1 }}</td>
                                        <td>{{ $activity['activity'] ?? '-' }}</td>
                                        <td>{{ $activity['performed_by'] ?? '-' }}</td>
                                        <td>{{ $activity['performed_at'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            @endif
        @endforeach
    </div>
</body>
</html>