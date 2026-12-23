<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $header['report_title'] ?? 'Preventive Addendum Planner' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/PreventivePlanner.css')) !!}
    </style>
</head>
<body>
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Preventive Addendum Planner' }}
        </div>
        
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
                    <table class="data-table field-table">
                        <colgroup>
                            <col style="width: 24%;">
                            <col style="width: 26%;">
                            <col style="width: 24%;">
                            <col style="width: 26%;">
                        </colgroup>
                        <tbody>
                            @foreach(array_chunk($fields, 2) as $fieldPair)
                                <tr>
                                    @foreach($fieldPair as $field)
                                        <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                        <td class="field-value" @if(count($fieldPair) === 1) colspan="3" @endif>
                                            {{ $field['value'] ?? '-' }}
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="empty-grid">No information available.</div>
                @endif
            {{-- Maintenance planner --}}
            @elseif(($section['type'] ?? '') === 'planner')
                <div class="planner-caption">
                    Preventive Maintenance Planner
                    @if(!empty($section['year']))
                        &nbsp;|&nbsp; For the Year {{ $section['year'] }}
                    @endif
                    &nbsp;|&nbsp; Total Equipment {{ count($section['rows'] ?? []) }}
                </div>
                @if(!empty($section['rows']))
                    @php
                        $plannerMonths = $section['months'] ?? [];
                        $monthWidth = round(54 / max(count($plannerMonths), 1), 3);
                    @endphp
                    <div class="planner-chunk">
                        <table class="planner-table">
                            <thead>
                                <tr>
                                    <th style="width: 3%;">Sr. No.</th>
                                    <th style="width: 14%;">Equipment Name</th>
                                    <th style="width: 8%;">Equipment ID</th>
                                    <th style="width: 7%;">Location</th>
                                    <th style="width: 7%;">Calibration Dates</th>
                                    @foreach($plannerMonths as $month)
                                        <th class="month-head" style="width: {{ $monthWidth }}%;">
                                            {{ $month['name'] }}
                                        </th>
                                    @endforeach
                                    <th style="width: 7%;">Remark</th>
                                </tr>
                            </thead>
                            @foreach($section['rows'] as $index => $row)
                                <tbody class="equipment-group">
                                    {{-- Planned date --}}
                                    <tr>
                                        <td class="info-cell" rowspan="3">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</td>
                                        <td rowspan="3" class="info-cell left">
                                            {{ $row['name'] ?? '-' }}
                                        </td>
                                        <td rowspan="3" class="info-cell left">
                                            {{ $row['code'] ?? '-' }}
                                        </td>
                                        <td rowspan="3" class="info-cell left">
                                            {{ $row['location'] ?? '-' }}
                                        </td>
                                        <td class="label-cell label-planned">Planned</td>
                                        @foreach($plannerMonths as $month)
                                            @php $plannedDate = $row['planned'][$month['key']] ?? null; @endphp
                                            <td class="date-planned {{ $plannedDate ? 'has-value' : '' }}">
                                                {!! $plannedDate ? e($plannedDate) : '&nbsp;' !!}
                                            </td>
                                        @endforeach
                                        <td rowspan="3" class="info-cell left">
                                            {{ $row['remark'] ?? '-' }}
                                        </td>
                                    </tr>
                                    {{-- Executed date --}}
                                    <tr>
                                        <td class="label-cell label-executed">Executed</td>
                                        @foreach($plannerMonths as $month)
                                            @php $executedDate = $row['executed'][$month['key']] ?? null; @endphp
                                            <td class="date-executed {{ $executedDate ? 'has-value' : '' }}">
                                                {!! $executedDate ? e($executedDate) : '&nbsp;' !!}
                                            </td>
                                        @endforeach
                                    </tr>
                                    {{-- Maintenance frequency --}}
                                    <tr>
                                        <td class="label-cell label-frequency">Frequency</td>
                                        @foreach($plannerMonths as $month)
                                            @php $frequencyValue = $row['frequency'][$month['key']] ?? null; @endphp
                                            <td class="date-frequency {{ $frequencyValue ? 'has-value' : '' }}">
                                                {!! $frequencyValue ? e($frequencyValue) : '&nbsp;' !!}
                                            </td>
                                        @endforeach
                                    </tr>
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                @else
                    <div class="empty-grid">No equipment records available.</div>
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
                        <th style="width: 17%;">Signed By</th>
                        <th style="width: 18%;">Activity</th>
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
