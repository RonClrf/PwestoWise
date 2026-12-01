# PwestoWise

**ITE 119 · Laravel 13 · PSGC Cloud and Open-Meteo**

PwestoWise helps outdoor vendors in the Philippines answer a practical question: **When and where should I set up my stall, given the weather forecast?** Food, clothing, produce, and general merchandise vendors can check a fixed shift or find the best full-length shift within their available hours. The app shows hourly rain, wind, and heat, gives preparation tips for the selected business type, and can compare a second municipality over the same hours.

## Run locally

Install PHP 8.4.1 or newer with cURL, PDO SQLite, and the Composer-required extensions. You also need Composer 2 and Node.js 20.19+ on the 20.x line or Node.js 22.12+. From the folder containing `artisan`, run the following in PowerShell on a fresh checkout:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/database.sqlite
php artisan migrate
npm install
npm run build
php artisan serve
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000) and keep the server running. For an existing installation, reuse its `.env`, application key, and SQLite file. The live planner needs internet access to PSGC Cloud and Open-Meteo.

If a live request fails, check `storage/logs/laravel.log`. If PHP reports a certificate validation error on Windows, set `HTTP_CA_BUNDLE` in `.env` to a trusted CA bundle, or configure `curl.cainfo` in the CLI `php.ini`, then restart the server with TLS verification enabled.

## Run the presentation instance

After building the frontend, stop any Vite development server and run `php scripts/start-presentation.php`. The launcher binds to `127.0.0.1:8000` and disables debug for the server process. Open `/up` to verify the configured cache and session database, then open `/` and load municipalities to check provider access. Verify the serving PHP version before the defense. The Windows runtime recommendation for this audit is [PHP 8.5.13 or a newer security patch on the 8.5 branch](https://www.php.net/releases/8_5_13.php).

Use the [final defense checklist and dated backup](docs/FINAL_DEFENSE_CHECKLIST.md) for the rehearsal. For a shared deployment, configure TLS and Secure session cookies at the actual host and verify both before use.

## API endpoints and caching

| External endpoint | What the app requests | Cache and reason |
| --- | --- | --- |
| `GET https://psgc.cloud/api/v2/provinces` | PSGC province names and codes | **24 hours** for the list. Administrative lists change infrequently. |
| `GET https://psgc.cloud/api/v2/provinces/{code}/cities-municipalities` | Valid cities and municipalities in the selected province | **24 hours** per province. Changing the selection back can reuse the same list. |
| `GET https://geocoding-api.open-meteo.com/v1/search` | Philippine candidates for the selected locality name. The server matches the locality and province before using the coordinates. | **24 hours** per matched locality and province. Coordinates for established localities are stable, so repeated plans reuse the match. |
| `GET https://api.open-meteo.com/v1/forecast` | Seven days of hourly precipitation probability, precipitation, wind gusts, and apparent temperature in Asia/Manila time | **10 minutes** per coordinate pair and Manila date. Repeat plans can reuse hourly data while the feed refreshes regularly. |

The browser loads `GET /`, fetches locality choices from `GET /locations/{province}/cities`, and submits the form to `POST /plan`. The Laravel routes use the upstream data caches listed above. Provider errors can be retried on the next request.

The planner weights rain, gusts, and feels-like heat at 60%, 25%, and 15% per hour. The schedule index combines the average hourly score (65%), the highest hourly score (25%), and the share of flagged hours (10%). A lower score means less relative forecast exposure under the project's rules. The planner ranks complete shifts and uses the same rain inputs for all candidate windows or both places in a comparison. When rainfall amount is incomplete, the ranking uses rain chance for all options while retaining available amounts in the hourly table and preparation guidance. Follow official weather advisories for severe conditions.

## Run the tests offline

After installing dependencies and building the assets, run:

```powershell
php artisan test
```

Feature tests use Laravel's `Http::fake()` for PSGC and Open-Meteo and `Http::preventStrayRequests()` to reject unmocked requests. Test cache and sessions use in-memory drivers. The suite covers forecast success and outages, incomplete data, validation, location comparisons, and schedule scoring.

## Screenshots

### Main forecast result

Live forecast for a food stall in Tuguegarao City, Cagayan, with a 07:00–17:00 shift.

![Market day outlook with the operating window, weather metrics, and hourly forecast chart](docs/screenshots/main-result.png)

### Weather service error

A separate local instance simulated an unreachable forecast provider. The app showed the message and kept the form available.

![Weather service error message above the planner form with the chosen date and locality](docs/screenshots/error-state.png)

### Passing tests

The screenshot shows the output of the offline test run.

![Artisan test output showing 30 tests passed with 121 assertions](docs/screenshots/passing-tests.png)

## Five-minute class demo

| Time | What to show | Code to be ready to explain |
| --- | --- | --- |
| 0:00–0:45 | Introduce the outdoor vendor's planning question. Pick a business type, province, and municipality. | Why does `PsgcService` check the province before listing municipalities? |
| 0:45–2:15 | Submit a fixed shift for tomorrow. Show the hourly chart and switch from rain to wind or heat. | How does `OpenMeteoService` match locality names to coordinates, and why does the forecast cache expire faster than the location caches? |
| 2:15–3:45 | Try flexible hours or compare two municipalities over the same shift. | How does `VendorForecastPlanner` choose a window that fits the full requested duration? |
| 3:45–5:00 | Show the outage screenshot and the passing test run. | How do `Http::fake()` and `Http::preventStrayRequests()` let you test an outage without a live API call? |

Assign these segments among the group so every member presents part of the app and answers one question about their code.

## Credits

Weather data by [Open-Meteo](https://open-meteo.com/) (CC BY 4.0). Philippine administrative names and codes by [PSGC Cloud](https://psgc.cloud/). The weather cards and hourly layout took inspiration from MSN Weather.
