<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $header['report_title'] ?? 'Calibration Planner' }}</title>
    <style>
        {!! file_get_contents(resource_path('views/Reports/CSS/CalibrationReport.css')) !!}
    </style>
</head>
<body class="calibration-planner">

{{-- Report title --}}
<div class="report-title">
    {{ $header['report_title'] ?? 'CALIBRATION PLANNER' }}
</div>

{{-- General information --}}
<div class="section-title">General Information</div>
<table class="details-table">
    @forelse (array_chunk($general_fields ?? [], 2) as $row)
        <tr>
            @foreach ($row as $field)
                <th>{{ $field['label'] }}</th>
                <td>{{ $field['value'] }}</td>
            @endforeach
            @if (count($row) === 1)
                <th></th>
                <td></td>
            @endif
        </tr>
    @empty
        <tr>
            <td colspan="4" class="empty-message">
                No general information available.
            </td>
        </tr>
    @endforelse
</table>

{{-- Calibration information --}}
<div class="section-title">Calibration Information</div>
<table class="details-table">
    @forelse (array_chunk($calibration_fields ?? [], 2) as $row)
        <tr>
            @foreach ($row as $field)
                <th>{{ $field['label'] }}</th>
                <td>{{ $field['value'] }}</td>
            @endforeach
            @if (count($row) === 1)
                <th></th>
                <td></td>
            @endif
        </tr>
    @empty
        <tr>
            <td colspan="4" class="empty-message">
                No calibration information available.
            </td>
        </tr>
    @endforelse
</table>

{{-- Instrument calibration planner --}}
<div class="section-title">Instrument Calibration Planner</div>
<table class="instrument-table">
    <thead>
        <tr>
            <th class="serial">Sr. No.</th>
            <th class="instrument-name">Instrument Name</th>
            <th class="instrument-name">Equipment Name</th>
            <th class="instrument-id">Instrument ID No.</th>
            <th class="make">Make</th>
            <th class="model">Sr. No. / Model No.</th>
            <th class="location">Location</th>
            <th class="least-count">Least Count</th>
            <th class="accuracy">Accuracy</th>
            <th class="instrument-range">Instrument Range</th>
            <th class="operating-range">Operating Range</th>
            <th class="test-points">Calibration Test Points</th>
            <th class="category">Category</th>
            <th class="planned-date">Planned Date</th>
            <th class="done-date">Calibration Done On</th>
            <th class="next-planned-date">Next Planned Date</th>
            <th class="next-done-date">Next Calibration Done On</th>
            <th class="remarks">Remarks</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($grid_records ?? [] as $index => $grid)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $grid['instrument_name'] }}</td>
                <td>{{ $grid['equipment_name'] }}</td>
                <td>{{ $grid['instrument_id'] }}</td>
                <td>{{ $grid['make'] }}</td>
                <td>{{ $grid['model'] }}</td>
                <td>{{ $grid['location'] }}</td>
                <td>{{ $grid['least_count'] }}</td>
                <td>{{ $grid['accuracy'] }}</td>
                <td>{{ $grid['instrument_range'] }}</td>
                <td>{{ $grid['operating_range'] }}</td>
                <td>{{ $grid['test_points'] }}</td>
                <td>{{ $grid['category'] }}</td>
                <td class="{{ is_scalar(($grid['planned_date'] ?? null)) && !in_array(trim((string) ($grid['planned_date'] ?? null)), ['', '-'], true) ? 'date-planned' : '' }}">{{ $grid['planned_date'] }}</td>
                <td class="{{ is_scalar(($grid['done_date'] ?? null)) && !in_array(trim((string) ($grid['done_date'] ?? null)), ['', '-'], true) ? 'date-executed' : '' }}">{{ $grid['done_date'] }}</td>
                <td class="{{ is_scalar(($grid['next_planned_date'] ?? null)) && !in_array(trim((string) ($grid['next_planned_date'] ?? null)), ['', '-'], true) ? 'date-planned' : '' }}">{{ $grid['next_planned_date'] }}</td>
                <td class="{{ is_scalar(($grid['next_done_date'] ?? null)) && !in_array(trim((string) ($grid['next_done_date'] ?? null)), ['', '-'], true) ? 'date-executed' : '' }}">{{ $grid['next_done_date'] }}</td>
                <td>{{ $grid['remark'] }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="18" class="empty-message">
                    No instrument records available.
                </td>
            </tr>
        @endforelse
    </tbody>
</table>

{{-- Review comments and attachments --}}
@foreach ($review_groups ?? [] as $fields)
    <table class="review-table">
        <tbody>
            @foreach (array_chunk($fields, 2) as $row)
                <tr>
                    @foreach ($row as $field)
                        <th>{{ $field['label'] }}</th>
                        <td>
                            @if (is_array($field['attachments'] ?? null))
                                @forelse ($field['attachments'] as $attachment)
                                    @if (!empty($attachment['url']))
                                        <a
                                            class="attachment-link"
                                            href="{{ $attachment['url'] }}"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            {{ $attachment['name'] }}
                                        </a>
                                    @else
                                        {{ $attachment['name'] }}
                                    @endif
                                    @if (!$loop->last), @endif
                                @empty
                                    -
                                @endforelse
                            @else
                                {{ $field['value'] ?? '-' }}
                            @endif
                        </td>
                    @endforeach
                    @if (count($row) === 1)
                        <th></th>
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
@endforeach

{{-- Electronic signature history --}}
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
                <td>
                    <span class="esign-status">
                        {{ $esign['user_name'] }}
                    </span>
                </td>
                <td>{{ $esign['activity_name'] }}</td>
                <td>{{ $esign['performed_at'] }}</td>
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

</body>
</html>
