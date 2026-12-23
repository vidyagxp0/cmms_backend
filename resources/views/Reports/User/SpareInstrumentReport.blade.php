<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $header['report_title'] ?? 'Spare Instrument Master Report' }} - {{ $instrument['id_no'] ?? ($instrument['id'] ?? '') }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/MasterReport.css')) !!}
    </style>
</head>
<body>
    <div class="page-wrap">
        {{-- Report title --}}
        <div class="report-banner">
            {{ $header['report_title'] ?? 'Spare Instrument Master' }}
        </div>
        {{-- Report sections --}}
        @foreach($sections ?? [] as $section)
            @php
                $sectionType = $section['type'] ?? 'fields';
                $sectionTitle = $section['title'] ?? null;
            @endphp
            {{-- Field section --}}
            @if($sectionType === 'fields')
                <div class="section">
                    @if(!empty($sectionTitle))
                        <div class="section-heading">{{ $sectionTitle }}</div>
                    @endif
                    <table class="data-table">
                        <tbody>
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
                        </tbody>
                    </table>
                </div>
            @endif
        @endforeach
    </div>
</body>
</html>
