import './bootstrap';

const form = document.getElementById('planner-form');
if (form) {
    const province = form.querySelector('#province_code');
    const city = form.querySelector('#city_code');
    const compareProvince = form.querySelector('#compare_province_code');
    const compare = form.querySelector('#compare_city_code');
    const date = form.querySelector('#market_date');
    const dateChips = document.querySelectorAll('.date-chip');
    const fixed = form.querySelector('#fixed-fields');
    const flexible = form.querySelector('#flexible-fields');
    const hoursFeedback = form.querySelector('#hours-feedback');
    const errorBox = form.querySelector('#form-inline-error');
    const submit = form.querySelector('#submit-plan');
    const submitLabel = submit?.innerHTML ?? '';

    const showInlineError = (message) => {
        errorBox.textContent = message;
        errorBox.hidden = !message;
    };

    const fillOptions = (element, list, placeholder, selectedValue = '') => {
        element.replaceChildren(new Option(placeholder, ''));
        for (const item of list) {
            if (!item || !item.name || !item.code) continue;
            const option = new Option(item.name, String(item.code));
            option.selected = String(item.code) === String(selectedValue);
            element.add(option);
        }
    };

    function setupMunicipalities(provinceSelect, citySelect, feedback, selectedCity) {
        let pending;
        const initialHint = feedback.textContent;

        async function loadMunicipalities(selection = '') {
            pending?.abort();
            const provinceCode = provinceSelect.value;
            citySelect.disabled = true;
            citySelect.required = Boolean(provinceCode);
            citySelect.setAttribute('aria-busy', String(Boolean(provinceCode)));
            fillOptions(citySelect, [], provinceCode ? 'Loading municipalities…' : 'Select province first');
            feedback.className = 'field-hint';
            feedback.textContent = provinceCode ? 'Loading cities and municipalities…' : initialHint;
            if (!provinceCode) return;

            pending = new AbortController();
            const {signal} = pending;
            try {
                const endpoint = form.dataset.citiesUrl.replace('__CODE__', encodeURIComponent(provinceCode));
                const response = await fetch(endpoint, {headers: {'Accept': 'application/json'}, signal});
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.message || 'Could not load Philippine localities.');
                if (signal.aborted) return;
                const cities = Array.isArray(payload.cities) ? payload.cities : [];
                fillOptions(citySelect, cities, 'Choose a city / municipality', selection);
                citySelect.disabled = cities.length === 0;
                feedback.textContent = cities.length ? '' : 'No municipalities were found. Please choose another province.';
                feedback.className = cities.length ? 'field-hint' : 'field-hint warning';
            } catch (error) {
                if (signal.aborted) return;
                fillOptions(citySelect, [], 'Municipalities unavailable');
                feedback.textContent = error.message || 'Location service temporarily unavailable.';
                feedback.className = 'field-hint warning';
            } finally {
                if (!signal.aborted) citySelect.setAttribute('aria-busy', 'false');
            }
        }

        provinceSelect.addEventListener('change', () => {
            showInlineError('');
            loadMunicipalities();
        });
        citySelect.addEventListener('change', () => showInlineError(''));
        if (citySelect.options.length === 1) {
            loadMunicipalities(selectedCity);
        } else {
            feedback.textContent = '';
        }
    }

    const selectedMode = () => form.querySelector('input[name="schedule_mode"]:checked')?.value || 'fixed';
    const updateMode = () => {
        const isFixed = selectedMode() === 'fixed';
        fixed.hidden = !isFixed;
        flexible.hidden = isFixed;
        for (const input of fixed.querySelectorAll('select')) input.disabled = !isFixed;
        for (const input of flexible.querySelectorAll('select')) input.disabled = isFixed;
        validateSchedule(false);
    };

    function validateSchedule(showError) {
        let message = '';
        if (selectedMode() === 'fixed') {
            const start = Number(form.querySelector('#open_hour').value);
            const end = Number(form.querySelector('#close_hour').value);
            const duration = end - start;
            if (duration < 2 || duration > 12) message = 'Choose an operating shift between 2 and 12 hours.';
            else hoursFeedback.textContent = `We'll analyze all ${duration} hours of your shift, from ${start}:00 to ${end}:00.`;
        } else {
            const start = Number(form.querySelector('#earliest_hour').value);
            const end = Number(form.querySelector('#latest_hour').value);
            const duration = Number(form.querySelector('#duration_hours').value);
            if (end - start < duration) message = 'Your available time range must be long enough for your requested shift.';
            else hoursFeedback.textContent = `We'll compare ${duration}-hour shifts between ${start}:00 and ${end}:00.`;
        }
        hoursFeedback.className = message ? 'field-hint warning' : 'field-hint success';
        if (message) hoursFeedback.textContent = message;
        if (showError) showInlineError(message);
        return !message;
    }

    const updateDateShortcuts = () => {
        for (const button of dateChips) {
            const selected = button.dataset.date === date.value;
            button.classList.toggle('active', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        }
    };

    setupMunicipalities(province, city, form.querySelector('#city-feedback'), form.dataset.currentCity);
    setupMunicipalities(compareProvince, compare, form.querySelector('#compare-city-feedback'), form.dataset.currentCompare);
    for (const input of form.querySelectorAll('input[name="schedule_mode"]')) input.addEventListener('change', updateMode);
    for (const input of form.querySelectorAll('#fixed-fields select, #flexible-fields select')) input.addEventListener('change', () => validateSchedule(false));
    for (const button of dateChips) button.addEventListener('click', () => {
        date.value = button.dataset.date;
        date.dispatchEvent(new Event('change', {bubbles: true}));
    });
    date.addEventListener('change', updateDateShortcuts);
    updateDateShortcuts();
    updateMode();
    form.addEventListener('submit', (event) => {
        showInlineError('');
        if (city.disabled || !city.value) {
            event.preventDefault();
            showInlineError('Choose a valid municipality. If the list is loading, please try again.');
            return;
        }
        if (compare.getAttribute('aria-busy') === 'true') {
            event.preventDefault();
            showInlineError('Comparison municipalities are loading. Wait for the list or select No comparison.');
            return;
        }
        if (compare.value && compare.value === city.value) {
            event.preventDefault();
            showInlineError('For comparison, choose a different municipality.');
            compare.focus();
            return;
        }
        if (!validateSchedule(true)) {
            event.preventDefault();
            return;
        }
        if (!form.checkValidity()) return;
        if (submit) {
            submit.disabled = true;
            submit.textContent = 'Checking weather forecasts…';
        }
    });
    window.addEventListener('pageshow', () => {
        if (submit) {
            submit.disabled = false;
            submit.innerHTML = submitLabel;
        }
    });
}

