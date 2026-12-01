# PwestoWise Presentation Readiness Re-audit

**December 1, 2026 · 72/100 → 93/100 · READY FOR PRESENTATION**

The updated score applies to a **loopback classroom demonstration** with a saved forecast ready if the venue cannot reach the providers. The live fixed, flexible, and comparative reports succeeded. The existing audit recorded defects that could block the primary report or mislead a vendor. The corresponding regression cases now pass. The serving interpreter remains PHP 8.5.0, so a move to a security-patched version remains the priority before any shared deployment. [Original audit](PRESENTATION_READINESS_AUDIT.md) · [Remediation findings](REMEDIATION_REPORT.md)

## Verified defense workflow

| Step | Outcome |
| --- | --- |
| Open the planner and select a municipality | Live PSGC populated the province picker and returned Tuguegarao, Ilagan, Solana, and Bayombong through their parent lists. Both test browsers exercised date controls and municipality selection. |
| Generate the fixed ten-hour report | Tuguegarao, December 2, 2026, 07:00–17:00 PHT rendered ten hourly rows. The saved output recorded a 35.3 index, 42% average hourly rain chance, and 25 km/h peak gust. |
| Generate a flexible schedule and compare two places | The live ten-hour Tuguegarao plan selected 12:00–22:00 PHT and rendered the same hours for Ilagan. Browser fixtures verified the 20 comparison rows and shared rain basis when one amount was missing. |
| Check eight-hour vendor shifts | Live Solana and Bayombong plans each returned eight rows for 07:00–15:00 PHT. Tests cover a full eight-hour window on the sixth day ahead and an elapsed start rejection. |
| Explain the result | The report identifies the 60/25/15 hourly weights, the 65/25/10 schedule formula, and the shared-input comparison. Known heavy rain can still prompt preparation when the score uses chance alone. |
| Submit invalid hours or incomplete information | Browser validation explained an invalid shift. Framework tests checked invalid date and field shapes. A missing required gust reading showed an incomplete forecast notice instead of a partial shift. |
| Lose a provider connection | Chrome fixtures exercised connection failure, 503, slow weather, 429, wrong units, and a cold location outage. The primary report survived comparison-only failure and an optional lookup still loading. |
| Restart after a dependency failure | The presentation launcher returned generic 500 responses with an unmigrated disposable database. Both the page and health route returned 200 after migration. A stale request received a 419 recovery link. |

### Performance observations

| Loopback request | Recorded time |
| --- | ---: |
| Cold live homepage | 1,556 ms |
| First live fixed Tuguegarao report | 1,983 ms |
| Repeat of the same fixed report | 111 ms |
| Flexible Tuguegarao report with Ilagan comparison | 1,860 ms |
| First 8-hour Solana and Bayombong reports | 2,152 ms and 5,642 ms |

These are individual requests from the audit machine. Provider latency varied. Production throughput and sustained contention were outside the test scope. The generated JavaScript decreased from 65.20 kB to 5.83 kB. The original database file's SHA-256 matched before and after. The automated suite finished at **60 tests and 243 assertions**, and Composer and npm each returned **zero lockfile advisory matches**.

## ISO/IEC 25010:2023 quality assessment

The nine characteristics organize the product evidence. Formal conformity would require a defined evaluation scope and acceptance criteria. [ISO/IEC 25010:2023](https://www.iso.org/standard/78176.html)

| Characteristic | Assessment | Evidence and remaining limit |
| --- | --- | --- |
| Functional suitability | Strong within sampled coverage | Four municipalities produced live reports. Optional input no longer blocks the primary plan. Coverage still follows the PSGC province hierarchy and geocoder evidence. |
| Performance efficiency | Good for the classroom demo | Cache reuse produced a 111 ms repeat and the frontend ships less JavaScript. One cold municipality took 5.64 seconds. Sustained traffic was unmeasured. |
| Compatibility | Good in the tested environments | Live PSGC and Open-Meteo responses passed validation. Chrome and Edge executed the built application. Other browser engines and physical devices were unverified. |
| Interaction capability | Improved | Clear recovery and loading messages, visible mobile links, optional comparison, and measured 6.16:1 or better hourly label contrast. OS clipboard paste, projector contrast, and assistive technology are manual checks. |
| Reliability | Improved with bounded dependencies | Timeouts, bounded retries, recovery after database migration, and a dated offline snapshot support the defense. Fresh data remains dependent on provider and venue access. |
| Security | Improved with a host prerequisite | The presentation launcher disables debug. Rate limits, security headers, preserved CSRF, and removed storage routes were verified. The host interpreter remains on an older patch. |
| Maintainability | Good | Validation and scoring are covered by focused tests, and the PHP floor agrees with the lockfile. Provider naming aliases and local configuration still need upkeep as services change. |
| Flexibility | Good for the intended scope | Supports fixed and flexible operating windows, cross-province comparison, the four stall categories, and a common fallback when rainfall amount coverage differs. Region-first picking would need more design and provider coverage checks. |
| Safety | Improved | Unconfirmed locations and incomplete windows are rejected. Available substantial rainfall influences preparation guidance. Weather forecasts and local advisories still require vendor judgment. |

## Readiness score

The weights and thresholds are the same as in the original audit. Each deduction below relates to a verified constraint or important unverified condition. The target was 95. The evidence supports 93.

| Area | Original | Updated | Maximum | Remaining deduction |
| --- | ---: | ---: | ---: | --- |
| Functional correctness | 21 | 24 | 25 | Province-based location coverage limits. |
| Security and configuration | 12 | 17 | 20 | Installed PHP patch and shared-host TLS and cookie verification. |
| Reliability and live demo continuity | 13 | 19 | 20 | Live provider access is a condition for a fresh forecast. |
| Interaction and accessibility | 10 | 14 | 15 | Physical devices, assistive technology, and presentation hardware checks. |
| Database and data integrity | 8 | 10 | 10 | The scoped SQLite and provider integrity checks passed. |
| Performance and maintainability | 8 | 9 | 10 | Variable cold latency and a limited performance sample. |
| **Total** | **72** | **93** | **100** | |

The original classification bands are 90–100 READY FOR PRESENTATION, 80–89 READY WITH MINOR FIXES, 60–79 REQUIRES MAJOR FIXES, and 0–59 NOT READY FOR PRESENTATION. The original cap applies to unresolved result-integrity or core-demo blockers. The verified four-place workflow and saved offline example support the classification for the scoped local defense.

## Newly discovered limitations

- **Location coverage.** Live PSGC returned province entries. The application has no region-first workflow for places outside that hierarchy. A synthetic Manila geocoder test passes. The live defense uses municipalities verified through the actual picker. [PSGC v2 API](https://psgc.cloud/api-docs/v2)
- **Cold response variance.** The Bayombong eight-hour report took 5.64 seconds end to end in the live run. Leave room for the progress indicator in the script and retry only after feedback. The single-request figures do not represent a service level.
- **Deployment verification.** The tests used Windows, a loopback server, disposable SQLite, and Chromium browsers. Verify PHP patch level, the venue network, clipboard paste, and print preview on the actual presentation machine. Approval is required for a machine-level PHP update.

**READY FOR PRESENTATION**
