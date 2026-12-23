<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Unplanned Preventive Maintenance' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/PreventivePlanner.css')) !!}
        @page { size: A4 portrait; }
    </style>
</head>

<body class="maintenance-report">

    <div class="page-wrap">
        
        <div class="report-banner">{{ $header['report_title'] ?? 'Unplanned Preventive Maintenance Report' }}</div>

        @foreach($sections ?? [] as $section)
            {{-- checklist: Sr. No. + one column per checklist column --}}
            @if(($section['type'] ?? 'fields') === 'checklist')
                <div class="grid-section">
                    <div class="section-heading">{{ $section['title'] }}</div>
                    <table class="grid-table checklist-table">
                        <thead>
                            <tr>
                                @if($section['show_sr'])
                                    <th style="width:{{ $section['sr_width'] }}%">Sr. No.</th>
                                @endif
                                @foreach($section['columns'] as $column)
                                    <th style="width:{{ $column['width'] }}%">{{ $column['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($section['rows'] as $rowIndex => $row)
                                <tr>
                                    @if($section['show_sr'])
                                        <td class="sr-cell">{{ $rowIndex + 1 }}</td>
                                    @endif
                                    @foreach($section['columns'] as $column)
                                        <td>{!! nl2br(e($row[$column['label']] ?? '-')) !!}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

            {{-- field tables: label | value | label | value (heading only when the section has a title) --}}
            @else
                <div class="section">
                    @if(!empty($section['title']))
                        <div class="section-heading">{{ $section['title'] }}</div>
                    @endif
                    <table class="data-table">
                        <tbody>
                            @foreach(array_chunk($section['fields'], 2) as $fieldPair)
                                <tr>
                                    @foreach($fieldPair as $field)
                                        @php
                                            $value = $field['value'] ?? null;
                                            $isAttachment = str_contains(strtolower((string) ($field['key'] ?? '')), 'attachment');
                                        @endphp
                                        <td class="field-name">{{ $field['label'] ?? '-' }}</td>
                                        <td class="field-value">
                                            @if($isAttachment)
                                                @forelse((array) $value as $attachment)
                                                    <div class="attachment-item">
                                                        {{-- opens the file in a new tab --}}
                                                        @if(!empty($attachment['url']))
                                                            <a class="attachment-link" href="{{ $attachment['url'] }}" target="_blank" rel="noopener">{{ $attachment['name'] }}</a>
                                                        @else
                                                            {{ $attachment['name'] }}
                                                        @endif
                                                    </div>
                                                @empty
                                                    -
                                                @endforelse
                                            @else
                                                {{ $value }}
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
                    @forelse ($esign_history ?? [] as $index => $esign)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td><span class="esign-status">{{ $esign['user_name'] ?? '-' }}</span></td>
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