const chart = document.getElementById('weather-chart');
if (chart) {
    const columns = [...chart.querySelectorAll('.bar-column')];
    const labels = {
        rain: {title: 'Chance of rain (%)', unit: '%', ceiling: 100},
        gust: {title: 'Wind gusts (km/h)', unit: ' km/h', ceiling: Math.max(55, ...columns.map((el) => Number(el.dataset.gust)))},
        feels: {title: 'Feels-like temperature (°C)', unit: '°C', ceiling: Math.max(44, ...columns.map((el) => Number(el.dataset.feels)))},
    };
    const title = document.querySelector('#chart-description');
    const renderMetric = (key) => {
        const metric = labels[key];
        if (!metric) return;
        for (const column of columns) {
            const value = Number(column.dataset[key]);
            const bar = column.querySelector('.bar-fill');
            const valueEl = column.querySelector('.bar-value');
            bar.style.height = `${Math.max(3, Math.min(100, value / metric.ceiling * 100))}%`;
            valueEl.textContent = `${Math.round(value)}${metric.unit}`;
        }
        title.textContent = metric.title;
        chart.setAttribute('aria-label', `${metric.title}, by hour`);
        for (const tab of document.querySelectorAll('.metric-tab')) {
            const active = tab.dataset.metric === key;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-pressed', String(active));
        }
    };
    for (const tab of document.querySelectorAll('.metric-tab')) {
        tab.addEventListener('click', () => renderMetric(tab.dataset.metric));
    }
}

const printButton = document.getElementById('print-plan');
printButton?.addEventListener('click', () => window.print());

const copyButton = document.getElementById('copy-plan');
copyButton?.addEventListener('click', async () => {
    const original = copyButton.textContent;
    try {
        // Clipboard API works on localhost and HTTPS; provide a selection-based fallback.
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(copyButton.dataset.summary);
        } else {
            const temp = document.createElement('textarea');
            temp.value = copyButton.dataset.summary;
            temp.style.position = 'fixed';
            temp.style.opacity = '0';
            document.body.appendChild(temp);
            temp.select();
            const copied = document.execCommand('copy');
            temp.remove();
            if (!copied) throw new Error('Copy unavailable');
        }
        copyButton.textContent = '✓ Copied!';
        window.setTimeout(() => { copyButton.textContent = original; }, 2400);
    } catch {
        copyButton.textContent = 'Copy unavailable';
        window.setTimeout(() => { copyButton.textContent = original; }, 2400);
    }
});
