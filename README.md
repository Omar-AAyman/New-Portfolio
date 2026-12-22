# Omar Ayman - Personal Portfolio

[![Tests](https://github.com/Omar-AAyman/New-Portfolio/actions/workflows/tests.yml/badge.svg)](https://github.com/Omar-AAyman/New-Portfolio/actions/workflows/tests.yml)

A premium, full-stack Laravel portfolio website featuring dynamic blog system, multi-language support (EN/AR), and modern UI/UX design.

## 🌟 Features

- **Bilingual Support**: Full localization for English and Arabic (RTL)
- **Dynamic Blog System**: Database-driven blog with SEO-friendly slugs
- **Contact Form**: AJAX-powered with email notifications
- **Visitor notifications**: Optional email to the owner on a public page view (one per session, daily cap)
- **Microsoft Clarity**: Optional analytics snippet on public pages
- **Premium Design**: Modern glassmorphism UI with smooth animations
- **Responsive**: Optimized for all devices

## 🛠️ Tech Stack

- Laravel 12
- MySQL
- Blade Templates
- Slick Slider
- AJAX/jQuery

## Visitor notifications and analytics

Both features are off until you set environment variables. Copy `.env.example` to `.env`. After changing production env vars, rerun `php artisan config:cache` if you cache config.

A short privacy note in the site footer or on a privacy page is advisable before turning Clarity on. Clarity records sessions (clicks, pages, and possibly form fields) and sets its own cookies.

### Environment variables

| Variable | Purpose |
| --- | --- |
| `VISITOR_NOTIFY_ENABLED` | `true` to send visit emails. Anything else, including unset, is a no-op. |
| `VISITOR_NOTIFY_TO` | Recipient address. Required when enabled. Invalid or empty disables sending. |
| `VISITOR_NOTIFY_MAILER` | Optional mailer name (`smtp`, `resend`, `log`, `ses`, `postmark`, …). Empty uses `MAIL_MAILER`. |
| `VISITOR_NOTIFY_DAILY_CAP` | Maximum notification emails per calendar day (default `50`). `0` sends nothing. |
| `VISITOR_NOTIFY_TIMEZONE` | Timezone for the timestamp and the daily cap reset (default `Asia/Riyadh`). |
| `VISITOR_NOTIFY_GEO_ENABLED` | `true` (default) to look up country/city. Header values are still used when this is `false`. |
| `VISITOR_NOTIFY_GEO_URL` | Lookup URL. `{ip}` is replaced with the visitor IP. Default `https://ipwho.is/{ip}` (HTTPS, no API key). |
| `VISITOR_NOTIFY_GEO_TIMEOUT` | Seconds to wait for that lookup. Clamped to 0.5–5. The lookup runs after the response. |
| `VISITOR_NOTIFY_SKIP_PREFIXES` | Optional comma-separated path prefixes to ignore. Defaults include `admin` and `dashboard`. |
| `MAIL_MAILER` | Laravel mail transport for contact mail and, unless overridden, visitor mail. |
| `RESEND_API_KEY` | API key for the built-in `resend` mailer (`https://api.resend.com`, port 443). |
| `CLARITY_PROJECT_ID` | Microsoft Clarity project id. Empty means the snippet is not rendered. |

Clarity id: [clarity.microsoft.com](https://clarity.microsoft.com) → your project → **Settings** → **Overview** → copy the project id into `CLARITY_PROJECT_ID`. The official snippet is included from `resources/views/partials/clarity.blade.php` on the home page, blog posts, and CV only. It is not rendered for `/admin` or `/dashboard` even if a public layout is reused there.

Visitor mail includes the time in `VISITOR_NOTIFY_TIMEZONE`, full URL, referrer, browser / OS / device parsed from the user agent, IP, country and city when known, and any `utm_*` query parameters. One email is sent per browser session (not per page). Bots, prefetch, non-GET requests, asset URLs, `/up`, and the skip prefixes are ignored. Nothing is queued.

### Hosting (InfinityFree-style shared hosting)

Checked against InfinityFree’s own hosting notes (outbound sockets, PHP `mail()`, SMTP):

- There is no queue worker and no reliable cron. Visitor mail is sent in the same PHP request, from middleware `terminate()`, after Symfony flushes the response. On PHP-FPM and LiteSpeed (what this kind of host runs) that is `fastcgi_finish_request()` / `litespeed_finish_request()`, so the visitor is not waiting on SMTP or the geo lookup. Do not add `ShouldQueue` to `VisitorNotificationMail`. `php artisan serve` does not flush early, so locally the request waits until the mail attempt finishes.
- PHP `mail()` / `MAIL_MAILER=sendmail` is not usable. InfinityFree rejects most `mail()` messages and does not provide an SMTP server of its own.
- Outbound connections are allowed only on ports **80** (HTTP), **443** (HTTPS), and **587** (SMTP with STARTTLS). Ports **25** and **465** time out. A timeout still occupies a PHP worker even though the page was already flushed.
- External SMTP on port 587 is allowed (`MAIL_MAILER=smtp`, `MAIL_PORT=587`, `MAIL_SCHEME=smtp`). Gmail on 587 has been confirmed by InfinityFree staff. Shared-host IP reputation can still make SMTP unreliable.
- HTTPS APIs on port 443 work, except a block list (Discord, Telegram, Cloudflare Workers, Google Apps Script). Resend’s API is not on that list. Set `MAIL_MAILER=resend` (or only `VISITOR_NOTIFY_MAILER=resend`) and `RESEND_API_KEY`. `MAIL_FROM_ADDRESS` must be on a domain verified in Resend. Resend’s own quota still applies.
- Country and city prefer CDN headers when present (`CF-IPCountry`, `CF-IPCity`, CloudFront viewer headers). Otherwise the app calls `VISITOR_NOTIFY_GEO_URL` over HTTPS. If that call fails or the IP is private, the email still sends and the location is `Unknown` or whatever the headers provided.
- Behind Cloudflare, the visitor IP is taken from `CF-Connecting-IP` only when `CF-Ray` is also present. Otherwise Laravel’s request IP is used.
- The daily cap and the once-per-session flag need a working cache and session. `.env.example` uses the database for both, so `sessions` and `cache` tables must exist. If the cache store throws, the notification is skipped and the page still loads.
- The contact form still sends mail during the request (existing behavior). A blocked SMTP port can slow that form. Visitor notifications were deliberately moved to after the response so a mail problem cannot break the page.

## 📝 License

This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

---

**Omar Ayman** - Full-Stack Solutions Architect
