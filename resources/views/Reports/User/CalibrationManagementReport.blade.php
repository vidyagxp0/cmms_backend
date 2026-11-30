<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] }}</title>

    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/Report.css')) !!}

        /* ---------- page ---------- */
        @page {
            size: A4 portrait;
            margin: 10mm 0 15mm 0;
        }

        /* left / right margin lives here so it works even if @page margins are ignored */
        .page-wrap {
            width: auto;
            margin: 0;
            padding: 0 5.5mm;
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
        }

        .report-content {
            width: 100%;
            margin: 0;
            padding: 0;
        }

        /* ---------- header (first page only) ---------- */
        .company-box {
            border: 1px solid #d3dfec;
            border-bottom: 0;
            background: #f4f8fc;
            text-align: center;
            padding: 17px 10px 16px 10px;
            margin: 0;
        }

        .company-name {
            color: #1f3f66;
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin: 0;
            padding: 0;
        }

        .report-banner {
            background: #254870;
            color: #ffffff;
            text-align: center;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: .6px;
            text-transform: uppercase;
            padding: 14px 10px;
            margin: 0;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 10px 0 12px 0;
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

        /* ---------- footer (every page) ---------- */
        footer {
            position: fixed;
            left: 5.5mm;
            right: 5.5mm;
            bottom: -11mm;
            height: 10mm;
        }

        .footer-wrapper {
            border-top: 1px solid #d3dfec;
            padding-top: 4px;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .footer-table td {
            border: 0;
            padding: 0;
            vertical-align: top;
            font-size: 7.5px;
            color: #5b6b7e;
        }

        .footer-left {
            text-align: left;
        }

        .footer-right {
            text-align: right;
        }

        .footer-company {
            color: #1f3f66;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: .3px;
        }

        .footer-meta {
            color: #5b6b7e;
            font-size: 7px;
        }

        /* ---------- section headings ---------- */
        .section {
            margin: 0 0 12px 0;
            padding: 0;
        }

        .section-heading,
        .grid-title {
            background: #eaf1f9;
            color: #1f3f66;
            border: 1px solid #d3e1f0;
            border-left: 4px solid #3b78b3;
            border-radius: 5px;
            font-size: 10.5px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin: 0 0 11px 0;
            padding: 11px 10px 11px 9px;
            page-break-after: avoid;
        }

        /* ---------- field tables (label | value | label | value) ---------- */
        .data-table,
        .grid-table {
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
        }

        /* ---------- grids ---------- */
        .grid-section {
            margin: 0 0 12px 0;
        }

        .grid-table th {
            background: #254870;
            color: #ffffff;
            border: 1px solid #c5d3e3;
            font-size: 7.5px;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            padding: 11px 4px;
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
            padding: 9px 4px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .grid-table tbody tr:nth-child(even) td {
            background: #f4f8fc;
        }

        .grid-number {
            width: 4%;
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

        /* ---------- comments and review rows ---------- */
        .review-row-section {
            margin-top: 9px;
        }

        .review-row-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 0 0 7px 0;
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
        }

        /* ---------- remarks ---------- */
        .remarks-pass {
            color: #23734d;
            font-weight: bold;
        }

        .remarks-fail {
            color: #b91c1c;
            font-weight: bold;
        }

        /* ---------- attachments ---------- */
        .attachment-item {
            margin: 0 0 2px 0;
            padding: 0;
        }

        .attachment-link {
            color: #246da8;
            text-decoration: underline;
            word-wrap: break-word;
        }

        /* ---------- page breaks ---------- */
        .data-table tr,
        .grid-table tr {
            page-break-inside: avoid;
        }

        thead {
            display: table-header-group;
        }

        /* ---------- e-signature ---------- */
        .esign-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 8px;
            margin-bottom: 12px;
        }

        .esign-table th,
        .esign-table td {
            border: 1px solid #d3dce7;
            padding: 8px 9px;
            text-align: left;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .esign-table th {
            background: #24476b;
            color: #fff;
            font-size: 8px;
            font-weight: bold;
        }

        .esign-table td {
            background: #fff;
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

        .esign-section {
            padding: 20px 24px 0 24px;
        }

        .section-title {
            background: #eaf1f8;
            color: #1e4268;
            border-left: 4px solid #3674a5;
            border-top: 1px solid #d4e0ed;
            border-right: 1px solid #d4e0ed;
            border-bottom: 1px solid #d4e0ed;
            text-transform: uppercase;
            padding: 8px 10px;
            margin-top: 12px;
            margin-bottom: 10px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.4px;
        }
    </style>
</head>

<body>

    @php
        /* read a grid cell value safely */
        $cellValue = function ($row, $key) {
            $cell = $row[$key] ?? null;
            $value = is_array($cell) ? ($cell['value'] ?? null) : $cell;
            return $value !== null && $value !== '' ? $value : '-';
        };
    @endphp

    {{-- footer: repeats on every page --}}
    <footer>
        <div class="footer-wrapper">
            <table class="footer-table">
                <tr>
                    <td class="footer-left">
                        <div class="footer-company">{{ $header['company_name'] }}</div>
                        <div class="footer-meta">{{ $header['report_title'] }} &nbsp;|&nbsp; Controlled Document</div>
                    </td>
                    <td class="footer-right">
                        <div>Generated By: <strong>{{ $footer['generated_by'] ?? 'System' }}</strong></div>
                        <div class="footer-meta">Generated On: {{ $footer['generated_at'] ?? '-' }}</div>
                    </td>
                </tr>
            </table>
        </div>
    </footer>

    <div class="page-wrap">

        {{-- header: first page only --}}
        <div class="company-box">
            <div class="company-name">{{ $header['company_name'] }}</div>
        </div>
        <div class="report-banner">{{ $header['report_title'] }}</div>

        <table class="meta-table">
            <tr>
                <td><strong>Document Number:</strong> {{ $header['document_number'] ?? '-' }}</td>
                <td><strong>Document Type:</strong> {{ $header['document_type'] ?? '-' }}</td>
            </tr>
        </table>

        {{-- report content --}}
        <div class="report-content">

            @foreach($tabs ?? [] as $tab)
                @php
                    $tabTitle = $tab['tab_title'] ?? '-';
                @endphp

                {{-- tab title --}}
                <div class="section-heading">{{ $tabTitle }}</div>

                @foreach($tab['sections'] ?? [] as $section)
                    @if(!empty($section['fields']))
                        <div class="section">
                            {{-- skip heading when same as tab title --}}
                            @php
                                $sectionTitle = trim($section['title'] ?? '');
                            @endphp

                            @if($sectionTitle !== '' && strcasecmp($sectionTitle, trim($tabTitle)) !== 0)
                                <div class="section-heading">{{ $sectionTitle }}</div>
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
                                                                            <a href="{{ $attachmentUrl }}" target="_blank"
                                                                                class="attachment-link">{{ $attachmentName }}</a>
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

                {{-- remarks (pass / fail) above comments --}}
                @if($tabTitle === 'General Information' && !empty($remarksRow))
                    @php
                        $remarksValue = $remarksRow['value'] ?? '-';
                        $remarksClass = match (strtolower(trim((string) $remarksValue))) {
                            'pass' => 'remarks-pass',
                            'fail' => 'remarks-fail',
                            default => '',
                        };
                    @endphp

                    <div class="review-row-section">
                        <table class="review-row-table">
                            <tbody>
                                <tr>
                                    <td class="review-label">{{ $remarksRow['label'] ?? 'Remarks' }}</td>
                                    <td class="review-value" colspan="3">
                                        <span class="{{ $remarksClass }}">{{ strtoupper($remarksValue) }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif

                {{-- comments and attachment before calibration grids --}}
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
                                    <td class="review-label">{{ $comment['label'] ?? 'Comments' }}</td>
                                    <td class="review-value">
                                        {{ is_scalar($commentValue) && $commentValue !== '' ? $commentValue : '-' }}
                                    </td>
                                    <td class="review-label">{{ $attachment['label'] ?? 'Attachment' }}</td>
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
                                                            <a href="{{ $fileUrl }}" target="_blank" class="attachment-link">{{ $fileName }}</a>
                                                        @else
                                                            {{ $fileName }}
                                                        @endif
                                                    </div>
                                                @elseif(is_scalar($file))
                                                    <div class="attachment-item">{{ $file }}</div>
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

                {{-- calibration grids --}}
                @if($tabTitle === 'General Information')

                    {{-- calibration results --}}
                    @if(isset($grids['calibrationResults']))
                        @php
                            $rows = $grids['calibrationResults']['rows'] ?? [];
                        @endphp

                        <div class="section grid-section">
                            <div class="grid-title">Calibration Results</div>

                            @if(!empty($rows))
                                @php
                                    /* columns from first row, grouped like the form */
                                    $masterReadingColumns = [];
                                    $unitReadingColumns = [];
                                    $errorColumns = [];

                                    foreach (($rows[0] ?? []) as $key => $field) {
                                        if ($key === 'row_id') {
                                            continue;
                                        }

                                        $group = $field['group'] ?? null;
                                        $column = ['key' => $key, 'label' => $field['label'] ?? $key];

                                        if ($group === 'Master Instrument Readings in') {
                                            $masterReadingColumns[] = $column;
                                        } elseif ($group === 'Unit Under Calibration Readings in') {
                                            $unitReadingColumns[] = $column;
                                        } elseif ($group === 'Error in') {
                                            $errorColumns[] = $column;
                                        }
                                    }

                                    $allColumns = array_merge($masterReadingColumns, $unitReadingColumns, $errorColumns);

                                    /* symbol (unit) of a column, taken from its first filled value e.g. "10 kg/cm²" */
                                    $symbolOf = function ($key) use ($rows) {
                                        foreach ($rows as $gridRow) {
                                            $cell = $gridRow[$key] ?? null;
                                            $cellText = is_array($cell) ? ($cell['value'] ?? null) : $cell;

                                            /* only values that start with a number carry a symbol (NA, text are skipped) */
                                            if (is_scalar($cellText) && preg_match('/^\s*[-+]?\d+(?:[.,]\d+)?\s*(.+)$/u', (string) $cellText, $match)) {
                                                return trim($match[1]);
                                            }
                                        }

                                        return null;
                                    };
                                @endphp

                                <table class="grid-table">
                                    <thead>
                                        <tr>
                                            <th class="grid-number" rowspan="2">Sr. No.</th>

                                            @if(!empty($masterReadingColumns))
                                                <th colspan="{{ count($masterReadingColumns) }}">Master Instrument Readings in</th>
                                            @endif

                                            @if(!empty($unitReadingColumns))
                                                <th colspan="{{ count($unitReadingColumns) }}">Unit Under Calibration Readings in</th>
                                            @endif

                                            @foreach($errorColumns as $errorIndex => $errorColumn)
                                                @php $errorSymbol = $symbolOf($errorColumn['key']); @endphp
                                                <th rowspan="2">
                                                    {{ $errorSymbol ? 'Error in ' . $errorSymbol : $errorColumn['label'] }}
                                                </th>
                                            @endforeach
                                        </tr>

                                        {{-- symbols under each reading group --}}
                                        <tr>
                                            @foreach($masterReadingColumns as $symbolIndex => $symbolColumn)
                                                @php $symbol = $symbolOf($symbolColumn['key']); @endphp
                                                <th>
                                                    @if(count($masterReadingColumns) > 1)Symbol {{ $symbolIndex + 1 }}<br>@endif
                                                    {{ $symbol ?: '-' }}
                                                </th>
                                            @endforeach

                                            @foreach($unitReadingColumns as $symbolIndex => $symbolColumn)
                                                @php $symbol = $symbolOf($symbolColumn['key']); @endphp
                                                <th>
                                                    @if(count($unitReadingColumns) > 1)Symbol {{ $symbolIndex + 1 }}<br>@endif
                                                    {{ $symbol ?: '-' }}
                                                </th>
                                            @endforeach
                                        </tr>
                                    </thead>

                                    <tbody>
                                        @foreach($rows as $rowIndex => $row)
                                            <tr>
                                                <td class="grid-number">{{ $rowIndex + 1 }}</td>

                                                @foreach($allColumns as $column)
                                                    <td class="grid-value">{{ $cellValue($row, $column['key']) }}</td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                <div class="empty-grid">No records available.</div>
                            @endif
                        </div>
                    @endif

                    {{-- master instruments details --}}
                    @if(isset($grids['masterInstrumentsDetails']))
                        @php
                            $rows = $grids['masterInstrumentsDetails']['rows'] ?? [];
                        @endphp

                        <div class="section grid-section">
                            <div class="grid-title">Master Instruments Details</div>

                            @if(!empty($rows))
                                @php
                                    $columns = [];
                                    foreach (($rows[0] ?? []) as $key => $field) {
                                        if ($key === 'row_id') {
                                            continue;
                                        }
                                        $columns[] = ['key' => $key, 'label' => $field['label'] ?? $key];
                                    }
                                @endphp

                                <table class="grid-table">
                                    <thead>
                                        <tr>
                                            <th class="grid-number">Sr. No.</th>
                                            @foreach($columns as $column)
                                                <th>{{ $column['label'] }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>

                                    <tbody>
                                        @foreach($rows as $rowIndex => $row)
                                            <tr>
                                                <td class="grid-number">{{ $rowIndex + 1 }}</td>
                                                @foreach($columns as $column)
                                                    <td class="grid-value">{{ $cellValue($row, $column['key']) }}</td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                <div class="empty-grid">No records available.</div>
                            @endif
                        </div>
                    @endif

                    {{-- monthly calibration --}}
                    @if(!empty($monthlyCalibration))
                        <div class="section grid-section">
                            <div class="grid-title">Monthly Calibration</div>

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
                                            <td class="grid-value">{{ $month }}</td>
                                            <td class="grid-value">{{ $schedulerDate ?: '-' }}</td>
                                            <td class="grid-value">{{ $calibrationDate ?: '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                @endif

                {{-- HOD and QA review rows after grids --}}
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
                                        <td class="review-label">{{ $comment['label'] ?? 'Comments' }}</td>
                                        <td class="review-value">
                                            {{ is_scalar($commentValue) && $commentValue !== '' ? $commentValue : '-' }}
                                        </td>
                                        <td class="review-label">{{ $attachment['label'] ?? 'Attachment' }}</td>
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
                                                                <a href="{{ $fileUrl }}" target="_blank" class="attachment-link">{{ $fileName }}</a>
                                                            @else
                                                                {{ $fileName }}
                                                            @endif
                                                        </div>
                                                    @elseif(is_scalar($file))
                                                        <div class="attachment-item">{{ $file }}</div>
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

    </div>{{-- /page-wrap --}}

    {{-- electronic signature history --}}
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
                @forelse ($esign_history ?? [] as $index => $esign)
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
                        <td colspan="7" class="empty-message">
                            No electronic signature history available.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</body>

</html>