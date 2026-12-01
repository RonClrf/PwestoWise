<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Transparent forecast comparison heuristic. This is NOT an official weather warning
 * or proof a site will be safe. Scores are for comparing candidate operating hours.
 */
class VendorForecastPlanner
{
    public function riskScore(float $rain, float $gust, float $feels, ?float $precipitation = null): float
    {
        $probability = min(100, max(0, $rain));
        // Hourly rainfall intensity (when provided) avoids treating 80% drizzle
        // and 80% heavy precipitation as exactly equivalent.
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
        $timeIndices = [];
        foreach (($hourly['time'] ?? []) as $i => $timestamp) {
            if (is_string($timestamp)) {
                $timeIndices[$timestamp] = $i;
            }
        }

        $rows = [];
        for ($hour = $open; $hour < $close; $hour++) {
            $label = sprintf('%02d:00', $hour);
            $start = $date.'T'.$label;
            // Open-Meteo timestamps rain and gusts at the end of the interval.
            $end = $hour === 23
                ? CarbonImmutable::parse($date)->addDay()->toDateString().'T00:00'
                : sprintf('%sT%02d:00', $date, $hour + 1);
            if (!isset($timeIndices[$start], $timeIndices[$end])) {
                return null;
            }
            $rain = $hourly['precipitation_probability'][$timeIndices[$end]] ?? null;
            $gust = $hourly['wind_gusts_10m'][$timeIndices[$end]] ?? null;
            $feels = $hourly['apparent_temperature'][$timeIndices[$start]] ?? null;
            if (!is_numeric($rain) || !is_numeric($gust) || !is_numeric($feels)) {
                return null;
            }
            $rain = (float) $rain;
            $gust = (float) $gust;
            $feels = (float) $feels;
            if (!is_finite($rain) || !is_finite($gust) || !is_finite($feels)
                || $rain < 0 || $rain > 100 || $gust < 0 || $feels < -50 || $feels > 70) {
                return null;
            }
            $rainMm = $hourly['precipitation'][$timeIndices[$end]] ?? null;
            $rainMm = is_numeric($rainMm) && is_finite((float) $rainMm) && (float) $rainMm >= 0
                ? (float) $rainMm : null;
            $score = $this->riskScore($rain, $gust, $feels, $rainMm);
            $needsPreparation = $rain >= 60 || $gust >= 40 || $feels >= 38 || ($rainMm !== null && $rainMm >= 5);
            $level = $needsPreparation || $score >= 55
                ? 'higher' : ($rain >= 35 || $gust >= 28 || $feels >= 35 || $score >= 30 ? 'moderate' : 'lower');
            $rows[] = [
                'hour' => $hour,
                'label' => $label,
                'rain' => $rain,
                'precipitation' => $rainMm,
                'gust' => $gust,
                'feels' => $feels,
                'score' => $score,
                'level' => $level,
                'needs_preparation' => $needsPreparation,
            ];
        }
        $count = count($rows);
        $scores = array_column($rows, 'score');
        $average = array_sum($scores) / $count;
        $peak = max($scores);
        $higher = array_values(array_filter($rows, fn (array $r) => $r['level'] === 'higher'));
        $moderate = array_values(array_filter($rows, fn (array $r) => $r['level'] === 'moderate'));
        $flagged = array_values(array_filter($rows, fn (array $r) => $r['needs_preparation']));
        // Penalize single-hour peaks and the amount of flagged time instead of
        // allowing a good average to hide a difficult mid-shift hour.
        $planningIndex = round(.65 * $average + .25 * $peak + .10 * 100 * (count($flagged) / $count), 1);
        $peakRow = $rows[array_search($peak, $scores, true)];
        $wettest = $rows[0];
        foreach ($rows as $row) {
            if ($row['rain'] > $wettest['rain']) {
                $wettest = $row;
            }
        }
        $rainAmounts = array_column($rows, 'precipitation');
        $haveAmounts = count(array_filter($rainAmounts, fn ($v) => $v !== null)) === $count;

        return [
            'from' => sprintf('%02d:00', $open),
            'to' => sprintf('%02d:00', $close),
            'open_hour' => $open,
            'close_hour' => $close,
            'duration' => $count,
            'rows' => $rows,
            'avg_score' => $planningIndex, // retained for existing screens/tests
            'average_hour_score' => round($average, 1),
            'peak_score' => $peak,
            'peak_hour' => $peakRow['label'],
            'rain_average' => round(array_sum(array_column($rows, 'rain')) / $count),
            'peak_rain' => max(array_column($rows, 'rain')),
            'peak_rain_hour' => $wettest['label'],
            'rain_total' => $haveAmounts ? round(array_sum($rainAmounts), 1) : null,
            'max_gust' => round(max(array_column($rows, 'gust'))),
            'max_feels' => round(max(array_column($rows, 'feels')), 1),
            'higher_hours' => count($higher),
            'moderate_hours' => count($moderate),
            'lower_hours' => $count - count($higher) - count($moderate),
            'flagged' => $flagged,
            'message' => count($flagged)
                ? 'Some forecast hours call for extra preparation. Review the hourly outlook and official advisories.'
                : 'No hours crossed the project’s extra-preparation triggers. Conditions can still change.',
            'advice' => $this->advice($rows, $business),
        ];
    }

    public function bestFlexible(array $hourly, string $date, int $duration, int $earliest,
                                 int $latest, string $business): array
    {
        $candidates = [];
        if ($duration < 2 || $duration > 12 || $latest - $earliest < $duration) {
            return ['best' => null, 'backup' => null, 'candidate_count' => 0];
        }
        for ($start = $earliest; $start + $duration <= $latest; $start++) {
            $candidate = $this->analyze($hourly, $date, $start, $start + $duration, $business);
            if ($candidate !== null) {
                $candidates[] = $candidate;
            }
        }
        usort($candidates, fn ($a, $b) => ($a['avg_score'] <=> $b['avg_score'])
            ?: ($a['higher_hours'] <=> $b['higher_hours'])
            ?: ($a['open_hour'] <=> $b['open_hour']));
        $best = $candidates[0] ?? null;
        $backup = null;
        if ($best) {
            foreach (array_slice($candidates, 1) as $candidate) {
                if ($candidate['open_hour'] !== $best['open_hour']) {
                    $backup = $candidate;
                    break;
                }
            }
        }
        return ['best' => $best, 'backup' => $backup, 'candidate_count' => count($candidates)];
    }

    private function advice(array $rows, string $business): array
    {
        $tips = [];
        $peakRain = max(array_column($rows, 'rain'));
        $peakGust = max(array_column($rows, 'gust'));
        $peakFeels = max(array_column($rows, 'feels'));
        if ($peakRain >= 50) {
            $tips[] = 'Prepare water-resistant covers and storage before higher-rain-chance hours.';
        }
        if ($peakGust >= 35) {
            $tips[] = 'Secure displays and coverings. Check official warnings if gusts increase.';
        }
        if ($peakFeels >= 35) {
            $tips[] = 'Provide shade, ventilation and drinking water during hotter hours.';
        }
        if ($tips === []) {
            $tips[] = 'Conditions look relatively more favorable, but keep rain covers and emergency contacts ready.';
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
