/* Real-time visitor monitor (polling, no page refresh) */
(function () {
    'use strict';
    var root = document.getElementById('realtimeRoot');
    if (!root) { return; }

    var interval = 5000;
    var timer = null;
    var paused = false;
    var site = root.getAttribute('data-site') || 'all';
    var lastGenerated = null;
    var bySiteChart = null;
    var byDeviceChart = null;

    function esc(value) {
        var div = document.createElement('div');
        div.textContent = value === null || value === undefined ? '' : String(value);
        return div.innerHTML;
    }

    function flag(country) {
        if (!country || !/^[A-Za-z]{2}$/.test(country)) { return '🌐'; }
        var code = country.toUpperCase();
        return String.fromCodePoint(0x1F1E6 + code.charCodeAt(0) - 65, 0x1F1E6 + code.charCodeAt(1) - 65);
    }

    function render(data) {
        document.getElementById('rtActive').textContent = window.Pulse.number(data.active);
        document.getElementById('rtWindow').textContent = Math.round(data.window / 60) + ' min activity window';
        document.getElementById('rtUpdated').textContent = 'Updated ' + new Date().toLocaleTimeString();

        var body = document.getElementById('rtRows');
        if (!data.sessions.length) {
            body.innerHTML = '<tr><td colspan="8"><div class="table-empty"><i class="fa-solid fa-satellite-dish"></i>No active visitors in the selected window yet.<br><span class="small">Visitors appear here as soon as tracking events arrive.</span></div></td></tr>';
        } else {
            body.innerHTML = data.sessions.map(function (s) {
                var page = s.current_path || s.entry_path || '/';
                var title = s.current_title || '';
                var deviceIcon = s.device_type === 'mobile' ? 'fa-mobile-screen' : (s.device_type === 'tablet' ? 'fa-tablet-screen-button' : 'fa-desktop');
                return '<tr>' +
                    '<td><span class="site-favicon">' + esc((s.website_name || '?').substring(0, 2).toUpperCase()) + '</span> ' + esc(s.website_name) + '</td>' +
                    '<td><span class="path">' + esc(page) + '</span>' + (title ? '<div class="tiny text-muted muted-truncate">' + esc(title) + '</div>' : '') + '</td>' +
                    '<td><i class="fa-solid ' + deviceIcon + ' text-muted"></i> ' + esc(s.device_type) + '</td>' +
                    '<td>' + flag(s.country) + ' ' + esc(s.country || '—') + '</td>' +
                    '<td><span class="tiny">' + esc(s.browser || '—') + '</span><div class="tiny text-muted">' + esc(s.os || '') + '</div></td>' +
                    '<td class="num">' + window.Pulse.number(s.page_views) + '</td>' +
                    '<td class="num">' + window.Pulse.duration(s.duration) + '</td>' +
                    '<td class="text-muted small">' + new Date(s.last_activity_at.replace(' ', 'T')).toLocaleTimeString() + '</td>' +
                    '</tr>';
            }).join('');
        }

        var siteRows = document.getElementById('rtSites');
        siteRows.innerHTML = data.by_site.length
            ? data.by_site.map(function (s) {
                return '<div class="d-flex align-items-center justify-content-between py-1"><span class="small">' + esc(s.name) + '</span><span class="badge primary">' + window.Pulse.number(s.active) + '</span></div>';
            }).join('')
            : '<div class="text-muted small">No active websites.</div>';

        var pageRows = document.getElementById('rtPages');
        pageRows.innerHTML = data.by_page.length
            ? data.by_page.map(function (p) {
                return '<div class="d-flex align-items-center justify-content-between py-1"><span class="path small muted-truncate">' + esc(p.path) + '</span><span class="badge">' + window.Pulse.number(p.active) + '</span></div>';
            }).join('')
            : '<div class="text-muted small">No pages.</div>';

        var countryRows = document.getElementById('rtCountries');
        countryRows.innerHTML = data.by_country.length
            ? data.by_country.map(function (c) {
                return '<div class="d-flex align-items-center justify-content-between py-1"><span class="small">' + flag(c.country) + ' ' + esc(c.country === 'Unknown' ? 'Unknown' : c.country) + '</span><span class="badge">' + window.Pulse.number(c.active) + '</span></div>';
            }).join('')
            : '<div class="text-muted small">No locations.</div>';
    }

    function load() {
        if (paused) { return; }
        window.Pulse.fetchJSON('api/realtime-data.php?site=' + encodeURIComponent(site))
            .then(function (data) {
                render(data);
                lastGenerated = data.generated_at;
                var status = document.getElementById('rtStatus');
                if (status) { status.className = 'badge success'; status.innerHTML = '<span class="dot"></span> Live'; }
            })
            .catch(function () {
                var status = document.getElementById('rtStatus');
                if (status) { status.className = 'badge danger'; status.innerHTML = '<span class="dot"></span> Connection lost'; }
            });
    }

    function start() {
        load();
        timer = setInterval(load, interval);
    }

    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('#rtPause');
        if (toggle) {
            paused = !paused;
            toggle.innerHTML = paused ? '<i class="fa-solid fa-play"></i> Resume' : '<i class="fa-solid fa-pause"></i> Pause';
            if (!paused) { load(); }
        }
    });

    start();
})();
