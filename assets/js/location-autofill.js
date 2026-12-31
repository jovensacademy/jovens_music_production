/* Jovens Academy — timezone detection, geolocation autofill, IP/timezone fallback, masterclass picker.
   Non-blocking: every failure leaves the form fully editable and submittable, and no
   error-style message is ever shown for a failed address lookup. */
(function () {
    'use strict';

    var TIMEZONES = {
        India: ['Asia/Kolkata'],
        USA: ['America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles', 'America/Phoenix', 'America/Anchorage', 'Pacific/Honolulu'],
        Canada: ['America/Toronto', 'America/Vancouver', 'America/Edmonton', 'America/Winnipeg', 'America/Halifax', 'America/St_Johns']
    };
    var DEFAULT_TZ = { India: 'Asia/Kolkata', USA: 'America/New_York', Canada: 'America/Toronto' };
    var COUNTRY_PHONE = { India: '+91', USA: '+1', Canada: '+1' };
    var COUNTRY_CODES = { IN: 'India', US: 'USA', CA: 'Canada' };
    var COUNTRIES = ['India', 'USA', 'Canada'];

    /* IANA timezone -> supported country (used when geocoding / IP lookup is unavailable). */
    var TZ_COUNTRY = {
        'Asia/Kolkata': 'India', 'Asia/Calcutta': 'India',
        'America/New_York': 'USA', 'America/Detroit': 'USA', 'America/Kentucky/Louisville': 'USA',
        'America/Kentucky/Monticello': 'USA', 'America/Indiana/Indianapolis': 'USA', 'America/Indiana/Vincennes': 'USA',
        'America/Indiana/Winamac': 'USA', 'America/Indiana/Marengo': 'USA', 'America/Indiana/Petersburg': 'USA',
        'America/Indiana/Vevay': 'USA', 'America/Indiana/Tell_City': 'USA', 'America/Indiana/Knox': 'USA',
        'America/Chicago': 'USA', 'America/Menominee': 'USA', 'America/North_Dakota/Center': 'USA',
        'America/North_Dakota/New_Salem': 'USA', 'America/North_Dakota/Beulah': 'USA', 'America/Denver': 'USA',
        'America/Boise': 'USA', 'America/Phoenix': 'USA', 'America/Los_Angeles': 'USA', 'America/Anchorage': 'USA',
        'America/Juneau': 'USA', 'America/Sitka': 'USA', 'America/Metlakatla': 'USA', 'America/Yakutat': 'USA',
        'America/Nome': 'USA', 'America/Adak': 'USA', 'Pacific/Honolulu': 'USA', 'America/Puerto_Rico': 'USA',
        'Pacific/Guam': 'USA', 'Pacific/Saipan': 'USA',
        'America/Toronto': 'Canada', 'America/Montreal': 'Canada', 'America/Vancouver': 'Canada',
        'America/Edmonton': 'Canada', 'America/Winnipeg': 'Canada', 'America/Halifax': 'Canada',
        'America/St_Johns': 'Canada', 'America/Regina': 'Canada', 'America/Swift_Current': 'Canada',
        'America/Whitehorse': 'Canada', 'America/Dawson': 'Canada', 'America/Yellowknife': 'Canada',
        'America/Inuvik': 'Canada', 'America/Iqaluit': 'Canada', 'America/Moncton': 'Canada',
        'America/Glace_Bay': 'Canada', 'America/Goose_Bay': 'Canada', 'America/Thunder_Bay': 'Canada',
        'America/Rainy_River': 'Canada', 'America/Rankin_Inlet': 'Canada', 'America/Cambridge_Bay': 'Canada',
        'America/Creston': 'Canada', 'America/Dawson_Creek': 'Canada', 'America/Fort_Nelson': 'Canada',
        'America/Atikokan': 'Canada', 'America/Blanc-Sablon': 'Canada', 'America/Nipigon': 'Canada',
        'America/Pangnirtung': 'Canada', 'America/Resolute': 'Canada'
    };

    var form = document.querySelector('form[data-ja-form]');
    if (!form) {
        return;
    }
    var formType = form.getAttribute('data-form-type') || 'masterclass';

    var countrySelect = document.getElementById('country');
    var ccSelect = document.getElementById('phoneCountryCode');
    var phoneInput = document.getElementById('phone');
    var stateSelect = document.getElementById('stateSelect');
    var cityInput = document.getElementById('city');
    var pincodeInput = document.getElementById('pincode');
    var tzSelect = document.getElementById('timezoneSelect');
    var latInput = document.getElementById('latitude');
    var lngInput = document.getElementById('longitude');
    var sourceInput = document.getElementById('locationSource');
    var useLocationBtn = document.getElementById('useLocationBtn');
    var useLocationLabel = document.getElementById('useLocationLabel');
    var locStatus = document.getElementById('locationStatus');
    var locPill = document.getElementById('locPill');
    var locPillPlace = document.getElementById('locPillPlace');
    var locPillTz = document.getElementById('locPillTz');
    var sessionGroups = document.getElementById('sessionGroups');

    var COUNTRY_DISPLAY = { India: 'India', USA: 'United States', Canada: 'Canada' };
    var REGION_TZ = {
        'Connecticut': 'America/New_York', 'Delaware': 'America/New_York', 'District of Columbia': 'America/New_York',
        'Florida': 'America/New_York', 'Georgia': 'America/New_York', 'Indiana': 'America/New_York',
        'Kentucky': 'America/New_York', 'Maine': 'America/New_York', 'Maryland': 'America/New_York',
        'Massachusetts': 'America/New_York', 'Michigan': 'America/New_York', 'New Hampshire': 'America/New_York',
        'New Jersey': 'America/New_York', 'New York': 'America/New_York', 'North Carolina': 'America/New_York',
        'Ohio': 'America/New_York', 'Pennsylvania': 'America/New_York', 'Rhode Island': 'America/New_York',
        'South Carolina': 'America/New_York', 'Vermont': 'America/New_York', 'Virginia': 'America/New_York',
        'West Virginia': 'America/New_York',
        'Alabama': 'America/Chicago', 'Arkansas': 'America/Chicago', 'Illinois': 'America/Chicago',
        'Iowa': 'America/Chicago', 'Kansas': 'America/Chicago', 'Louisiana': 'America/Chicago',
        'Minnesota': 'America/Chicago', 'Mississippi': 'America/Chicago', 'Missouri': 'America/Chicago',
        'Nebraska': 'America/Chicago', 'North Dakota': 'America/Chicago', 'Oklahoma': 'America/Chicago',
        'South Dakota': 'America/Chicago', 'Tennessee': 'America/Chicago', 'Texas': 'America/Chicago',
        'Wisconsin': 'America/Chicago',
        'Arizona': 'America/Phoenix',
        'Colorado': 'America/Denver', 'Idaho': 'America/Denver', 'Montana': 'America/Denver',
        'New Mexico': 'America/Denver', 'Utah': 'America/Denver', 'Wyoming': 'America/Denver',
        'California': 'America/Los_Angeles', 'Nevada': 'America/Los_Angeles',
        'Oregon': 'America/Los_Angeles', 'Washington': 'America/Los_Angeles',
        'Alaska': 'America/Anchorage', 'Hawaii': 'Pacific/Honolulu',
        'Alberta': 'America/Edmonton', 'British Columbia': 'America/Vancouver', 'Manitoba': 'America/Winnipeg',
        'New Brunswick': 'America/Halifax', 'Newfoundland and Labrador': 'America/St_Johns',
        'Nova Scotia': 'America/Halifax', 'Northwest Territories': 'America/Edmonton',
        'Nunavut': 'America/Winnipeg', 'Ontario': 'America/Toronto', 'Prince Edward Island': 'America/Halifax',
        'Quebec': 'America/Toronto', 'Saskatchewan': 'America/Winnipeg', 'Yukon': 'America/Vancouver'
    };

    var statesByCountry = {};
    var sessionNotes = {};
    var notesJson = document.getElementById('ja-session-notes');
    if (notesJson) {
        try {
            sessionNotes = JSON.parse(notesJson.textContent || '{}') || {};
        } catch (e) {
            sessionNotes = {};
        }
    }
    var statesJson = document.getElementById('ja-states');
    if (statesJson) {
        try {
            statesByCountry = JSON.parse(statesJson.textContent || '{}') || {};
        } catch (e) {
            statesByCountry = {};
        }
    }

    var detectedTz = '';
    try {
        detectedTz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
    } catch (e) {
        detectedTz = '';
    }

    var state = {
        detectedTz: detectedTz,
        locationTz: '',
        countryTouched: form.getAttribute('data-country-prefilled') === '1',
        gpsActive: false,
        locating: false
    };

    function has(arr, v) {
        return Array.isArray(arr) && arr.indexOf(v) !== -1;
    }

    function currentCountry() {
        return countrySelect && has(COUNTRIES, countrySelect.value) ? countrySelect.value : 'India';
    }

    function currentTz() {
        return tzSelect && tzSelect.value ? tzSelect.value : (state.detectedTz || 'Asia/Kolkata');
    }

    function countryForTimezone(tz) {
        return TZ_COUNTRY[String(tz || '')] || '';
    }

    function setStatus(message, tone) {
        if (!locStatus) {
            return;
        }
        locStatus.textContent = message;
        locStatus.classList.remove('is-ok', 'is-warn');
        if (tone === 'ok') {
            locStatus.classList.add('is-ok');
        }
    }

    function setSource(source) {
        if (!sourceInput) {
            return;
        }
        sourceInput.value = source === 'gps' || source === 'ip' ? source : 'manual';
    }

    function formatInTz(utcIso, tz, country) {
        if (!utcIso) {
            return '';
        }
        var date = new Date(utcIso);
        if (isNaN(date.getTime())) {
            return '';
        }
        var locale = country === 'India' ? 'en-IN' : 'en-US';
        try {
            return new Intl.DateTimeFormat(locale, {
                timeZone: tz,
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                timeZoneName: 'short'
            }).format(date);
        } catch (e) {
            try {
                return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
            } catch (e2) {
                return date.toISOString();
            }
        }
    }

    function fetchJson(url) {
        return fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().catch(function () { return null; });
        });
    }

    /* ------------------------- timezone select ------------------------- */
    function buildTimezoneOptions(country, preferredTz) {
        if (!tzSelect) {
            return;
        }
        var list = TIMEZONES[country] || TIMEZONES.India;
        if (tzSelect.tagName === 'SELECT') {
            tzSelect.innerHTML = '';
            list.forEach(function (tz) {
                var opt = document.createElement('option');
                opt.value = tz;
                opt.textContent = tz;
                tzSelect.appendChild(opt);
            });
        }
        var chosen = '';
        if (preferredTz && has(list, preferredTz)) {
            chosen = preferredTz;
        } else if (state.locationTz && has(list, state.locationTz)) {
            chosen = state.locationTz;
        } else if (has(list, state.detectedTz)) {
            chosen = state.detectedTz;
        } else {
            chosen = DEFAULT_TZ[country] || list[0];
        }
        tzSelect.value = chosen || list[0];
    }

    function describeTimezoneClient(tz) {
        if (!tz) {
            return '';
        }
        var longName = '';
        var shortAbbr = '';
        var gmtOffset = '';
        try {
            var now = new Date();
            var longParts = new Intl.DateTimeFormat('en-US', { timeZone: tz, timeZoneName: 'long' }).formatToParts(now);
            var shortParts = new Intl.DateTimeFormat('en-US', { timeZone: tz, timeZoneName: 'short' }).formatToParts(now);
            var offsetParts = new Intl.DateTimeFormat('en-US', { timeZone: tz, timeZoneName: 'shortOffset' }).formatToParts(now);
            longParts.forEach(function (p) { if (p.type === 'timeZoneName') longName = p.value; });
            shortParts.forEach(function (p) { if (p.type === 'timeZoneName') shortAbbr = p.value; });
            offsetParts.forEach(function (p) { if (p.type === 'timeZoneName') gmtOffset = p.value; });
        } catch (e) {
            return tz;
        }
        if (tz === 'Asia/Kolkata') {
            longName = 'India Standard Time';
            shortAbbr = 'IST';
            gmtOffset = 'GMT+5:30';
        }
        if (longName && shortAbbr && gmtOffset && shortAbbr !== gmtOffset) {
            return longName + ' (' + shortAbbr + ' / ' + gmtOffset + ')';
        }
        if (longName && gmtOffset) {
            return longName + ' (' + gmtOffset + ')';
        }
        return longName || tz;
    }

    function formatPillPlace(city, region, countryKey) {
        var countryLabel = COUNTRY_DISPLAY[countryKey] || countryKey || 'India';
        var c = String(city || '').trim();
        var s = String(region || '').trim();
        if (c && s) {
            var cl = c.toLowerCase();
            var sl = s.toLowerCase();
            if (cl === sl || cl === sl + ' city') {
                return s + ', ' + countryLabel;
            }
            return c + ', ' + s + ', ' + countryLabel;
        }
        if (s) {
            return s + ', ' + countryLabel;
        }
        if (c) {
            return c + ', ' + countryLabel;
        }
        return countryLabel;
    }

    function updateLocationPill(overridePlace, overrideTzLabel, isLoading) {
        if (!locPill) {
            return;
        }
        locPill.classList.toggle('is-loading', !!isLoading);
        var country = currentCountry();
        var city = cityInput ? cityInput.value : '';
        var region = stateSelect ? stateSelect.value : '';
        if (locPillPlace) {
            locPillPlace.textContent = overridePlace || formatPillPlace(city, region, country);
        }
        if (locPillTz) {
            locPillTz.textContent = overrideTzLabel || describeTimezoneClient(currentTz());
        }
    }

    function updateLocalTimes() {
        var tz = currentTz();
        var country = currentCountry();
        Array.prototype.forEach.call(document.querySelectorAll('[data-utc]'), function (node) {
            if (node.closest && node.closest('.ja-session-option, .ja-session-row')) {
                return; // session option text handled below
            }
            if (node.id === 'infoLocalTime') {
                return; // left panel handled by updateInfoPanel()
            }
            var label = node.getAttribute('data-local-label') || '';
            var text = formatInTz(node.getAttribute('data-utc'), tz, country);
            node.textContent = label ? label + text : text;
        });
        Array.prototype.forEach.call(document.querySelectorAll('.ja-session-body__local[data-utc]'), function (node) {
            var text = formatInTz(node.getAttribute('data-utc'), tz, country);
            node.textContent = text ? 'Your time: ' + text : '';
        });
        updateInfoPanel();
        updateLocationPill('', '', false);
    }

    function updateInfoPanel() {
        if (formType !== 'masterclass') {
            return;
        }
        var checked = form.querySelector('input[name="masterclass_session_id"]:checked');
        var titleEl = document.getElementById('infoTitle');
        var sessionTimeEl = document.getElementById('infoSessionTime');
        var localTimeEl = document.getElementById('infoLocalTime');
        var regionEl = document.getElementById('infoRegion');
        if (!checked) {
            // Never leave a "detecting your timezone…" placeholder behind.
            if (localTimeEl) {
                localTimeEl.textContent = '';
            }
            return;
        }
        var title = checked.getAttribute('data-title') || '';
        var region = checked.getAttribute('data-region') || '';
        var display = checked.getAttribute('data-display') || '';
        var utc = checked.getAttribute('data-utc') || '';
        var dateEl = document.getElementById('infoDate');
        var timeEl = document.getElementById('infoTime');
        if (dateEl && checked.getAttribute('data-date')) {
            dateEl.textContent = checked.getAttribute('data-date');
        }
        if (timeEl && checked.getAttribute('data-time')) {
            timeEl.textContent = checked.getAttribute('data-time');
        }
        if (titleEl && title) {
            titleEl.textContent = title;
        }
        if (regionEl) {
            regionEl.textContent = region;
        }
        if (sessionTimeEl) {
            sessionTimeEl.textContent = display;
        }
        if (localTimeEl) {
            var local = formatInTz(utc, currentTz(), currentCountry());
            localTimeEl.textContent = local ? 'Your time: ' + local : '';
        }
    }

    /* ------------------------- states ------------------------- */
    function fillStates(country, preferredState) {
        if (!stateSelect) {
            return;
        }
        var list = statesByCountry[country] || [];
        stateSelect.innerHTML = '';
        var placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Select state';
        stateSelect.appendChild(placeholder);
        list.forEach(function (name) {
            var opt = document.createElement('option');
            opt.value = name;
            opt.textContent = name;
            stateSelect.appendChild(opt);
        });
        if (preferredState) {
            selectStateByName(preferredState);
        }
    }

    function selectStateByName(name) {
        if (!stateSelect || !name) {
            return false;
        }
        var wanted = String(name).toLowerCase();
        var options = stateSelect.options;
        for (var i = 0; i < options.length; i++) {
            if (options[i].value && options[i].value.toLowerCase() === wanted) {
                stateSelect.value = options[i].value;
                return true;
            }
        }
        return false;
    }

    /* ------------------------- masterclass sessions ------------------------- */
    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function renderSessions(groups, keepSelection) {
        if (!sessionGroups || !Array.isArray(groups)) {
            return;
        }
        var html = '';
        groups.forEach(function (group) {
            var sessions = Array.isArray(group.sessions) ? group.sessions : [];
            if (!sessions.length) {
                return;
            }
            html += '<div class="ja-session-group" data-country="' + escapeHtml(group.key) + '">';
            html += '<p class="ja-mc-sessions__note">' + escapeHtml(sessionNotes[group.key] || 'Select one upcoming session.') + '</p>';
            sessions.forEach(function (s) {
                var id = 'ms-' + s.id;
                var dateLabel = s.display_date_long || s.display_date || s.display || '';
                html += '<label class="ja-session-row" for="' + id + '" title="' + escapeHtml(s.title || '') + '">'
                    + '<input type="radio" id="' + id + '" name="masterclass_session_id" value="' + escapeHtml(s.id) + '"'
                    + ' data-country="' + escapeHtml(group.key) + '"'
                    + ' data-utc="' + escapeHtml(s.starts_at_utc || '') + '"'
                    + ' data-display="' + escapeHtml(s.display || '') + '"'
                    + ' data-date="' + escapeHtml(dateLabel) + '"'
                    + ' data-time="' + escapeHtml(s.display_time || '') + '"'
                    + ' data-title="' + escapeHtml(s.title || '') + '"'
                    + ' data-region="' + escapeHtml(s.region || '') + '"'
                    + (keepSelection === String(s.id) ? ' checked' : '') + ' required>'
                    + '<span class="ja-session-radio" aria-hidden="true"></span>'
                    + '<span class="ja-session-row__date">' + escapeHtml(dateLabel) + '</span>'
                    + '<span class="ja-session-row__time">' + escapeHtml(s.display_time || '') + '</span>'
                    + '</label>';
            });
            html += '</div>';
        });
        if (!html) {
            html = '<p class="ja-sessions__empty">No upcoming masterclasses are scheduled right now. Please check back soon.</p>';
        }
        sessionGroups.innerHTML = html;
        filterSessionsByCountry(keepSelection);
    }

    function filterSessionsByCountry(keepSelection) {
        if (!sessionGroups) {
            return;
        }
        var country = currentCountry();
        var groups = sessionGroups.querySelectorAll('.ja-session-group');
        var visible = null;
        Array.prototype.forEach.call(groups, function (g) {
            var show = g.getAttribute('data-country') === country;
            g.hidden = !show;
            if (show && !visible) {
                visible = g;
            }
        });
        if (visible) {
            var checked = form.querySelector('input[name="masterclass_session_id"]:checked');
            if (!checked || checked.getAttribute('data-country') !== country) {
                var first = visible.querySelector('input[name="masterclass_session_id"]');
                if (first) {
                    first.checked = true;
                }
            }
        }
        updateLocalTimes();
    }

    function loadSessions() {
        if (formType !== 'masterclass') {
            return;
        }
        var existing = form.querySelector('input[name="masterclass_session_id"]:checked');
        var keep = existing ? existing.value : '';
        fetchJson('/api/masterclass-list.php').then(function (data) {
            if (data && data.success && Array.isArray(data.groups)) {
                renderSessions(data.groups, keep);
            } else {
                filterSessionsByCountry(keep);
            }
        }).catch(function () {
            filterSessionsByCountry(keep);
        });
    }

    /* ------------------------- country / geo handling ------------------------- */
    function syncPhonePlaceholder() {
        if (!phoneInput || !ccSelect) {
            return;
        }
        phoneInput.placeholder = ccSelect.value === '+1' ? '212 555 0199' : '98765 43210';
    }

    function stripDuplicateDialCode() {
        if (!phoneInput || !ccSelect || !phoneInput.value) {
            return;
        }
        var cc = String(ccSelect.value || '').replace(/\D/g, '');
        if (!cc) {
            return;
        }
        var raw = phoneInput.value.trim();
        var re = new RegExp('^\\+?0*' + cc + '[\\s\\-().]*(\\d[\\d\\s\\-().]{8,})$');
        var m = raw.match(re);
        if (m) {
            var restDigits = m[1].replace(/\D/g, '');
            if (restDigits.length === 10) {
                phoneInput.value = m[1].trim();
            }
        }
    }

    function applyCountry(country, reason) {
        if (!has(COUNTRIES, country)) {
            country = 'India';
        }
        if (countrySelect) {
            countrySelect.value = country;
        }
        if (ccSelect && COUNTRY_PHONE[country]) {
            ccSelect.value = COUNTRY_PHONE[country];
            syncPhonePlaceholder();
        }
        var preferredTz = '';
        if (reason === 'gps' && state.locationTz && has(TIMEZONES[country] || [], state.locationTz)) {
            preferredTz = state.locationTz;
        }
        buildTimezoneOptions(country, preferredTz);
        fillStates(country, '');
        if (formType === 'masterclass') {
            filterSessionsByCountry('');
        }
        updateLocalTimes();
    }

    function fillIfEmpty(el, value) {
        if (el && value && !el.value) {
            el.value = value;
        }
    }

    function applyGeoResult(res, source) {
        var countryKey = res.country_key || COUNTRY_CODES[String(res.country_code || '').toUpperCase()] || countryForTimezone(res.timezone) || '';
        if (has(COUNTRIES, countryKey)) {
            if (res.timezone) {
                state.locationTz = res.timezone;
            }
            if (source === 'gps' || !state.countryTouched) {
                applyCountry(countryKey, source);
            }
            if (res.timezone && has(TIMEZONES[currentCountry()] || [], res.timezone) && tzSelect) {
                tzSelect.value = res.timezone;
            }
        }
        if (formType === 'masterclass') {
            if (source === 'gps') {
                if (cityInput && res.city) {
                    cityInput.value = res.city;
                    cityInput.setAttribute('data-autofilled', '1');
                }
                if (pincodeInput && res.pincode) {
                    pincodeInput.value = res.pincode;
                }
                if (stateSelect && res.state) {
                    selectStateByName(res.state);
                }
            } else {
                fillIfEmpty(cityInput, res.city);
                fillIfEmpty(pincodeInput, res.pincode);
                if (stateSelect && !stateSelect.value && res.state) {
                    selectStateByName(res.state);
                }
            }
        }
        setSource(source);
        updateLocalTimes();
        updateLocationPill('', res.timezone_label || '', false);
    }

    /**
     * Last-resort fallback: infer the country from the browser timezone and fill only
     * country / phone code / timezone. State, city and pincode stay editable and empty.
     */
    function applyTimezoneFallback(source) {
        var tz = state.detectedTz || currentTz();
        var countryKey = countryForTimezone(tz);
        if (countryKey && has(COUNTRIES, countryKey) && !state.countryTouched) {
            state.locationTz = tz;
            applyCountry(countryKey, 'timezone');
            // Only assign a zone that exists in this country's options (e.g. Chrome may
            // report Asia/Calcutta while the India list contains Asia/Kolkata).
            if (tzSelect && has(TIMEZONES[countryKey] || [], tz)) {
                tzSelect.value = tz;
            }
            updateLocalTimes();
        }
        setSource(source);
    }

    function fallbackToIpOrTimezone(permissionDenied, keepGpsSource) {
        var gpsSource = keepGpsSource === true;
        fetchJson('/api/location.php?action=ip').then(function (res) {
            var countryKey = '';
            if (res) {
                countryKey = res.country_key || COUNTRY_CODES[String(res.country_code || '').toUpperCase()] || '';
            }
            if (res && !res.empty && has(COUNTRIES, countryKey)) {
                applyGeoResult(res, 'ip');
                setStatus('Location set from your network. You can edit any field.', 'ok');
            } else {
                applyTimezoneFallback(gpsSource ? 'gps' : 'manual');
                if (permissionDenied) {
                    setStatus('Location permission not granted — using your device timezone. You can edit any field.', '');
                } else {
                    setStatus('Location set from your device timezone. You can edit any field.', '');
                }
            }
        }).catch(function () {
            applyTimezoneFallback(gpsSource ? 'gps' : 'manual');
            setStatus('Location set from your device timezone. You can edit any field.', '');
        });
    }

    /* ------------------------- geolocation ------------------------- */
    function locate() {
        if (state.locating) {
            return;
        }
        if (!('geolocation' in navigator)) {
            fallbackToIpOrTimezone(false, false);
            return;
        }
        state.locating = true;
        if (useLocationBtn) {
            useLocationBtn.disabled = true;
        }
        if (useLocationLabel) {
            useLocationLabel.textContent = 'Locating…';
        }
        updateLocationPill('Detecting location…', '', true);
        setStatus('Checking your location…', '');

        navigator.geolocation.getCurrentPosition(function (position) {
            state.gpsActive = true;
            if (latInput) {
                latInput.value = Number(position.coords.latitude).toFixed(7);
            }
            if (lngInput) {
                lngInput.value = Number(position.coords.longitude).toFixed(7);
            }
            setSource('gps');
            setStatus('Location found — filling your address…', '');
            var url = '/api/location.php?action=reverse&lat=' + encodeURIComponent(latInput ? latInput.value : '')
                + '&lng=' + encodeURIComponent(lngInput ? lngInput.value : '')
                + '&tz=' + encodeURIComponent(state.detectedTz || '');
            fetchJson(url).then(function (res) {
                if (res && res.success && (res.country_key || res.timezone)) {
                    applyGeoResult(res, 'gps');
                    if (res.country_key) {
                        if (res.partial || res.fallback) {
                            setStatus('Location set to ' + res.country + '. Add your city and pincode to finish.', '');
                        } else {
                            setStatus('Address auto-filled from your location. You can edit any field.', 'ok');
                        }
                    } else {
                        setStatus('Coordinates saved. Please choose your country and complete your address.', '');
                    }
                } else {
                    // Reverse geocoding failed: keep coordinates, infer country from timezone.
                    fallbackToIpOrTimezone(false, true);
                }
                state.locating = false;
                if (useLocationBtn) {
                    useLocationBtn.disabled = false;
                }
                if (useLocationLabel) {
                    useLocationLabel.textContent = 'Use current location';
                }
            }).catch(function () {
                fallbackToIpOrTimezone(false, true);
                state.locating = false;
                if (useLocationBtn) {
                    useLocationBtn.disabled = false;
                }
                if (useLocationLabel) {
                    useLocationLabel.textContent = 'Use current location';
                }
            });
        }, function (error) {
            state.locating = false;
            state.gpsActive = false;
            if (useLocationBtn) {
                useLocationBtn.disabled = false;
            }
            if (useLocationLabel) {
                useLocationLabel.textContent = 'Use current location';
            }
            updateLocationPill('', '', false);
            fallbackToIpOrTimezone(!!error && error.code === 1, false);
        }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 });
    }

    /* ------------------------- live country + pincode lookup ------------------------- */
    var pinTimer = null;
    var pinSeq = 0;

    function isCompletePostalCode(country, raw) {
        var v = String(raw || '').trim();
        if (!v) {
            return false;
        }
        if (country === 'India') {
            var d = v.replace(/\D/g, '');
            return /^[1-9]\d{5}$/.test(d);
        }
        if (country === 'USA') {
            return /^\d{5}(?:-\d{4})?$/.test(v);
        }
        if (country === 'Canada') {
            var ca = v.replace(/[\s-]+/g, '').toUpperCase();
            return /^[A-CEGHJ-NPR-TVXY]\d[A-CEGHJ-NPR-TV-Z](?:\d[A-CEGHJ-NPR-TV-Z]\d)?$/.test(ca);
        }
        return false;
    }

    function schedulePincodeLookup(immediate) {
        if (formType !== 'masterclass' || !pincodeInput) {
            return;
        }
        if (pinTimer) {
            clearTimeout(pinTimer);
            pinTimer = null;
        }
        var country = currentCountry();
        var rawPin = pincodeInput.value.trim();
        if (!isCompletePostalCode(country, rawPin)) {
            updateLocationPill('', '', false);
            return;
        }
        var seq = ++pinSeq;
        pinTimer = setTimeout(function () {
            updateLocationPill('', 'Resolving timezone…', true);
            var url = '/api/location.php?action=pincode&country=' + encodeURIComponent(country)
                + '&pincode=' + encodeURIComponent(rawPin);
            fetchJson(url).then(function (res) {
                if (seq !== pinSeq) {
                    return;
                }
                if (res && res.success) {
                    var allowedTz = TIMEZONES[country] || [];
                    if (res.timezone && has(allowedTz, res.timezone)) {
                        state.locationTz = res.timezone;
                        if (tzSelect) {
                            tzSelect.value = res.timezone;
                        }
                    }
                    if (res.state && stateSelect) {
                        selectStateByName(res.state);
                    }
                    if (res.city && cityInput && (!cityInput.value || cityInput.getAttribute('data-autofilled') === '1')) {
                        cityInput.value = res.city;
                        cityInput.setAttribute('data-autofilled', '1');
                    }
                    var resolvedPlace = formatPillPlace(
                        (cityInput && cityInput.value) || res.city || '',
                        (stateSelect && stateSelect.value) || res.state || '',
                        country
                    );
                    updateLocalTimes();
                    updateLocationPill(resolvedPlace, res.timezone_label || '', false);
                } else {
                    updateLocationPill('', '', false);
                }
            }).catch(function () {
                if (seq === pinSeq) {
                    updateLocationPill('', '', false);
                }
            });
        }, immediate ? 0 : 320);
    }

    /* ------------------------- initialisation ------------------------- */
    function init() {
        // 1. Timezone auto-detect via Intl — set the dropdown immediately.
        var tzCountry = countryForTimezone(state.detectedTz);
        if (countrySelect) {
            if (!state.countryTouched && tzCountry && has(COUNTRIES, tzCountry)) {
                state.locationTz = state.detectedTz;
                applyCountry(tzCountry, 'timezone');
            } else {
                buildTimezoneOptions(currentCountry(), '');
                fillStates(currentCountry(), stateSelect ? stateSelect.value : '');
            }
        }
        setStatus('Timezone set to ' + currentTz() + '.', '');

        // 2. Sessions rendered from the server; refresh from the live API.
        loadSessions();
        updateLocalTimes();

        // 3. Event wiring.
        if (countrySelect) {
            countrySelect.addEventListener('change', function () {
                state.countryTouched = true;
                state.locationTz = DEFAULT_TZ[countrySelect.value] || '';
                if (sourceInput && sourceInput.value !== 'gps') {
                    sourceInput.value = 'manual';
                }
                if (cityInput && cityInput.getAttribute('data-autofilled') === '1') {
                    cityInput.value = '';
                }
                applyCountry(countrySelect.value, 'manual');
                schedulePincodeLookup(true);
            });
        }
        if (ccSelect) {
            syncPhonePlaceholder();
            ccSelect.addEventListener('change', function () {
                syncPhonePlaceholder();
                stripDuplicateDialCode();
            });
        }
        if (phoneInput) {
            phoneInput.addEventListener('blur', stripDuplicateDialCode);
        }
        if (stateSelect) {
            stateSelect.addEventListener('change', function () {
                var country = currentCountry();
                var mappedTz = REGION_TZ[stateSelect.value] || '';
                if (mappedTz && has(TIMEZONES[country] || [], mappedTz)) {
                    state.locationTz = mappedTz;
                    if (tzSelect) {
                        tzSelect.value = mappedTz;
                    }
                }
                updateLocalTimes();
            });
        }
        if (cityInput) {
            cityInput.addEventListener('input', function () {
                cityInput.removeAttribute('data-autofilled');
                updateLocationPill('', '', false);
            });
        }
        if (pincodeInput) {
            pincodeInput.addEventListener('input', function () {
                schedulePincodeLookup(false);
            });
            pincodeInput.addEventListener('change', function () {
                schedulePincodeLookup(true);
            });
        }
        if (tzSelect) {
            tzSelect.addEventListener('change', updateLocalTimes);
        }
        if (sessionGroups) {
            sessionGroups.addEventListener('change', function (event) {
                if (event.target && event.target.name === 'masterclass_session_id') {
                    updateLocalTimes();
                }
            });
        }
        if (useLocationBtn) {
            useLocationBtn.addEventListener('click', locate);
        }

        // 4. Refresh pill & resolve prefilled pincode if any (optional GPS stays on button click).
        updateLocationPill('', '', false);
        if (pincodeInput && pincodeInput.value.trim()) {
            schedulePincodeLookup(true);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
