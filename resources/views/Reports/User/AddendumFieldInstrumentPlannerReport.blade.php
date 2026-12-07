<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Calibration Addendum' }}</title>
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
            font-size: 8.5px !important;
            line-height: 1.3 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        /* Report layout */
        .page-wrap, .report-content {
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
            break-after: avoid;
            page-break-after: avoid;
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
        .meta-table strong {
            color: #1f3f66;
            font-weight: bold;
        }
        /* Section headings */
        .section, .grid-section {
            margin: 0 0 12px;
            padding: 0;
            break-inside: auto;
            page-break-inside: auto;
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
            break-after: avoid;
            page-break-after: avoid;
        }
        /* Field tables */
        .data-table, .grid-table, .esign-table {
            width: 100%;
            margin: 0;
            padding: 0;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .data-table td {
            border: 1px solid #d3dfec;
            font-size: 8.5px;
            padding: 8px 7px;
            vertical-align: middle;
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
            background: #fff;
            color: #2a3a4d;
        }
        /* Grid tables */
        .grid-table th, .grid-table td {
            border: 1px solid #d3dfec;
            padding: 8px 4px;
            text-align: center;
            vertical-align: middle;
            overflow-wrap: break-word;
        }
        .grid-table th {
            background: #254870;
            color: #fff;
            font-size: 7.5px;
            font-weight: bold;
        }
        .grid-table td {
            background: #fff;
            color: #2a3a4d;
            font-size: 7px;
        }
        .grid-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }
        .empty-grid, .empty-message {
            color: #5b6b7e;
            background: #f4f8fc;
            border: 1px solid #d3dfec;
            padding: 10px;
            font-size: 8px;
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
        }
        /* Electronic signature history */
        .esign-section {
            width: 100%;
            margin: 12px 0 0;
            padding: 0;
            break-inside: auto;
        }
        .esign-table {
            margin: 0 0 12px;
        }
        .esign-table th, .esign-table td {
            border: 1px solid #d3dce7;
            padding: 8px 7px;
            text-align: left;
            vertical-align: middle;
            overflow-wrap: break-word;
            font-size: 8px;
        }
        .esign-table th {
            background: #24476b;
            color: #fff;
            font-weight: bold;
        }
        .esign-table td {
            background: #fff;
            color: #263449;
        }
        .esign-table tbody tr:nth-child(even) td {
            background: #f5f8fc;
        }
        .esign-status {
            color: #23734d;
            font-weight: bold;
        }
        .esign-note {
            margin-top: 7px;
            padding: 7px 9px;
            background: #f3f6fa;
            border: 1px solid #d8e0e9;
            color: #52647a;
            font-size: 7.5px;
        }
        /* PDF pagination */
        table {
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
            {{ $header['report_title'] ?? 'Field Instrument Calibration Addendum' }}
        </div>
        {{-- Document information --}}
        <table class="meta-table">
            <tr>
                <td><strong>Document Number:</strong> {{ $header['document_number'] ?? '-' }}</td>
                <td><strong>Document Type:</strong> {{ $header['document_type'] ?? '-' }}</td>
            </tr>
        </table>
        {{-- Report content --}}
        <div class="report-content">
            @foreach($tabs ?? [] as $tab)
                @php
                    $tabTitle = $tab['tab_title'] ?? '-';
                @endphp
                <div class="section-heading">{{ $tabTitle }}</div>
                @foreach($tab['sections'] ?? [] as $section)
                    @php
                        $sectionType = $section['type'] ?? 'fields';
                        $sectionTitle = $section['title'] ?? '-';
                    @endphp
                    {{-- Grid section --}}
                    @if($sectionType === 'grid')
                        <div class="section grid-section">
                            <div class="grid-title">{{ $sectionTitle }}</div>
                            @if(!empty($section['rows']) && !empty($section['columns']))
                                <table class="grid-table">
                                    <thead>
                                        <tr>
                                            <th style="width: {{ $section['sr_width'] ?? 4 }}%">Sr. No.</th>
                                            @foreach($section['columns'] as $column)
                                                <th style="width: {{ $column['width'] ?? 6 }}%">{{ $column['label'] }}</th>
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
                                <div class="empty-grid">No records available.</div>
                            @endif
                        </div>
                    {{-- Field section --}}
                    @elseif(!empty($section['fields']))
                        <div class="section">
                            @php
                                $hiddenSectionHeadings = [
                                    'Comments & Attachments',
                                    'HOD / Designee Review (Engineering Dept)',
                                    'User Department Review (User Dept)',
                                    'QA Approval Review',
                                ];
                                $hideSectionHeading = in_array(trim($sectionTitle), $hiddenSectionHeadings, true);
                            @endphp
                            @if(strcasecmp(trim($sectionTitle), trim($tabTitle)) !== 0 && !$hideSectionHeading)
                                <div class="section-heading">{{ $sectionTitle }}</div>
                            @endif
                            <table class="data-table">
                                <tbody>
                                    @foreach(array_chunk($section['fields'], 2) as $fieldPair)
                                        <tr>
                                            @foreach($fieldPair as $field)
                                                @php
                                                    $value = $field['value'] ?? null;
                                                    $fieldKey = strtolower((string) ($field['key'] ?? ''));
                                                    $fieldLabel = strtolower((string) ($field['label'] ?? ''));
                                                    $isAttachment = str_contains($fieldKey, 'attachment') || str_contains($fieldLabel, 'attachment');
                                                @endphp
                                                <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                                <td class="field-value">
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
                                                                @elseif(is_string($attachment) && $attachment !== '')
                                                                    <div class="attachment-item">{{ $attachment }}</div>
                                                                @endif
                                                            @endforeach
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
        </div>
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