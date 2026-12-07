<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Addendum Preventive Maintenance Report' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/Report.css')) !!}
        /* Page configuration */
        @page {
            size: A4 landscape;
            margin: 85px 40px 65px 40px;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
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
            margin: 0;
            padding: 0;
        }
        .report-banner {
            width: 100%;
            background: #fff;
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
        .meta-table, .data-table, .grid-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .meta-table {
            margin: 0 0 12px;
        }
        .meta-table td {
            width: 50%;
            border: 1px solid #d3dfec;
            background: #f4f8fc;
            padding: 8px;
            font-size: 7.5px;
        }
        .meta-table strong {
            color: #1f3f66;
        }
        /* Section headings */
        .section, .grid-section {
            margin: 0 0 12px;
            padding: 0;
            page-break-inside: auto;
            break-inside: auto;
        }
        .section-heading, .grid-title {
            background: #eaf1f8;
            color: #1e4268;
            border: 1px solid #d4e0ed;
            border-left: 4px solid #3674a5;
            border-radius: 5px;
            font-size: 10.5px;
            font-weight: bold;
            letter-spacing: .4px;
            text-transform: uppercase;
            margin: 12px 0 10px;
            padding: 8px 10px;
            page-break-after: avoid;
            break-after: avoid;
        }
        /* Field tables */
        .data-table {
            margin: 0 0 9px;
        }
        .data-table td, .grid-table th, .grid-table td {
            border: 1px solid #d3dfec;
            padding: 7px 5px;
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
            background: #fff;
        }
        /* Maintenance grids */
        .grid-table th {
            background: #254870;
            color: #fff;
            font-size: 7px;
            font-weight: bold;
            text-align: center;
        }
        .grid-table td {
            background: #fff;
            color: #2a3a4d;
            font-size: 6.8px;
            text-align: center;
        }
        .grid-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }
        /* Review comments */
        .review-row {
            width: 100%;
            margin: 7px 0 0;
            padding: 0;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .review-table {
            margin: 0;
        }
        .review-table td {
            padding: 7px 6px;
        }
        /* Attachments */
        .attachment-item {
            margin: 0 0 2px;
            padding: 0;
        }
        .attachment-link {
            color: #246da8;
            text-decoration: underline;
            overflow-wrap: anywhere;
        }
        .empty-grid {
            color: #5b6b7e;
            background: #f4f8fc;
            border: 1px dashed #c5d3e3;
            padding: 9px;
            text-align: center;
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
        {{-- Document information --}}
        <table class="meta-table">
            <tr>
                <td><strong>Document Number:</strong> {{ $header['document_number'] ?? '-' }}</td>
                <td><strong>Document Type:</strong> {{ $header['document_type'] ?? '-' }}</td>
            </tr>
        </table>
        {{-- Report content --}}
        @foreach($tabs ?? [] as $tab)
            @foreach($tab['sections'] ?? [] as $section)
                @if(($section['type'] ?? 'fields') === 'grid')
                    <div class="grid-section">
                        <div class="grid-title">
                            {{ $section['title'] ?? 'Preventive Maintenance Planner' }}
                        </div>
                        @if(!empty($section['rows']) && !empty($section['columns']))
                            <table class="grid-table">
                                <thead>
                                    <tr>
                                        <th style="width: {{ $section['sr_width'] ?? 4 }}%">Sr. No.</th>
                                        @foreach($section['columns'] as $column)
                                            <th style="width: {{ $column['width'] ?? 8 }}%">{{ $column['label'] }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($section['rows'] as $rowIndex => $row)
                                        <tr>
                                            <td>{{ $rowIndex + 1 }}</td>
                                            @foreach($section['columns'] as $column)
                                                <td>{{ $row[$column['key']] ?? '-' }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <div class="empty-grid">No preventive maintenance records available.</div>
                        @endif
                    </div>
                @elseif(!empty($section['fields']))
                    <div class="section">
                        <div class="section-heading">{{ $section['title'] ?? '-' }}</div>
                        <table class="data-table">
                            <tbody>
                                @foreach(array_chunk($section['fields'], 2) as $fieldPair)
                                    <tr>
                                        @foreach($fieldPair as $field)
                                            @php
                                                $value = $field['value'] ?? null;
                                                $key = strtolower((string) ($field['key'] ?? ''));
                                                $label = strtolower((string) ($field['label'] ?? ''));
                                                $isAttachment = str_contains($key, 'attachment') || str_contains($label, 'attachment');
                                            @endphp
                                            <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                            <td class="field-value">
                                                @if($isAttachment)
                                                    @if(is_array($value) && count($value))
                                                        @foreach($value as $attachment)
                                                            @if(is_array($attachment))
                                                                @php
                                                                    $attachmentName = $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment';
                                                                    $attachmentUrl = $attachment['url'] ?? null;
                                                                @endphp
                                                                <div class="attachment-item">
                                                                    @if($attachmentUrl)
                                                                        <a class="attachment-link" href="{{ $attachmentUrl }}">{{ $attachmentName }}</a>
                                                                    @else
                                                                        {{ $attachmentName }}
                                                                    @endif
                                                                </div>
                                                            @elseif(is_string($attachment) && $attachment !== '')
                                                                <div class="attachment-item">{{ $attachment }}</div>
                                                            @endif
                                                        @endforeach
                                                    @else
                                                        -
                                                    @endif
                                                @elseif(is_array($value))
                                                    {{ empty($value) ? '-' : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}
                                                @else
                                                    {{ $value !== null && $value !== '' ? $value : '-' }}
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
        @endforeach
        {{-- Review comments and attachments --}}
        @foreach($reviewRows ?? [] as $reviewRow)
            <div class="review-row">
                <table class="data-table review-table">
                    <tbody>
                        <tr>
                            <td class="field-name">{{ $reviewRow[0]['label'] ?? '-' }}</td>
                            <td class="field-value">{{ $reviewRow[0]['value'] ?? '-' }}</td>
                            <td class="field-name">{{ $reviewRow[1]['label'] ?? '-' }}</td>
                            <td class="field-value">
                                @php($attachments = $reviewRow[1]['value'] ?? [])
                                @if(is_array($attachments) && count($attachments))
                                    @foreach($attachments as $attachment)
                                        @if(is_array($attachment))
                                            @if(!empty($attachment['url']))
                                                <a class="attachment-link" href="{{ $attachment['url'] }}">
                                                    {{ $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment' }}
                                                </a>
                                            @else
                                                {{ $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment' }}
                                            @endif
                                        @else
                                            {{ $attachment }}
                                        @endif
                                    @endforeach
                                @else
                                    {{ is_string($attachments) && $attachments !== '' ? $attachments : '-' }}
                                @endif
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>
</body>
</html>