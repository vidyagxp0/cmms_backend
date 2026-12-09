<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Unplanned Calibration Planner' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/Report.css')) !!}
        /* Page layout */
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
            background: #ffffff !important;
            color: #2a3a4d !important;
            font-family: DejaVu Sans, sans-serif !important;
            font-size: 8.5px !important;
            line-height: 1.3 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .page-wrap, .report-content {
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
            break-after: avoid;
        }
        /* Document information */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 10px 0 12px;
        }
        .meta-table td {
            width: 50%;
            border: 1px solid #d3dfec;
            background: #f4f8fc;
            color: #2a3a4d;
            font-size: 8px;
            padding: 11px 9px;
            vertical-align: middle;
        }
        .meta-table td strong {
            color: #1f3f66;
            font-weight: bold;
        }
        /* Section headings */
        .section {
            margin: 0 0 12px;
            padding: 0;
        }
        .section-heading, .grid-title {
            background: #eaf1f9;
            color: #1f3f66;
            border: 1px solid #d3e1f0;
            border-left: 4px solid #3b78b3;
            border-radius: 5px;
            font-size: 10.5px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin: 0 0 11px;
            padding: 11px 10px 11px 9px;
            break-after: avoid;
            page-break-after: avoid;
        }
        /* Process field tables */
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
            padding: 9px 8px;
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
            white-space: pre-line;
        }
        /* Calibration planner grid */
        .grid-section {
            margin: 0 0 12px;
        }
        .grid-table th {
            background: #254870;
            color: #ffffff;
            border: 1px solid #c5d3e3;
            font-size: 7px;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            padding: 9px 3px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .grid-table td {
            background: #ffffff;
            color: #2a3a4d;
            border: 1px solid #d3dfec;
            font-size: 7px;
            text-align: center;
            vertical-align: middle;
            padding: 9px 3px;
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: pre-line;
        }
        .grid-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }
        .grid-number {
            width: 3%;
        }
        .grid-value {
            font-size: 7px;
        }
        .empty-grid {
            color: #5b6b7e;
            background: #f4f8fc;
            border: 1px dashed #c5d3e3;
            padding: 10px;
            font-size: 8px;
            text-align: center;
        }
        /* Comments and attachments */
        .review-row-section {
            margin: 9px 0 12px;
        }
        .review-row-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 0 0 7px;
            page-break-inside: avoid;
        }
        .review-row-table td {
            border: 1px solid #d3dfec;
            font-size: 8px;
            padding: 8px 7px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .review-row-table .review-label {
            width: 24%;
            background: #f4f8fc;
            color: #1f3f66;
            font-weight: bold;
        }
        .review-row-table .review-value {
            width: 26%;
            background: #ffffff;
            color: #2a3a4d;
            white-space: pre-line;
        }
        .attachment-item {
            margin: 0 0 2px;
            padding: 0;
        }
        .attachment-link {
            color: #246da8;
            text-decoration: underline;
            word-wrap: break-word;
        }
        /* Electronic signature history */
        .esign-section {
            width: 100%;
            margin: 12px 0 0;
            padding: 0 !important;
        }
        .section-title {
            background: #eaf1f8;
            color: #1e4268;
            border: 1px solid #d4e0ed;
            border-left: 4px solid #3674a5;
            text-transform: uppercase;
            padding: 8px 10px;
            margin: 12px 0 10px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .4px;
        }
        .esign-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 8px 0 12px;
        }
        .esign-table th, .esign-table td {
            border: 1px solid #d3dce7;
            padding: 8px 9px;
            text-align: left;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .esign-table th {
            background: #24476b;
            color: #ffffff;
            font-size: 8px;
            font-weight: bold;
        }
        .esign-table td {
            background: #ffffff;
            color: #263449;
            font-size: 8px;
        }
        .esign-table tbody tr:nth-child(even) td {
            background: #f5f8fc;
        }
        .esign-status {
            color: #23734d;
            font-weight: bold;
        }
        .empty-message {
            text-align: center !important;
            color: #5b6b7e !important;
        }
        /* PDF pagination */
        table, .section, .grid-section, .report-content, .esign-section {
            break-inside: auto;
            page-break-inside: auto;
        }
        thead {
            display: table-header-group;
        }
        tbody {
            display: table-row-group;
        }
        tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .section-heading, .grid-title, .section-title {
            break-after: avoid;
            page-break-after: avoid;
        }
        .company-box, footer {
            display: none !important;
        }
    </style>
</head>
<body>
    @php
        /* Read grid values safely */
        $cellValue = function ($row, $key) {
            $cell = $row[$key] ?? null;
            $value = is_array($cell) ? ($cell['value'] ?? null) : $cell;
            while (is_array($value) && array_key_exists('value', $value)) {
                $value = $value['value'];
            }
            if (is_array($value)) {
                $value = $value['name'] ?? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            return $value !== null && $value !== '' ? $value : '-';
        };

        /* Prepare calibration planner column widths */
        $columnWidths = [
            'equipmentInstrumentName' => '9%',
            'equipmentInstrumentId' => '9%',
            'make' => '5%',
            'model' => '6%',
            'location' => '7%',
            'leastCount' => '5%',
            'accuracy' => '5%',
            'instrumentrange' => '6%',
            'operatingrange' => '6%',
            'calibrationTestPoints' => '7%',
            'category' => '5%',
            'plannedDate' => '5%',
            'remark' => '7%',
            'calibrationDoneDate' => '5%',
            'nextPlannedDate' => '5%',
            'nextCalibrationDoneDate' => '5%',
        ];
    @endphp
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Unplanned Calibration Planner' }}
        </div>
        {{-- Document information --}}
        <table class="meta-table">
            <tbody>
                <tr>
                    <td>
                        <strong>Document Number:</strong>
                        {{ $header['document_number'] ?? $record['document_number'] ?? '-' }}
                    </td>
                    <td>
                        <strong>Document Type:</strong>
                        {{ $header['document_type'] ?? $record['document_type'] ?? '-' }}
                    </td>
                </tr>
            </tbody>
        </table>
        <div class="report-content">
            @foreach($tabs ?? [] as $tab)
                @php
                    $tabTitle = $tab['tab_title'] ?? '-';
                @endphp
                {{-- Process information --}}
                @foreach($tab['sections'] ?? [] as $section)
                    @if(!empty($section['fields']))
                        <div class="section">
                            <div class="section-heading">
                                {{ $section['title'] ?? $tabTitle }}
                            </div>
                            <table class="data-table">
                                <tbody>
                                    @foreach(array_chunk($section['fields'], 2) as $fieldPair)
                                        <tr>
                                            @foreach($fieldPair as $field)
                                                @php
                                                    $value = $field['value'] ?? null;
                                                    $fieldKey = strtolower($field['key'] ?? '');
                                                    $fieldLabel = strtolower($field['label'] ?? '');
                                                    $isAttachment = str_contains($fieldKey, 'attachment') || str_contains($fieldLabel, 'attachment');
                                                @endphp
                                                <td class="field-name">
                                                    {{ $field['label'] ?? '-' }}
                                                </td>
                                                <td class="field-value" @if(count($fieldPair) === 1) colspan="3" @endif>
                                                    @if($isAttachment)
                                                        @if(is_array($value) && !empty($value))
                                                            @foreach($value as $attachment)
                                                                @if(is_array($attachment))
                                                                    @php
                                                                        $attachmentName = $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment';
                                                                        $attachmentUrl = $attachment['url'] ?? null;
                                                                    @endphp
                                                                    <div class="attachment-item">
                                                                        @if($attachmentUrl)
                                                                            <a href="{{ $attachmentUrl }}" target="_blank" class="attachment-link">{{ $attachmentName }}</a>
                                                                        @else
                                                                            {{ $attachmentName }}
                                                                        @endif
                                                                    </div>
                                                                @elseif(is_scalar($attachment))
                                                                    <div class="attachment-item">{{ $attachment }}</div>
                                                                @endif
                                                            @endforeach
                                                        @elseif(is_scalar($value) && $value !== '')
                                                            {{ $value }}
                                                        @else
                                                            -
                                                        @endif
                                                    @elseif(is_array($value))
                                                        @if(isset($value['name']))
                                                            {{ $value['name'] }}
                                                        @elseif(empty($value))
                                                            -
                                                        @else
                                                            {{ json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}
                                                        @endif
                                                    @else
                                                        {{ $value !== null && $value !== '' ? $value : '-' }}
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @endforeach
                @if($tabTitle === 'General Information')
                    {{-- Calibration planner grid --}}
                    <div class="section grid-section">
                        <div class="grid-title">Calibration Planner</div>
                        @if(!empty($grid_records) && !empty($grid_columns))
                            <table class="grid-table">
                                <thead>
                                    <tr>
                                        <th class="grid-number">Sr. No.</th>
                                        @foreach($grid_columns as $key => $label)
                                            <th style="width: {{ $columnWidths[$key] ?? '5%' }};">
                                                {{ $label }}
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($grid_records as $rowIndex => $row)
                                        <tr>
                                            <td class="grid-number">{{ $rowIndex + 1 }}</td>
                                            @foreach($grid_columns as $key => $label)
                                                <td class="grid-value">{{ $cellValue($row, $key) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <div class="empty-grid">No calibration planner records available.</div>
                        @endif
                    </div>
                    {{-- Comments and attachments --}}
                    @if(!empty($comments_fields))
                        <div class="review-row-section">
                            <table class="review-row-table">
                                <tbody>
                                    @foreach(array_chunk($comments_fields, 2) as $fieldPair)
                                        <tr>
                                            @foreach($fieldPair as $field)
                                                @php
                                                    $value = $field['value'] ?? null;
                                                    $fieldKey = strtolower($field['key'] ?? '');
                                                    $isAttachment = str_contains($fieldKey, 'attachment');
                                                @endphp
                                                <td class="review-label">
                                                    {{ $field['label'] ?? '-' }}
                                                </td>
                                                <td class="review-value" @if(count($fieldPair) === 1) colspan="3" @endif>
                                                    @if($isAttachment)
                                                        @if(is_array($value) && !empty($value))
                                                            @foreach($value as $attachment)
                                                                @if(is_array($attachment))
                                                                    @php
                                                                        $attachmentName = $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment';
                                                                        $attachmentUrl = $attachment['url'] ?? null;
                                                                    @endphp
                                                                    <div class="attachment-item">
                                                                        @if($attachmentUrl)
                                                                            <a href="{{ $attachmentUrl }}" target="_blank" class="attachment-link">{{ $attachmentName }}</a>
                                                                        @else
                                                                            {{ $attachmentName }}
                                                                        @endif
                                                                    </div>
                                                                @elseif(is_scalar($attachment))
                                                                    <div class="attachment-item">{{ $attachment }}</div>
                                                                @endif
                                                            @endforeach
                                                        @elseif(is_scalar($value) && $value !== '')
                                                            {{ $value }}
                                                        @else
                                                            -
                                                        @endif
                                                    @elseif(is_array($value))
                                                        {{ $value['name'] ?? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}
                                                    @else
                                                        {{ $value !== null && $value !== '' ? $value : '-' }}
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @endif
            @endforeach
        </div>
    </div>
    {{-- Electronic signature history --}}
    <div class="esign-section">
        <div class="section-title">Electronic Signature History</div>
        <table class="esign-table">
            <thead>
                <tr>
                    <th style="width: 5%;">Sr. No.</th>
                    <th style="width: 25%;">Signed By</th>
                    <th style="width: 45%;">Activity</th>
                    <th style="width: 25%;">Date & Time</th>
                </tr>
            </thead>
            <tbody>
                @forelse($esign_history ?? [] as $index => $esign)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>
                            <span class="esign-status">
                                {{ $esign['user_name'] ?? '-' }}
                            </span>
                        </td>
                        <td>{{ $esign['activity_name'] ?? '-' }}</td>
                        <td>{{ $esign['performed_at'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty-message">
                            No electronic signature history available.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>