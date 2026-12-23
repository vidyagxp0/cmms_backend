<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Preventive Maintenance Report' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/PreventivePlanner.css')) !!}
        @page { size: A4 portrait; }
    </style>
</head>

<body class="maintenance-report">
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Preventive Maintenance Report' }}
        </div>

        {{-- Report sections --}}
        @foreach($sections ?? [] as $section)
            @if(($section['type'] ?? 'fields') === 'checklist')
                {{-- Checklist section --}}
                <div class="grid-section">
                    <div class="section-heading">
                        {{ $section['title'] ?? 'Checklist' }}
                    </div>
                    <table class="grid-table checklist-table">
                        <thead>
                            <tr>
                                @if($section['show_sr'] ?? true)
                                    <th style="width: {{ $section['sr_width'] ?? 4 }}%;">Sr. No.</th>
                                @endif
                                @foreach($section['columns'] ?? [] as $column)
                                    <th style="width: {{ $column['width'] }}%;">
                                        {{ $column['label'] }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($section['rows'] ?? [] as $rowIndex => $row)
                                <tr>
                                    @if($section['show_sr'] ?? true)
                                        <td class="sr-cell">{{ $rowIndex + 1 }}</td>
                                    @endif
                                    @foreach($section['columns'] ?? [] as $column)
                                        <td>{!! nl2br(e($row[$column['label']] ?? '-')) !!}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif(!empty($section['fields']))
                {{-- Prepare field rows --}}
                @php
                    $fieldRows = [];
                    $pendingFields = [];
                    foreach ($section['fields'] as $field) {
                        $fieldKey = strtolower((string) ($field['key'] ?? ''));
                        $isFullWidth = str_contains($fieldKey, 'selected_department')
                            || $fieldKey === 'short_description'
                            || $fieldKey === 'qa_approval_remark';
                        if ($isFullWidth) {
                            if (!empty($pendingFields)) {
                                $fieldRows[] = $pendingFields;
                                $pendingFields = [];
                            }
                            $fieldRows[] = [$field];
                        } else {
                            $pendingFields[] = $field;
                            if (count($pendingFields) === 2) {
                                $fieldRows[] = $pendingFields;
                                $pendingFields = [];
                            }
                        }
                    }
                    if (!empty($pendingFields)) {
                        $fieldRows[] = $pendingFields;
                    }
                @endphp


                {{-- Field section --}}
                <div class="section">
                    @php
                        $hiddenHeadings = [
                            'engineer department review',
                            'user department review',
                            'qa approval',
                        ];

                        $sectionTitle = trim($section['title'] ?? '');
                    @endphp

                    @if($sectionTitle !== '' && !in_array(strtolower($sectionTitle), $hiddenHeadings, true))
                        <div class="section-heading">{{ $sectionTitle }}</div>
                    @endif
                    <table class="data-table">
                        <colgroup>
                            <col style="width: 24%;">
                            <col style="width: 26%;">
                            <col style="width: 24%;">
                            <col style="width: 26%;">
                        </colgroup>
                        <tbody>
                            @foreach($fieldRows as $fieldPair)
                                <tr>
                                    @foreach($fieldPair as $field)
                                        @php
                                            $value = $field['value'] ?? null;
                                            $fieldKey = strtolower((string) ($field['key'] ?? ''));
                                            $isAttachment = str_contains($fieldKey, 'attachment');
                                            $isSingleField = count($fieldPair) === 1;
                                        @endphp
                                        <td class="field-name">
                                            {{ $field['label'] ?? '-' }}
                                        </td>
                                        <td class="field-value {{ $isSingleField ? 'full-field-value' : '' }}" @if($isSingleField)
                                        colspan="3" @endif>
                                            @if($isAttachment)
                                                @forelse(is_array($value) ? $value : [] as $attachment)
                                                    @if(is_array($attachment))
                                                        <div class="attachment-item">
                                                            @if(!empty($attachment['url']))
                                                                <a class="attachment-link" href="{{ $attachment['url'] }}" target="_blank"
                                                                    rel="noopener">
                                                                    {{ $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment' }}
                                                                </a>
                                                            @else
                                                                {{ $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment' }}
                                                            @endif
                                                        </div>
                                                    @elseif(is_scalar($attachment))
                                                        <div class="attachment-item">
                                                            {{ $attachment }}
                                                        </div>
                                                    @endif
                                                @empty
                                                    -
                                                @endforelse
                                            @elseif(is_array($value))
                                                {{ $value['name'] ?? $value['label'] ?? (!empty($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '-') }}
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
    </div>
</body>

</html>
