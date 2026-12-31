/* Jovens Academy — client-side validation + AJAX submit for public forms.
   Server-side validation is authoritative; this only improves UX. */
(function () {
    'use strict';

    var form = document.querySelector('form[data-ja-form]');
    if (!form) {
        return;
    }
    var formType = form.getAttribute('data-form-type') || 'masterclass';
    var alertBox = form.querySelector('[data-form-alert]');
    var submitBtn = form.querySelector('button[type="submit"]');
    var submitLabel = submitBtn ? submitBtn.innerHTML : '';
    var busy = false;

    function $(name) {
        return form.querySelector('[name="' + name + '"]');
    }

    function errorEl(name) {
        return form.querySelector('[data-error-for="' + name + '"]');
    }

    function showAlert(message) {
        if (!alertBox) {
            return;
        }
        alertBox.textContent = message;
        alertBox.hidden = false;
    }

    function clearAlert() {
        if (alertBox) {
            alertBox.hidden = true;
            alertBox.textContent = '';
        }
    }

    function setError(name, message) {
        var field = $(name);
        var el = errorEl(name);
        if (el) {
            el.textContent = message;
            el.hidden = false;
        }
        if (field && field.setAttribute) {
            field.setAttribute('aria-invalid', 'true');
        }
    }

    function clearError(name) {
        var field = $(name);
        var el = errorEl(name);
        if (el) {
            el.textContent = '';
            el.hidden = true;
        }
        if (field && field.removeAttribute) {
            field.removeAttribute('aria-invalid');
        }
    }

    function clearAllErrors() {
        Array.prototype.forEach.call(form.querySelectorAll('[data-error-for]'), function (el) {
            el.textContent = '';
            el.hidden = true;
        });
        Array.prototype.forEach.call(form.querySelectorAll('[aria-invalid="true"]'), function (el) {
            el.removeAttribute('aria-invalid');
        });
        clearAlert();
    }

    function value(name) {
        var field = $(name);
        return field && typeof field.value === 'string' ? field.value.trim() : '';
    }

    function digits(str) {
        return String(str || '').replace(/[\s\-().]/g, '');
    }

    function validate() {
        var errors = [];
        var nameRe = /^[\p{L}\p{M}][\p{L}\p{M}\s.'’\-]{1,118}$/u;
        var emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        function fail(field, message) {
            errors.push({ field: field, message: message });
        }

        if (!nameRe.test(value('full_name'))) {
            fail('full_name', 'Please enter your full name (letters, spaces, apostrophes and hyphens only).');
        }
        if (!emailRe.test(value('email'))) {
            fail('email', 'Please enter a valid email address.');
        }

        var country = value('country');

        if (formType === 'masterclass') {
            var cc = value('phone_country_code');
            var phone = digits(value('phone'));
            var ccDigits = String(cc || '').replace(/\D/g, '');
            if (ccDigits && phone.length === 10 + ccDigits.length && phone.indexOf(ccDigits) === 0) {
                phone = phone.slice(ccDigits.length);
            } else if (ccDigits === '91' && phone.length === 11 && phone.charAt(0) === '0') {
                phone = phone.slice(1);
            }
            if (cc === '+91') {
                if (!/^[6-9][0-9]{9}$/.test(phone)) {
                    fail('phone', 'Enter a valid 10-digit Indian mobile number (starting with 6–9).');
                }
            } else if (!/^[0-9]{10}$/.test(phone)) {
                fail('phone', 'Enter a valid 10-digit US/Canada phone number.');
            }

            if (!country) {
                fail('country', 'Please choose your country.');
            }
            if (!value('state')) {
                fail('state', 'Please choose your state.');
            }
            if (value('city').length < 2) {
                fail('city', 'Please enter your city.');
            }
            var pin = value('pincode');
            if (country === 'India' && !/^[1-9][0-9]{5}$/.test(pin.replace(/\s+/g, ''))) {
                fail('pincode', 'Enter a valid 6-digit Indian pincode.');
            } else if (country === 'USA' && !/^\d{5}(-\d{4})?$/.test(pin)) {
                fail('pincode', 'Enter a valid 5-digit US ZIP code.');
            } else if (country === 'Canada' && !/^[A-Za-z]\d[A-Za-z][\s-]?\d[A-Za-z]\d$/.test(pin)) {
                fail('pincode', 'Enter a valid Canadian postal code (e.g. K1A 0B1).');
            } else if (!['India', 'USA', 'Canada'].includes(country) && pin.length < 3) {
                fail('pincode', 'Please enter your pincode.');
            }
            if (value('specialization').length < 2) {
                fail('specialization', 'Please enter your specialization.');
            }
            var chosen = form.querySelector('input[name="masterclass_session_id"]:checked');
            if (!chosen) {
                fail('masterclass_session_id', 'Please choose a masterclass session.');
            }
        } else {
            if (!/^\+?[0-9]{7,15}$/.test(digits(value('phone')))) {
                fail('phone', 'Enter a valid phone number with country code (7–15 digits).');
            }
            var dob = value('dob');
            var dobDate = dob ? new Date(dob + 'T00:00:00') : null;
            if (!dob || isNaN(dobDate.getTime())) {
                fail('dob', 'Please enter your date of birth.');
            } else {
                var today = new Date();
                var age = today.getFullYear() - dobDate.getFullYear() - ((today.getMonth() < dobDate.getMonth() || (today.getMonth() === dobDate.getMonth() && today.getDate() < dobDate.getDate())) ? 1 : 0);
                if (dobDate > today || age < 5 || age > 100) {
                    fail('dob', 'Please enter a valid date of birth.');
                }
            }
            if (!country) {
                fail('country', 'Please choose your country.');
            }
            if (value('specialization').length < 2) {
                fail('specialization', 'Please enter your specialization.');
            }
            var course = value('course_opted');
            if (course !== 'Music Production' && course !== 'Mixing & Mastering') {
                fail('course_opted', 'Please choose a course.');
            }
            if (value('message').length > 1000) {
                fail('message', 'Message must be 1000 characters or fewer.');
            }
        }

        if (!value('timezone')) {
            fail('timezone', 'Timezone is required.');
        }

        return errors;
    }

    function renderErrors(errors) {
        clearAllErrors();
        var firstField = null;
        errors.forEach(function (err) {
            setError(err.field, err.message);
            if (!firstField) {
                firstField = err.field;
            }
        });
        if (firstField) {
            var el = $(firstField);
            if (firstField === 'masterclass_session_id') {
                el = form.querySelector('input[name="masterclass_session_id"]');
            }
            if (el && el.focus) {
                el.focus({ preventScroll: false });
            }
        }
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy) {
            return;
        }

        // Honeypot: a filled hidden field means a bot — stop silently.
        var hp = value('website');
        if (hp !== '') {
            return;
        }

        var errors = validate();
        if (errors.length) {
            renderErrors(errors);
            showAlert('Please correct the highlighted fields.');
            return;
        }
        clearAllErrors();

        busy = true;
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting…';
        }

        var data = new FormData(form);
        fetch(form.getAttribute('action') || '/api/masterclass-submit.php', {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': (form.querySelector('input[name="_token"]') || {}).value || ''
            }
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (json) {
                return { status: response.status, json: json };
            });
        }).then(function (result) {
            var json = result.json || {};
            if (result.status === 201 && json.success && json.redirect) {
                window.location.assign(json.redirect);
                return;
            }
            if (json.errors && typeof json.errors === 'object') {
                var list = Object.keys(json.errors).map(function (key) {
                    return { field: key, message: json.errors[key] };
                });
                renderErrors(list);
            }
            showAlert(json.message || 'Something went wrong. Please try again.');
            busy = false;
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = submitLabel;
            }
        }).catch(function () {
            showAlert('Network error. Please check your connection and try again.');
            busy = false;
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = submitLabel;
            }
        });
    });

    // Clear a field's error as soon as the user edits it.
    form.addEventListener('input', function (event) {
        var name = event.target && event.target.name;
        if (name) {
            clearError(name);
        }
    });
    form.addEventListener('change', function (event) {
        var name = event.target && event.target.name;
        if (name) {
            clearError(name);
        }
    });
})();
