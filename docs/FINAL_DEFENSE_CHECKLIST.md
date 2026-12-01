# PwestoWise Final Defense Checklist

## Before the session

- [ ] Verify the serving PHP binary with `php -v`. Arrange approval to upgrade the presentation machine to PHP 8.5.13 or a newer security patch on the supported 8.5 branch. [PHP release announcement](https://www.php.net/releases/8_5_13.php)
- [ ] Run `npm run build` and `php artisan test`. The tested reference is **60 tests, 243 assertions**. Keep a copy of the result ready to show.
- [ ] Stop the Vite development server and run `php scripts/start-presentation.php`. Open `http://127.0.0.1:8000/up`, then open the home page and load a municipality. Health confirms local session and cache dependencies. Loading municipalities checks venue access to PSGC.
- [ ] Submit a fixed forecast on the venue network. Run the Ilagan comparison once before presenting. Forecast cache entries expire in ten minutes and roll over at Manila midnight.
- [ ] Check the narrow layout, projector readability, actual clipboard paste, and print preview on the presentation machine.
- [ ] Open this saved forecast in a separate tab or keep a local copy available. Close environment files, credential dialogs, and log windows before sharing the screen.

## Five-minute demonstration

| Time | Action | What to explain |
| --- | --- | --- |
| 0:00–0:45 | Open PwestoWise. Choose Food, Cagayan, Tuguegarao City, and Tomorrow. | PSGC supplies administrative choices. The server verifies the municipality belongs to the selected province before requesting weather. |
| 0:45–1:45 | Set Fixed hours to 07:00–17:00 and submit. Switch the chart to wind and heat. | The table has ten one-hour intervals. Rain and gust use the ending observation, while feels-like uses the start. |
| 1:45–2:45 | Set Find better hours, 10 hours, 06:00–22:00. Select Isabela and Ilagan. | The planner ranks complete windows, then compares both sites across the selected ten hours. The best hours depend on that day's data. |
| 2:45–3:45 | Show the hourly table and preparation tips. Explain the two scoring formulas. | Common rain inputs keep comparisons fair. Missing amounts are shown as unavailable. A known heavy-rain amount can still trigger preparation advice. |
| 3:45–5:00 | Demonstrate invalid operating hours, then share the tested outage behavior and recovery. | The main forecast survives an optional comparison outage. If the primary provider is unavailable, the UI explains the failure and the team can show the dated saved result below. |

For a cold location outage, say “The location provider is unavailable on this network. Here is a saved forecast captured during rehearsal.” Show the timestamp and forecast date before explaining the table. When access returns, start a fresh plan, follow the location choices, and submit again.

## Panel questions and answers

| Possible question | Suggested answer |
| --- | --- |
| How do you know the coordinates belong to the chosen place? | We first verify the city code belongs to the PSGC parent. The geocoder must match a populated-place feature, Philippines, the normalized name, valid coordinates, and the expected province plus available region and city evidence. If equally credible matches remain, the application shows an ambiguity notice. |
| Why do the two report sections sometimes show different indices? | Schedule candidates can cover different hours, so all candidates share a scoring basis across their feasible windows. The side-by-side comparison calculates a separate pair of indices on the chosen shared hours. Those two indices use the same rain inputs as each other. |
| What happens when one forecast has no rain amount? | If either location lacks amounts for any compared hour, both indices use rain chance for the rain component. The table distinguishes unavailable values from 0.0 mm. Known amounts still inform preparation tips. |
| How are 8- and 10-hour plans evaluated? | Each complete window contains one row per operating hour. Rain and gust represent the preceding interval, so we use the closing timestamp for those readings. Feels-like comes from the opening timestamp of that hour. The ranking uses 65% of average hourly score, 25% of the worst hour, and 10% of the share of flagged hours. |
| What happens when an API is slow or unavailable? | The PHP client bounds each attempt and has a shared outbound time budget. It retries selected transient failures once. If the second location fails, the main result stays visible. If the primary lookup fails, the user gets a recovery message and we can use the saved forecast in the defense. |
| Why does the app use SQLite if it has no login screen? | SQLite stores anonymous sessions and caches provider data. The health route verifies those dependencies so the team can catch a missing database or migration before presenting. |
| What did the tests prove? | 60 tests checked calculation and provider edge cases, optional comparisons, form handling, routes, readiness, and caching. Two browser runs exercised UI controls, and four municipalities were verified against live providers. |
| Can vendors treat the exposure level as an official safety warning? | The index is a project heuristic for comparing forecast exposure. Follow official weather advisories, site rules, and on-the-ground conditions when deciding whether to trade. |

## Saved forecast for offline demonstration

**SAVED FORECAST SNAPSHOT · DEMONSTRATION DATA ONLY**

Captured from the live PwestoWise report on **December 1, 2026 at 14:58:54 PHT**. The forecast is for **December 2, 2026**, a food stall in **Tuguegarao City, Cagayan**, and a fixed **07:00–17:00 PHT** shift. Source data came from PSGC Cloud and Open-Meteo through the local app. Use current forecasts and official advisories for operational decisions. [Open-Meteo](https://open-meteo.com/) · [PSGC Cloud](https://psgc.cloud/)

| Planning index | Average hourly rain chance | Peak gust | Warmest feels-like | Higher exposure hours |
| ---: | ---: | ---: | ---: | ---: |
| 35.3 / 100 | 42% | 25 km/h | 35.1°C | 3 of 10 |

| Hour starts (PHT) | Rain chance | Expected rain | Wind gust | Feels-like at start | Exposure |
| --- | ---: | ---: | ---: | ---: | --- |
| 07:00 | 16% | 0.0 mm | 16 km/h | 28.4°C | Lower |
| 08:00 | 20% | 0.0 mm | 17 km/h | 29.5°C | Lower |
| 09:00 | 27% | 0.1 mm | 17 km/h | 30.8°C | Lower |
| 10:00 | 37% | 0.0 mm | 25 km/h | 31.9°C | Moderate |
| 11:00 | 55% | 0.1 mm | 24 km/h | 33.5°C | Moderate |
| 12:00 | 75% | 0.2 mm | 14 km/h | 35.1°C | Higher |
| 13:00 | 82% | 0.1 mm | 16 km/h | 34.2°C | Higher |
| 14:00 | 64% | 0.0 mm | 18 km/h | 35.0°C | Higher |
| 15:00 | 34% | 0.0 mm | 17 km/h | 34.2°C | Lower |
| 16:00 | 10% | 0.0 mm | 13 km/h | 34.0°C | Lower |

In the same live rehearsal, the 10-hour flexible window started at **12:00** and ended at **22:00 PHT**. Its schedule index was **28.8/100**. The comparison report displayed Ilagan for those same hours. Use the fixed table above to explain interval alignment and the distinction between the average rain chance and the peak exposure hour.
