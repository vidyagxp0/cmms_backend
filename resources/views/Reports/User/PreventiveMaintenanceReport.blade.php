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

        html,
        body {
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

        /* Document information */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 0 0 12px;
        }

        .meta-table td {
            width: 50%;
            border: 1px solid #d3dfec;
            background: #f4f8fc;
            color: #2a3a4d;
            font-size: 8px;
            padding: 9px 8px;
            vertical-align: middle;
        }

        .meta-table td strong {
            color: #1f3f66;
            font-weight: bold;
        }

        /* Common tables */
        .data-table,
        .grid-table,
        .esign-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        /* Section headings */
        .section,
        .grid-section {
            margin: 0 0 12px;
            padding: 0;
            page-break-inside: auto;
            break-inside: auto;
        }

        .section-heading,
        .grid-title,
        .section-title {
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

        .data-table td,
        .grid-table th,
        .grid-table td {
            border: 1px solid #d3dfec;
            padding: 7px 6px;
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
            white-space: pre-line;
            line-height: 1.45;
        }

        .full-field-value {
            width: 76%;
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
            padding: 0;
        }

        .attachment-link {
            color: #246da8;
            text-decoration: underline;
            overflow-wrap: anywhere;
            word-wrap: break-word;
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

        .esign-table th,
        .esign-table td {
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

        th,
        td {
            overflow-wrap: break-word;
        }

        .company-box,
        footer {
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
        @if(!empty($header['document_number']) || !empty($header['document_type']))
            <table class="meta-table">
                <tbody>
                    <tr>
                        <td>
                            <strong>Document Number:</strong>
                            {{ $header['document_number'] ?? '-' }}
                        </td>
                        <td>
                            <strong>Document Type:</strong>
                            {{ $header['document_type'] ?? '-' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        @endif
        {{-- Report sections --}}
        @foreach($sections ?? [] as $section)
            @if(($section['type'] ?? 'fields') === 'checklist')
                {{-- Checklist section --}}
                <div class="grid-section">
                    <div class="section-heading">
                        {{ $section['title'] ?? 'Checklist' }}
                    </div>
                    <table class="grid-table checklist-table">
                        <thead>
                            <tr>
                                @if($section['show_sr'] ?? true)
                                    <th style="width: {{ $section['sr_width'] ?? 4 }}%;">Sr. No.</th>
                                @endif
                                @foreach($section['columns'] ?? [] as $column)
                                    <th style="width: {{ $column['width'] }}%;">
                                        {{ $column['label'] }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($section['rows'] ?? [] as $rowIndex => $row)
                                <tr>
                                    @if($section['show_sr'] ?? true)
                                        <td class="sr-cell">{{ $rowIndex + 1 }}</td>
                                    @endif
                                    @foreach($section['columns'] ?? [] as $column)
                                        <td>{!! nl2br(e($row[$column['label']] ?? '-')) !!}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif(!empty($section['fields']))
                {{-- Prepare field rows --}}
                @php
                    $fieldRows = [];
                    $pendingFields = [];
                    foreach ($section['fields'] as $field) {
                        $fieldKey = strtolower((string) ($field['key'] ?? ''));
                        $isFullWidth = str_contains($fieldKey, 'selected_department')
                            || $fieldKey === 'short_description'
                            || $fieldKey === 'qa_approval_remark';
                        if ($isFullWidth) {
                            if (!empty($pendingFields)) {
                                $fieldRows[] = $pendingFields;
                                $pendingFields = [];
                            }
                            $fieldRows[] = [$field];
                        } else {
                            $pendingFields[] = $field;
                            if (count($pendingFields) === 2) {
                                $fieldRows[] = $pendingFields;
                                $pendingFields = [];
                            }
                        }
                    }
                    if (!empty($pendingFields)) {
                        $fieldRows[] = $pendingFields;
                    }
                @endphp


                {{-- Field section --}}
                <div class="section">
                    @if(!empty($section['title']))
                        <div class="section-heading">{{ $section['title'] }}</div>
                    @endif
                    <table class="data-table">
                        <colgroup>
                            <col style="width: 24%;">
                            <col style="width: 26%;">
                            <col style="width: 24%;">
                            <col style="width: 26%;">
                        </colgroup>
                        <tbody>
                            @foreach($fieldRows as $fieldPair)
                                <tr>
                                    @foreach($fieldPair as $field)
                                        @php
                                            $value = $field['value'] ?? null;
                                            $fieldKey = strtolower((string) ($field['key'] ?? ''));
                                            $isAttachment = str_contains($fieldKey, 'attachment');
                                            $isSingleField = count($fieldPair) === 1;
                                        @endphp
                                        <td class="field-name">
                                            {{ $field['label'] ?? '-' }}
                                        </td>
                                        <td class="field-value {{ $isSingleField ? 'full-field-value' : '' }}" @if($isSingleField)
                                        colspan="3" @endif>
                                            @if($isAttachment)
                                                @forelse(is_array($value) ? $value : [] as $attachment)
                                                    @if(is_array($attachment))
                                                        <div class="attachment-item">
                                                            @if(!empty($attachment['url']))
                                                                <a class="attachment-link" href="{{ $attachment['url'] }}" target="_blank"
                                                                    rel="noopener">
                                                                    {{ $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment' }}
                                                                </a>
                                                            @else
                                                                {{ $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment' }}
                                                            @endif
                                                        </div>
                                                    @elseif(is_scalar($attachment))
                                                        <div class="attachment-item">
                                                            {{ $attachment }}
                                                        </div>
                                                    @endif
                                                @empty
                                                    -
                                                @endforelse
                                            @elseif(is_array($value))
                                                {{ $value['name'] ?? $value['label'] ?? (!empty($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '-') }}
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
        {{-- Electronic signature history --}}
        <div class="esign-section">
            <div class="section-title">Electronic Signature History</div>
            <table class="esign-table">
                <thead>
                    <tr>
                        <th style="width: 6%;">Sr. No.</th>
                        <th style="width: 24%;">Signed By</th>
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
    </div>
</body>

</html>