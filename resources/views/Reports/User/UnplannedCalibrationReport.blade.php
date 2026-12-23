<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Unplanned Calibration Planner' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/CalibrationReport.css')) !!}
    </style>
</head>
<body class="calibration-planner">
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
                                                @php $displayValue = $cellValue($row, $key); @endphp
                                                <td class="grid-value" data-column="{{ $key }}" data-has-value="{{ is_scalar($displayValue) && !in_array(trim((string) $displayValue), ['', '-'], true) ? 1 : 0 }}">{{ $displayValue }}</td>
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
