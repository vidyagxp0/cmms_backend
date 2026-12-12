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

        html,
        body {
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
        .meta-table,
        .data-table,
        .grid-table {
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
        .section,
        .grid-section {
            margin: 0 0 12px;
            padding: 0;
            page-break-inside: auto;
            break-inside: auto;
        }

        .section-heading,
        .grid-title {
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
            margin: 0 0 16px;
        }

        .data-table td,
        .grid-table th,
        .grid-table td {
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
            white-space: pre-line;
        }

        /* Grid and checklist tables */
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
            font-size: 7px;
            text-align: center;
            white-space: pre-line;
        }

        .grid-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }

        .checklist-table td {
            padding: 8px 6px;
            font-size: 7.5px;
            line-height: 1.5;
            vertical-align: top;
        }

        .checklist-question {
            text-align: left !important;
        }

        .checklist-value {
            text-align: left !important;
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

        th,
        td {
            overflow-wrap: break-word;
        }

        .company-box,
        footer {
            display: none !important;
        }

        /* Electronic signature history */
        .esign-section {
            width: 100%;
            margin: 0 0 12px;
            padding: 0 !important;
            page-break-inside: auto;
            break-inside: auto;
        }

        .esign-table {
            width: 100% !important;
            max-width: 100% !important;
            border-collapse: collapse !important;
            border-spacing: 0 !important;
            table-layout: fixed;
            margin: 0 0 12px;
        }

        .esign-table th,
        .esign-table td {
            border: 1px solid #d3dfec;
            padding: 7px 5px;
            text-align: left;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
            font-size: 7.5px;
        }

        .esign-table th {
            background: #254870;
            color: #fff;
            font-weight: bold;
        }

        .esign-table td {
            background: #fff;
            color: #2a3a4d;
        }

        .esign-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }

        .esign-table th:first-child,
        .esign-table td:first-child {
            text-align: center;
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
    </style>
</head>

<body>
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Addendum Preventive Maintenance Report' }}
        </div>
        {{-- Document information --}}
        @if(($header['document_number'] ?? '-') !== '-' || ($header['document_type'] ?? '-') !== '-')
            <table class="meta-table">
                <tr>
                    <td><strong>Document Number:</strong> {{ $header['document_number'] ?? '-' }}</td>
                    <td><strong>Document Type:</strong> {{ $header['document_type'] ?? '-' }}</td>
                </tr>
            </table>
        @endif
        {{-- Report content --}}
        @foreach($tabs ?? [] as $tab)
            @foreach($tab['sections'] ?? [] as $section)
                @php
                    $sectionType = $section['type'] ?? 'fields';
                @endphp
                @if(in_array($sectionType, ['grid', 'checklist'], true))
                    <div class="grid-section">
                        <div class="grid-title">
                            {{ $section['title'] ?? 'Preventive Maintenance Checklist' }}
                        </div>
                        @if(!empty($section['rows']) && !empty($section['columns']))
                            @php
                                $includeSerialNumber = $section['include_serial_number'] ?? true;
                            @endphp
                            <table class="grid-table {{ $sectionType === 'checklist' ? 'checklist-table' : '' }}">
                                <thead>
                                    <tr>
                                        @if($includeSerialNumber)
                                            <th style="width: {{ $section['sr_width'] ?? 4 }}%">Sr. No.</th>
                                        @endif
                                        @foreach($section['columns'] as $column)
                                            <th style="width: {{ $column['width'] ?? 8 }}%">
                                                {{ $column['label'] ?? '-' }}
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($section['rows'] as $rowIndex => $row)
                                        <tr>
                                            @if($includeSerialNumber)
                                                <td>{{ $rowIndex + 1 }}</td>
                                            @endif
                                            @foreach($section['columns'] as $column)
                                                <td
                                                    class="{{ $sectionType === 'checklist' ? (($column['key'] ?? '') === 'question' ? 'checklist-question' : 'checklist-value') : '' }}">
                                                    {{ $row[$column['key']] ?? '-' }}
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <div class="empty-grid">No records available.</div>
                        @endif
                    </div>
                                    @elseif(!empty($section['fields']))
                    <div class="section">
                        @if(!empty($section['title']))
                            <div class="section-heading">{{ $section['title'] }}</div>
                        @endif

                        {{-- Prepare field rows, split into separate tables per approval group --}}
                        @php
                            // Detect which approval group a field belongs to (user / hod / qa)
                            $detectGroup = function ($field) {
                                $text = strtolower(
                                    (string) ($field['key'] ?? '') . ' ' . (string) ($field['label'] ?? '')
                                );

                                if (preg_match('/(^|[^a-z])qa([^a-z]|$)/', $text)) {
                                    return 'qa';
                                }

                                if (preg_match('/(^|[^a-z])hod([^a-z]|$)/', $text)) {
                                    return 'hod';
                                }

                                if (
                                    str_contains($text, 'user department')
                                    || str_contains($text, 'user_department')
                                    || str_contains($text, 'reviewed by')
                                    || preg_match('/select(ed)?[\s_]*(user)?[\s_]*department/', $text)
                                ) {
                                    return 'user';
                                }

                                return null;
                            };

                            $tableChunks = [];
                            $currentRows = [];
                            $pendingFields = [];
                            $currentGroup = null;

                            foreach ($section['fields'] as $field) {
                                $group = $detectGroup($field);

                                // Group changed -> close current table and start a new one
                                if ($group !== null && $currentGroup !== null && $group !== $currentGroup) {
                                    if (!empty($pendingFields)) {
                                        $currentRows[] = $pendingFields;
                                        $pendingFields = [];
                                    }

                                    if (!empty($currentRows)) {
                                        $tableChunks[] = $currentRows;
                                        $currentRows = [];
                                    }
                                }

                                if ($group !== null) {
                                    $currentGroup = $group;
                                }

                                $fieldKey = strtolower((string) ($field['key'] ?? ''));
                                $isFullWidth = str_contains($fieldKey, 'selected_department')
                                    || $fieldKey === 'short_description'
                                    || $fieldKey === 'qa_approval_remark';

                                if ($isFullWidth) {
                                    if (!empty($pendingFields)) {
                                        $currentRows[] = $pendingFields;
                                        $pendingFields = [];
                                    }
                                    $currentRows[] = [$field];
                                } else {
                                    $pendingFields[] = $field;

                                    if (count($pendingFields) === 2) {
                                        $currentRows[] = $pendingFields;
                                        $pendingFields = [];
                                    }
                                }
                            }

                            if (!empty($pendingFields)) {
                                $currentRows[] = $pendingFields;
                            }

                            if (!empty($currentRows)) {
                                $tableChunks[] = $currentRows;
                            }
                        @endphp

                        @foreach($tableChunks as $fieldRows)
                            <table class="data-table">
                                <colgroup>
                                    <col style="width:24%">
                                    <col style="width:26%">
                                    <col style="width:24%">
                                    <col style="width:26%">
                                </colgroup>
                                <tbody>
                                    @foreach($fieldRows as $fieldPair)
                                        <tr>
                                            @foreach($fieldPair as $field)
                                                @php
                                                    $value = $field['value'] ?? null;
                                                    $key = strtolower((string) ($field['key'] ?? ''));
                                                    $label = strtolower((string) ($field['label'] ?? ''));
                                                    $isAttachment = str_contains($key, 'attachment') || str_contains($label, 'attachment');
                                                @endphp
                                                <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                                <td class="field-value" @if(count($fieldPair) === 1) colspan="3" @endif>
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
                                                            {{ is_string($value) && $value !== '' ? $value : '-' }}
                                                        @endif
                                                    @elseif(is_array($value))
                                                        {{ empty($value) ? '-' : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}
                                                    @else
                                                        {{ $value !== null && $value !== '' ? $value : '-' }}
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endforeach
                    </div>
                @endif
            @endforeach
        @endforeach

        {{-- Electronic signature history --}}
        <div class="esign-section">
            <div class="section-heading">Electronic Signature History</div>
            <table class="esign-table">
                <colgroup>
                    <col style="width: 6%;">
                    <col style="width: 24%;">
                    <col style="width: 45%;">
                    <col style="width: 25%;">
                </colgroup>
                <thead>
                    <tr>
                        <th>Sr. No.</th>
                        <th>Signed By</th>
                        <th>Activity</th>
                        <th>Date & Time</th>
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
                            <td>{{ $esign['performed_at'] ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="empty-message">No electronic signature history available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>


    </div>
</body>

</html>