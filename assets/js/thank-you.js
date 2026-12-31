/* Jovens Academy — static thank-you pages: fire GA4 conversion events when gtag is loaded. */
(function () {
    'use strict';

    function init() {
        if (typeof window.gtag !== 'function') {
            return;
        }
        var type = document.body ? document.body.getAttribute('data-thankyou') : '';
        if (type === 'masterclass') {
            window.gtag('event', 'masterclass_register_success');
        } else if (type === 'course') {
            window.gtag('event', 'course_application_success');
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
