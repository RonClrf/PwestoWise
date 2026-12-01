# PwestoWise Presentation Readiness Audit

**December 1, 2026 · 72/100 · REQUIRES MAJOR FIXES**

## 1. Executive summary

The core vendor journey worked with live data. The local app produced a 10-hour fixed forecast for Tuguegarao City, then recommended a 10-hour flexible shift and compared Ilagan over the same hours. The existing suite passed **30 tests and 121 assertions**. The production asset build and a clean SQLite migration also passed. Browser checks exercised the form, charts, navigation, tables, print action, and simulated provider failures.

Three issues warrant priority before the defense. The installed PHP runtime predates security fixes. A controlled geocoding test returned coordinates for a same-named island as though it were the requested municipality. The report can issue favorable preparation advice during flagged rainfall and compare two indices calculated from different input coverage. The live trial covered two municipalities and succeeded with outbound access available. When access was unavailable, a cold start could display the planner but could not populate locations.

### System and audit scope

The reviewed checkout was at `e1852b0`. PwestoWise is a public planning tool for Philippine outdoor vendors. Laravel 13.44.1 serves Blade pages and validates requests. JavaScript loads municipality choices with Fetch and handles form controls, charts, copying, and printing. Vite 7.3.8 and Tailwind 4.3.5 build the assets. PHP 8.5.0, Node.js 24.20.0, npm 11.19.0, and PHPUnit 12.5.45 were available on the Windows test host.

The browser loads `GET /`, fetches municipalities through `GET /locations/{province}/cities`, and submits `POST /plan`. The controller checks location membership with PSGC Cloud, resolves coordinates with Open-Meteo Geocoding, fetches hourly weather, and renders the planner's calculation. The app uses SQLite for sessions and caches. The routes do not store weather plans or vendor profiles. The execution path starts in [routes/web.php](../routes/web.php#L6).

