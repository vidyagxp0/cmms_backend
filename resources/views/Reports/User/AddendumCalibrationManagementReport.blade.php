<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] }}</title>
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
            font-size: 8.5px !important;
            line-height: 1.3 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Report layout */
        .page-wrap,
        .report-content {
            width: 100%;
            margin: 0;
            padding: 0;
        }

        /* Report title */
        .report-banner {
            width: 100%;
            background: #ffffff;
            color: #15375b;
            border: 1px solid #d5deea;
            text-align: center;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            padding: 10px 8px;
            margin: 0 0 12px 0;
            page-break-after: avoid;
            break-after: avoid;
        }

        /* Document information */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 0 0 12px 0;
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

        /* Section layout */
        .section,
        .grid-section {
            margin: 0 0 12px 0;
            padding: 0;
            page-break-inside: auto;
            break-inside: auto;
        }

        /* Section headings */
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
            letter-spacing: 0.4px;
            text-transform: uppercase;
            margin: 12px 0 10px 0;
            padding: 8px 10px;
            page-break-after: avoid;
            break-after: avoid;
        }

        /* Common table layout */
        .data-table,
        .grid-table,
        .review-row-table,
        .esign-table {
            width: 100%;
            margin: 0;
            padding: 0;
            border-collapse: collapse;
            table-layout: fixed;
        }

        /* Field tables */
        .data-table td {
            border: 1px solid #d3dfec;
            font-size: 8.5px;
            padding: 8px 7px;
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

        /* Calibration grids */
        .grid-table th {
            background: #254870;
            color: #ffffff;
            border: 1px solid #c5d3e3;
            font-size: 7.5px;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            padding: 9px 4px;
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
            padding: 8px 4px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .grid-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }

        .grid-number {
            width: 5%;
        }

        .grid-value {
            font-size: 7px;
        }

        /* Empty records */
        .empty-grid,
        .empty-message {
            color: #5b6b7e;
            background: #f4f8fc;
            border: 1px solid #d3dfec;
            padding: 10px;
            font-size: 8px;
            text-align: center;
        }

        /* Comments and review rows */
        .review-row-section {
            width: 100%;
            margin: 9px 0 0 0;
            padding: 0;
        }

        .review-row-table {
            margin-bottom: 7px;
            page-break-inside: avoid;
            break-inside: avoid;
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
        }

        /* Attachments */
        .attachment-item {
            margin: 0 0 2px 0;
            padding: 0;
        }

        .attachment-link {
            color: #246da8;
            text-decoration: underline;
            word-wrap: break-word;
            overflow-wrap: anywhere;
        }

        /* Electronic signature history */
        .esign-section {
            width: 100%;
            margin: 12px 0 0 0;
            padding: 0;
            page-break-inside: auto;
            break-inside: auto;
        }

        .esign-table {
            margin: 0 0 12px 0;
        }

        .esign-table th,
        .esign-table td {
            border: 1px solid #d3dce7;
            padding: 8px 7px;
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
            border-collapse: collapse;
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

        /* Hide legacy headers and footers */
        .company-box,
        footer {
            display: none !important;
        }
    </style>
</head>
<body>
    @php
        /* Read grid cell value safely */
        $cellValue = function ($row, $key) {
            $cell = $row[$key] ?? null;
            $value = is_array($cell) ? ($cell['value'] ?? null) : $cell;
            return $value !== null && $value !== '' ? $value : '-';
        };
    @endphp

    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] }}
        </div>

        {{-- Document information --}}
        <table class="meta-table">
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
        </table>

        {{-- Report content --}}
        <div class="report-content">
            @foreach($tabs ?? [] as $tab)
                @php
                    $tabTitle = $tab['tab_title'] ?? '-';
                @endphp

                {{-- Tab heading --}}
                <div class="section-heading">
                    {{ $tabTitle }}
                </div>

                @foreach($tab['sections'] ?? [] as $section)
                    @if(!empty($section['fields']))
                        <div class="section">
                            {{-- Avoid duplicate section heading --}}
                            @if(strcasecmp(trim($section['title'] ?? ''), trim($tabTitle)) !== 0)
                                <div class="section-heading">
                                    {{ $section['title'] ?? '-' }}
                                </div>
                            @endif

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
                                                                            <a href="{{ $attachmentUrl }}"
                                                                                target="_blank"
                                                                                rel="noopener"
                                                                                class="attachment-link">
                                                                                {{ $attachmentName }}
                                                                            </a>
                                                                        @else
                                                                            {{ $attachmentName }}
                                                                        @endif
                                                                    </div>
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

                {{-- Initiator comments and attachments --}}
                @if($tabTitle === 'General Information' && !empty($commentsRow))
                    @php
                        $comment = $commentsRow['comment'] ?? [];
                        $attachment = $commentsRow['attachment'] ?? [];
                        $commentValue = $comment['value'] ?? '-';
                        $attachmentValue = $attachment['value'] ?? '-';
                    @endphp

                    <div class="review-row-section">
                        <table class="review-row-table">
                            <tbody>
                                <tr>
                                    <td class="review-label">
                                        {{ $comment['label'] ?? 'Comments' }}
                                    </td>
                                    <td class="review-value">
                                        {{ is_scalar($commentValue) && $commentValue !== '' ? $commentValue : '-' }}
                                    </td>
                                    <td class="review-label">
                                        {{ $attachment['label'] ?? 'Attachment' }}
                                    </td>
                                    <td class="review-value">
                                        @if(is_array($attachmentValue) && !empty($attachmentValue))
                                            @foreach($attachmentValue as $file)
                                                @if(is_array($file))
                                                    @php
                                                        $fileName = $file['name'] ?? $file['file_name'] ?? 'Attachment';
                                                        $fileUrl = $file['url'] ?? null;
                                                    @endphp

                                                    <div class="attachment-item">
                                                        @if($fileUrl)
                                                            <a href="{{ $fileUrl }}"
                                                                target="_blank"
                                                                rel="noopener"
                                                                class="attachment-link">
                                                                {{ $fileName }}
                                                            </a>
                                                        @else
                                                            {{ $fileName }}
                                                        @endif
                                                    </div>
                                                @elseif(is_scalar($file))
                                                    <div class="attachment-item">
                                                        {{ $file }}
                                                    </div>
                                                @endif
                                            @endforeach
                                        @elseif(is_scalar($attachmentValue))
                                            {{ $attachmentValue !== '' ? $attachmentValue : '-' }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif

                {{-- Calibration grids --}}
                @if($tabTitle === 'General Information')

                    {{-- Calibration results --}}
                    @if(isset($grids['calibrationResults']))
                        @php
                            $rows = $grids['calibrationResults']['rows'] ?? [];
                        @endphp

                        <div class="section grid-section">
                            <div class="grid-title">
                                Calibration Results
                            </div>

                            @if(!empty($rows))
                                @php
                                    /* Group calibration result columns */
                                    $masterReadingColumns = [];
                                    $unitReadingColumns = [];
                                    $errorColumns = [];

                                    foreach (($rows[0] ?? []) as $key => $field) {
                                        if ($key === 'row_id') {
                                            continue;
                                        }

                                        $group = $field['group'] ?? null;
                                        $column = [
                                            'key' => $key,
                                            'label' => $field['label'] ?? $key
                                        ];

                                        if ($group === 'Master Instrument Readings in') {
                                            $masterReadingColumns[] = $column;
                                        } elseif ($group === 'Unit under calibration Readings in') {
                                            $unitReadingColumns[] = $column;
                                        } elseif ($group === 'Error in') {
                                            $errorColumns[] = $column;
                                        }
                                    }
                                @endphp

                                <table class="grid-table">
                                    <thead>
                                        <tr>
                                            <th class="grid-number" rowspan="2">
                                                Sr. No.
                                            </th>

                                            @if(!empty($masterReadingColumns))
                                                <th colspan="{{ count($masterReadingColumns) }}">
                                                    Master Instrument Readings in
                                                </th>
                                            @endif

                                            @if(!empty($unitReadingColumns))
                                                <th colspan="{{ count($unitReadingColumns) }}">
                                                    Unit under calibration Readings in
                                                </th>
                                            @endif

                                            @if(!empty($errorColumns))
                                                @if(count($errorColumns) === 1)
                                                    <th rowspan="2">Error in</th>
                                                @else
                                                    <th colspan="{{ count($errorColumns) }}">
                                                        Error in
                                                    </th>
                                                @endif
                                            @endif
                                        </tr>
                                        <tr>
                                            @foreach($masterReadingColumns as $column)
                                                <th>{{ $column['label'] }}</th>
                                            @endforeach

                                            @foreach($unitReadingColumns as $column)
                                                <th>{{ $column['label'] }}</th>
                                            @endforeach

                                            @if(count($errorColumns) > 1)
                                                @foreach($errorColumns as $column)
                                                    <th>{{ $column['label'] }}</th>
                                                @endforeach
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($rows as $rowIndex => $row)
                                            <tr>
                                                <td class="grid-number">
                                                    {{ $rowIndex + 1 }}
                                                </td>

                                                @foreach(array_merge($masterReadingColumns, $unitReadingColumns, $errorColumns) as $column)
                                                    <td class="grid-value">
                                                        {{ $cellValue($row, $column['key']) }}
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                <div class="empty-grid">
                                    No records available.
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Master instruments details --}}
                    @if(isset($grids['masterInstrumentsDetails']))
                        @php
                            $rows = $grids['masterInstrumentsDetails']['rows'] ?? [];
                        @endphp

                        <div class="section grid-section">
                            <div class="grid-title">
                                Master Instruments Details
                            </div>

                            @if(!empty($rows))
                                @php
                                    /* Prepare instrument columns */
                                    $columns = [];

                                    foreach (($rows[0] ?? []) as $key => $field) {
                                        if ($key === 'row_id') {
                                            continue;
                                        }

                                        $columns[] = [
                                            'key' => $key,
                                            'label' => $field['label'] ?? $key
                                        ];
                                    }
                                @endphp

                                <table class="grid-table">
                                    <thead>
                                        <tr>
                                            <th class="grid-number">
                                                Sr. No.
                                            </th>

                                            @foreach($columns as $column)
                                                <th>{{ $column['label'] }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($rows as $rowIndex => $row)
                                            <tr>
                                                <td class="grid-number">
                                                    {{ $rowIndex + 1 }}
                                                </td>

                                                @foreach($columns as $column)
                                                    <td class="grid-value">
                                                        {{ $cellValue($row, $column['key']) }}
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                <div class="empty-grid">
                                    No records available.
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Monthly calibration --}}
                    @if(!empty($monthlyCalibration))
                        <div class="section grid-section">
                            <div class="grid-title">
                                Monthly Calibration
                            </div>

                            <table class="grid-table">
                                <thead>
                                    <tr>
                                        <th>Month</th>
                                        <th>Scheduler Date</th>
                                        <th>Calibration Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] as $month)
                                        @php
                                            $monthData = $monthlyCalibration[$month] ?? [];
                                            $schedulerDate = $monthData['schedulerDate'] ?? null;
                                            $calibrationDate = $monthData['calibrationDate'] ?? null;
                                        @endphp

                                        <tr>
                                            <td class="grid-value">
                                                {{ $month }}
                                            </td>
                                            <td class="grid-value">
                                                {{ $schedulerDate ?: '-' }}
                                            </td>
                                            <td class="grid-value">
                                                {{ $calibrationDate ?: '-' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @endif

                {{-- HOD and QA review comments --}}
                @if($tabTitle === 'General Information' && !empty($reviewRows))
                    <div class="review-row-section">
                        @foreach($reviewRows as $reviewRow)
                            @php
                                $comment = $reviewRow['comment'] ?? [];
                                $attachment = $reviewRow['attachment'] ?? [];
                                $commentValue = $comment['value'] ?? '-';
                                $attachmentValue = $attachment['value'] ?? '-';
                            @endphp

                            <table class="review-row-table">
                                <tbody>
                                    <tr>
                                        <td class="review-label">
                                            {{ $comment['label'] ?? 'Comments' }}
                                        </td>
                                        <td class="review-value">
                                            {{ is_scalar($commentValue) && $commentValue !== '' ? $commentValue : '-' }}
                                        </td>
                                        <td class="review-label">
                                            {{ $attachment['label'] ?? 'Attachment' }}
                                        </td>
                                        <td class="review-value">
                                            @if(is_array($attachmentValue) && !empty($attachmentValue))
                                                @foreach($attachmentValue as $file)
                                                    @if(is_array($file))
                                                        @php
                                                            $fileName = $file['name'] ?? $file['file_name'] ?? 'Attachment';
                                                            $fileUrl = $file['url'] ?? null;
                                                        @endphp

                                                        <div class="attachment-item">
                                                            @if($fileUrl)
                                                                <a href="{{ $fileUrl }}"
                                                                    target="_blank"
                                                                    rel="noopener"
                                                                    class="attachment-link">
                                                                    {{ $fileName }}
                                                                </a>
                                                            @else
                                                                {{ $fileName }}
                                                            @endif
                                                        </div>
                                                    @elseif(is_scalar($file))
                                                        <div class="attachment-item">
                                                            {{ $file }}
                                                        </div>
                                                    @endif
                                                @endforeach
                                            @elseif(is_scalar($attachmentValue))
                                                {{ $attachmentValue !== '' ? $attachmentValue : '-' }}
                                            @else
                                                -
                                            @endif
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </div>

        {{-- Electronic signature history --}}
        <div class="esign-section">
            <div class="section-title">
                Electronic Signature History
            </div>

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
                            <td>
                                {{ $index + 1 }}
                            </td>
                            <td>
                                <span class="esign-status">
                                    {{ $esign['user_name'] ?? '-' }}
                                </span>
                            </td>
                            <td>
                                {{ $esign['activity_name'] ?? '-' }}
                            </td>
                            <td>
                                {{ $esign['from_stage'] ?? '-' }}
                            </td>
                            <td>
                                {{ $esign['to_stage'] ?? '-' }}
                            </td>
                            <td>
                                {{ $esign['comment'] ?? '-' }}
                            </td>
                            <td>
                                {{ $esign['performed_at'] ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty-message">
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