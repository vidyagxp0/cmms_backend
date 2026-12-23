<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Calibration Addendum' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/CalibrationReport.css')) !!}
    </style>
</head>
<body class="calibration-planner">
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Field Instrument Calibration Addendum' }}
        </div>
        {{-- Report content --}}
        <div class="report-content">
            @foreach($tabs ?? [] as $tab)
                @php
                    $tabTitle = $tab['tab_title'] ?? '-';
                @endphp
                @if(strcasecmp(trim($tabTitle), 'General Information') !== 0)
                    <div class="section-heading">{{ $tabTitle }}</div>
                @endif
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
                                                    <td data-column="{{ $column['key'] }}" data-has-value="{{ is_scalar(($row[$column['key']] ?? null)) && !in_array(trim((string) ($row[$column['key']] ?? null)), ['', '-'], true) ? 1 : 0 }}">{{ $row[$column['key']] ?? '-' }}</td>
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
