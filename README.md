# JT Consent

A lightweight GDPR/TDDDG cookie consent plugin built for **Elementor & WordPress** (also included as a zero-overhead module inside **JT Suite**). It has no upsells, makes no external calls and has no SaaS backend.

## Built-in DSGVO Compliance Lock & Site Logo Branding

- **DSGVO-Schutzmodus (enabled by default):** Prominent lock toggle at the top of *Banner & Verhalten* protects compliance-critical settings both in the UI and server-side (blocks `Off` mode, locks strict blocking, consent proof logging, reload on withdrawal, Google Consent Mode v2, cookie lifetime ≤ 180 days, log retention 365–1095 days, and prevents reclassifying third-party trackers as "Essential"). Disabling it requires explicitly confirming a warning dialog (*„Ich weiß, was ich tue …“*).
- **Automatic Site Logo Branding (enabled by default):** Pulls your site logo from Elementor Site Settings (`site_logo`) or WordPress Site Identity (`custom_logo`) and displays it cleanly in the cookie banner header. Automatically hidden if no logo is configured.

## How blocking works

1. **On the server.** The final HTML is buffered and rewritten. Any `<script>`, `<iframe>`, `<img>` pixel, stylesheet or resource hint that belongs to a non-essential service is made inert: scripts get `type="text/plain"` and `src` becomes `data-jtc-src`. Inline tracking snippets are recognised by their signatures, such as `gtag('config'`, `fbq('init'` and the GTM loader. `<noscript>` pixels are removed.
2. **In the browser.** A small runtime is injected as the first element in `<head>`. It intercepts scripts and iframes that other JS adds later through `appendChild`, `insertBefore`, `append`, `setAttribute('src')`, the `src` property and `innerHTML` (the last one is caught via MutationObserver). It sets Google Consent Mode v2 to "denied" by default.
3. **Strict mode** (on by default). External scripts and iframes from hosts that aren't in the catalog or the allowlist are also blocked, as "Marketing".

The HTML is the same no matter what the visitor has consented to, so page caches stay valid. The browser releases the blocked items after consent, in their original order.

## What the scanner checks

- Active plugins, against a knowledge base. It reports conflicts and offers one-click fixes, for example loading Elementor Google Fonts locally, anonymising IPs in Redirection, disabling WooCommerce order attribution and turning off Gravatar.
- All published content, including Elementor data. It walks Elementor's element tree, so Video, Google Maps, Facebook and reCAPTCHA form widgets are found even when no URL is stored.
- Active Code Snippets.
- The rendered HTML of the home page, the 12 most recently changed pages and posts, and the legal pages.
- A weekly scan via WP-Cron. If it finds new services, it emails the admin.
- Services that are blocked on a real page view are added to the banner automatically.

## Elementor

- Nothing is blocked inside an authenticated editor or preview session.
- Video widgets (YouTube, Vimeo, Dailymotion) get a single click-to-load overlay whether server-rendered or JS-initialised. The player API is held back until consent, and then Elementor starts the player itself.
- **Standard Kit styling:** Banner, placeholders, floating button, `[jtc_cookie_list]`, `[jtc_privacy_texts]` and `[jtc_consent_status]` automatically pull global colours, typography, button colours and corner radii directly from Elementor's active Standard Kit (with automatic WCAG contrast protection).
- Any button or link pointing to `#jtc-settings` reopens the settings.

## Shortcodes

| Shortcode | Purpose |
|---|---|
| `[jtc_settings label="…"]` | Link that reopens the settings |
| `[jtc_cookie_list]` | Table of services and cookies, for the privacy page |
| `[jtc_privacy_texts heading="h3"]` | One privacy-policy section per service in use. Have it reviewed legally. |
| `[jtc_consent_status]` | The visitor's consent ID, date and choice |

## API for your own tools

```php
jtc_register_service( 'jt-analytics', [
    'name' => 'JT Analytics', 'provider' => 'Betreiber dieser Website', 'country' => 'DE',
    'category' => 'statistics', 'src' => [ '/jt-analytics/' ], 'cookies' => [ '_jta' ],
    'purpose' => 'Reichweitenmessung', 'enabled' => true,
] );
echo jtc_script_tag( 'jt-analytics', plugins_url( 'tracker.js', __FILE__ ) ); // runs only after consent
jtc_has_consent( 'statistics' ); // server side, for uncached requests only
```

```js
JTConsent.has('statistics'); JTConsent.onChange(fn); JTConsent.open();
document.addEventListener('jtc:consent', e => …);
```

Filters: `jtc_catalog`, `jtc_integrations`, `jtc_should_block`, `jtc_allowed_hosts`, `jtc_scan_urls`, `jtc_client_config`, `jtc_privacy_html`.

## Consent log

Each log entry holds a random consent ID (the same ID the visitor's cookie holds), the choice, the config version, the path and a UTC timestamp. No IP address or user agent is stored. Entries are deleted automatically after a configurable period (default 3 years). Admins can export the log as CSV.
