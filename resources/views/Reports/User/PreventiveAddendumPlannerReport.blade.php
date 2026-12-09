<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $header['report_title'] ?? 'Preventive Addendum Planner' }}</title>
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
            color: #173b66;
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            line-height: 1.35;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        /* Report layout */
        .report-content {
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
        /* Common tables */
        .meta-table, .field-table, .planner-table, .esign-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .meta-table {
            margin-bottom: 10px;
        }
        .meta-table td {
            border: 1px solid #cbd9e8;
            padding: 7px 9px;
            background: #f3f7fb;
            font-size: 8px;
        }
        /* Section headings */
        .section-heading, .section-title {
            background: #eaf1f8;
            color: #1e4268;
            border: 1px solid #d4e0ed;
            border-left: 4px solid #3674a5;
            border-radius: 5px;
            font-size: 10.5px;
            font-weight: 700;
            padding: 8px 10px;
            margin: 12px 0 10px;
            text-transform: uppercase;
            letter-spacing: .4px;
            page-break-after: avoid;
            break-after: avoid;
        }
        /* Field tables */
        .field-table {
            margin-bottom: 10px;
        }
        .field-table td {
            border: 1px solid #d1deeb;
            padding: 7px 8px;
            vertical-align: top;
            overflow-wrap: break-word;
        }
        .field-label {
            width: 17%;
            background: #f1f6fb;
            color: #174477;
            font-weight: bold;
        }
        .field-value {
            width: 33%;
            background: #ffffff;
            color: #243b53;
        }
        /* Planner table */
        .planner-caption {
            background: #f3f7fb;
            border: 1px solid #cbd9e8;
            padding: 7px 9px;
            margin-bottom: 5px;
            color: #174477;
            font-size: 9px;
            font-weight: bold;
            page-break-after: avoid;
            break-after: avoid;
        }
        .planner-table {
            margin-bottom: 10px;
        }
        .planner-table th {
            background: #dce9f6;
            color: #174477;
            border: 1px solid #aebfd2;
            padding: 6px 2px;
            text-align: center;
            font-size: 7px;
            font-weight: bold;
            vertical-align: middle;
            overflow-wrap: break-word;
        }
        .planner-table td {
            border: 1px solid #c7d5e3;
            padding: 5px 2px;
            text-align: center;
            font-size: 7px;
            color: #243b53;
            vertical-align: middle;
            overflow-wrap: break-word;
        }
        .planner-table tbody.equipment-group {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .planner-table tbody.equipment-group:nth-of-type(even) {
            background: #f4f8fc;
        }
        .equipment-name {
            font-weight: bold;
            color: #174477;
            text-align: left !important;
        }
        .equipment-code, .equipment-location, .equipment-remark {
            text-align: left !important;
        }
        .schedule-label {
            background: #f1f6fb;
            color: #174477 !important;
            font-weight: bold;
            text-align: left !important;
            padding-left: 4px !important;
        }
        .month-cell {
            line-height: 1.4;
        }
        .planned-date {
            color: #174477 !important;
        }
        .executed-date {
            color: #27805b !important;
        }
        .frequency-value {
            color: #243b53 !important;
            font-size: 6.5px !important;
        }
        .empty-state {
            text-align: center;
            padding: 14px;
            border: 1px dashed #b9cde0;
            color: #64748b;
            background: #f7fafd;
        }
        /* Electronic signature history */
        .esign-section {
            width: 100%;
            margin: 12px 0 0;
            padding: 0;
        }
        .esign-table {
            margin: 8px 0 12px;
        }
        .esign-table th, .esign-table td {
            border: 1px solid #d3dce7;
            padding: 8px 9px;
            text-align: left;
            vertical-align: middle;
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
    </style>
</head>
<body>
    <div class="report-content">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Preventive Addendum Planner' }}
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
        {{-- Report sections --}}
        @foreach($sections ?? [] as $section)
            {{-- Display applicable section headings --}}
            @if(!in_array($section['title'] ?? '', [
                'Comments & Attachments',
                'HOD / Designee Review',
                'QA Approval Review',
            ], true))
                <div class="section-heading">
                    {{ $section['title'] ?? '-' }}
                </div>
            @endif
            {{-- Field information --}}
            @if(($section['type'] ?? '') === 'fields')
                @php
                    $fields = array_values($section['fields'] ?? []);
                @endphp
                @if(count($fields))
                    <table class="field-table">
                        <tbody>
                            @foreach(array_chunk($fields, 2) as $fieldPair)
                                <tr>
                                    @foreach($fieldPair as $field)
                                        <td class="field-label">{{ $field['label'] ?? '-' }}</td>
                                        <td class="field-value" @if(count($fieldPair) === 1) colspan="3" @endif>
                                            {{ $field['value'] ?? '-' }}
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="empty-state">No information available.</div>
                @endif
            {{-- Maintenance planner --}}
            @elseif(($section['type'] ?? '') === 'planner')
                <div class="planner-caption">
                    Preventive Maintenance Schedule
                    @if(!empty($section['year']))
                        &nbsp; | &nbsp; Year: {{ $section['year'] }}
                    @endif
                    &nbsp; | &nbsp;
                    Total Equipment: {{ count($section['rows'] ?? []) }}
                </div>
                @if(!empty($section['rows']))
                    <table class="planner-table">
                        <thead>
                            <tr>
                                <th style="width: 2.5%;">Sr.</th>
                                <th style="width: 11%;">Equipment Name</th>
                                <th style="width: 8%;">Equipment Code</th>
                                <th style="width: 7%;">Location</th>
                                <th style="width: 7%;">Schedule</th>
                                @foreach($section['months'] ?? [] as $month)
                                    <th style="width: 5%;">
                                        {{ substr($month['name'], 0, 3) }}
                                    </th>
                                @endforeach
                                <th style="width: 4.5%;">Remark</th>
                            </tr>
                        </thead>
                        @foreach($section['rows'] as $index => $row)
                            <tbody class="equipment-group">
                                {{-- Planned date --}}
                                <tr>
                                    <td rowspan="3">{{ $index + 1 }}</td>
                                    <td rowspan="3" class="equipment-name">
                                        {{ $row['name'] ?? '-' }}
                                    </td>
                                    <td rowspan="3" class="equipment-code">
                                        {{ $row['code'] ?? '-' }}
                                    </td>
                                    <td rowspan="3" class="equipment-location">
                                        {{ $row['location'] ?? '-' }}
                                    </td>
                                    <td class="schedule-label">Planned Date</td>
                                    @foreach($section['months'] ?? [] as $month)
                                        <td class="month-cell planned-date">
                                            {{ $row['planned'][$month['key']] ?? '-' }}
                                        </td>
                                    @endforeach
                                    <td rowspan="3" class="equipment-remark">
                                        {{ $row['remark'] ?? '-' }}
                                    </td>
                                </tr>
                                {{-- Executed date --}}
                                <tr>
                                    <td class="schedule-label">Executed</td>
                                    @foreach($section['months'] ?? [] as $month)
                                        <td class="month-cell executed-date">
                                            {{ $row['executed'][$month['key']] ?? '-' }}
                                        </td>
                                    @endforeach
                                </tr>
                                {{-- Maintenance frequency --}}
                                <tr>
                                    <td class="schedule-label">Frequency</td>
                                    @foreach($section['months'] ?? [] as $month)
                                        <td class="month-cell frequency-value">
                                            {{ $row['frequency'][$month['key']] ?? '-' }}
                                        </td>
                                    @endforeach
                                </tr>
                            </tbody>
                        @endforeach
                    </table>
                @else
                    <div class="empty-state">No equipment records available.</div>
                @endif
            @endif
        @endforeach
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
                                <span class="esign-status">{{ $esign['user_name'] ?? '-' }}</span>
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