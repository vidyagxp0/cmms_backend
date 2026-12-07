<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Preventive Maintenance Report' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/Report.css')) !!}
        /* Page configuration */
        @page {
            size: A4 portrait;
            margin: 85px 40px 65px 40px;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #ffffff !important;
            color: #2a3a4d !important;
            font-family: DejaVu Sans, sans-serif !important;
            font-size: 8px !important;
            line-height: 1.3 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        /* Report layout */
        .page-wrap {
            width: 100%;
            margin: 0 !important;
            padding: 0 !important;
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
        /* Common tables */
        .data-table, .grid-table, .esign-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        /* Section headings */
        .section, .grid-section {
            margin: 0 0 12px;
            padding: 0;
            page-break-inside: auto;
            break-inside: auto;
        }
        .section-heading, .grid-title, .section-title {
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
        .data-table {
            margin: 0 0 6px;
        }
        .data-table td, .grid-table th, .grid-table td {
            border: 1px solid #d3dfec;
            padding: 6px 5px;
            vertical-align: middle;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }
        .data-table td {
            font-size: 7.5px;
        }
        .field-name {
            width: 24%;
            background: #f4f8fc;
            color: #1f3f66;
            font-weight: bold;
        }
        .field-value {
            width: 26%;
            background: #ffffff;
            color: #2a3a4d;
        }
        /* Checklist table */
        .grid-table th {
            background: #254870;
            color: #ffffff;
            font-size: 7px;
            font-weight: bold;
            text-align: center;
        }
        .grid-table td {
            background: #ffffff;
            color: #2a3a4d;
            font-size: 6.8px;
            text-align: center;
        }
        .grid-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }
        .checklist-table td {
            text-align: left;
            vertical-align: top;
            line-height: 1.45;
        }
        .checklist-table td.sr-cell {
            text-align: center;
        }
        /* Attachments */
        .attachment-item {
            margin: 0 0 2px;
        }
        .attachment-link {
            color: #246da8;
            text-decoration: underline;
            overflow-wrap: anywhere;
        }
        /* Electronic signature history */
        .esign-section {
            width: 100%;
            margin: 12px 0 0;
            padding: 0 !important;
            page-break-inside: auto;
            break-inside: auto;
        }
        .esign-table {
            margin: 8px 0 12px;
        }
        .esign-table th, .esign-table td {
            border: 1px solid #d3dce7;
            padding: 8px 6px;
            text-align: left;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
            font-size: 8px;
        }
        .esign-table th {
            background: #24476b;
            color: #ffffff;
            font-weight: bold;
        }
        .esign-table td {
            background: #ffffff;
            color: #263449;
        }
        .esign-table tbody tr:nth-child(even) td {
            background: #f5f8fc;
        }
        .esign-status {
            color: #23734d;
            font-weight: bold;
        }
        .empty-message {
            color: #5b6b7e !important;
            background: #f4f8fc !important;
            text-align: center !important;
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
        .company-box, footer {
            display: none !important;
        }
    </style>
</head>
<body>
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Preventive Maintenance Report' }}
        </div>
        {{-- Report sections --}}
        @foreach($sections ?? [] as $section)
            {{-- Checklist section --}}
            @if(($section['type'] ?? 'fields') === 'checklist')
                <div class="grid-section">
                    <div class="section-heading">{{ $section['title'] }}</div>
                    <table class="grid-table checklist-table">
                        <thead>
                            <tr>
                                @if($section['show_sr'])
                                    <th style="width: {{ $section['sr_width'] }}%">Sr. No.</th>
                                @endif
                                @foreach($section['columns'] as $column)
                                    <th style="width: {{ $column['width'] }}%">
                                        {{ $column['label'] }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($section['rows'] as $rowIndex => $row)
                                <tr>
                                    @if($section['show_sr'])
                                        <td class="sr-cell">{{ $rowIndex + 1 }}</td>
                                    @endif
                                    @foreach($section['columns'] as $column)
                                        <td>{!! nl2br(e($row[$column['label']] ?? '-')) !!}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            {{-- Field section --}}
            @else
                <div class="section">
                    @if(!empty($section['title']))
                        <div class="section-heading">{{ $section['title'] }}</div>
                    @endif
                    <table class="data-table">
                        <tbody>
                            @foreach(array_chunk($section['fields'], 2) as $fieldPair)
                                <tr>
                                    @foreach($fieldPair as $field)
                                        @php
                                            $value = $field['value'] ?? null;
                                            $isAttachment = str_contains(strtolower((string) ($field['key'] ?? '')), 'attachment');
                                        @endphp
                                        <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                        <td class="field-value">
                                            @if($isAttachment)
                                                @forelse((array) $value as $attachment)
                                                    <div class="attachment-item">
                                                        @if(!empty($attachment['url']))
                                                            <a class="attachment-link" href="{{ $attachment['url'] }}" target="_blank" rel="noopener">
                                                                {{ $attachment['name'] }}
                                                            </a>
                                                        @else
                                                            {{ $attachment['name'] }}
                                                        @endif
                                                    </div>
                                                @empty
                                                    -
                                                @endforelse
                                            @else
                                                {{ $value }}
                                            @endif
                                        </td>
                                    @endforeach
                                    @if(count($fieldPair) === 1)
                                        <td class="field-name"></td>
                                        <td class="field-value"></td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endforeach
        {{-- Electronic signature history --}}
        <div class="esign-section">
            <div class="section-title">Electronic Signature History</div>
            <table class="esign-table">
                <thead>
                    <tr>
                        <th style="width: 5%;">Sr. No.</th>
                        <th style="width: 17%;">Signed By</th>
                        <th style="width: 18%;">Activity</th>
                        <th style="width: 15%;">From Stage</th>
                        <th style="width: 15%;">To Stage</th>
                        <th style="width: 18%;">Comment</th>
                        <th style="width: 12%;">Date & Time</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($esign_history ?? [] as $index => $esign)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>
                                <span class="esign-status">{{ $esign['user_name'] ?? '-' }}</span>
                            </td>
                            <td>{{ $esign['activity_name'] ?? '-' }}</td>
                            <td>{{ $esign['from_stage'] ?? '-' }}</td>
                            <td>{{ $esign['to_stage'] ?? '-' }}</td>
                            <td>{{ $esign['comment'] ?? '-' }}</td>
                            <td>{{ $esign['performed_at'] ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty-message">No electronic signature history available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>