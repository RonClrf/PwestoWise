# PwestoWise v2 — changes to the uploaded project

- Weather-inspired redesigned UI with clear mobile layout.
- Navigation anchors, date shortcuts, chart view switcher, print and copy controls, fixed/flexible forms and user-friendly validation.
- Hourly rain probability and mm, gusts, feels-like heat, precipitation forecast visualization.
- Schedule ranking includes average hourly score, highest single-hour score and flagged-hour fraction, so short adverse periods matter.
- Fixed and flexible schedules stop recommending already elapsed hours for today's date.
- Known Metro Manila / National Capital Region geocoding aliases supported.
- Added automated feature and unit tests; original tests preserved.
- Package is source-only (without vendor/, node_modules/, .env or local SQLite data). Run Composer and npm installation/build after extraction.
- Tested: PHP source lint, Node JS syntax, 6 planner assertions, responsive browser preview dimensions. Not yet tested: entire Laravel PHPUnit suite or live external API integration in this environment.
