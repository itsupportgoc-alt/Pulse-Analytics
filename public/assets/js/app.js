/* Pulse Analytics — shell behaviour */
(function () {
    'use strict';

    var Pulse = window.Pulse = window.Pulse || {};

    Pulse.csrf = document.querySelector('meta[name="csrf-token"]')
        ? document.querySelector('meta[name="csrf-token"]').content
        : null;

    Pulse.fetchJSON = function (url, options) {
        options = options || {};
        var headers = Object.assign({ 'Accept': 'application/json' }, options.headers || {});
        if (Pulse.csrf) { headers['X-CSRF-Token'] = Pulse.csrf; }
        return fetch(url, Object.assign({ credentials: 'same-origin' }, options, { headers: headers }))
            .then(function (res) {
                if (!res.ok) { throw new Error('Request failed (' + res.status + ')'); }
                return res.json();
            });
    };

    Pulse.number = function (value, decimals) {
        var n = Number(value || 0);
        return n.toLocaleString(undefined, {
            minimumFractionDigits: decimals || 0,
            maximumFractionDigits: decimals || 0
        });
    };

    Pulse.compact = function (value) {
        var n = Number(value || 0);
        if (Math.abs(n) >= 1000000) { return (n / 1000000).toFixed(1) + 'M'; }
        if (Math.abs(n) >= 1000) { return (n / 1000).toFixed(1) + 'k'; }
        return String(n);
    };

    Pulse.duration = function (seconds) {
        seconds = Math.max(0, Math.round(Number(seconds) || 0));
        if (seconds < 60) { return seconds + 's'; }
        var m = Math.floor(seconds / 60), s = seconds % 60;
        if (m < 60) { return m + 'm ' + s + 's'; }
        return Math.floor(m / 60) + 'h ' + (m % 60) + 'm';
    };

    /* ---------- Theme ---------- */
    function applyTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        try { localStorage.setItem('pulse-theme', theme); } catch (e) {}
        var icon = document.querySelector('#themeToggle i');
        if (icon) { icon.className = theme === 'dark' ? 'fa-solid fa-sun' : 'fa-solid fa-moon'; }
        window.dispatchEvent(new CustomEvent('pulse:theme', { detail: { theme: theme } }));
    }

    var currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
    applyTheme(currentTheme);

    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('#themeToggle');
        if (toggle) {
            applyTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
        }
    });

    /* ---------- Sidebar ---------- */
    var sidebar = document.getElementById('sidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    function closeSidebar() {
        if (sidebar) { sidebar.classList.remove('open'); }
        if (backdrop) { backdrop.classList.remove('open'); }
    }
    document.addEventListener('click', function (event) {
        if (event.target.closest('#sidebarToggle')) {
            if (sidebar) { sidebar.classList.toggle('open'); }
            if (backdrop) { backdrop.classList.toggle('open'); }
        }
        if (event.target === backdrop) { closeSidebar(); }
    });

    /* ---------- User dropdown ---------- */
    var userButton = document.getElementById('userMenuButton');
    var userMenu = document.getElementById('userMenu');
    if (userButton && userMenu) {
        userButton.addEventListener('click', function (event) {
            event.stopPropagation();
            userMenu.classList.toggle('open');
        });
        document.addEventListener('click', function () { userMenu.classList.remove('open'); });
        userMenu.addEventListener('click', function (event) { event.stopPropagation(); });
    }

    /* ---------- Alerts ---------- */
    document.addEventListener('click', function (event) {
        var close = event.target.closest('[data-dismiss="alert"]');
        if (close) {
            var alert = close.closest('.alert');
            if (alert) { alert.remove(); }
        }
    });

    /* ---------- Filter form ---------- */
    var filterForm = document.getElementById('filterForm');
    if (filterForm) {
        var rangeSelect = filterForm.querySelector('[name="range"]');
        var customFields = filterForm.querySelectorAll('[data-custom-range]');
        function syncRange() {
            var isCustom = rangeSelect && rangeSelect.value === 'custom';
            customFields.forEach(function (field) { field.hidden = !isCustom; });
        }
        if (rangeSelect) {
            rangeSelect.addEventListener('change', function () {
                syncRange();
                if (rangeSelect.value !== 'custom') { filterForm.submit(); }
            });
        }
        filterForm.querySelectorAll('[data-autosubmit]').forEach(function (el) {
            el.addEventListener('change', function () { filterForm.submit(); });
        });
        syncRange();
    }

    /* ---------- Confirm + copy + submit-once ---------- */
    document.addEventListener('click', function (event) {
        var confirmEl = event.target.closest('[data-confirm]');
        if (confirmEl && !window.confirm(confirmEl.getAttribute('data-confirm'))) {
            event.preventDefault();
            event.stopPropagation();
        }
    });

    document.addEventListener('click', function (event) {
        var copyEl = event.target.closest('[data-copy]');
        if (!copyEl) { return; }
        var text = copyEl.getAttribute('data-copy');
        var done = function () {
            var original = copyEl.innerHTML;
            copyEl.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
            setTimeout(function () { copyEl.innerHTML = original; }, 1600);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done).catch(function () {});
        } else {
            var area = document.createElement('textarea');
            area.value = text;
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            document.body.removeChild(area);
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form.matches('[data-once]')) {
            var button = form.querySelector('button[type="submit"]');
            if (button) { button.disabled = true; }
        }
    });
})();
