@php
    $formValue = static function (string $field, string|int $default = '') use ($selected) {
        $value = request()->old($field, $selected[$field] ?? $default);
        return is_int($value) || (is_string($value) && strlen($value) <= 64) ? $value : $default;
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#dcedfc">
    <meta name="description" content="Plan your outdoor market hours with Philippine locations and weather forecasts from Open-Meteo.">
    <title>PwestoWise | Vendor Weather Planner</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<a class="skip-link" href="#main-content">Skip to content</a>
<div class="site-shell">
    <header class="site-header">
        <div class="header-inner">
            <a href="{{ route('pwestowise.home') }}" class="brand" aria-label="PwestoWise home">
                <span class="brand-logo" aria-hidden="true">☁</span>
                <span class="brand-word">Pwesto<span>Wise</span><small>Weather planning for vendors</small></span>
            </a>
            <nav class="header-nav" aria-label="Main navigation">
                <a href="#planner" class="nav-link">Plan a day</a>
                <a href="{{ $result ? '#forecast-results' : '#forecast-guide' }}" class="nav-link">Forecast</a>
                <a href="#compare-form" class="nav-link">Compare places</a>
            </nav>
            <a class="header-action" href="{{ route('pwestowise.home') }}">New plan <span aria-hidden="true">↗</span></a>
        </div>
    </header>

    <main id="main-content" class="page-wrap">
        <section class="hero" aria-label="PwestoWise weather planner introduction">
            <div class="hero-cloud hero-cloud-1" aria-hidden="true"></div>
            <div class="hero-cloud hero-cloud-2" aria-hidden="true"></div>
            <div class="hero-copy">
                <div class="hero-eyebrow"><span class="live-dot" aria-hidden="true"></span> WEATHER-SMART BUSINESS PLANNING</div>
                @if ($result)
                    <h1>Your market day,<br><span>more prepared.</span></h1>
                    <p>Here's the hourly forecast for <strong>{{ $location }}</strong>. Check every part of your shift and make a plan around changing conditions.</p>
                    <a href="#forecast-results" class="hero-button">Explore your forecast <span aria-hidden="true">↓</span></a>
                @else
                    <h1>A clearer forecast.<br><span>A better market day.</span></h1>
                    <p>Weather can change fast. Plan your stall's opening hours, see when to prepare for rain or wind, and compare possible locations—all in one place.</p>
                    <a href="#planner" class="hero-button">Plan my market day <span aria-hidden="true">↓</span></a>
                @endif
            </div>
            <div class="hero-illustration" aria-hidden="true">
                <div class="hero-sun"></div><div class="hero-float-cloud cloud-one">☁</div><div class="hero-float-cloud cloud-two">☁</div>
                <div class="hero-drop d1"></div><div class="hero-drop d2"></div><div class="hero-drop d3"></div>
                <div class="hero-info">☂ &nbsp; Rain-aware planning</div>
            </div>
            <div class="hero-bottom"><span>🇵🇭 &nbsp; Made for Philippine outdoor vendors</span><span>PSGC + Open-Meteo weather data</span></div>
        </section>

        @if ($errors->any())
            <div class="notice notice-error" role="alert"><span aria-hidden="true">⚠</span><div><strong>Please correct your entries</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
        @endif
        @if ($notice)
            <div class="notice notice-warning" role="alert"><span aria-hidden="true">☁</span><div><strong>We couldn't load the complete forecast</strong><p>{{ $notice }}</p><p>You can review your entries or try again in a little while.</p></div></div>
        @endif

        <div class="section-top" id="planner">
            <div><span class="section-kicker">YOUR PLANNING SPACE</span><h2>Plan your next market day</h2><p>Just a few details and we'll take care of the weather comparison.</p></div>
            <div class="timezone-pill">◷ &nbsp; Philippine time (PHT)</div>
        </div>

        <div class="planner-layout">
            <form action="{{ route('pwestowise.plan') }}#forecast-results" method="post" class="planner-form panel" id="planner-form"
                  data-cities-url="{{ route('pwestowise.cities', ['province' => '__CODE__']) }}"
                  data-current-city="{{ $formValue('city_code') }}"
                  data-current-compare="{{ $formValue('compare_city_code') }}">
                @csrf
                <div class="panel-heading-row"><span class="step-disc">01</span><div><h3>Tell us about your stall</h3><p>We'll personalize the forecast based on your plans.</p></div></div>
                <div class="field-grid">
                    <div class="form-field"><label for="business_type">What do you sell?</label><select name="business_type" id="business_type" required>
                        @foreach (['food' => '🍜 Food & drinks', 'clothing' => '👕 Clothing & accessories', 'produce' => '🥬 Fruits & vegetables', 'general' => '📦 General merchandise'] as $value => $label)
                            <option value="{{ $value }}" @selected($formValue('business_type', 'food') === $value)>{{ $label }}</option>
                        @endforeach
                    </select></div>
                    <div class="form-field"><label for="market_date">Market date</label><input type="date" name="market_date" id="market_date" min="{{ $minimumDate }}" max="{{ $maximumDate }}" required value="{{ $formValue('market_date', $defaultDate) }}"></div>
                </div>
                <div class="date-shortcuts" role="group" aria-label="Quick date selection">
                    <button type="button" class="date-chip" data-date="{{ $minimumDate }}">Today</button>
                    <button type="button" class="date-chip" data-date="{{ $defaultDate }}">Tomorrow</button>
                    <button type="button" class="date-chip" data-date="{{ \Carbon\CarbonImmutable::parse($minimumDate)->addDays(2)->toDateString() }}">In 2 days</button>
                    <small>Up to 6 days ahead</small>
                </div>
                <div class="field-grid">
                    <div class="form-field"><label for="province_code">Province</label><select name="province_code" id="province_code" required><option value="">Choose a province</option>
                        @foreach ($provinces as $province)
                            <option value="{{ $province['code'] }}" @selected((string) $formValue('province_code') === (string) $province['code'])>{{ $province['name'] }}</option>
                        @endforeach
                    </select></div>
                    <div class="form-field"><label for="city_code">City or municipality</label><select name="city_code" id="city_code" required {{ $provinces === [] ? 'disabled' : '' }}><option value="">Select province first</option>
                        @foreach ($cities as $city)
                            <option value="{{ $city['code'] }}" @selected((string) $formValue('city_code') === (string) $city['code'])>{{ $city['name'] }}</option>
                        @endforeach
                    </select></div>
                </div>
                <div id="city-feedback" class="field-hint" role="status" aria-live="polite">Select a province to load available Philippine municipalities.</div>

                <div class="form-divider"></div>
                <div class="panel-heading-row"><span class="step-disc">02</span><div><h3>Choose your operating hours</h3><p>Check your usual shift, or let PwestoWise compare possible schedules.</p></div></div>
                <div class="mode-grid" role="group" aria-label="Operating schedule mode">
                    <label class="mode-choice"><input type="radio" name="schedule_mode" value="fixed" @checked($formValue('schedule_mode', 'fixed') === 'fixed')><span><span class="mode-symbol">◷</span><strong>Fixed hours</strong><small>I have a set opening and closing time</small></span></label>
                    <label class="mode-choice"><input type="radio" name="schedule_mode" value="flexible" @checked($formValue('schedule_mode', 'fixed') === 'flexible')><span><span class="mode-symbol">✦</span><strong>Find better hours</strong><small>I can adjust my opening time</small></span></label>
                </div>
                <div id="fixed-fields" class="field-grid">
                    <div class="form-field"><label for="open_hour">Opening time</label><select name="open_hour" id="open_hour">@for ($h=6;$h<=20;$h++)<option value="{{ $h }}" @selected((int) $formValue('open_hour', 7) === $h)>{{ sprintf('%02d:00', $h) }}</option>@endfor</select></div>
                    <div class="form-field"><label for="close_hour">Closing time</label><select name="close_hour" id="close_hour">@for ($h=8;$h<=22;$h++)<option value="{{ $h }}" @selected((int) $formValue('close_hour', 17) === $h)>{{ sprintf('%02d:00', $h) }}</option>@endfor</select></div>
                </div>
                <div id="flexible-fields" class="field-grid" hidden>
                    <div class="form-field"><label for="duration_hours">Hours you want to operate</label><select name="duration_hours" id="duration_hours">@for ($h=2;$h<=12;$h++)<option value="{{ $h }}" @selected((int) $formValue('duration_hours', 10) === $h)>{{ $h }} hours</option>@endfor</select></div>
                    <div class="form-field"><label for="earliest_hour">Earliest possible opening</label><select name="earliest_hour" id="earliest_hour">@for ($h=6;$h<=20;$h++)<option value="{{ $h }}" @selected((int) $formValue('earliest_hour', 6) === $h)>{{ sprintf('%02d:00', $h) }}</option>@endfor</select></div>
                    <div class="form-field"><label for="latest_hour">Latest possible closing</label><select name="latest_hour" id="latest_hour">@for ($h=8;$h<=22;$h++)<option value="{{ $h }}" @selected((int) $formValue('latest_hour', 22) === $h)>{{ sprintf('%02d:00', $h) }}</option>@endfor</select></div>
                </div>
                <div id="hours-feedback" class="field-hint" role="status" aria-live="polite">Your selected hours will be checked one by one.</div>

                <div class="form-divider"></div>
                <div class="panel-heading-row" id="compare-form"><span class="step-disc">03</span><div><h3>Compare another place <span class="optional-pill">Optional</span></h3><p>Choose a second municipality to compare the same hours. You can get your primary forecast with this section blank.</p></div></div>
                <div class="field-grid">
                    <div class="form-field">
                        <label for="compare_province_code">Comparison province</label>
                        <select name="compare_province_code" id="compare_province_code">
                            <option value="">No comparison</option>
                            @foreach ($provinces as $province)
                                <option value="{{ $province['code'] }}" @selected((string) $formValue('compare_province_code') === (string) $province['code'])>{{ $province['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="compare_city_code">Comparison city or municipality</label>
                        <select name="compare_city_code" id="compare_city_code" @disabled(!$compareCities) aria-describedby="compare-city-feedback">
                            <option value="">{{ $compareCities ? 'Choose a city / municipality' : 'Select comparison province first' }}</option>
                            @foreach ($compareCities as $city)
                                <option value="{{ $city['code'] }}" @selected((string) $formValue('compare_city_code') === (string) $city['code'])>{{ $city['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div id="compare-city-feedback" class="field-hint" role="status"></div>
                <div id="form-inline-error" class="inline-error" role="alert" hidden></div>
                <div class="form-actions"><a href="{{ route('pwestowise.home') }}" class="button-secondary">Reset</a><button type="submit" id="submit-plan" class="button-primary">Get my weather plan <span aria-hidden="true">→</span></button></div>
            </form>

            <aside class="planner-aside" id="forecast-guide">
                <div class="aside-weather panel"><div class="aside-weather-top"><span>☀</span><div><small>BUILT FOR YOUR BUSINESS</small><h3>Stay one step ahead.</h3></div></div><p>View the forecast hour by hour, notice periods that may need extra preparation, and pick a better schedule when possible.</p>
                    <div class="feature-line"><span>☂</span><div><b>Rain outlook</b><small>Hourly chance and expected rainfall</small></div></div>
                    <div class="feature-line"><span>〰</span><div><b>Wind and heat</b><small>Gusts and feels-like temperature</small></div></div>
                    <div class="feature-line"><span>⌖</span><div><b>Location comparison</b><small>Compare two towns fairly</small></div></div>
                </div>
                <div class="aside-note"><strong>Good to know</strong><p>PwestoWise compares forecasts—not customer traffic, permissions to sell, or guaranteed safety. Follow official weather advisories for severe conditions.</p></div>
            </aside>
        </div>

        @if ($result)
            <section class="results" id="forecast-results" aria-labelledby="results-title">
                <div class="section-top results-title-row"><div><span class="section-kicker">YOUR WEATHER REPORT</span><h2 id="results-title">Market day outlook <span aria-hidden="true">✦</span></h2><p>{{ $location }} · {{ \Carbon\CarbonImmutable::parse($selected['market_date'])->format('l, F j, Y') }}</p></div><div class="results-actions">@if ($comparison || $compareNotice)<a href="#comparison-results" class="button-secondary">View comparison</a>@endif<button type="button" id="copy-plan" class="button-secondary" data-summary="PwestoWise plan for {{ $location }} on {{ $selected['market_date'] }}: {{ $result['from'] }}–{{ $result['to'] }} ({{ $result['duration'] }}h), average hourly rain chance {{ $result['rain_average'] }}%, peak gust {{ $result['max_gust'] }} km/h, planning index {{ $result['avg_score'] }}/100. Planning guide only.">Copy summary</button><button type="button" id="print-plan" class="button-secondary">Print plan</button></div></div>
                <div class="report-banner"><span class="report-icon" aria-hidden="true">{{ $result['higher_hours'] > 0 ? '☁' : '☀' }}</span><div><span>YOUR OPERATING WINDOW</span><strong>{{ $result['from'] }} – {{ $result['to'] }}</strong><p>{{ $result['duration'] }} hours · {{ $selected['schedule_mode'] === 'flexible' ? 'recommended schedule by the project index' : 'Your fixed schedule' }} · Weather planning, not a safety guarantee</p></div><div class="report-index"><small>PLANNING INDEX</small><strong>{{ $result['avg_score'] }}<span>/100</span></strong><small>Lower means less relative forecast exposure</small></div></div>

                <div class="metrics-grid">
                    <div class="metric-card"><span class="metric-symbol rain">☂</span><span class="metric-heading">Avg. hourly rain chance</span><strong>{{ $result['rain_average'] }}<small>%</small></strong><p>Average across your selected hours</p></div>
                    <div class="metric-card"><span class="metric-symbol wind">〰</span><span class="metric-heading">Peak wind gust</span><strong>{{ $result['max_gust'] }}<small> km/h</small></strong><p>Highest predicted gust</p></div>
                    <div class="metric-card"><span class="metric-symbol heat">☀</span><span class="metric-heading">Warmest feels-like</span><strong>{{ $result['max_feels'] }}<small>°C</small></strong><p>Highest apparent temperature</p></div>
                    <div class="metric-card"><span class="metric-symbol alert-symbol">!</span><span class="metric-heading">Hours needing attention</span><strong>{{ $result['higher_hours'] }}<small> of {{ $result['duration'] }}</small></strong><p>Marked as higher by project rules</p></div>
                </div>
                <div class="report-main-grid">
                    <div class="forecast-content">
                        <section class="panel chart-panel" aria-labelledby="hourly-title"><div class="chart-head"><div><span class="section-kicker">HOURLY TIMELINE</span><h3 id="hourly-title">Hour-by-hour outlook</h3><p>Switch between weather metrics to see how they change during your shift.</p></div><div class="metric-tabs" role="group" aria-label="Chart weather metric"><button class="metric-tab active" type="button" data-metric="rain" aria-pressed="true">Rain %</button><button class="metric-tab" type="button" data-metric="gust" aria-pressed="false">Wind</button><button class="metric-tab" type="button" data-metric="feels" aria-pressed="false">Heat</button></div></div>
                            <div class="timeline-strip" id="timeline-strip">
                                @foreach ($result['rows'] as $row)
                                    <div class="hour-card {{ $row['level'] }}"><span class="hour-name">{{ \Carbon\CarbonImmutable::createFromFormat('H:i', $row['label'])->format('g A') }}</span><span class="hour-icon" aria-hidden="true">{{ $row['rain'] >= 60 ? '🌧' : ($row['rain'] >= 30 ? '🌦' : '⛅') }}</span><strong>{{ round($row['rain']) }}%</strong><small>{{ ucfirst($row['level']) }}</small></div>
                                @endforeach
                            </div>
                            <div class="chart-title-row"><strong id="chart-description">Chance of rain (%)</strong><span id="chart-chart-note">For each hour of your selected shift</span></div>
                            <div class="bar-chart" id="weather-chart" role="img" aria-label="Bar chart of forecast rain chance per hour">
                                @foreach ($result['rows'] as $row)
                                    <div class="bar-column" data-rain="{{ $row['rain'] }}" data-gust="{{ $row['gust'] }}" data-feels="{{ $row['feels'] }}" data-hour="{{ $row['label'] }}"><span class="bar-value">{{ round($row['rain']) }}%</span><div class="bar-area"><div class="bar-fill {{ $row['level'] }}" style="height: {{ max(3, min(100, $row['rain'])) }}%"></div></div><small>{{ $row['label'] }}</small></div>
                                @endforeach
                            </div>
                            <div class="chart-legend"><span><i class="legend-dot lower"></i> Lower</span><span><i class="legend-dot moderate"></i> Moderate</span><span><i class="legend-dot higher"></i> Higher exposure</span></div>
                        </section>
                        <section class="panel detailed-panel" aria-labelledby="table-title">
                            @include('pwestowise.hourly-details', ['comparedLocation' => null, 'headingId' => 'table-title'])
                        </section>
                    </div>
                    <aside class="report-side">
                        <div class="panel insight-panel"><span class="section-kicker">KEY INSIGHTS</span><h3>Know when to prepare</h3><div class="insight-item"><span class="insight-symbol">☂</span><div><small>Highest rain chance</small><strong>{{ $result['peak_rain'] }}% at {{ $result['peak_rain_hour'] }}</strong></div></div><div class="insight-item"><span class="insight-symbol">◉</span><div><small>Highest exposure hour</small><strong>{{ $result['peak_hour'] }} · {{ $result['peak_score'] }}/100</strong></div></div><p class="insight-note">{{ $result['message'] }}</p></div>
                        @if (!empty($alternative))
                            <div class="panel alternative-panel"><span class="section-kicker">ALTERNATIVE HOURS</span><h3>{{ $alternative['from'] }} – {{ $alternative['to'] }}</h3><p>{{ $selected['schedule_mode'] === 'flexible' ? 'Second-best available schedule' : 'A lower-exposure option if you can change your hours' }}.</p><div class="index-line">Planning index <strong>{{ $alternative['avg_score'] }}/100</strong></div></div>
                        @endif
                        <div class="panel tips-panel"><span class="section-kicker">STALL PREPARATION</span><h3>Before you open</h3><ul>@foreach ($result['advice'] as $tip)<li><span aria-hidden="true">✓</span><span>{{ $tip }}</span></li>@endforeach</ul></div>
                        <div class="scoring-explain"><strong>How is the planning index calculated?</strong><p>The project uses hourly rain, wind and heat scores (60/25/15 weighting). The index combines the average (65%), highest hour (25%), and share of flagged hours (10%). Every option in a ranking uses the same rain inputs. Follow official weather advisories.</p>@if (!$result['uses_rain_amount'])<p>Rain chance is the rain input because rainfall amounts were incomplete across the options checked. Available amounts still appear in the table and preparation tips.</p>@endif</div>
                    </aside>
                </div>
                @if ($comparison || $compareNotice)
                    <section class="panel compare-results" id="comparison-results" aria-labelledby="comparison-title"><div class="chart-head"><div><span class="section-kicker">WEATHER COMPARISON</span><h3 id="comparison-title">Two places. The same hours.</h3><p>Compare forecast exposure, not possible sales or safety.</p></div></div>
                        @if ($compareNotice)<div class="notice notice-warning" role="status">{{ $compareNotice }}</div>@endif
                        @if ($comparison)
                            @php($scores = $comparison['scores'])
                            <p class="compare-caption">
                                @if ($scores['uses_rain_amount'])
                                    Both comparison scores include rain chance and rainfall amount.
                                @else
                                    Both comparison scores use rain chance alone for rain because at least one location has incomplete rainfall amounts.
                                @endif
                                These scores cover the same hours and may differ from the schedule index above.
                            </p>
                            <div class="compare-two">
                                @foreach ([['name' => $location, 'forecast' => $result], $comparison] as $place)
                                    @php($forecast = $place['forecast'])
                                    <div>
                                        <span>{{ $loop->first ? 'PRIMARY LOCATION' : 'COMPARISON LOCATION' }}</span>
                                        <h4>{{ $place['name'] }}</h4>
                                        <dl class="compare-stats">
                                            <div><dt>Comparison index</dt><dd>{{ $loop->first ? $scores['primary'] : $scores['other'] }}/100</dd></div>
                                            <div><dt>Avg. hourly rain chance</dt><dd>{{ $forecast['rain_average'] }}%</dd></div>
                                            <div><dt>Peak wind gust</dt><dd>{{ $forecast['max_gust'] }} km/h</dd></div>
                                            <div><dt>Warmest feels-like</dt><dd>{{ $forecast['max_feels'] }}°C</dd></div>
                                            <div><dt>Hours needing attention</dt><dd>{{ $forecast['higher_hours'] }} of {{ $forecast['duration'] }}</dd></div>
                                        </dl>
                                    </div>
                                @endforeach
                            </div>
                            <p class="compare-caption">@if ($scores['primary'] < $scores['other']) The first place has relatively lower forecast exposure during these hours. @elseif ($scores['primary'] > $scores['other']) The second place has relatively lower forecast exposure during these hours. @else The places have similar forecast-exposure scores. @endif Always confirm vending permissions and on-site conditions.</p>
                            <section class="compare-hourly" aria-labelledby="comparison-table-title">
                                @include('pwestowise.hourly-details', ['comparedLocation' => $comparison, 'headingId' => 'comparison-table-title'])
                            </section>
                        @endif
                    </section>
                @endif
            </section>
        @else
            <section class="empty-panel" aria-label="Awaiting your forecast"><span class="empty-weather" aria-hidden="true">☁</span><div><strong>Your hourly forecast will appear here</strong><p>Choose your business, location, date and operating hours above, then select <b>Get my weather plan</b>.</p></div><a href="#planner" class="empty-link">Back to planner ↑</a></section>
        @endif
        <footer class="site-footer"><div><strong>PwestoWise</strong><p>Outdoor vendor weather planning for ITE 119.</p></div><div>Weather data by <a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer">Open-Meteo.com</a> (CC BY 4.0) · Philippine locations by <a href="https://psgc.cloud/" target="_blank" rel="noopener noreferrer">PSGC Cloud</a><p>Forecasts are estimates. Follow official local advisories and public safety instructions.</p></div></footer>
    </main>
</div>
</body>
</html>
