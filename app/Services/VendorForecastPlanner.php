<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class VendorForecastPlanner
{
    private const HEAVY_RAIN_MM = 5;

    public function riskScore(float $rain, float $gust, float $feels, ?float $precipitation = null): float
    {
        $probability = min(100, max(0, $rain));
        $rainIndex = $precipitation === null
            ? $probability
            : .75 * $probability + .25 * min(100, max(0, $precipitation) / 8 * 100);
        $windIndex = min(100, max(0, $gust) / 55 * 100);
        $heatIndex = min(100, max(0, ($feels - 30) / 12 * 100));

        return round(.60 * $rainIndex + .25 * $windIndex + .15 * $heatIndex, 1);
    }

    public function analyze(array $hourly, string $date, int $open, int $close, string $business): ?array
    {
        if ($open < 0 || $close > 24 || $open >= $close) {
            return null;
        }

        $rows = $this->window($this->dayRows($hourly, $date, $open, $close), $open, $close - $open);

        return $rows === null ? null : $this->report($this->scoreWindow($rows, $this->hasRainAmounts($rows)), $business);
    }

    public function fixed(array $hourly, string $date, int $open, int $close, int $earliest, int $latest, string $business): array
    {
        $day = $this->dayRows($hourly, $date, min($earliest, $open), max($latest, $close));
        $selected = $this->window($day, $open, $close - $open);
        if ($selected === null) {
            return ['result' => null, 'alternative' => null];
        }

        $windows = $this->windows($day, $close - $open, $earliest, $latest);
        $useAmount = $this->hasRainAmounts($selected) && array_all($windows, $this->hasRainAmounts(...));
        $selected = $this->scoreWindow($selected, $useAmount);
        $best = $this->rank($windows, $useAmount)[0] ?? null;
        $alternative = $best !== null && $best['rows'][0]['hour'] !== $open
            && round($selected['index'] - $best['index'], 1) >= 5
            ? $this->report($best, $business)
            : null;

        return ['result' => $this->report($selected, $business), 'alternative' => $alternative];
    }

    public function bestFlexible(array $hourly, string $date, int $duration, int $earliest, int $latest, string $business): array
    {
        if ($duration < 2 || $duration > 12 || $earliest < 0 || $latest > 24 || $latest - $earliest < $duration) {
            return ['best' => null, 'backup' => null, 'candidate_count' => 0];
        }

        $day = $this->dayRows($hourly, $date, $earliest, $latest);
        $windows = $this->windows($day, $duration, $earliest, $latest);
        $ranked = $this->rank($windows, array_all($windows, $this->hasRainAmounts(...)));

        return [
            'best' => isset($ranked[0]) ? $this->report($ranked[0], $business) : null,
            'backup' => isset($ranked[1]) ? $this->report($ranked[1], $business) : null,
            'candidate_count' => count($ranked),
        ];
    }

    public function comparisonScores(array $primary, array $other): array
    {
        // Both sites use the same hours and the same set of scoring inputs.
        $useAmount = $this->hasRainAmounts($primary['rows']) && $this->hasRainAmounts($other['rows']);

        return [
            'uses_rain_amount' => $useAmount,
            'primary' => $this->scoreWindow($primary['rows'], $useAmount)['index'],
            'other' => $this->scoreWindow($other['rows'], $useAmount)['index'],
        ];
    }

    private function dayRows(array $hourly, string $date, int $open, int $close): array
    {
        $timeIndices = array_flip($hourly['time'] ?? []);
        $rows = [];
        for ($hour = $open; $hour < $close; $hour++) {
            $label = sprintf('%02d:00', $hour);
            $start = $date.'T'.$label;
            // Rain and gusts describe the preceding hour; feels-like is instantaneous.
            $end = $hour === 23
                ? CarbonImmutable::parse($date, 'Asia/Manila')->addDay()->toDateString().'T00:00'
                : sprintf('%sT%02d:00', $date, $hour + 1);
            if (! isset($timeIndices[$start], $timeIndices[$end])) {
                continue;
            }
            $rain = $this->number($hourly['precipitation_probability'][$timeIndices[$end]] ?? null, 0, 100);
            $gust = $this->number($hourly['wind_gusts_10m'][$timeIndices[$end]] ?? null, 0, INF);
            $feels = $this->number($hourly['apparent_temperature'][$timeIndices[$start]] ?? null, -50, 70);
            if ($rain === null || $gust === null || $feels === null) {
                continue;
            }
            $precipitation = $this->number($hourly['precipitation'][$timeIndices[$end]] ?? null, 0, INF);

            $rows[$hour] = compact('hour', 'label', 'rain', 'gust', 'feels', 'precipitation');
        }

        return $rows;
    }

    private function number(mixed $value, float $min, float $max): ?float
    {
        return is_numeric($value) && is_finite((float) $value) && $value >= $min && $value <= $max
            ? (float) $value : null;
    }

    private function window(array $day, int $open, int $duration): ?array
    {
        $rows = [];
        for ($hour = $open; $hour < $open + $duration; $hour++) {
            if (! isset($day[$hour])) {
                return null;
            }
            $rows[] = $day[$hour];
        }

        return $rows;
    }

    private function windows(array $day, int $duration, int $earliest, int $latest): array
    {
        $windows = [];
        for ($start = $earliest; $start + $duration <= $latest; $start++) {
            $rows = $this->window($day, $start, $duration);
            if ($rows !== null) {
                $windows[] = $rows;
            }
        }

        return $windows;
    }

    private function hasRainAmounts(array $rows): bool
    {
        return array_all($rows, static fn (array $row) => $row['precipitation'] !== null);
    }

    private function rank(array $windows, bool $useAmount): array
    {
        $ranked = array_map(fn (array $rows) => $this->scoreWindow($rows, $useAmount), $windows);
        usort($ranked, static fn (array $a, array $b) => ($a['index'] <=> $b['index'])
            ?: ($a['rank_higher'] <=> $b['rank_higher'])
            ?: ($a['rows'][0]['hour'] <=> $b['rows'][0]['hour']));

        return $ranked;
    }

    private function scoreWindow(array $rows, bool $useAmount): array
    {
        $rankFlagged = 0;
        $rankHigher = 0;
        foreach ($rows as &$row) {
            $amount = $useAmount ? $row['precipitation'] : null;
            $row['score'] = $this->riskScore($row['rain'], $row['gust'], $row['feels'], $amount);
            $weatherTrigger = $row['rain'] >= 60 || $row['gust'] >= 40 || $row['feels'] >= 38;
            $rankTrigger = $weatherTrigger || $this->heavyRain($amount);
            $rankFlagged += (int) $rankTrigger;
            $rankHigher += (int) ($rankTrigger || $row['score'] >= 55);

            // Observed amounts still drive practical advice and exposure labels.
            $row['needs_preparation'] = $weatherTrigger || $this->heavyRain($row['precipitation']);
            $row['level'] = $row['needs_preparation'] || $row['score'] >= 55
                ? 'higher'
                : ($row['rain'] >= 35 || $row['gust'] >= 28 || $row['feels'] >= 35 || $row['score'] >= 30 ? 'moderate' : 'lower');
        }
        unset($row);

        $scores = array_column($rows, 'score');
        $average = array_sum($scores) / count($rows);
        $peak = max($scores);

        return [
            'rows' => $rows,
            'index' => round(.65 * $average + .25 * $peak + 10 * $rankFlagged / count($rows), 1),
            'average' => $average,
            'peak' => $peak,
            'peak_hour' => $rows[array_search($peak, $scores, true)]['label'],
            'rank_higher' => $rankHigher,
            'uses_rain_amount' => $useAmount,
        ];
    }

    private function report(array $scored, string $business): array
    {
        $rows = $scored['rows'];
        $open = $rows[0]['hour'];
        $close = $rows[array_key_last($rows)]['hour'] + 1;
        $count = count($rows);
        $rain = array_column($rows, 'rain');
        $amounts = array_column($rows, 'precipitation');
        $levels = array_count_values(array_column($rows, 'level'));
        $flagged = array_values(array_filter($rows, static fn (array $row) => $row['needs_preparation']));

        return [
            'from' => sprintf('%02d:00', $open),
            'to' => sprintf('%02d:00', $close),
            'open_hour' => $open,
            'close_hour' => $close,
            'duration' => $count,
            'rows' => $rows,
            'avg_score' => $scored['index'],
            'average_hour_score' => round($scored['average'], 1),
            'peak_score' => $scored['peak'],
            'peak_hour' => $scored['peak_hour'],
            'uses_rain_amount' => $scored['uses_rain_amount'],
            'rain_average' => round(array_sum($rain) / $count),
            'peak_rain' => max($rain),
            'peak_rain_hour' => $rows[array_search(max($rain), $rain, true)]['label'],
            'rain_total' => $this->hasRainAmounts($rows) ? round(array_sum($amounts), 1) : null,
            'max_gust' => round(max(array_column($rows, 'gust'))),
            'max_feels' => round(max(array_column($rows, 'feels')), 1),
            'higher_hours' => $levels['higher'] ?? 0,
            'moderate_hours' => $levels['moderate'] ?? 0,
            'lower_hours' => $levels['lower'] ?? 0,
            'flagged' => $flagged,
            'message' => $flagged
                ? 'Some forecast hours call for extra preparation. Review the hourly outlook and official advisories.'
                : 'No hours crossed the project’s extra-preparation triggers. Conditions can still change.',
            'advice' => $this->advice($rows, $business),
        ];
    }

    private function heavyRain(?float $amount): bool
    {
        return $amount !== null && $amount >= self::HEAVY_RAIN_MM;
    }

    private function advice(array $rows, string $business): array
    {
        $tips = [];
        if (array_any($rows, fn (array $row) => $this->heavyRain($row['precipitation']))) {
            $tips[] = 'Prepare water-resistant covers, storage and drainage before hours with heavy expected rainfall.';
        } elseif (max(array_column($rows, 'rain')) >= 50) {
            $tips[] = 'Prepare water-resistant covers and storage before higher-rain-chance hours.';
        }
        if (max(array_column($rows, 'gust')) >= 35) {
            $tips[] = 'Secure displays and coverings. Check official warnings if gusts increase.';
        }
        if (max(array_column($rows, 'feels')) >= 35) {
            $tips[] = 'Provide shade, ventilation and drinking water during hotter hours.';
        }
        if ($tips === []) {
            $tips[] = 'Keep rain covers and emergency contacts ready in case conditions change.';
        }
        $byBusiness = [
            'food' => 'Food stall: keep ingredients protected and maintain safe food temperatures.',
            'clothing' => 'Clothing stall: keep stock under cover and prepare waterproof packaging.',
            'produce' => 'Produce stall: shade sensitive produce and keep products off wet ground.',
            'general' => 'General stall: protect electronics and lightweight merchandise from water and wind.',
        ];
        $tips[] = $byBusiness[$business] ?? $byBusiness['general'];
        $tips[] = 'This is a planning guide, not an official hazard warning or a guarantee of safe trading.';

        return $tips;
    }
}
