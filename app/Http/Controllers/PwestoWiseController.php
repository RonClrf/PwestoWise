<?php

namespace App\Http\Controllers;

use App\Services\OpenMeteoService;
use App\Services\PsgcService;
use App\Services\VendorForecastPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PwestoWiseController extends Controller
{
    private function pageData(PsgcService $psgc, array $extras = []): array
    {
        try {
            $provinces = $psgc->provinces();
            $notice = null;
        } catch (Throwable $e) {
            report($e);
            $provinces = [];
            $notice = 'The Philippine location service is temporarily unavailable. Please try again later.';
        }
        return array_merge([
            'provinces' => $provinces,
            'cities' => [],
            'compareCities' => [],
            'notice' => $notice,
            'compareNotice' => null,
            'selected' => [],
            'result' => null,
            'alternative' => null,
            'location' => null,
            'comparison' => null,
            'defaultDate' => CarbonImmutable::now('Asia/Manila')->addDay()->toDateString(),
            'minimumDate' => CarbonImmutable::now('Asia/Manila')->toDateString(),
            'maximumDate' => CarbonImmutable::now('Asia/Manila')->addDays(6)->toDateString(),
        ], $extras);
    }

    public function index(PsgcService $psgc): View
    {
        return view('pwestowise.index', $this->pageData($psgc));
    }

    public function cities(string $province, PsgcService $psgc): JsonResponse
    {
        if (!preg_match('/^[0-9]{4,12}$/', $province)) {
            return response()->json(['message' => 'Invalid province code.'], 422);
        }
        try {
            return response()->json(['cities' => $psgc->citiesForProvince($province)]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => 'Please select a valid PSGC province.'], 422);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['message' => 'Localities are temporarily unavailable. Please try again.'], 503);
        }
    }

    public function plan(Request $request, PsgcService $psgc, OpenMeteoService $weather,
                         VendorForecastPlanner $planner): View
    {
        $today = CarbonImmutable::now('Asia/Manila');
        $data = $request->validate([
            'province_code' => ['required', 'string', 'regex:/^[0-9]{4,12}$/'],
            'city_code' => ['required', 'string', 'regex:/^[0-9]{4,12}$/'],
            'compare_province_code' => ['nullable', 'string', 'regex:/^[0-9]{4,12}$/'],
            'compare_city_code' => ['nullable', 'string', 'regex:/^[0-9]{4,12}$/', 'different:city_code'],
            'business_type' => ['required', 'in:food,clothing,produce,general'],
            'market_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(),
                'before_or_equal:'.$today->addDays(6)->toDateString()],
            'schedule_mode' => ['required', 'in:fixed,flexible'],
            'open_hour' => ['required_if:schedule_mode,fixed', 'nullable', 'integer', 'between:6,20'],
            'close_hour' => ['required_if:schedule_mode,fixed', 'nullable', 'integer', 'between:8,22'],
            'earliest_hour' => ['required_if:schedule_mode,flexible', 'nullable', 'integer', 'between:6,20'],
            'latest_hour' => ['required_if:schedule_mode,flexible', 'nullable', 'integer', 'between:8,22'],
            'duration_hours' => ['required_if:schedule_mode,flexible', 'nullable', 'integer', 'between:2,12'],
        ]);
        if ($data['schedule_mode'] === 'fixed') {
            $start = (int) $data['open_hour'];
            $end = (int) $data['close_hour'];
            if ($end - $start < 2 || $end - $start > 12) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'close_hour' => 'Choose an operating period between 2 and 12 hours.',
                ]);
            }
        } else {
            $start = (int) $data['earliest_hour'];
            $end = (int) $data['latest_hour'];
            if ($end - $start < (int) $data['duration_hours']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'duration_hours' => 'Your available hours must fit the requested operating duration.',
                ]);
            }
        }

        // Do not recommend hours that have already passed today (Asia/Manila).
        if ($data['market_date'] === $today->toDateString()) {
            $nextHour = $today->minute === 0 && $today->second === 0
                ? $today->hour : $today->hour + 1;
            if ($data['schedule_mode'] === 'fixed' && $start < $nextHour) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'open_hour' => 'Today’s starting hour has already passed. Choose a future time or a different date.',
                ]);
            }
            if ($data['schedule_mode'] === 'flexible') {
                $start = max($start, $nextHour);
                if ($end - $start < (int) $data['duration_hours']) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'earliest_hour' => 'Not enough future hours remain today for that duration. Choose tomorrow instead.',
                    ]);
                }
            }
        }

        if (!empty($data['compare_city_code'])) {
            $data['compare_province_code'] ??= $data['province_code'];
        }
        $view = $this->pageData($psgc, ['selected' => $data]);
        if ($view['notice']) {
            return view('pwestowise.index', $view);
        }
        try {
            $province = $psgc->findByCode($view['provinces'], $data['province_code']);
            if (!$province) {
                $view['notice'] = 'Select a province from the official PSGC list.';
                return view('pwestowise.index', $view);
            }
            $view['cities'] = $psgc->citiesForProvince($data['province_code']);
            $city = $psgc->findByCode($view['cities'], $data['city_code']);
            if (!$city) {
                $view['notice'] = 'The selected municipality does not belong to this province.';
                return view('pwestowise.index', $view);
            }
            $view['location'] = $city['name'].', '.$province['name'];
            $coordinates = $weather->resolveLocality($city['name'], $province['name']);
            if (!$coordinates) {
                $view['notice'] = 'Open-Meteo could not confidently locate this municipality. Try another location.';
                return view('pwestowise.index', $view);
            }
            $forecast = $weather->hourlyForecast($coordinates['latitude'], $coordinates['longitude']);

            if ($data['schedule_mode'] === 'fixed') {
                $view['result'] = $planner->analyze($forecast, $data['market_date'], $start, $end, $data['business_type']);
                $options = $planner->bestFlexible($forecast, $data['market_date'], $end - $start,
                    $data['market_date'] === $today->toDateString() ? max(6, $today->hour + 1) : 6,
                    22, $data['business_type']);
                $better = $options['best'];
                if ($view['result'] && $better && $better['open_hour'] !== $start
                    && round($view['result']['avg_score'] - $better['avg_score'], 1) >= 5.0) {
                    $view['alternative'] = $better;
                }
            } else {
                $options = $planner->bestFlexible($forecast, $data['market_date'],
                    (int) $data['duration_hours'], $start, $end, $data['business_type']);
                $view['result'] = $options['best'];
                $view['alternative'] = $options['backup'];
            }
            if (!$view['result']) {
                $view['notice'] = 'There is not enough complete hourly forecast data for those operating hours.';
                return view('pwestowise.index', $view);
            }

            if (!empty($data['compare_province_code'])) {
                $view = $this->compare($view, $data, $psgc, $weather, $planner);
            }
        } catch (Throwable $e) {
            report($e);
            $view['notice'] = 'The weather service could not complete your request. Please try again later.';
        }
        return view('pwestowise.index', $view);
    }

    private function compare(array $view, array $data, PsgcService $psgc, OpenMeteoService $weather,
                             VendorForecastPlanner $planner): array
    {
        if (empty($data['compare_city_code'])) {
            $view['compareNotice'] = 'Your main forecast is ready. Choose a comparison municipality to also see its weather.';
            return $view;
        }

        try {
            $province = $psgc->findByCode($view['provinces'], $data['compare_province_code']);
            if (!$province) {
                $view['compareNotice'] = 'Choose a comparison province from the official PSGC list.';
                return $view;
            }
            $view['compareCities'] = $province['code'] === $data['province_code']
                ? $view['cities']
                : $psgc->citiesForProvince($data['compare_province_code']);
            $city = $psgc->findByCode($view['compareCities'], $data['compare_city_code']);
            if (!$city) {
                $view['compareNotice'] = 'Choose a city or municipality in the comparison province.';
                return $view;
            }
            $coordinates = $weather->resolveLocality($city['name'], $province['name']);
            if (!$coordinates) {
                $view['compareNotice'] = 'Open-Meteo could not confidently locate the comparison municipality.';
                return $view;
            }
            $hourly = $weather->hourlyForecast($coordinates['latitude'], $coordinates['longitude']);
            $other = $planner->analyze($hourly, $data['market_date'],
                $view['result']['open_hour'], $view['result']['close_hour'], $data['business_type']);
            if (!$other) {
                $view['compareNotice'] = 'The second location has incomplete weather data for those hours.';
                return $view;
            }
            $view['comparison'] = [
                'name' => $city['name'].', '.$province['name'],
                'forecast' => $other,
            ];
        } catch (Throwable $e) {
            report($e);
            $view['compareNotice'] = 'Comparison weather is temporarily unavailable. Your main forecast is still shown.';
        }
        return $view;
    }
}
