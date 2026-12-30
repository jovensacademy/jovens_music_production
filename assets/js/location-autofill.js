/**
 * Shared Location Auto-Fill & Timezone Detection
 * - Detects browser timezone via Intl.DateTimeFormat().resolvedOptions().timeZone
 * - Provides "Use My Current Location" button using Browser Geolocation + /api/location.php?action=reverse
 * - Keeps all fields editable and never blocks submission if permission is denied
 */
(function () {
    'use strict';

    window.initLocationAutofill = function (options) {
        const countrySelect = document.getElementById(options.countryId || 'country_id');
        const countryCodeInput = document.getElementById(options.countryCodeId || 'country_code');
        const stateInput = document.getElementById(options.stateId || 'state_name');
        const cityInput = document.getElementById(options.cityId || 'city_name');
        const pinInput = document.getElementById(options.pinId || 'pin_code');
        const tzSelect = document.getElementById(options.timezoneId || 'selected_timezone');
        const browserTzInput = document.getElementById(options.browserTzId || 'browser_timezone');
        const geoPermInput = document.getElementById(options.geoPermId || 'geolocation_permission');
        const latInput = document.getElementById(options.latId || 'latitude');
        const lonInput = document.getElementById(options.lonId || 'longitude');
        const locSourceInput = document.getElementById(options.locSourceId || 'location_source');
        const locBtn = document.getElementById(options.locBtnId || 'useLocationBtn');
        const locStatus = document.getElementById(options.locStatusId || 'locationStatus');

        // 1. Detect browser timezone immediately
        let detectedTz = '';
        try {
            detectedTz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
        } catch (e) {
            detectedTz = '';
        }
        if (browserTzInput) {
            browserTzInput.value = detectedTz;
        }
        if (tzSelect && detectedTz) {
            const hasOption = Array.from(tzSelect.options).some(opt => opt.value === detectedTz);
            if (!hasOption) {
                const opt = document.createElement('option');
                opt.value = detectedTz;
                opt.textContent = detectedTz + ' (Detected)';
                tzSelect.appendChild(opt);
            }
            tzSelect.value = detectedTz;
        }

        // 2. Sync country code & default timezone when country changes manually
        if (countrySelect) {
            countrySelect.addEventListener('change', function () {
                const selectedOpt = countrySelect.options[countrySelect.selectedIndex];
                if (!selectedOpt) return;
                const phoneCode = selectedOpt.getAttribute('data-phone-code') || '';
                const defaultTz = selectedOpt.getAttribute('data-timezone') || '';
                if (countryCodeInput && phoneCode) {
                    countryCodeInput.value = phoneCode;
                }
                if (tzSelect && !detectedTz && defaultTz) {
                    tzSelect.value = defaultTz;
                }
                if (typeof options.onCountryChange === 'function') {
                    options.onCountryChange(countrySelect.value, selectedOpt);
                }
            });
        }

        function setStatus(msg, isError) {
            if (!locStatus) return;
            locStatus.textContent = msg;
            locStatus.className = 'small mt-2 ' + (isError ? 'text-warning' : 'text-info');
        }

        // 3. "Use My Current Location" button
        if (locBtn) {
            locBtn.addEventListener('click', function () {
                if (!navigator.geolocation) {
                    if (geoPermInput) geoPermInput.value = 'unavailable';
                    setStatus('Geolocation is not supported by your browser. Please enter your location manually.', true);
                    return;
                }

                locBtn.disabled = true;
                const origHtml = locBtn.innerHTML;
                locBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Detecting location...';
                setStatus('Requesting location permission...', false);

                navigator.geolocation.getCurrentPosition(
                    async function (pos) {
                        const lat = pos.coords.latitude;
                        const lon = pos.coords.longitude;
                        if (geoPermInput) geoPermInput.value = 'granted';
                        if (latInput) latInput.value = String(lat);
                        if (lonInput) lonInput.value = String(lon);

                        try {
                            const resp = await fetch('/api/location.php?action=reverse&lat=' + encodeURIComponent(lat) + '&lon=' + encodeURIComponent(lon));
                            const data = await resp.json();
                            if (!resp.ok || !data.success) {
                                throw new Error(data.message || 'Reverse geocoding failed');
                            }

                            if (data.country_iso2 && countrySelect) {
                                const match = Array.from(countrySelect.options).find(
                                    opt => (opt.getAttribute('data-iso2') || '').toUpperCase() === data.country_iso2.toUpperCase()
                                );
                                if (match) {
                                    countrySelect.value = match.value;
                                    countrySelect.dispatchEvent(new Event('change'));
                                }
                            }

                            if (stateInput && data.state) stateInput.value = data.state;
                            if (cityInput && data.city) cityInput.value = data.city;
                            if (pinInput && data.pin_code) pinInput.value = data.pin_code;
                            if (locSourceInput) locSourceInput.value = 'auto';

                            if (tzSelect && detectedTz) {
                                tzSelect.value = detectedTz;
                            }

                            setStatus('Location detected! You can edit any field below if needed.', false);
                        } catch (err) {
                            setStatus('Location coordinates captured, but address lookup failed. Please fill in your address manually.', true);
                        } finally {
                            locBtn.disabled = false;
                            locBtn.innerHTML = origHtml;
                        }
                    },
                    function (err) {
                        if (geoPermInput) {
                            geoPermInput.value = err.code === 1 ? 'denied' : 'unavailable';
                        }
                        if (locSourceInput) locSourceInput.value = 'manual';
                        setStatus('Location permission was not granted. Please enter your location details manually.', true);
                        locBtn.disabled = false;
                        locBtn.innerHTML = origHtml;
                    },
                    { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 }
                );
            });
        }
    };
})();
