/*!
 * Pulse Analytics tracker — lightweight, first-party, privacy-conscious.
 * Install: <script defer src="https://analytics.example.com/tracker.js" data-site-id="..."></script>
 *
 * No cookies are set before consent when data-consent="required".
 * Nothing sensitive (form values, passwords, keystrokes) is collected.
 */
(function () {
    'use strict';

    var script = document.currentScript;
    if (!script) {
        var scripts = document.getElementsByTagName('script');
        script = scripts[scripts.length - 1];
    }
    if (!script) { return; }

    var siteId = script.getAttribute('data-site-id');
    if (!siteId) { return; }

    var endpoint = script.src.replace(/tracker\.js(\?.*)?$/, 'api/collect.php');
    var consentRequired = script.getAttribute('data-consent') === 'required';
    var trackOutbound = script.getAttribute('data-track-outbound') !== 'false';
    var trackDownloads = script.getAttribute('data-track-downloads') !== 'false';
    var heartbeatMs = Math.max(10000, parseInt(script.getAttribute('data-heartbeat') || '20000', 10));
    var sessionTimeout = 30 * 60 * 1000;
    var downloadExt = /\.(pdf|zip|rar|7z|docx?|xlsx?|pptx?|csv|txt|mp3|mp4|wav|mov|avi|epub|apk|dmg|exe)(\?|$)/i;

    var memory = {};
    var consented = !consentRequired;

    function uuid() {
        try {
            var bytes = new Uint8Array(16);
            (window.crypto || window.msCrypto).getRandomValues(bytes);
            var hex = '';
            for (var i = 0; i < bytes.length; i++) {
                hex += ('0' + bytes[i].toString(16)).slice(-2);
            }
            return hex;
        } catch (e) {
            var fallback = '';
            for (var j = 0; j < 32; j++) { fallback += Math.floor(Math.random() * 16).toString(16); }
            return fallback;
        }
    }

    function cookieGet(name) {
        var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
        return match ? decodeURIComponent(match[1]) : null;
    }

    function cookieSet(name, value, seconds) {
        var secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = name + '=' + encodeURIComponent(value) + '; Max-Age=' + seconds + '; Path=/; SameSite=Lax' + secure;
    }

    function store(key, value, seconds) {
        if (!consented) { memory[key] = value; return; }
        try { localStorage.setItem(key, value); } catch (e) { memory[key] = value; }
        if (seconds) { cookieSet(key, value, seconds); }
    }

    function read(key) {
        if (!consented) { return memory[key] || null; }
        try {
            var stored = localStorage.getItem(key);
            if (stored) { return stored; }
        } catch (e) {}
        return cookieGet(key);
    }

    function visitorId() {
        var id = read('pulse_vid');
        if (!id) {
            id = uuid();
            store('pulse_vid', id, 63072000); // 2 years
        }
        return id;
    }

    function sessionState() {
        var raw = read('pulse_ses');
        var now = Date.now();
        if (raw) {
            try {
                var state = JSON.parse(raw);
                if (state && state.id && (now - state.last) < sessionTimeout) { return state; }
            } catch (e) {}
        }
        var fresh = { id: uuid(), start: now, last: now, pv: 0 };
        return fresh;
    }

    var session = sessionState();

    function saveSession() {
        session.last = Date.now();
        store('pulse_ses', JSON.stringify(session), 1800);
    }

    function send(payload) {
        payload.sid = siteId;
        payload.vid = visitorId();
        payload.ses = session.id;
        payload.sw = window.screen ? window.screen.width : undefined;
        payload.sh = window.screen ? window.screen.height : undefined;
        payload.lang = navigator.language || undefined;
        payload.ts = Date.now();
        if (payload.t === 'pv' && !payload.eid) { payload.eid = uuid(); }

        var body = JSON.stringify(payload);
        var url = endpoint;
        try {
            if (navigator.sendBeacon && (payload.t === 'exit' || document.visibilityState === 'hidden')) {
                var blob = new Blob([body], { type: 'text/plain;charset=UTF-8' });
                if (navigator.sendBeacon(url, blob)) { return; }
            }
        } catch (e) {}
        try {
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: body,
                keepalive: true,
                credentials: 'omit',
                mode: 'cors'
            }).catch(function () {});
        } catch (e) {}
    }

    function pageUrl() {
        return location.href;
    }

    function pageTitle() {
        return (document.title || '').substring(0, 255);
    }

    function trackPageview() {
        session.pv += 1;
        saveSession();
        send({
            t: 'pv',
            url: pageUrl(),
            title: pageTitle(),
            ref: document.referrer || ''
        });
    }

    function heartbeat(scroll) {
        if (document.visibilityState === 'hidden') { return; }
        saveSession();
        send({
            t: 'hb',
            url: pageUrl(),
            sd: scroll,
            d: Math.max(0, Math.round((Date.now() - session.start) / 1000))
        });
    }

    function endSession() {
        saveSession();
        send({
            t: 'exit',
            url: pageUrl(),
            d: Math.max(0, Math.round((Date.now() - session.start) / 1000))
        });
    }

    function trackEvent(name, props, value) {
        if (!name) { return; }
        send({
            t: 'event',
            et: 'custom',
            name: String(name).substring(0, 120),
            props: props || {},
            value: value,
            url: pageUrl(),
            eid: uuid()
        });
    }

    /* ---------- Scroll depth ---------- */
    var maxScroll = 0;
    var scrollTimer = null;
    function computeScroll() {
        var doc = document.documentElement;
        var height = Math.max(doc.scrollHeight - window.innerHeight, 1);
        var pct = Math.min(100, Math.max(0, Math.round((window.scrollY || doc.scrollTop || 0) / height * 100)));
        if (pct > maxScroll) {
            maxScroll = pct;
            if (maxScroll >= 25 && maxScroll % 25 === 0) { heartbeat(maxScroll); }
        }
    }
    window.addEventListener('scroll', function () {
        if (scrollTimer) { return; }
        scrollTimer = setTimeout(function () { scrollTimer = null; computeScroll(); }, 300);
    }, { passive: true });

    /* ---------- Outbound links and downloads ---------- */
    document.addEventListener('click', function (event) {
        var link = event.target.closest ? event.target.closest('a[href]') : null;
        if (!link) { return; }
        var href = link.href || '';
        if (/^(mailto:|tel:|javascript:)/i.test(href)) { return; }
        var target = null;
        try { target = new URL(href, location.href); } catch (e) { return; }

        if (target.hostname && target.hostname !== location.hostname) {
            if (trackOutbound) {
                send({ t: 'event', et: 'outbound', name: href.substring(0, 120), url: pageUrl(), eid: uuid() });
            }
            return;
        }
        if (trackDownloads && downloadExt.test(target.pathname)) {
            send({ t: 'event', et: 'download', name: target.pathname.substring(0, 120), url: pageUrl(), eid: uuid() });
        }
    }, true);

    /* ---------- SPA navigation ---------- */
    var lastUrl = location.href;
    function onNavigation() {
        if (location.href === lastUrl) { return; }
        lastUrl = location.href;
        trackPageview();
    }
    ['pushState', 'replaceState'].forEach(function (method) {
        var original = history[method];
        if (!original) { return; }
        history[method] = function () {
            var result = original.apply(this, arguments);
            setTimeout(onNavigation, 0);
            return result;
        };
    });
    window.addEventListener('popstate', onNavigation);

    /* ---------- Lifecycle ---------- */
    trackPageview();
    setInterval(function () { heartbeat(maxScroll); }, heartbeatMs);

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            endSession();
        } else {
            heartbeat(maxScroll);
        }
    });
    window.addEventListener('pagehide', endSession);

    /* ---------- Public API ---------- */
    window.pulseEvent = trackEvent;
    window.pulseTrack = trackEvent;
    window.pulseSetConsent = function (granted) {
        consented = !!granted;
        if (consented) {
            store('pulse_vid', visitorId(), 63072000);
            saveSession();
        }
    };
    if (consentRequired && window.pulseConsentCallback) {
        try { window.pulseConsentCallback(window.pulseSetConsent); } catch (e) {}
    }
})();
