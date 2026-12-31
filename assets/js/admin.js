/* Jovens Academy — admin panel behaviour: desktop collapsible sidebar, mobile drawer, Light/Dark theme persistence, confirm dialogs. */
(function () {
    'use strict';

    var root = document.documentElement;
    var sidebar = document.getElementById('admSidebar');
    var toggle = document.getElementById('admSidebarToggle');
    var backdrop = document.getElementById('admSidebarBackdrop');
    var mobileQuery = window.matchMedia('(max-width: 991.98px)');

    function setCookie(name, value) {
        try {
            document.cookie = name + '=' + encodeURIComponent(value) + '; path=/; max-age=31536000; SameSite=Lax';
        } catch (e) {}
    }

    function isMobile() {
        return mobileQuery.matches;
    }

    function closeMobileDrawer() {
        if (!sidebar) return;
        sidebar.classList.remove('is-open');
        if (backdrop) backdrop.classList.remove('is-open');
        document.body.classList.remove('adm-drawer-open');
        syncSidebarUi();
    }

    function syncSidebarUi() {
        if (!toggle) return;
        if (isMobile()) {
            var open = sidebar ? sidebar.classList.contains('is-open') : false;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.setAttribute('title', open ? 'Close navigation' : 'Open navigation');
        } else {
            var collapsed = root.getAttribute('data-sidebar') === 'collapsed';
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            toggle.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
        }
    }

    // Ensure saved sidebar state from localStorage is applied even if cookie wasn't set yet
    try {
        var savedSidebar = localStorage.getItem('ja_admin_sidebar');
        if (savedSidebar === 'collapsed' || savedSidebar === 'expanded') {
            root.setAttribute('data-sidebar', savedSidebar);
            setCookie('ja_admin_sidebar', savedSidebar);
        }
    } catch (e) {}

    if (sidebar && toggle) {
        syncSidebarUi();

        toggle.addEventListener('click', function () {
            if (isMobile()) {
                var open = sidebar.classList.toggle('is-open');
                if (backdrop) backdrop.classList.toggle('is-open', open);
                document.body.classList.toggle('adm-drawer-open', open);
                syncSidebarUi();
            } else {
                var cur = root.getAttribute('data-sidebar') === 'collapsed' ? 'collapsed' : 'expanded';
                var next = cur === 'collapsed' ? 'expanded' : 'collapsed';
                root.setAttribute('data-sidebar', next);
                try {
                    localStorage.setItem('ja_admin_sidebar', next);
                } catch (e) {}
                setCookie('ja_admin_sidebar', next);
                syncSidebarUi();
            }
        });

        if (backdrop) {
            backdrop.addEventListener('click', closeMobileDrawer);
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
                closeMobileDrawer();
                toggle.focus();
            }
        });

        if (mobileQuery.addEventListener) {
            mobileQuery.addEventListener('change', function () {
                if (!isMobile()) {
                    closeMobileDrawer();
                } else {
                    syncSidebarUi();
                }
            });
        }
    }

    // Light / Dark theme toggle (persisted in localStorage + cookie across all tabs)
    var themeBtn = document.getElementById('admThemeToggle');
    var themeLabel = document.getElementById('admThemeLabel');

    try {
        var savedTheme = localStorage.getItem('ja_admin_theme');
        if (savedTheme === 'light' || savedTheme === 'dark') {
            root.setAttribute('data-theme', savedTheme);
            setCookie('ja_admin_theme', savedTheme);
        }
    } catch (e) {}

    function syncThemeUi() {
        var cur = root.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
        if (themeLabel) {
            themeLabel.textContent = cur === 'dark' ? 'Light' : 'Dark';
        }
        if (themeBtn) {
            themeBtn.setAttribute('aria-pressed', cur === 'light' ? 'true' : 'false');
            themeBtn.setAttribute('title', cur === 'dark' ? 'Switch to Light theme' : 'Switch to Dark theme');
        }
    }

    syncThemeUi();

    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var cur = root.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
            var next = cur === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try {
                localStorage.setItem('ja_admin_theme', next);
            } catch (e) {}
            setCookie('ja_admin_theme', next);
            syncThemeUi();
        });
    }

    // Any form with data-confirm asks before submitting (e.g. delete session).
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form && form.getAttribute && form.getAttribute('data-confirm')) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        }
    });
})();


