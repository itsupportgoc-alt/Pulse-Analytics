# Tracking installation guide

## 1. The snippet

Every website gets a unique 24-character tracking id. Copy the snippet from
**Tracking Installation** and place it immediately before `</head>`:

```html
<script defer src="https://analytics.example.com/tracker.js" data-site-id="0123456789abcdef01234567"></script>
```

Notes:

- The script is served from the analytics domain, so it works on any number of websites.
- The tracking id is **public by design**. It only permits writing events for its own website.
  It cannot read reports, list visitors or reach admin pages.
- Do not host `tracker.js` on the tracked website itself; keeping one source makes updates
  instant and avoids cache issues.

## 2. What is collected automatically

| Data | Detail |
|---|---|
| Page views | URL, path, title, referrer, timestamp |
| Sessions | 30-minute inactivity window, entry/exit page, duration, page count |
| Visitors | First-party cookie + localStorage id, new vs returning |
| Referrers | Full referrer, host, search engine / social / referral classification |
| Campaigns | `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content` |
| Device | Desktop/mobile/tablet detection, browser + version, OS, screen size |
| Language | `navigator.language` |
| Country | Server-side lookup from the request IP (country/region/city only; IP never stored) |
| Engagement | Heartbeats every 20 s, scroll depth (25/50/75/100%) |
| Outbound links | Clicks to other domains |
| Downloads | Links ending in pdf, zip, doc(x), xls(x), ppt(x), csv, mp3, mp4, etc. |
| SPA navigation | `pushState`, `replaceState`, `popstate` |

It never reads form fields, passwords, keystrokes, clipboard or canvas fingerprints, and does not
record sessions.

## 3. Consent-first mode

When your site shows a cookie/consent banner, use:

```html
<script defer src="https://analytics.example.com/tracker.js"
        data-site-id="YOUR_ID" data-consent="required"></script>
```

No identifier is stored until consent is granted. Wire your banner to:

```js
// after the user accepts
window.pulseSetConsent(true);
```

If you need a callback when the tracker is ready:

```js
window.pulseConsentCallback = function (setConsent) {
    // call setConsent(true) when your banner is accepted
};
```

In required mode, page views before consent use ephemeral identifiers and are not linked into a
persistent visitor profile.

## 4. Custom events and goals

```js
// name (required), properties (optional object), value (optional number)
window.pulseEvent('signup_completed', { plan: 'pro' }, 49.00);
```

`window.pulseTrack` is an alias. Use events for signups, add-to-cart, form successes, video
plays, etc. Then create a **goal** in Conversions & Goals:

- **Custom event** — matches the event name.
- **Page view** — matches a path fragment (e.g. `/thank-you`).
- **Download / outbound** — matches the clicked file/link.
- **Session duration** — seconds.
- **Pages per session** — count.

Conversions are deduplicated per session and goal.

## 5. Optional configuration

```html
<script defer src="https://analytics.example.com/tracker.js"
        data-site-id="YOUR_ID"
        data-heartbeat="30000"
        data-track-outbound="false"
        data-track-downloads="false"
        data-consent="required"></script>
```

| Attribute | Default | Meaning |
|---|---|---|
| `data-site-id` | required | Website tracking id |
| `data-consent` | inherit | `required` waits for `pulseSetConsent` |
| `data-heartbeat` | `20000` | Heartbeat interval in ms (minimum 10 s) |
| `data-track-outbound` | `true` | Track clicks to other domains |
| `data-track-downloads` | `true` | Track file downloads |

## 6. Verifying

1. Open a tracked page.
2. Dashboard → **Tracking Installation**: “Last data received” updates and the website shows
   **Receiving**.
3. Dashboard → **Real-Time Visitors**: the visit appears within seconds.
4. Optional server-side check:

```bash
curl -X POST 'https://analytics.example.com/api/collect.php' \
  -H 'Content-Type: application/json' \
  -d '{"sid":"YOUR_TRACKING_ID","t":"pv","eid":"0123456789abcdef0123456789abcdef",
       "vid":"0123456789abcdef0123456789abcdef","ses":"fedcba9876543210fedcba9876543210",
       "url":"https://your-site.example/verification","title":"Tracking test"}'
```

A `204` response means the event was accepted. An unknown site returns `202`, a domain mismatch
`400`, and a foreign `Origin` `403`.

## 7. Content Security Policy

If the tracked website sends a CSP, allow the analytics domain:

```
script-src  https://analytics.example.com
connect-src https://analytics.example.com
```

## 8. Troubleshooting

| Problem | Cause |
|---|---|
| No data, snippet present | Website paused, tracking disabled, or id typo. |
| 403 from collect.php | The page is served from a domain that does not match the registered URL (including `www` mismatch). |
| Data arrives once, then stops | A consent banner calls `pulseSetConsent(false)`, or the site uses a security plugin that blocks external scripts. |
| Country always unknown | Private/local IPs have no country; on production, allow the server to reach `ip-api.com` or use Cloudflare’s `CF-IPCountry` header. |
| Referrers missing | Browser privacy settings strip `document.referrer`; direct visits are expected. |
| Bots not counted | Bot traffic is discarded by default (Settings → Privacy → track bots). |
