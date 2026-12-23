<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Preventive Planner' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/PreventivePlanner.css')) !!}
    </style>
</head>
<body>
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Preventive Maintenance Planner' }}
        </div>
        
        {{-- Report tabs --}}
        @foreach($tabs ?? [] as $tab)
            @php
                $tabTitle = $tab['tab_title'] ?? '-';
            @endphp
            <div class="section-heading">{{ $tabTitle }}</div>
            @foreach($tab['sections'] ?? [] as $section)
                @php
                    $sectionType = $section['type'] ?? 'fields';
                    $sectionTitle = $section['title'] ?? null;
                @endphp
                {{-- Maintenance planner --}}
                @if($sectionType === 'planner')
                    @if(!empty($section['tables']))
                        @php
                            $plannerMonths = $section['months'] ?? [];
                            /* Calculate dynamic column widths */
                            $srWidth = 3;
                            $nameWidth = 14;
                            $codeWidth = 8;
                            $locationWidth = 7;
                            $labelWidth = 7;
                            $remarkWidth = 7;
                            $fixedWidth = $srWidth + $nameWidth + $codeWidth + $locationWidth + $labelWidth + $remarkWidth;
                            $monthWidth = round((100 - $fixedWidth) / max(count($plannerMonths), 1), 3);
                        @endphp
                        @foreach($section['tables'] as $tableIndex => $table)
                            <div class="planner-chunk">
                                @if($tableIndex === 0)
                                    <div class="section-heading">{{ $sectionTitle }}</div>
                                @endif
                                <div class="planner-caption">
                                    Preventive Maintenance Planner
                                    @if(!empty($section['year']))
                                        &nbsp;|&nbsp; For the Year {{ $section['year'] }}
                                    @endif
                                    &nbsp;|&nbsp; Total Equipment {{ $section['total'] }}
                                </div>
                                <table class="planner-table">
                                    <thead>
                                        <tr>
                                            <th style="width: {{ $srWidth }}%">Sr. No.</th>
                                            <th style="width: {{ $nameWidth }}%">Equipment Name</th>
                                            <th style="width: {{ $codeWidth }}%">Equipment ID</th>
                                            <th style="width: {{ $locationWidth }}%">Location</th>
                                            <th style="width: {{ $labelWidth }}%">Calibration Dates</th>
                                            @foreach($plannerMonths as $month)
                                                <th class="month-head" style="width: {{ $monthWidth }}%">
                                                    {{ $month['name'] }}
                                                </th>
                                            @endforeach
                                            <th style="width: {{ $remarkWidth }}%">Remark</th>
                                        </tr>
                                    </thead>
                                    {{-- Equipment schedule --}}
                                    @foreach($table['equipment'] ?? [] as $equipmentKey => $equipment)
                                        <tbody>
                                            <tr>
                                                <td class="info-cell" rowspan="3">
                                                    {{ str_pad($equipmentKey + 1, 2, '0', STR_PAD_LEFT) }}
                                                </td>
                                                <td class="info-cell left" rowspan="3">
                                                    {{ ($equipment['name'] ?? null) ?: '-' }}
                                                </td>
                                                <td class="info-cell left" rowspan="3">
                                                    {{ ($equipment['code'] ?? null) ?: '-' }}
                                                </td>
                                                <td class="info-cell left" rowspan="3">
                                                    {{ ($equipment['location'] ?? null) ?: '-' }}
                                                </td>
                                                <td class="label-cell label-planned">Planned</td>
                                                @foreach($plannerMonths as $month)
                                                    @php
                                                        $plannedDate = $equipment['planned'][$month['key']] ?? null;
                                                    @endphp
                                                    <td class="date-planned {{ $plannedDate ? 'has-value' : '' }}">
                                                        {!! $plannedDate ? e($plannedDate) : '&nbsp;' !!}
                                                    </td>
                                                @endforeach
                                                <td class="info-cell left" rowspan="3">
                                                    {{ ($equipment['remark'] ?? null) ?: '-' }}
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="label-cell label-executed">Executed</td>
                                                @foreach($plannerMonths as $month)
                                                    @php
                                                        $executedDate = $equipment['executed'][$month['key']] ?? null;
                                                    @endphp
                                                    <td class="date-executed {{ $executedDate ? 'has-value' : '' }}">
                                                        {!! $executedDate ? e($executedDate) : '&nbsp;' !!}
                                                    </td>
                                                @endforeach
                                            </tr>
                                            <tr>
                                                <td class="label-cell label-frequency">Frequency</td>
                                                @foreach($plannerMonths as $month)
                                                    @php
                                                        $frequencyValue = $equipment['frequency'][$month['key']] ?? null;
                                                    @endphp
                                                    <td class="date-frequency {{ $frequencyValue ? 'has-value' : '' }}">
                                                        {!! $frequencyValue ? e($frequencyValue) : '&nbsp;' !!}
                                                    </td>
                                                @endforeach
                                            </tr>
                                        </tbody>
                                    @endforeach
                                </table>
                            </div>
                        @endforeach
                    @else
                        <div class="section">
                            <div class="section-heading">{{ $sectionTitle }}</div>
                            <div class="empty-grid">No records available.</div>
                        </div>
                    @endif
                {{-- Department review groups --}}
                @elseif($sectionType === 'review_groups')
                    @foreach($section['groups'] ?? [] as $group)
                        <table class="data-table review-group">
                            <tbody>
                                @foreach($group as $row)
                                    <tr>
                                        @foreach($row as $field)
                                            @php
                                                $value = $field['value'] ?? null;
                                                $isAttachment = str_contains(strtolower((string) ($field['key'] ?? '')), 'attachment')
                                                    || str_contains(strtolower((string) ($field['label'] ?? '')), 'attachment');
                                            @endphp
                                            <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                            <td class="field-value" @if(count($row) === 1) colspan="3" @endif>
                                                @if($isAttachment && is_array($value) && !empty($value))
                                                    @foreach($value as $attachment)
                                                        <div class="attachment-item">
                                                            @if(!empty($attachment['url']))
                                                                <a href="{{ $attachment['url'] }}" target="_blank" class="attachment-link">
                                                                    {{ $attachment['name'] ?? 'Attachment' }}
                                                                </a>
                                                            @else
                                                                {{ $attachment['name'] ?? 'Attachment' }}
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                @elseif(is_array($value))
                                                    -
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
                {{-- Field sections --}}
                @elseif(!empty($section['fields']))
                    <div class="section">
                        @if(!empty($sectionTitle) && strcasecmp(trim($sectionTitle), trim($tabTitle)) !== 0)
                            <div class="section-heading">{{ $sectionTitle }}</div>
                        @endif
                        <table class="data-table">
                            <tbody>
                                @foreach(array_chunk($section['fields'], 2) as $fieldPair)
                                    <tr>
                                        @foreach($fieldPair as $field)
                                            @php
                                                $value = $field['value'] ?? null;
                                                $isAttachment = str_contains(strtolower((string) ($field['key'] ?? '')), 'attachment')
                                                    || str_contains(strtolower((string) ($field['label'] ?? '')), 'attachment');
                                            @endphp
                                            <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                            <td class="field-value">
                                                @if($isAttachment && is_array($value) && !empty($value))
                                                    @foreach($value as $attachment)
                                                        <div class="attachment-item">
                                                            @if(!empty($attachment['url']))
                                                                <a href="{{ $attachment['url'] }}" target="_blank" class="attachment-link">
                                                                    {{ $attachment['name'] ?? 'Attachment' }}
                                                                </a>
                                                            @else
                                                                {{ $attachment['name'] ?? 'Attachment' }}
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                @elseif(is_array($value))
                                                    -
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
                            <td colspan="4" class="empty-message">No electronic signature history available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