Registration, login, logout, roles, restricted user pages, business-record CRUD, notifications, application search, and user-facing file transfers fall outside the implemented feature scope. The user, queue, and password-reset tables come from Laravel scaffolding. The on-screen weather report, clipboard summary, and browser print are the relevant reporting features. The checked-in README was the scope reference. The thesis manuscript and panel acceptance criteria were unavailable for comparison. [README.md](../README.md#L1)

Initial review was read-only. Runtime checks used loopback listeners, disposable SQLite databases or in-memory stores, synthetic fixtures, and a small number of ordinary provider requests through the local app. Only this report was added to the checkout. The original SQLite file had the same SHA-256 hash before and after testing. No credential values were recorded. Findings classify a demonstrated failure or observable code/configuration as **Confirmed**, an unverified behavior as **Potential**, and test outcomes as **Passed** or **Not Tested** where applicable. The audit used OWASP ASVS 5.0.0 as a control reference. [OWASP ASVS](https://asvs.owasp.org/)

## 2. Security vulnerability report

The route and code review found no application raw SQL or query built from request input. Location IDs are constrained and checked for parent membership. Blade uses escaped expressions for provider and form values. The browser inserts location labels through `Option` and messages through `textContent`. The `innerHTML` use restores the original submit button markup. These conclusions come from source inspection. The HTTP checks separately verified that missing and stale form tokens returned **419**, a missing path returned **404**, and a GET to the POST-only planner returned **405**. The tested localhost session cookie was HttpOnly and SameSite=Lax. The local HTTP cookie had no Secure flag. [.gitignore](../.gitignore#L1) · [Controller validation](../app/Http/Controllers/PwestoWiseController.php#L67) · [DOM handling](../resources/js/app.js#L18)

Current tracked files and the available Git history showed no committed `.env` or SQLite database. The weather and location services use configured HTTPS endpoints and preserve TLS certificate verification. Composer 2.11.3 reported zero advisories or abandoned packages for the PHP lockfile. npm audit reported zero advisories for the npm dependency tree. Those results cover the registry responses at audit time. The PHP interpreter was assessed separately under SEC-01. [ExternalHttp.php](../app/Services/ExternalHttp.php#L14) · [config/services.php](../config/services.php#L39)

### Confirmed security findings

#### SEC-01 · PHP runtime predates security releases

- **Severity** High. **Status** Confirmed. **Affected feature** PHP runtime used by the local app and test runner. [README.md](../README.md#L9) · [composer.json](../composer.json#L8)
- **Problem and evidence** The local server and CLI used PHP 8.5.0. PHP 8.5.12 shipped fixes for CVE-2026-109618 and CVE-2026-109619, and PHP 8.5.13 was available for Windows when audited. Application-level reachability of individual runtime advisories was unverified. [PHP security release announcement](https://www.php.net/archive/2026.php) · [PHP 8.5 Windows downloads](https://www.php.net/downloads.php?version=8.5)
- **Root cause and impact** The interpreter installed on the machine is older than the branch's security updates. Lockfile advisories and Composer platform checks do not measure interpreter patch status. The risk increases if the development server is exposed to other devices.
- **Recommended solution and verification** Install a current supported PHP 8.5 patch on the presentation machine, verify the CLI and serving process use it, then rerun platform checks, the suite, and the live two-municipality demo.

#### SEC-02 · Debug mode is enabled in the local demo configuration

- **Severity** High if the demo is shared over a network. **Status** Confirmed configuration. **Affected feature** Error rendering. Local `.env:4`. [.env.example](../.env.example#L2) · [config/app.php](../config/app.php#L42)
- **Problem and evidence** The local environment and example set `APP_DEBUG=true`. The isolated HTTP tests deliberately disabled debug output.
- **Root cause and impact** The setup path uses development defaults. An unhandled failure during a projected or shared demo can disclose stack traces, paths, and request context.
- **Recommended solution and verification** Run the presentation instance with debug disabled. In a disposable instance, interrupt the database and confirm the response stays generic and diagnostics remain in local logs.

#### SEC-03 · Public routes have no application rate limit

- **Severity** Medium. **Status** Confirmed code configuration. **Affected feature** Home, municipality lookup, and forecast routes. [routes/web.php](../routes/web.php#L6) · [bootstrap/app.php](../bootstrap/app.php#L13)
- **Problem and evidence** The route inventory showed the `web` group and no throttle for the three application routes. The cold request path can wait on multiple upstream calls. Capacity under heavy traffic was untested.
- **Root cause and impact** Cache reuse is the main control on upstream work. Bursts of cache misses can consume workers and provider quota if the app is shared.
- **Recommended solution and verification** Define limits appropriate to a public planner and the hosting topology. With a small configured test threshold and fake providers, verify ordinary usage and the 429 response.

#### SEC-04 · Shared-host response protections need configuration

- **Severity** Medium for shared hosting. **Status** Confirmed on the tested local response. **Affected feature** HTTP response headers and sessions. [public/.htaccess](../public/.htaccess#L1) · [config/session.php](../config/session.php#L172)
- **Problem and evidence** The local homepage response lacked Content-Security-Policy, X-Content-Type-Options, frame protection, and an explicit Referrer-Policy. A reverse proxy or production deployment was outside the tested environment.
- **Root cause and impact** The application and bundled server configuration do not supply those defenses in the exercised setup. A deployment that copies the local setup misses browser-level protections for embedding and content handling.
- **Recommended solution and verification** Set baseline headers at the chosen host, verify a CSP compatible with the chart's inline styles, and use HTTPS with Secure session cookies if shared. Inspect response headers and exercise the form and chart on that host. [OWASP ASVS](https://asvs.owasp.org/)

#### SEC-05 · Laravel registers unused signed file routes

- **Severity** Low. **Status** Confirmed route surface. **Affected feature** Laravel local storage. [config/filesystems.php](../config/filesystems.php#L32)
- **Problem and evidence** The route list included framework GET and PUT storage handlers. Their implementation checks signatures. The application does not issue storage URLs or display a file-transfer feature.
- **Root cause and impact** The local disk enables framework file serving even though the planner has no related workflow. This adds routes and configuration the team must maintain and explain.
- **Recommended solution and verification** Disable local temporary file serving if the deployment has no consumers. Check route inventory and run the planner and print smoke tests afterward.

### Potential security findings

#### SEC-06 · Validation redirect can receive unexpected old-input types

- **Severity** Medium. **Status** Potential from source. **Affected feature** Form validation and redisplay. [PwestoWiseController.php](../app/Http/Controllers/PwestoWiseController.php#L67) · [index.blade.php](../resources/views/pwestowise/index.blade.php#L67)
- **Problem and evidence** Laravel flashes form input when it redirects after validation failure. Several Blade attributes render raw `old()` values with the expectation of a scalar. The JSON rejection path for invalid text was exercised. The HTML redirect behavior with non-scalar old values was unverified.
- **Root cause and impact** The validation rules and the view's value-shape assumptions are separate. An invalid request that returns to the form could cause a render error while redisplaying a rejected value.
- **Recommended solution and verification** Normalize retained values to their expected types before rendering. Add a regression test for ordinary browser validation redirects with invalid value shapes and require a usable form.

## 3. Functional and edge-case testing

| Check | Status | Observed outcome |
| --- | --- | --- |
| Full existing suite | Passed | `php artisan test --do-not-cache-result` and direct PHPUnit both reported 30 tests and 121 assertions. Data providers were faked by the integration tests. |
| Source syntax, dependencies, and assets | Passed | PHP source lint, JavaScript syntax checks, Composer validation and platform check, and a clean Vite build to a temporary directory succeeded. |
| Home, date shortcuts, reset, and navigation | Passed | Chrome and Edge loaded the planner, showed the empty state, resolved all three desktop navigation targets, applied the date shortcut, and reset the form. |
| Province and municipality selection | Passed | Live PSGC responses included 29 entries for Cagayan and 37 for Isabela. A delayed Chrome fixture verified that a fast province change left only the latest province's options. |
| Fixed shift and report | Passed | Live 07:00–17:00 Tuguegarao plan rendered ten hourly rows. The fixture browser run verified the report and chart. |
| Business-specific preparation tips | Passed | Synthetic plans for food, clothing, produce, and general merchandise each rendered the expected category advice. |
| Flexible shift | Passed | Live planning recommended 12:00–22:00 for the tested date and 10-hour duration. Browser fixtures exercised the alternative, full duration, and invalid-duration feedback. |
| Cross-province comparison | Passed | The live trial rendered Ilagan over the selected Tuguegarao window. Synthetic browser output rendered 20 comparison rows for ten hours across two places. |
| Comparison province without municipality | Confirmed | Native browser validation kept the primary result from submitting. The existing server-side test succeeds for the same logical choice. See FUN-01. |
| Input validation and routing | Passed | Empty input, wrong date format, a 1,000-character code, and today's elapsed starting time returned 422 with a JSON request. Invalid shift order or duration was rejected. A well-formed unknown municipality showed a membership notice. Existing tests cover forecast date bounds and comparison parenthood. |
| Provider failure and partial data | Passed | Synthetic 503, upstream connection exception, missing geocoder choice, and incomplete required forecast data produced usable feedback. A comparison-only provider failure retained the primary result. |
| Slow action and duplicate submission | Passed | During a controlled one-second response delay, Chrome disabled the submit button and displayed progress. An immediate second click was suppressed. Two sequential equivalent valid requests returned consistent output. |
| Chart controls and print | Passed | Chrome and Edge switched rain, wind, and heat labels and pressed states. The Print button invoked the print handler and headless PDF generation succeeded. Physical printer output and final printable pagination were unverified. |
| Clipboard success and denial handling | Passed with a stub | The browser issued the exact summary to a clipboard stub and displayed success or rejection feedback. Rapid repeated copy exposed UI-02. OS clipboard paste was unverified. |
| Stale session and missing token | Passed for rejection | HTTP returned 419 and the standard Page Expired response. Recovery has the limitation in REL-03. |
| Missing database | Confirmed | The local temporary configuration returned a generic 500 on the planner while the health endpoint returned 200. See REL-02. |
| Refresh and two simultaneous requests | Passed in controlled checks | Headless Chrome reloaded a completed POST result and rendered it again. Two independent sessions sent requests in parallel to separate local server processes sharing a disposable SQLite file. Both returned 200 and showed their respective stall advice. Plans have no durable GET URL. Browser-specific resubmission dialogs, interruption mid-submit, and sustained database contention were unverified. |

### Confirmed functional findings

#### FUN-01 · Optional comparison can prevent the primary forecast

- **Severity** Medium. **Status** Confirmed. **Affected feature** Planner form. [resources/js/app.js](../resources/js/app.js#L37) · [index.blade.php](../resources/views/pwestowise/index.blade.php#L131) · [PwestoWiseController.php](../app/Http/Controllers/PwestoWiseController.php#L177)
- **Problem and evidence** Chrome and Edge blocked submission when the comparison province had loaded but its municipality was blank. The backend's existing test verifies that the primary plan can succeed in that state.
- **Root cause and impact** The UI makes the second municipality required when a comparison province exists. A user exploring the options must clear the optional province before getting a primary forecast.
- **Recommended solution and verification** Align the HTML and JavaScript requirement with the controller contract. Test a primary forecast after choosing only a comparison province, and verify full comparisons still require valid membership and a distinct municipality.

#### FUN-02 · A single geocoder match can resolve to the wrong type of place

- **Severity** High. **Status** Confirmed with a synthetic provider response. **Affected feature** Forecast coordinate selection. [OpenMeteoService.php](../app/Services/OpenMeteoService.php#L61)
- **Problem and evidence** A single same-name Philippine result with feature code `ISL` and no administrative fields was accepted for a requested municipality. The existing city-versus-island test covers a response containing multiple candidates. The two live demo municipalities resolved successfully.
- **Root cause and impact** The fallback accepts one exact-name result without administrative data. Settlement-type disambiguation runs only when there are multiple matches. The weather could be calculated for an unrelated location while the report displays the municipality the user selected.
- **Recommended solution and verification** Require a suitable locality feature type, finite geographic coordinates, and reliable administrative or code-based evidence. Add tests for a single incompatible feature, missing admin data, an ambiguous name, and both live demo locations.

#### FUN-03 · Rainfall can trigger a warning while the tips sound favorable

- **Severity** Medium. **Status** Confirmed with a synthetic forecast. **Affected feature** Stall preparation guidance. [VendorForecastPlanner.php](../app/Services/VendorForecastPlanner.php#L63) · [VendorForecastPlanner.php](../app/Services/VendorForecastPlanner.php#L159)
- **Problem and evidence** A two-hour forecast with 6 mm per hour, 10% precipitation probability, mild temperatures, and low gusts flagged both hours. The tips nevertheless opened with “Conditions look relatively more favorable.”
- **Root cause and impact** Rain amount triggers hour flags. Advice only checks rain probability, gusts, and heat. The report can give conflicting preparation signals for the same hours.
- **Recommended solution and verification** Share the rainfall trigger with advice generation and suppress favorable wording when any hour is flagged. Verify amount-only, probability-only, and no-trigger fixtures.

#### FUN-04 · Missing rainfall amounts can distort the location comparison

- **Severity** Medium. **Status** Confirmed with a synthetic forecast. **Affected feature** Planning index and side-by-side comparison. [VendorForecastPlanner.php](../app/Services/VendorForecastPlanner.php#L13) · [index.blade.php](../resources/views/pwestowise/index.blade.php#L215)
- **Problem and evidence** With identical rain probability, gust, and temperature inputs, the test scored **46.5** with 0 mm supplied and **57.3** with rainfall amount absent. The comparison caption still ranks the locations by the two numbers.
- **Root cause and impact** The rain component uses probability alone if the amount is missing and a weighted blend when it is present. Differences in feed completeness can drive the comparison judgment.
- **Recommended solution and verification** Use a common feature set for compared windows or label the scores as incomparable when coverage differs. Test equivalent schedules with both amounts available, both unavailable, and only one available.

### Potential functional finding

#### FUN-05 · Fixed and alternative windows disagree at the top of the hour

- **Severity** Low. **Status** Potential from source. **Affected feature** Today's suggested alternative. [PwestoWiseController.php](../app/Http/Controllers/PwestoWiseController.php#L100) · [PwestoWiseController.php](../app/Http/Controllers/PwestoWiseController.php#L146)
- **Problem and evidence** Today’s fixed validation can accept the current starting hour at exactly minute and second zero. The fixed-mode alternative search always starts with `hour + 1`.
- **Root cause and impact** The controller computes a future-hour boundary twice with different rules. A valid immediate alternative could be omitted at the boundary.
- **Recommended solution and verification** Reuse the calculated next eligible hour and add frozen-clock coverage at the hour boundary and one minute later.

## 4. Database integrity and recovery

On the original SQLite file, a read-only `PRAGMA quick_check` returned `ok`, and `PRAGMA foreign_key_check` returned zero rows. The migration history showed all three migrations. A separate empty SQLite file migrated successfully. Index inspection showed uniqueness for user email and failed-job UUID, primary keys on cache and session identifiers, and indexes on expirations, session activity, and job queue. The session `user_id` column is nullable and indexed with no foreign key. That matches the anonymous workflow. Define ownership and deletion behavior if authenticated sessions enter scope. No vendor-domain relationships, deletes, transaction groups, or business-record duplicates apply. [Session migration](../database/migrations/0001_01_01_000000_create_users_table.php#L30) · [Cache migration](../database/migrations/0001_01_01_000001_create_cache_table.php#L14)

### Confirmed database and reliability findings

#### DAT-01 · The default seeder fails when rerun

- **Severity** Low. **Status** Confirmed. **Affected feature** Repeated setup. [DatabaseSeeder.php](../database/seeders/DatabaseSeeder.php#L16)
- **Problem and evidence** On an in-memory schema, the first seed succeeded and the second raised a unique-constraint exception. One user remained.
- **Root cause and impact** Each run inserts the same demonstration email. The email index properly rejects duplicates. An operator who includes seeding in rehearsal setup can encounter an avoidable failure.
- **Recommended solution and verification** Make the seed idempotent if the placeholder user is needed, or leave seeding out of the public planner setup. Run the chosen seed workflow twice against a disposable database.

#### REL-01 · The cold demo depends on multiple live provider calls

- **Severity** High for a live defense. **Status** Confirmed. **Affected feature** First page load and forecast availability. [PsgcService.php](../app/Services/PsgcService.php#L57) · [OpenMeteoService.php](../app/Services/OpenMeteoService.php#L109) · [ExternalHttp.php](../app/Services/ExternalHttp.php#L14)
- **Problem and evidence** The restricted-network live run left the location list empty and displayed a service notice. The network-enabled trial succeeded. PSGC and geocoding use roughly 24-hour cache lifetimes. Forecasts use ten minutes. After a miss or expiry, the code fetches from upstream synchronously.
- **Root cause and impact** All live data comes from two external services, with no bundled demo dataset or labeled fallback. A cold start during a venue outage can halt the workflow. Warming the forecast cache helps for a short period.
- **Recommended solution and verification** Rehearse on the presentation network and keep a dated, labeled saved example or clearly marked local fixture ready. If fallback support is approved, verify it by opening a clean instance with upstream access disabled and checking that the source and date are visible.

#### REL-02 · Database loss breaks the planner while health still reports success

- **Severity** Medium. **Status** Confirmed. **Affected feature** Session startup, cache, and health checks. [bootstrap/app.php](../bootstrap/app.php#L8) · [config/session.php](../config/session.php#L21) · [config/cache.php](../config/cache.php#L18)
- **Problem and evidence** With the disposable SQLite path unavailable and debug off, the planner returned a generic 500 while `/up` returned 200.
- **Root cause and impact** Database-backed session middleware needs SQLite before controller error handling can run. The health route's current check does not exercise that dependency. A rehearsed launch can appear healthy until the browser opens the planner.
- **Recommended solution and verification** Include a normal planner and session smoke check in setup. If monitoring is needed, make readiness check the dependencies it reports. On a disposable instance, verify the expected readiness response for a missing database and a healthy response after restoration.

#### REL-03 · Session expiry offers no planner-specific recovery

- **Severity** Low. **Status** Confirmed. **Affected feature** Stale form submission. [routes/web.php](../routes/web.php#L9) · [bootstrap/app.php](../bootstrap/app.php#L16) · [index.blade.php](../resources/views/pwestowise/index.blade.php#L67)
- **Problem and evidence** A valid form token without its session returned the generic 419 Page Expired screen. There was no planner-specific retry link or explanation of how to recover the form.
- **Root cause and impact** Laravel's default expired-page rendering handles the failure. A user who leaves the form open may need to navigate back and re-enter the plan.
- **Recommended solution and verification** Add a clear recovery path that starts a new session. In an isolated browser or HTTP session, verify a stale form gets guidance and a fresh form can submit successfully.

### Potential database finding

#### DAT-02 · Provider cache validation is incomplete

- **Severity** Medium. **Status** Potential from source. **Affected feature** Provider data quality and cache. [PsgcService.php](../app/Services/PsgcService.php#L63) · [OpenMeteoService.php](../app/Services/OpenMeteoService.php#L124) · [VendorForecastPlanner.php](../app/Services/VendorForecastPlanner.php#L32)
- **Problem and evidence** PSGC checks the collection shape then accepts entries with code and name present. Forecast validation checks required keys and equal counts. Types, unique timestamps, units, and useful data coverage are only partially checked. The suite verifies that invalid JSON isn't cached and that missing hours are rejected. It does not cover all structurally plausible incomplete or duplicate data.
- **Root cause and impact** Cache admission is weaker than the planner's requirements for a useful response. A provider regression could leave a location list empty or a forecast misleading or unusable for the cache lifetime.
- **Recommended solution and verification** Validate provider schemas and invariants before caching. Add fixtures for invalid records, duplicate times, missing units or series, legitimate empty location results, and recovery after a corrected response.

## 5. UI and UX evaluation

Chrome and Edge exercised the main journey at CSS viewport widths of **320, 375, 768, 1024, and 1440 pixels**. The tested forecast had no page-level horizontal overflow. On narrow layouts, the two wide hourly tables scrolled within their own regions. The result cards and charts kept a consistent color and type hierarchy in desktop and mobile captures. The skip link took focus, form labels were present, and the table regions included keyboard focus and row/column headers. There were zero JavaScript exceptions or console warnings in the focused Chrome interaction run. Physical touch devices, screen readers, Firefox, and Safari were unverified. [index.blade.php](../resources/views/pwestowise/index.blade.php#L12) · [hourly-details.blade.php](../resources/views/pwestowise/hourly-details.blade.php#L18)

### Confirmed UI findings

#### UI-01 · Small forecast labels have insufficient contrast

- **Severity** Medium. **Status** Confirmed. **Affected feature** Hourly exposure labels and projected report readability. [resources/css/app.css](../resources/css/app.css#L4)
- **Problem and evidence** The browser computed a 9 px exposure label using `#8a9aab` over `#f8fbff`. The measured contrast was **2.78:1**, below the 4.5:1 criterion for typical text. The visual issue was apparent in the desktop forecast capture. [WCAG 2.2 contrast criterion](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html)
- **Root cause and impact** Muted text colors and small type are used for data labels. Forecast detail is harder to read on phones and projected screens.
- **Recommended solution and verification** Darken and enlarge data labels while preserving the visual hierarchy. Remeasure contrast in each exposure state and inspect the report on the intended projector.

#### UI-02 · Rapid copy leaves success feedback displayed

- **Severity** Low. **Status** Confirmed with a clipboard stub. **Affected feature** Copy summary button. [resources/js/app.js](../resources/js/app.js#L204)
- **Problem and evidence** Two successful activations close together left “✓ Copied!” visible after the reset delay. The single-click and rejection branches executed with the test clipboard.
- **Root cause and impact** Each activation captures the current button text as the label to restore. A second click can capture the previous transient label, leaving feedback that looks like a new outcome.
- **Recommended solution and verification** Keep a stable original label and reset one feedback timer on repeat. Verify repeated success, permission denial, and pasting on the presentation browser.

#### UI-03 · Main navigation disappears at narrower widths

- **Severity** Low. **Status** Confirmed CSS behavior. **Affected feature** Navigation on phones and narrow presentations. [resources/css/app.css](../resources/css/app.css#L6) · [index.blade.php](../resources/views/pwestowise/index.blade.php#L21)
- **Problem and evidence** At widths of 830 px and below, the header hides Plan a day, Forecast, and Compare places. The page's main actions remain available in the content.
- **Root cause and impact** The responsive header has no equivalent compact links. A mobile user must scroll or use the visible section actions to reach comparison.
- **Recommended solution and verification** Expose the most useful section links in a compact form if mobile navigation is a presentation requirement. Verify keyboard and touch access at 375 px and 768 px.

## 6. Performance assessment

HTTP timings are single requests to the loopback instance on the audit machine. They describe the trial and should not be extrapolated to throughput or percentile targets.

| Operation | Observed time |
| --- | ---: |
| Live home on an empty cache | 971 ms |
| Live Cagayan and Isabela municipality calls | 257 ms and 278 ms |
| First live Tuguegarao fixed forecast after loading municipality choices | 2,547 ms |
| Immediate repeat of the same fixed forecast | 63 ms |
| Live flexible plan plus first Ilagan forecast | 1,880 ms |
| Warm synthetic fixed repeat | 32 ms |
| Browser fixture with a deliberate one-second provider delay | 1,060 ms to response headers |

The build produced about **123.4 kB** of CSS and JavaScript before compression and **39.0 kB** as reported by Vite for gzip. The browser loaded local compiled assets and used native Fetch for municipality selection. The UI uses CSS and Unicode graphics with no large runtime image download observed. The caching arrangement brought the repeat live plan down substantially. A cold plan may make up to seven sequential provider requests if both provinces, both geocodes, and both forecasts are uncached. The helper gives each request an eight-second timeout without a shared end-to-end deadline. Site code has no vendor-domain ORM traversal that would cause a classic N+1 pattern. Query-count instrumentation, production memory/CPU, and load testing were unverified. [Controller request order](../app/Http/Controllers/PwestoWiseController.php#L122) · [ExternalHttp.php](../app/Services/ExternalHttp.php#L14)

### Confirmed performance finding

#### PERF-01 · Forecast processing and frontend bundle include unused work

- **Severity** Low. **Status** Confirmed code paths and measured bundle size. **Affected feature** Forecast and JavaScript startup. [OpenMeteoService.php](../app/Services/OpenMeteoService.php#L113) · [VendorForecastPlanner.php](../app/Services/VendorForecastPlanner.php#L130) · [resources/js/bootstrap.js](../resources/js/bootstrap.js#L1)
- **Problem and evidence** The API requests weather code and actual temperature without consuming them in the report. Flexible scoring rebuilds the timestamp index and computes advice for each candidate. Axios is bundled and exposed globally, while the municipality feature uses Fetch.
- **Root cause and impact** A full forecast analysis runs repeatedly during ranking and the Laravel frontend bootstrap still loads Axios. Resource cost is bounded for the current seven-day horizon and shift limits.
- **Recommended solution and verification** Remove unused fields and Axios after checking all callers. Refactor candidate evaluation only if measurement warrants it. Compare the before and after bundle and verify identical selected windows and report values for the same fixtures.

## 7. ISO/IEC 25010:2023 quality assessment

The nine characteristics below organize the evidence. The readiness score uses the separate project rubric in section 12. A formal ISO compliance determination would require defined acceptance criteria and broader evidence. [ISO/IEC 25010:2023](https://www.iso.org/standard/78176.html)

| Characteristic | Assessment | Evidence |
| --- | --- | --- |
| Functional suitability | Partial | Live fixed, flexible, and two-place reports worked. Optional comparison, exceptional geocodes, rainfall advice, and ranking need correction. |
| Performance efficiency | Adequate for the tested demo | Cache reuse reduced the repeated live plan to 63 ms. Cold calls took up to 2.55 seconds in the trial. Worker capacity and sustained traffic were unmeasured. |
| Compatibility | Partial | Both external provider contracts worked for the sampled places. Chrome and Edge worked. Additional engines, devices, and host configurations were unverified. |
| Interaction capability | Partial | Labeled fields, progress, empty and error states, and responsive tables support the main flow. Contrast and optional-field behavior reduce usability. |
| Reliability | Partial | Test fixtures handled provider failures and preserved the primary result when comparison alone failed. Cold outages and SQLite loss can block the demo. |
| Security | Needs remediation | CSRF rejection, escaped output, HTTPS provider configuration, and current lockfile scans were supported. The local PHP patch level, debug configuration, and missing rate limits need attention. |
| Maintainability | Adequate with targeted improvements | The provider services and scoring class can be tested separately. The controller repeats business boundaries, the presentation CSS is dense, and unused scaffold remains. |
| Flexibility | Partial | Configurable provider endpoints, CA overrides, and fixture-based tests aid adaptation. The model assumes Philippine time, PSGC groupings, and the current daylight scheduling window. |
| Safety | Partial | Incomplete required hours are rejected and reports direct vendors to official advisories. Geocoding and contradictory rainfall advice can still undermine a real-world decision. |

### Confirmed maintainability finding

#### MAINT-01 · Composer's declared PHP floor understates the checkout requirements

- **Severity** Low. **Status** Confirmed manifest mismatch. **Affected feature** Fresh setup and portability. [composer.json](../composer.json#L8) · [composer.lock](../composer.lock#L3292) · [README.md](../README.md#L9)
- **Problem and evidence** The root manifest declares `^8.3`. Locked dependencies require at least PHP 8.4.1. The README already states the stricter requirement and the tested PHP 8.5.0 passed Composer's platform check.
- **Root cause and impact** The root constraint reflects the Laravel skeleton's supported range. A reader relying on the manifest alone can choose a PHP version incompatible with the committed lockfile.
- **Recommended solution and verification** Align the root constraint, supported PHP patch guidance, and lockfile. Validate the manifest and push a clean setup through the documented minimum environment.

The unreferenced welcome view, Laravel user scaffolding, and placeholder example test are candidates for review after the defense. Keep or remove them based on the agreed scope. Split the dense CSS by component when changing related styles. Keep provider selection, scoring, and rendering separable so the application remains explainable. [routes/web.php](../routes/web.php#L6) · [resources/css/app.css](../resources/css/app.css#L1) · [tests/Unit/ExampleTest.php](../tests/Unit/ExampleTest.php#L12)

## 8. Prioritized fixes

| Priority | Work | Acceptance check |
| --- | --- | --- |
| Before the defense | Patch PHP and disable debug on the demo machine. SEC-01, SEC-02 | Verify the serving runtime, run the existing suite, and confirm generic failure rendering. |
| Before presenting output as reliable | Reject unverified locality matches and resolve the rainfall advice and comparison discrepancies. FUN-02 through FUN-04 | Add focused geocoding and scoring regressions. Recheck Tuguegarao and Ilagan with live data. |
| Before the defense | Rehearse the cold and warm live journey and have a labeled backup example. REL-01, REL-02 | Run each plan on the intended network, then practice switching to the backup when location lookup is unavailable. |
| Before the defense | Fix the optional comparison field and improve the report's small-label readability. FUN-01, UI-01 | Verify the main forecast with province alone and inspect a projected report. |
| Before shared hosting | Configure rate limits and response protections, then review the signed storage routes. SEC-03 through SEC-05 | Verify the limits, headers, and cookie properties on the actual host and repeat critical smoke tests. |
| After the above | Address input and provider cache edge cases, seed repeatability, session recovery, clipboard feedback, and unused work. | Run each finding's targeted procedure and rerun the affected suite. |

## 9. Potential panelist questions

1. How do you prove that the selected municipality belongs to the province and that the weather coordinates represent that municipality?
2. Why are rain and gusts read from the interval end while apparent temperature comes from the interval start? [Open-Meteo forecast API](https://open-meteo.com/en/docs)
3. How do the 60/25/15 hourly weights and the average, peak, and flagged-hours terms affect the schedule ranking?
4. How do you compare two municipalities fairly when precipitation amount is missing from one feed?
5. How did you select the project thresholds, and how do they differ from official warnings or decisions about where vending is permitted?
6. What happens if a province lookup or forecast times out during the defense? Can the primary forecast survive comparison-only failure?
7. What happens at the sixth day, during an already-started shift, or when one forecast hour is missing?
8. What does SQLite store if the app has no logins or saved plans? Why can the health route return 200 with SQLite unavailable?
9. What did the 30 tests prove, and which behaviors required a browser or actual provider trial?
10. What would need to change before offering the planner on a shared network?

## 10. Pre-presentation checklist

- [ ] Verify the presentation PHP patch version, installed extensions, debug setting, and loopback serving address.
- [ ] Run the app build and all tests on the exact machine to be used. Confirm the planner opens and the municipality dropdown populates.
- [ ] Run the demo end to end using Food, Cagayan, Tuguegarao City, Tomorrow, and 07:00–17:00. Check the date range and the ten hourly rows.
- [ ] Switch the chart to wind and heat. Try a ten-hour flexible plan, then add Isabela and Ilagan. Verify both locations show the same hours.
- [ ] Rehearse the outage path on the presentation network and keep a dated, clearly labeled snapshot or fixture available. Avoid relying on an old live forecast as evidence of current conditions.
- [ ] Verify actual clipboard paste, print preview, and label legibility on the presentation display.
- [ ] Keep only application and approved evidence windows visible. Confirm no terminal output, environment values, or local logs are projected.
- [ ] Explain the source, interval timing, scoring, cache lifetimes, and limits of the forecasts. Recheck the claims against the thesis manuscript before the defense.

## 11. Remaining risks and limitations

The live integration was sampled in two municipalities during one session. It does not establish nationwide coverage, venue connectivity, provider uptime, forecast accuracy, or behavior under sustained traffic. Firefox, Safari, physical mobile devices, assistive technology, OS clipboard paste, printer pagination, SQLite lock contention, and a full secret scan with a dedicated scanner were unverified. The review inspected the local HTTP setup and lockfiles at the audit date. Any public host requires its own verification. The README screenshots and prior changelog are historical references. Current observations and executed tests determine the outcomes above.

## 12. Presentation readiness score

Maximum points reflect the importance of each area to a live class defense. Points were awarded for verified capability and reduced for confirmed defects or important unverified deployment conditions. The score is an evaluator judgment out of 100. The weight, points, and deductions are shown so the team can rescore after fixes.

| Area | Earned | Maximum | Why points were deducted |
| --- | ---: | ---: | --- |
| Functional correctness | 21 | 25 | Optional comparison behavior and inconsistent forecast or location handling. |
| Security and configuration | 12 | 20 | Older PHP runtime, debug mode, and shared-host control gaps. |
| Reliability and live demo continuity | 13 | 20 | Cold provider dependence, misleading readiness response, and recovery gaps. |
| Interaction and accessibility | 10 | 15 | Contrast and mobile navigation issues, clipboard feedback, and unverified device and assistive coverage. |
| Database and data integrity | 8 | 10 | Seeder repeatability and incomplete validation before caching. |
| Performance and maintainability | 8 | 10 | Serial cold dependency chain, redundant work, and setup constraint mismatch. |
| **Total** | **72** | **100** | |

Classification bands are 90–100 READY FOR PRESENTATION, 80–89 READY WITH MINOR FIXES, 60–79 REQUIRES MAJOR FIXES, and 0–59 NOT READY FOR PRESENTATION. An unresolved issue that can materially mislead a live result or prevent the core demonstration caps the classification at REQUIRES MAJOR FIXES even if the total later crosses 80.

**REQUIRES MAJOR FIXES**
