@php
    $locations = [['name' => $location, 'forecast' => $result]];
    if ($comparedLocation) {
        $locations[] = $comparedLocation;
    }
@endphp

<div class="chart-head">
    <div>
        <h3 id="{{ $headingId }}">{{ $comparedLocation ? 'Hourly weather comparison' : 'Hourly weather details' }}</h3>
        @unless ($comparedLocation)
            <p>{{ $location }}</p>
        @endunless
    </div>
    <span class="table-count">{{ $result['duration'] }} hours</span>
</div>

<div class="table-scroll" role="region" aria-labelledby="{{ $headingId }}" tabindex="0">
    <table class="forecast-table" aria-labelledby="{{ $headingId }}">
        <thead>
            <tr>
                <th scope="col">Hour starts (PHT)</th>
                @if ($comparedLocation)
                    <th scope="col">Municipality</th>
                @endif
                <th scope="col">Rain chance</th>
                <th scope="col">Expected rain</th>
                <th scope="col">Wind gust</th>
                <th scope="col">Feels like at start</th>
                <th scope="col">Exposure</th>
            </tr>
        </thead>
        @foreach ($result['rows'] as $index => $primaryRow)
            <tbody>
                @foreach ($locations as $place)
                    @php($row = $place['forecast']['rows'][$index])
                    <tr>
                        @if ($loop->first)
                            @if ($comparedLocation)
                                <th class="table-time" scope="rowgroup" rowspan="2">{{ $primaryRow['label'] }}</th>
                            @else
                                <th class="table-time" scope="row">{{ $primaryRow['label'] }}</th>
                            @endif
                        @endif
                        @if ($comparedLocation)
                            <th scope="row">{{ $place['name'] }}</th>
                        @endif
                        <td>
                            <div class="rain-meter">
                                <div class="meter-track" aria-hidden="true"><span style="width: {{ $row['rain'] }}%"></span></div>
                                {{ round($row['rain']) }}%
                            </div>
                        </td>
                        <td>{{ $row['precipitation'] === null ? 'Unavailable' : number_format($row['precipitation'], 1).' mm' }}</td>
                        <td>{{ round($row['gust']) }} km/h</td>
                        <td>{{ number_format($row['feels'], 1) }}°C</td>
                        <td><span class="exposure-tag {{ $row['level'] }}">{{ ucfirst($row['level']) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        @endforeach
    </table>
</div>
