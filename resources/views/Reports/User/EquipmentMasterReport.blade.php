<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $header['report_title'] ?? 'Equipment Master Report' }} - {{ $instrument['id_no'] ?? ($instrument['id'] ?? '') }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/MasterReport.css')) !!}
    </style>
</head>
<body>
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Equipment Master' }}
        </div>

        {{-- Report sections --}}
        @foreach($sections ?? [] as $section)
            @php
                $sectionType = $section['type'] ?? 'fields';
                $sectionTitle = $section['title'] ?? null;
                $fullWidth = $section['full_width'] ?? false;
            @endphp

            {{-- Field section --}}
            @if($sectionType === 'fields')
                <div class="section">
                    @if(!empty($sectionTitle))
                        <div class="section-heading">{{ $sectionTitle }}</div>
                    @endif

                    <table class="data-table {{ $fullWidth ? 'full-width-table' : '' }}">
                        <tbody>
                            @if($fullWidth)
                                {{-- Full-width review fields --}}
                                @foreach($section['fields'] ?? [] as $field)
                                    <tr>
                                        <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                        <td class="field-value">{{ $field['value'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            @else
                                {{-- Standard field pairs --}}
                                @foreach(array_chunk($section['fields'] ?? [], 2) as $fieldPair)
                                    <tr>
                                        @foreach($fieldPair as $field)
                                            <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                            <td class="field-value">{{ $field['value'] ?? '-' }}</td>
                                        @endforeach

                                        @if(count($fieldPair) === 1)
                                            <td class="field-name"></td>
                                            <td class="field-value"></td>
                                        @endif
                                    </tr>
                                @endforeach
                            @endif
                        </tbody>
                    </table>
                </div>

            {{-- Checklist section --}}
            @elseif($sectionType === 'checklist')
                @php
                    $checklist = $section['checklist'] ?? [];
                    $checklistRows = $checklist['rows'] ?? [];
                    $questionHeaders = $checklist['question_headers'] ?? [];
                    $dataHeaders = $checklist['data_headers'] ?? [];
                    $showSerial = $checklist['include_serial_number'] ?? true;
                    $showFrequency = $checklist['show_frequency'] ?? false;

                    /* Calculate dynamic column widths */
                    $srWidth = $showSerial ? 5 : 0;
                    $frequencyWidth = $showFrequency ? 9 : 0;
                    $questionWeight = 2;
                    $dataWeight = 1.2;
                    $totalWeight = max(
                        (count($questionHeaders) * $questionWeight) +
                        (count($dataHeaders) * $dataWeight),
                        1
                    );
                    $remainingWidth = 100 - $srWidth - $frequencyWidth;
                    $questionWidth = round($remainingWidth * $questionWeight / $totalWeight, 2);
                    $dataWidth = round($remainingWidth * $dataWeight / $totalWeight, 2);
                @endphp

                <div class="section">
                    <div class="section-heading">{{ $sectionTitle ?: 'Checklist' }}</div>

                    @if(count($checklistRows) === 0)
                        <div class="empty-grid">No checklist configured.</div>
                    @else
                        <table class="grid-table">
                            <thead>
                                <tr>
                                    @if($showSerial)
                                        <th style="width: {{ $srWidth }}%">Sr. No.</th>
                                    @endif

                                    @foreach($questionHeaders as $columnHeader)
                                        <th style="width: {{ $questionWidth }}%">{{ $columnHeader }}</th>
                                    @endforeach

                                    @foreach($dataHeaders as $columnHeader)
                                        <th style="width: {{ $dataWidth }}%">{{ $columnHeader }}</th>
                                    @endforeach

                                    @if($showFrequency)
                                        <th style="width: {{ $frequencyWidth }}%">Frequency</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($checklistRows as $rowIndex => $row)
                                    <tr>
                                        @if($showSerial)
                                            <td>{{ $rowIndex + 1 }}</td>
                                        @endif

                                        @foreach(($row['questions'] ?? []) as $text)
                                            <td class="left">{{ $text }}</td>
                                        @endforeach

                                        @foreach(($row['cells'] ?? []) as $text)
                                            <td>{{ $text }}</td>
                                        @endforeach

                                        @if($showFrequency)
                                            <td>{{ $row['frequency'] ?? '-' }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="grid-legend">* Required field</div>
                    @endif
                </div>

            {{-- Notes section --}}
            @elseif($sectionType === 'notes')
                <div class="section">
                    <div class="section-heading">{{ $sectionTitle ?: 'Notes' }}</div>

                    <table class="data-table">
                        <tbody>
                            @foreach(($section['items'] ?? []) as $noteIndex => $item)
                                <tr>
                                    @if($section['include_serial_number'] ?? true)
                                        <td class="field-name" style="width: 5%; text-align: center;">
                                            {{ $noteIndex + 1 }}
                                        </td>
                                    @endif

                                    <td style="background: #ffffff;">{{ $item }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

            {{-- Activity history section --}}
            @elseif($sectionType === 'activity')
                <div class="section">
                    <div class="section-heading">
                        {{ $sectionTitle ?: 'Activity History' }}
                    </div>

                    @if(empty($section['rows']))
                        <div class="empty-grid">
                            No activity history available.
                        </div>
                    @else
                        <table class="activity-table">
                            <thead>
                                <tr>
                                    <th style="width: 10%;">Sr. No.</th>
                                    <th style="width: 34%;">Activity</th>
                                    <th style="width: 33%;">Performed By</th>
                                    <th style="width: 23%;">Performed On</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($section['rows'] as $index => $activity)
                                    <tr>
                                        <td>{{ $index + 1 }}</td>
                                        <td>{{ $activity['activity'] ?? '-' }}</td>
                                        <td>{{ $activity['performed_by'] ?? '-' }}</td>
                                        <td>{{ $activity['performed_at'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            @endif
        @endforeach
    </div>
</body>
</html>