/* Lead Details Modal, Delete Confirmation Modal, and Table Quick Controls */
(function () {
    'use strict';

    // Auto-submit controls (Rows per page selector & quick inline status dropdown)
    document.addEventListener('change', function (event) {
        var el = event.target;
        if (el && el.hasAttribute && el.hasAttribute('data-auto-submit') && el.form) {
            el.form.submit();
        }
    });

    function initialsFromName(name) {
        var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
        if (parts.length === 0) return 'JA';
        if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
        return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
    }

    function setText(id, val) {
        var node = document.getElementById(id);
        if (node) {
            var str = (val === null || val === undefined || String(val).trim() === '') ? '—' : String(val);
            node.textContent = str;
        }
    }

    function setBadge(id, text, variant) {
        var node = document.getElementById(id);
        if (!node) return;
        node.textContent = text;
        node.className = 'adm-badge' + (variant ? ' adm-badge--' + variant : '');
    }

    function statusVariant(status) {
        var s = String(status || '').toLowerCase();
        if (s === 'enrolled' || s === 'converted') return 'green';
        if (s === 'contacted' || s === 'interested') return 'blue';
        if (s === 'rejected') return 'red';
        return 'gold';
    }

    function syncVariant(sync) {
        var s = String(sync || '').toLowerCase();
        if (s === 'success' || s === 'synced') return { label: 'Synced', cls: 'green' };
        if (s === 'failed') return { label: 'Failed', cls: 'red' };
        return { label: 'Pending', cls: 'gold' };
    }

    var leadModal = document.getElementById('admLeadModal');
    var deleteModal = document.getElementById('admDeleteModal');
    var lastTrigger = null;

    function openBackdrop(backdrop) {
        if (!backdrop) return;
        backdrop.hidden = false;
        // Next frame for smooth CSS transition
        window.requestAnimationFrame(function () {
            backdrop.classList.add('is-open');
        });
        document.body.classList.add('adm-drawer-open');
    }

    function closeBackdrop(backdrop) {
        if (!backdrop || !backdrop.classList.contains('is-open')) return;
        backdrop.classList.remove('is-open');
        document.body.classList.remove('adm-drawer-open');
        window.setTimeout(function () {
            if (!backdrop.classList.contains('is-open')) {
                backdrop.hidden = true;
            }
        }, 190);
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
            lastTrigger = null;
        }
    }

    // Eye button -> Open Lead Details Modal
    document.addEventListener('click', function (event) {
        var viewBtn = event.target.closest ? event.target.closest('[data-view-lead]') : null;
        if (viewBtn && leadModal) {
            event.preventDefault();
            var raw = viewBtn.getAttribute('data-view-lead') || '';
            var d = null;
            try {
                d = JSON.parse(raw);
            } catch (e) {
                return;
            }
            if (!d || typeof d !== 'object') return;
            lastTrigger = viewBtn;

            var isCourse = d.type === 'course';
            setText('admModalAvatar', initialsFromName(d.full_name));
            setText('admModalEyebrow', isCourse ? 'COURSE APPLICATION' : 'MASTERCLASS REGISTRATION');
            setText('admModalName', d.full_name);
            setText('admModalId', 'ID #' + d.id);

            var stLabel = d.status ? (d.status.charAt(0).toUpperCase() + d.status.slice(1)) : 'New';
            setBadge('admModalStatusBadge', stLabel, statusVariant(d.status));
            var sy = syncVariant(d.sync_status);
            setBadge('admModalSyncBadge', 'Sheet: ' + sy.label, sy.cls);

            // Section 1: Personal Information
            setText('admModalFullName', d.full_name);
            setText('admModalEmail', d.email);
            setText('admModalPhone', d.phone);
            setText('admModalRecordId', '#' + d.id);
            setText('admModalSpec', d.specialization);
            setText('admModalExtraPersonalLabel', isCourse ? 'Date of birth' : 'Local session time');
            setText('admModalExtraPersonalVal', isCourse ? d.dob : d.local_time);

            // Section 2: Address & Location
            setText('admModalCountry', d.country);
            setText('admModalState', d.state);
            setText('admModalCity', d.city);
            setText('admModalPincode', d.pincode);
            setText('admModalTimezone', d.timezone);
            setText('admModalLocSource', d.location_source_label);
            setText('admModalCoords', d.coordinates);
            setText('admModalIp', d.ip_address);

            // Section 3: Registration / Application Information
            setText('admModalSec3Title', isCourse ? 'Application Information' : 'Registration Information');
            setText('admModalCreatedAt', d.created_at_display);
            setText('admModalRegId2', '#' + d.id);
            setText('admModalProgramLabel', isCourse ? 'Course opted for' : 'Selected Masterclass');
            setText('admModalProgramVal', d.program_title);
            setText('admModalScheduleLabel', isCourse ? 'Message' : 'Session schedule');
            setText('admModalScheduleVal', isCourse ? d.message : d.program_schedule);
            setText('admModalStatusText', stLabel);
            setText('admModalSyncText', sy.label);

            var syncBox = document.getElementById('admModalSyncAlert');
            var retryIdInput = document.getElementById('admModalRetryId');
            if (syncBox) {
                if (String(d.sync_status || '').toLowerCase() !== 'success') {
                    syncBox.hidden = false;
                    setText('admModalSyncError', d.sync_error || 'Not yet synced to Google Sheets.');
                    if (retryIdInput) retryIdInput.value = String(d.id);
                } else {
                    syncBox.hidden = true;
                }
            }

            openBackdrop(leadModal);
            var closeBtn = leadModal.querySelector('[data-modal-close]');
            if (closeBtn) closeBtn.focus();
            return;
        }

        // Delete button -> Open Delete Confirmation Modal
        var delBtn = event.target.closest ? event.target.closest('[data-delete-lead]') : null;
        if (delBtn && deleteModal) {
            event.preventDefault();
            var delId = delBtn.getAttribute('data-delete-id') || '';
            var delName = delBtn.getAttribute('data-delete-name') || '';
            if (!delId) return;
            lastTrigger = delBtn;

            setText('admDeleteRecordLabel', '#' + delId + (delName ? ' (' + delName + ')' : ''));
            var delInput = document.getElementById('admDeleteIdInput');
            if (delInput) delInput.value = delId;

            openBackdrop(deleteModal);
            var cancelBtn = deleteModal.querySelector('[data-modal-close]');
            if (cancelBtn) cancelBtn.focus();
            return;
        }

        // Close buttons or clicking outside modal dialog
        var closeTrigger = event.target.closest ? event.target.closest('[data-modal-close]') : null;
        if (closeTrigger) {
            var parentBackdrop = closeTrigger.closest('.adm-modal-backdrop');
            closeBackdrop(parentBackdrop);
            return;
        }

        if (event.target && event.target.classList && event.target.classList.contains('adm-modal-backdrop')) {
            closeBackdrop(event.target);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            if (leadModal && leadModal.classList.contains('is-open')) {
                closeBackdrop(leadModal);
            } else if (deleteModal && deleteModal.classList.contains('is-open')) {
                closeBackdrop(deleteModal);
            }
        }
    });
})();
