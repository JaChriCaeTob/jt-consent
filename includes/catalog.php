<?php
/**
 * Built-in service catalog.
 *
 * src    : lowercase substrings matched against script/iframe/img/link URLs.
 * inline : case-sensitive substrings matched against inline <script> bodies.
 * ph     : show a click-to-load placeholder for blocked iframes/embeds.
 * Order matters: the first matching service wins (more specific first).
 *
 * Extend via the `jtc_catalog` filter.
 */
defined( 'ABSPATH' ) || exit;

$google = [ 'provider' => 'Google Ireland Limited', 'country' => 'IE / USA', 'privacy' => 'https://policies.google.com/privacy' ];
$meta   = [ 'provider' => 'Meta Platforms Ireland Ltd.', 'country' => 'IE / USA', 'privacy' => 'https://www.facebook.com/privacy/policy/' ];

return [
	// ---------- Statistics ----------
	'google-ads' => $google + [
		'name' => 'Google Ads / AdSense', 'category' => 'marketing',
		'src' => [ 'googletagmanager.com/gtag/js?id=aw-', 'googleadservices.com', 'doubleclick.net', 'googlesyndication.com', 'google.com/pagead', 'adservice.google.' ],
		'inline' => [ "'AW-", '"AW-', 'adsbygoogle' ],
		'cookies' => [ '_gcl_au', '_gcl_*', 'IDE', 'test_cookie', '__gads', '__gpi' ],
		'purpose' => 'Conversion-Tracking, Remarketing und Ausspielung von Werbung.',
		'purpose_en' => 'Conversion tracking, remarketing and ad delivery.',
	],
	'google-tag-manager' => $google + [
		'name' => 'Google Tag Manager', 'category' => 'marketing',
		'src' => [ 'googletagmanager.com/gtm.js', 'googletagmanager.com/ns.html' ],
		'inline' => [ 'googletagmanager.com/gtm.js', "'gtm.start'", '"gtm.start"' ],
		'cookies' => [],
		'purpose' => 'Verwaltung und Auslieferung von Tracking- und Marketing-Tags.',
		'purpose_en' => 'Manages and delivers tracking and marketing tags.',
	],
	'google-analytics' => $google + [
		'name' => 'Google Analytics', 'category' => 'statistics',
		'src' => [ 'googletagmanager.com/gtag/js', 'google-analytics.com', 'analytics.google.com' ],
		'inline' => [ "gtag('config'", 'gtag("config"', "gtag('js'", 'gtag("js"', "ga('create'", 'GoogleAnalyticsObject', '__gaTracker(' ],
		'cookies' => [ '_ga', '_ga_*', '_gid', '_gat', '_gat_*' ],
		'purpose' => 'Reichweitenmessung und Analyse des Nutzungsverhaltens.',
		'purpose_en' => 'Audience measurement and usage analysis.',
	],
	'matomo' => [
		'name' => 'Matomo', 'provider' => 'Betreiber dieser Website / InnoCraft Ltd.', 'country' => 'EU / NZ', 'category' => 'statistics',
		'privacy' => 'https://matomo.org/privacy-policy/',
		'src' => [ 'matomo.js', 'piwik.js', 'matomo.cloud', 'matomo.php', 'piwik.php' ],
		'inline' => [ '_paq.push', "var _paq", '_mtm.push' ],
		'cookies' => [ '_pk_id.*', '_pk_ses.*', '_pk_ref.*', 'mtm_consent*' ],
		'purpose' => 'Reichweitenmessung und Analyse des Nutzungsverhaltens.',
		'purpose_en' => 'Audience measurement and usage analysis.',
	],
	'jetpack-stats' => [
		'name' => 'Jetpack Stats', 'provider' => 'Automattic Inc.', 'country' => 'USA', 'category' => 'statistics',
		'privacy' => 'https://automattic.com/privacy/',
		'src' => [ 'stats.wp.com', 'pixel.wp.com' ], 'inline' => [ '_stq.push', '_stq = window._stq' ],
		'cookies' => [ 'tk_ai', 'tk_qs' ],
		'purpose' => 'Besucherstatistiken.', 'purpose_en' => 'Visitor statistics.',
	],
	'hotjar' => [
		'name' => 'Hotjar', 'provider' => 'Hotjar Ltd.', 'country' => 'MT', 'category' => 'statistics',
		'privacy' => 'https://www.hotjar.com/legal/policies/privacy/',
		'src' => [ 'hotjar.com', 'hotjar.io' ], 'inline' => [ '_hjSettings', 'static.hotjar.com' ],
		'cookies' => [ '_hj*' ],
		'purpose' => 'Heatmaps und Sitzungsaufzeichnungen zur Analyse des Nutzerverhaltens.',
		'purpose_en' => 'Heatmaps and session recordings.',
	],
	'clarity' => [
		'name' => 'Microsoft Clarity', 'provider' => 'Microsoft Ireland Operations Ltd.', 'country' => 'IE / USA', 'category' => 'statistics',
		'privacy' => 'https://privacy.microsoft.com/privacystatement',
		'src' => [ 'clarity.ms' ], 'inline' => [ 'clarity.ms/tag', '(c,l,a,r,i,t,y)' ],
		'cookies' => [ '_clck', '_clsk', 'CLID', 'MUID' ],
		'purpose' => 'Heatmaps und Sitzungsaufzeichnungen.', 'purpose_en' => 'Heatmaps and session recordings.',
	],
	'plausible' => [
		'name' => 'Plausible Analytics', 'provider' => 'Plausible Insights OÜ', 'country' => 'EE', 'category' => 'statistics',
		'privacy' => 'https://plausible.io/privacy',
		'src' => [ 'plausible.io/js' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Cookielose Reichweitenmessung.', 'purpose_en' => 'Cookieless audience measurement.',
	],
	'etracker' => [
		'name' => 'etracker', 'provider' => 'etracker GmbH', 'country' => 'DE', 'category' => 'statistics',
		'privacy' => 'https://www.etracker.com/datenschutz/',
		'src' => [ 'etracker.com', 'etracker.de' ], 'inline' => [ '_etracker' ], 'cookies' => [ '_et_coid', 'et_*' ],
		'purpose' => 'Reichweitenmessung.', 'purpose_en' => 'Audience measurement.',
	],
	'vg-wort' => [
		'name' => 'VG Wort Zählpixel', 'provider' => 'Verwertungsgesellschaft WORT', 'country' => 'DE', 'category' => 'statistics',
		'privacy' => 'https://www.vgwort.de/datenschutz.html',
		'src' => [ 'met.vgwort.de', 'vgwort.de/na/' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Zugriffszählung zur Ermittlung von Vergütungsansprüchen.', 'purpose_en' => 'Page view counting for royalty purposes.',
	],

	// ---------- Marketing ----------
	'facebook-pixel' => $meta + [
		'name' => 'Meta Pixel', 'category' => 'marketing',
		'src' => [ 'fbevents.js', 'facebook.com/tr' ], 'inline' => [ "fbq('init'", 'fbq("init"', 'fbevents.js' ],
		'cookies' => [ '_fbp', '_fbc', 'fr' ],
		'purpose' => 'Conversion-Tracking und Remarketing auf Facebook/Instagram.', 'purpose_en' => 'Conversion tracking and remarketing on Facebook/Instagram.',
	],
	'linkedin-insight' => [
		'name' => 'LinkedIn Insight Tag', 'provider' => 'LinkedIn Ireland Unlimited Company', 'country' => 'IE / USA', 'category' => 'marketing',
		'privacy' => 'https://www.linkedin.com/legal/privacy-policy',
		'src' => [ 'snap.licdn.com', 'px.ads.linkedin.com' ], 'inline' => [ '_linkedin_partner_id', '_linkedin_data_partner_ids' ],
		'cookies' => [ 'li_*', 'lidc', 'bcookie', 'UserMatchHistory', 'AnalyticsSyncHistory' ],
		'purpose' => 'Conversion-Tracking und Remarketing.', 'purpose_en' => 'Conversion tracking and remarketing.',
	],
	'tiktok-pixel' => [
		'name' => 'TikTok Pixel', 'provider' => 'TikTok Technology Ltd.', 'country' => 'IE / CN / USA', 'category' => 'marketing',
		'privacy' => 'https://www.tiktok.com/legal/privacy-policy-eea',
		'src' => [ 'analytics.tiktok.com' ], 'inline' => [ 'ttq.load', 'TiktokAnalyticsObject' ], 'cookies' => [ '_ttp', '_tt_*' ],
		'purpose' => 'Conversion-Tracking und Remarketing.', 'purpose_en' => 'Conversion tracking and remarketing.',
	],
	'pinterest-tag' => [
		'name' => 'Pinterest Tag', 'provider' => 'Pinterest Europe Ltd.', 'country' => 'IE / USA', 'category' => 'marketing',
		'privacy' => 'https://policy.pinterest.com/de/privacy-policy',
		'src' => [ 's.pinimg.com/ct', 'ct.pinterest.com', 'assets.pinterest.com' ], 'inline' => [ 'pintrk(' ], 'cookies' => [ '_pin_unauth', '_pinterest_*' ],
		'purpose' => 'Conversion-Tracking und Remarketing.', 'purpose_en' => 'Conversion tracking and remarketing.',
	],
	'microsoft-ads' => [
		'name' => 'Microsoft Advertising (UET)', 'provider' => 'Microsoft Ireland Operations Ltd.', 'country' => 'IE / USA', 'category' => 'marketing',
		'privacy' => 'https://privacy.microsoft.com/privacystatement',
		'src' => [ 'bat.bing.com' ], 'inline' => [ 'uetq', 'bat.bing.com' ], 'cookies' => [ '_uetsid', '_uetvid', 'MUID' ],
		'purpose' => 'Conversion-Tracking und Remarketing.', 'purpose_en' => 'Conversion tracking and remarketing.',
	],
	'hubspot' => [
		'name' => 'HubSpot', 'provider' => 'HubSpot Inc.', 'country' => 'USA', 'category' => 'marketing',
		'privacy' => 'https://legal.hubspot.com/privacy-policy',
		'src' => [ 'js.hs-scripts.com', 'js.hs-analytics.net', 'js.hsforms.net', 'js.hs-banner.com', 'js.usemessages.com', 'hubspot.com' ],
		'inline' => [ 'hbspt.forms', '_hsq.push' ], 'cookies' => [ '__hstc', 'hubspotutk', '__hssc', '__hssrc' ],
		'purpose' => 'CRM, Formulare, Live-Chat und Marketing-Analyse.', 'purpose_en' => 'CRM, forms, live chat and marketing analytics.',
	],
	'mailchimp' => [
		'name' => 'Mailchimp', 'provider' => 'The Rocket Science Group LLC (Intuit)', 'country' => 'USA', 'category' => 'marketing',
		'privacy' => 'https://www.intuit.com/privacy/statement/',
		'src' => [ 'chimpstatic.com', 'list-manage.com' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Newsletter-Anmeldung und Tracking.', 'purpose_en' => 'Newsletter sign-up and tracking.',
	],
	'addtoany' => [
		'name' => 'AddToAny', 'provider' => 'AddToAny LLC', 'country' => 'USA', 'category' => 'marketing',
		'privacy' => 'https://www.addtoany.com/privacy',
		'src' => [ 'static.addtoany.com' ], 'inline' => [ 'a2a_config' ], 'cookies' => [],
		'purpose' => 'Teilen-Buttons für soziale Netzwerke.', 'purpose_en' => 'Social sharing buttons.',
	],

	// ---------- External media & services ----------
	'youtube' => $google + [
		'name' => 'YouTube', 'category' => 'external', 'ph' => true,
		'src' => [ 'youtube.com/embed', 'youtube-nocookie.com/embed', 'youtube.com/iframe_api', 'youtube.com/player_api', 'youtube.com/s/player', 'youtube.com/watch' ],
		'inline' => [], 'cookies' => [ 'YSC', 'VISITOR_INFO1_LIVE', 'VISITOR_PRIVACY_METADATA', 'yt-remote-*' ],
		'purpose' => 'Einbettung von Videos.', 'purpose_en' => 'Embedded videos.',
	],
	'vimeo' => [
		'name' => 'Vimeo', 'provider' => 'Vimeo.com Inc.', 'country' => 'USA', 'category' => 'external', 'ph' => true,
		'privacy' => 'https://vimeo.com/privacy',
		'src' => [ 'player.vimeo.com' ], 'inline' => [], 'cookies' => [ 'vuid', '__cf_bm' ],
		'purpose' => 'Einbettung von Videos.', 'purpose_en' => 'Embedded videos.',
	],
	'dailymotion' => [
		'name' => 'Dailymotion', 'provider' => 'Dailymotion SA', 'country' => 'FR', 'category' => 'external', 'ph' => true,
		'privacy' => 'https://legal.dailymotion.com/de/datenschutz/',
		'src' => [ 'dailymotion.com/embed', 'geo.dailymotion.com', 'api.dmcdn.net' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Einbettung von Videos.', 'purpose_en' => 'Embedded videos.',
	],
	'google-maps' => $google + [
		'name' => 'Google Maps', 'category' => 'external', 'ph' => true,
		'src' => [ 'maps.google.', 'google.com/maps', 'google.de/maps', 'maps.googleapis.com', 'maps.gstatic.com' ],
		'inline' => [ 'maps.googleapis.com' ], 'cookies' => [ 'NID' ],
		'purpose' => 'Darstellung interaktiver Karten.', 'purpose_en' => 'Interactive maps.',
	],
	'openstreetmap' => [
		'name' => 'OpenStreetMap', 'provider' => 'OpenStreetMap Foundation', 'country' => 'UK', 'category' => 'external', 'ph' => true,
		'privacy' => 'https://osmfoundation.org/wiki/Privacy_Policy',
		'src' => [ 'openstreetmap.org/export/embed', 'tile.openstreetmap.org' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Darstellung interaktiver Karten.', 'purpose_en' => 'Interactive maps.',
	],
	'google-recaptcha' => $google + [
		'name' => 'Google reCAPTCHA', 'category' => 'external',
		'src' => [ 'google.com/recaptcha', 'gstatic.com/recaptcha', 'recaptcha.net' ], 'inline' => [ 'grecaptcha.' ],
		'cookies' => [ '_GRECAPTCHA', 'NID' ],
		'purpose' => 'Schutz von Formularen vor Spam und Missbrauch.', 'purpose_en' => 'Protects forms against spam and abuse.',
		'note' => 'Formulare mit reCAPTCHA funktionieren erst nach Einwilligung. Alternative: Honeypot oder Friendly Captcha.',
	],
	'hcaptcha' => [
		'name' => 'hCaptcha', 'provider' => 'Intuition Machines Inc.', 'country' => 'USA', 'category' => 'external',
		'privacy' => 'https://www.hcaptcha.com/privacy',
		'src' => [ 'hcaptcha.com' ], 'inline' => [], 'cookies' => [ 'hmt_id' ],
		'purpose' => 'Schutz von Formularen vor Spam.', 'purpose_en' => 'Form spam protection.',
	],
	'cloudflare-turnstile' => [
		'name' => 'Cloudflare Turnstile', 'provider' => 'Cloudflare Inc.', 'country' => 'USA', 'category' => 'external',
		'privacy' => 'https://www.cloudflare.com/privacypolicy/',
		'src' => [ 'challenges.cloudflare.com' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Schutz von Formularen vor Spam.', 'purpose_en' => 'Form spam protection.',
	],
	'facebook-social' => $meta + [
		'name' => 'Facebook Social Plugins', 'category' => 'external', 'ph' => true,
		'src' => [ 'connect.facebook.net', 'facebook.com/plugins', 'facebook.com/v' ], 'inline' => [ 'FB.init(' ],
		'cookies' => [ 'fr', 'datr' ],
		'purpose' => 'Einbettung von Facebook-Inhalten (Like-Button, Seiten, Kommentare).', 'purpose_en' => 'Embedded Facebook content.',
	],
	'instagram' => $meta + [
		'name' => 'Instagram', 'category' => 'external', 'ph' => true,
		'src' => [ 'instagram.com/embed', 'instagram.com/p/', 'instagram.com/reel/', 'cdninstagram.com' ], 'inline' => [ 'instgrm.Embeds' ], 'cookies' => [],
		'purpose' => 'Einbettung von Instagram-Beiträgen.', 'purpose_en' => 'Embedded Instagram posts.',
	],
	'twitter' => [
		'name' => 'X (Twitter)', 'provider' => 'X Corp.', 'country' => 'USA', 'category' => 'external', 'ph' => true,
		'privacy' => 'https://x.com/privacy',
		'src' => [ 'platform.twitter.com', 'platform.x.com', 'syndication.twitter.com' ], 'inline' => [ 'twttr.widgets' ], 'cookies' => [],
		'purpose' => 'Einbettung von Beiträgen.', 'purpose_en' => 'Embedded posts.',
	],
	'spotify' => [
		'name' => 'Spotify', 'provider' => 'Spotify AB', 'country' => 'SE', 'category' => 'external', 'ph' => true,
		'privacy' => 'https://www.spotify.com/de/legal/privacy-policy/',
		'src' => [ 'open.spotify.com/embed' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Einbettung von Musik und Podcasts.', 'purpose_en' => 'Embedded music and podcasts.',
	],
	'soundcloud' => [
		'name' => 'SoundCloud', 'provider' => 'SoundCloud Global Ltd. & Co. KG', 'country' => 'DE', 'category' => 'external', 'ph' => true,
		'privacy' => 'https://soundcloud.com/pages/privacy',
		'src' => [ 'w.soundcloud.com' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Einbettung von Audioinhalten.', 'purpose_en' => 'Embedded audio.',
	],
	'calendly' => [
		'name' => 'Calendly', 'provider' => 'Calendly LLC', 'country' => 'USA', 'category' => 'external', 'ph' => true,
		'privacy' => 'https://calendly.com/privacy',
		'src' => [ 'calendly.com' ], 'inline' => [ 'Calendly.init' ], 'cookies' => [],
		'purpose' => 'Online-Terminbuchung.', 'purpose_en' => 'Online appointment booking.',
	],
	'typeform' => [
		'name' => 'Typeform', 'provider' => 'Typeform SL', 'country' => 'ES', 'category' => 'external', 'ph' => true,
		'privacy' => 'https://admin.typeform.com/to/dwk6gt',
		'src' => [ 'embed.typeform.com', 'form.typeform.com' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Eingebettete Formulare und Umfragen.', 'purpose_en' => 'Embedded forms and surveys.',
	],
	'tawk' => [
		'name' => 'tawk.to', 'provider' => 'tawk.to Inc.', 'country' => 'USA', 'category' => 'external',
		'privacy' => 'https://www.tawk.to/privacy-policy/',
		'src' => [ 'embed.tawk.to' ], 'inline' => [ 'Tawk_API' ], 'cookies' => [ 'TawkConnectionTime', 'twk_*' ],
		'purpose' => 'Live-Chat.', 'purpose_en' => 'Live chat.',
	],
	'crisp' => [
		'name' => 'Crisp Chat', 'provider' => 'Crisp IM SAS', 'country' => 'FR', 'category' => 'external',
		'privacy' => 'https://crisp.chat/de/privacy/',
		'src' => [ 'client.crisp.chat' ], 'inline' => [ 'CRISP_WEBSITE_ID' ], 'cookies' => [ 'crisp-client*' ],
		'purpose' => 'Live-Chat.', 'purpose_en' => 'Live chat.',
	],
	'intercom' => [
		'name' => 'Intercom', 'provider' => 'Intercom R&D Unlimited Company', 'country' => 'IE / USA', 'category' => 'external',
		'privacy' => 'https://www.intercom.com/legal/privacy',
		'src' => [ 'widget.intercom.io', 'js.intercomcdn.com' ], 'inline' => [ 'intercomSettings' ], 'cookies' => [ 'intercom-*' ],
		'purpose' => 'Live-Chat und Support.', 'purpose_en' => 'Live chat and support.',
	],
	'trustpilot' => [
		'name' => 'Trustpilot', 'provider' => 'Trustpilot A/S', 'country' => 'DK', 'category' => 'external',
		'privacy' => 'https://legal.trustpilot.com/for-reviewers/end-user-privacy-terms',
		'src' => [ 'widget.trustpilot.com' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Anzeige von Bewertungen.', 'purpose_en' => 'Review widgets.',
	],
	'elfsight' => [
		'name' => 'Elfsight', 'provider' => 'Elfsight LLC', 'country' => 'USA', 'category' => 'external',
		'privacy' => 'https://elfsight.com/privacy-policy/',
		'src' => [ 'elfsightcdn.com', 'apps.elfsight.com', 'static.elfsight.com' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Widgets (z. B. Bewertungen, Social Feeds).', 'purpose_en' => 'Widgets (reviews, social feeds).',
	],
	'google-fonts' => $google + [
		'name' => 'Google Fonts', 'category' => 'external', 'font' => true,
		'src' => [ 'fonts.googleapis.com', 'fonts.gstatic.com' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Bereitstellung von Schriftarten.', 'purpose_en' => 'Web fonts.',
		'note' => 'Besser lokal hosten (z. B. Plugin „Local Google Fonts“ oder Elementor > Einstellungen > „Google Fonts lokal laden“). Dann entfällt die Einwilligung.',
	],
	'adobe-fonts' => [
		'name' => 'Adobe Fonts', 'provider' => 'Adobe Systems Software Ireland Ltd.', 'country' => 'IE / USA', 'category' => 'external', 'font' => true,
		'privacy' => 'https://www.adobe.com/de/privacy/policies/adobe-fonts.html',
		'src' => [ 'use.typekit.net', 'p.typekit.net' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Bereitstellung von Schriftarten.', 'purpose_en' => 'Web fonts.',
	],
	'gravatar' => [
		'name' => 'Gravatar', 'provider' => 'Automattic Inc.', 'country' => 'USA', 'category' => 'external',
		'privacy' => 'https://automattic.com/privacy/',
		'src' => [ 'gravatar.com/avatar' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Anzeige von Profilbildern in Kommentaren.', 'purpose_en' => 'Comment avatars.',
		'note' => 'Avatare unter Einstellungen > Diskussion deaktivieren, wenn nicht benötigt.',
	],

	// ---------- Necessary (contract performance, Art. 6 (1) b DSGVO) ----------
	'stripe' => [
		'name' => 'Stripe', 'provider' => 'Stripe Payments Europe Ltd.', 'country' => 'IE / USA', 'category' => 'necessary',
		'privacy' => 'https://stripe.com/de/privacy',
		'src' => [ 'js.stripe.com', 'm.stripe.network' ], 'inline' => [], 'cookies' => [ '__stripe_mid', '__stripe_sid', 'm' ],
		'purpose' => 'Zahlungsabwicklung und Betrugsprävention.', 'purpose_en' => 'Payment processing and fraud prevention.',
	],
	'paypal' => [
		'name' => 'PayPal', 'provider' => 'PayPal (Europe) S.à r.l. et Cie, S.C.A.', 'country' => 'LU', 'category' => 'necessary',
		'privacy' => 'https://www.paypal.com/de/legalhub/privacy-full',
		'src' => [ 'paypal.com/sdk', 'paypalobjects.com' ], 'inline' => [], 'cookies' => [],
		'purpose' => 'Zahlungsabwicklung.', 'purpose_en' => 'Payment processing.',
	],
];
