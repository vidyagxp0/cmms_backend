<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Addendum Preventive Maintenance Report' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/PreventivePlanner.css')) !!}
    </style>
</head>

<body class="maintenance-report">
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Addendum Preventive Maintenance Report' }}
        </div>
        {{-- Report content --}}
        @foreach($tabs ?? [] as $tab)
            @foreach($tab['sections'] ?? [] as $section)
                @php
                    $sectionType = $section['type'] ?? 'fields';
                @endphp
                @if(in_array($sectionType, ['grid', 'checklist'], true))
                    <div class="grid-section">
                        <div class="grid-title">
                            {{ $section['title'] ?? 'Preventive Maintenance Checklist' }}
                        </div>
                        @if(!empty($section['rows']) && !empty($section['columns']))
                            @php
                                $includeSerialNumber = $section['include_serial_number'] ?? true;
                            @endphp
                            <table class="grid-table {{ $sectionType === 'checklist' ? 'checklist-table' : '' }}">
                                <thead>
                                    <tr>
                                        @if($includeSerialNumber)
                                            <th style="width: {{ $section['sr_width'] ?? 4 }}%">Sr. No.</th>
                                        @endif
                                        @foreach($section['columns'] as $column)
                                            <th style="width: {{ $column['width'] ?? 8 }}%">
                                                {{ $column['label'] ?? '-' }}
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($section['rows'] as $rowIndex => $row)
                                        <tr>
                                            @if($includeSerialNumber)
                                                <td class="sr-cell">{{ $rowIndex + 1 }}</td>
                                            @endif
                                            @foreach($section['columns'] as $column)
                                                <td
                                                    class="{{ $sectionType === 'checklist' ? (($column['key'] ?? '') === 'question' ? 'checklist-question' : 'checklist-value') : '' }}">
                                                    {{ $row[$column['key']] ?? '-' }}
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <div class="empty-grid">No records available.</div>
                        @endif
                    </div>
                @elseif(!empty($section['fields']))
                    <div class="section">
                        @if(!empty($section['title']))
                            <div class="section-heading">{{ $section['title'] }}</div>
                        @endif

                        {{-- Prepare field rows, split into separate tables per approval group --}}
                        @php
                            // Detect which approval group a field belongs to (user / hod / qa)
                            $detectGroup = function ($field) {
                                $text = strtolower(
                                    (string) ($field['key'] ?? '') . ' ' . (string) ($field['label'] ?? '')
                                );

                                if (preg_match('/(^|[^a-z])qa([^a-z]|$)/', $text)) {
                                    return 'qa';
                                }

                                if (preg_match('/(^|[^a-z])hod([^a-z]|$)/', $text)) {
                                    return 'hod';
                                }

                                if (
                                    str_contains($text, 'user department')
                                    || str_contains($text, 'user_department')
                                    || str_contains($text, 'reviewed by')
                                    || preg_match('/select(ed)?[\s_]*(user)?[\s_]*department/', $text)
                                ) {
                                    return 'user';
                                }

                                return null;
                            };

                            $tableChunks = [];
                            $currentRows = [];
                            $pendingFields = [];
                            $currentGroup = null;

                            foreach ($section['fields'] as $field) {
                                $group = $detectGroup($field);

                                // Group changed -> close current table and start a new one
                                if ($group !== null && $currentGroup !== null && $group !== $currentGroup) {
                                    if (!empty($pendingFields)) {
                                        $currentRows[] = $pendingFields;
                                        $pendingFields = [];
                                    }

                                    if (!empty($currentRows)) {
                                        $tableChunks[] = $currentRows;
                                        $currentRows = [];
                                    }
                                }

                                if ($group !== null) {
                                    $currentGroup = $group;
                                }

                                $fieldKey = strtolower((string) ($field['key'] ?? ''));
                                $isFullWidth = str_contains($fieldKey, 'selected_department')
                                    || $fieldKey === 'short_description'
                                    || $fieldKey === 'qa_approval_remark';

                                if ($isFullWidth) {
                                    if (!empty($pendingFields)) {
                                        $currentRows[] = $pendingFields;
                                        $pendingFields = [];
                                    }
                                    $currentRows[] = [$field];
                                } else {
                                    $pendingFields[] = $field;

                                    if (count($pendingFields) === 2) {
                                        $currentRows[] = $pendingFields;
                                        $pendingFields = [];
                                    }
                                }
                            }

                            if (!empty($pendingFields)) {
                                $currentRows[] = $pendingFields;
                            }

                            if (!empty($currentRows)) {
                                $tableChunks[] = $currentRows;
                            }
                        @endphp

                        @foreach($tableChunks as $fieldRows)
                            <table class="data-table">
                                <colgroup>
                                    <col style="width:24%">
                                    <col style="width:26%">
                                    <col style="width:24%">
                                    <col style="width:26%">
                                </colgroup>
                                <tbody>
                                    @foreach($fieldRows as $fieldPair)
                                        <tr>
                                            @foreach($fieldPair as $field)
                                                @php
                                                    $value = $field['value'] ?? null;
                                                    $key = strtolower((string) ($field['key'] ?? ''));
                                                    $label = strtolower((string) ($field['label'] ?? ''));
                                                    $isAttachment = str_contains($key, 'attachment') || str_contains($label, 'attachment');
                                                @endphp
                                                <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                                <td class="field-value" @if(count($fieldPair) === 1) colspan="3" @endif>
                                                    @if($isAttachment)
                                                        @if(is_array($value) && count($value))
                                                            @foreach($value as $attachment)
                                                                @if(is_array($attachment))
                                                                    @php
                                                                        $attachmentName = $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment';
                                                                        $attachmentUrl = $attachment['url'] ?? null;
                                                                    @endphp
                                                                    <div class="attachment-item">
                                                                        @if($attachmentUrl)
                                                                            <a class="attachment-link" href="{{ $attachmentUrl }}">{{ $attachmentName }}</a>
                                                                        @else
                                                                            {{ $attachmentName }}
                                                                        @endif
                                                                    </div>
                                                                @elseif(is_string($attachment) && $attachment !== '')
                                                                    <div class="attachment-item">{{ $attachment }}</div>
                                                                @endif
                                                            @endforeach
                                                        @else
                                                            {{ is_string($value) && $value !== '' ? $value : '-' }}
                                                        @endif
                                                    @elseif(is_array($value))
                                                        {{ empty($value) ? '-' : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}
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
