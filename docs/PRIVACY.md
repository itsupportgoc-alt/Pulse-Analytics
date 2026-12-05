# Privacy and data protection

This document describes the platform's defaults and provides a privacy notice template. It is not
legal advice; have your notice reviewed against the Philippine Data Privacy Act (RA 10173), its
IRR, and any other laws that apply to your visitors.

## Data minimisation

| Collected | Stored as |
|---|---|
| Page URL, path, title, referrer | Text, length-limited |
| Visitor identity | Random first-party id (cookie + localStorage), not a person |
| Session | Random id, timestamps, duration, page count |
| Device/browser/OS/language | Derived from the user agent, no fingerprinting |
| Screen size | Width/height only |
| Country/region/city | From a server-side lookup of the request IP; **the IP is not stored** |
| IP address | Salted SHA-256 hash only, of an anonymised address by default |
| Custom events | Name, optional JSON properties you define, optional numeric value |

**Never collected:** passwords, payment data, form field contents, keystrokes, mouse movements,
session recordings, clipboard, cross-site identifiers, canvas/audio fingerprints.

## Identifiers and consent

- Default mode stores a random visitor id in a first-party cookie (`pulse_vid`, 2 years) and a
  session id (30 minutes, sliding), scoped to the tracked website's own domain.
- With `data-consent="required"`, no identifier is written until `window.pulseSetConsent(true)`.
  Pre-consent events are counted but not linked into a persistent profile.
- Do-Not-Track can be honoured in Settings → Privacy.
- Bot traffic is discarded by default.

## Retention

Defaults (configurable in Settings and enforced by `cron/maintenance.php`):

- Tracking events and page views: **180 days**
- Sessions and conversions: **365 days**
- Visitors: **365 days**
- Resolved alerts: **180 days**
- Audit logs: **365 days**
- Uptime checks: 60 days

Raw IP addresses are never kept. Country lookups are cached per subnet for 30 days without IPs.

## Data subject requests

The platform supports:

- **Deletion of all analytics for one website** — Settings → Data deletion (removes visitors,
  sessions, page views, events, conversions, uptime, alerts; keeps the website registration).
- **Deletion of data older than N days** — same page, or automatically via retention.
- **Export of your own analytics** — Reports → CSV/XLSX/PDF.

Because visitors are random identifiers without names or emails, individual access requests
generally cannot be tied to a person; deletion at the website/date level is the practical control.
If you store additional identifiers in custom event properties, avoid personal data there.

## Consent banner integration

```html
<script defer src="https://analytics.example.com/tracker.js"
        data-site-id="YOUR_ID" data-consent="required"></script>

<script>
  // call when the visitor accepts analytics cookies
  function onAnalyticsConsent() { window.pulseSetConsent(true); }
</script>
```

Pair this with a banner that offers “Accept” and “Reject”, and link to the notice below.

## Privacy notice template

> **Analytics and cookies**
>
> We use a self-hosted analytics service to understand how visitors use this website. It records
> the pages you visit, the site you came from, your device type, browser, approximate location
> (country/region/city) and whether you are a new or returning visitor.
>
> We use a random identifier stored in a first-party cookie to recognise returning visits. We do
> not store your IP address, and we do not collect passwords, payment details, form contents,
> keystrokes or cross-site browsing activity. We do not sell or share analytics data with third
> parties.
>
> Analytics identifiers are kept for up to [12 months] and detailed page data for up to [6 months].
> You can withdraw consent at any time by [clearing cookies / using our cookie settings], after
> which no new analytics identifiers are stored.
>
> Data controller: [Your company], [address]. Privacy contact: [email]. You may request
> information, correction or deletion of your data, and may contact the National Privacy
> Commission of the Philippines if you believe your rights were violated.

Replace bracketed values, host the final notice at a public URL, and enter that URL in
Settings → General → Privacy notice URL so it appears in the dashboard.

## Transfers and processors

- Analytics data stays in your own MySQL database on your hosting account.
- Optional country lookup sends the visitor IP to `ip-api.com`; only country/region/city is stored.
  Disable it in Settings if you prefer no third-party request (Cloudflare's country header is used
  first when available).
- Emails for scheduled reports and alerts are sent through your host's `mail()` transport.
