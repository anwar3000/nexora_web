#!/usr/bin/env python3
"""Builds the static nexoracctv.com pages from src/*.body.html into /home/claude/site."""
import re, json, pathlib
SRC = pathlib.Path(__file__).parent
OUT = pathlib.Path(__file__).resolve().parents[2] / 'public'
BASE = 'https://nexoracctv.com'
WA = '971508031282'

def S(p, extra=''):
    return f'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"{extra}>{p}</svg>'
I = {
 'check': S('<path d="M20 6 9 17l-5-5"/>'),
 'x': S('<path d="M18 6 6 18M6 6l12 12"/>'),
 'phone': S('<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>'),
 'mail': S('<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>'),
 'pin': S('<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>'),
 'shield': S('<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>'),
 'camera': S('<path d="M16.5 7.5 21 5v11l-4.5-2.5"/><rect x="2" y="6" width="14.5" height="10" rx="2"/><path d="M6 20h6M9 16v4"/>'),
 'nvr': S('<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 12h.01M10 12h.01M15 10v4M18 10v4"/>'),
 'bell': S('<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/>'),
 'power': S('<path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.8 0"/>'),
 'cable': S('<path d="M17 21v-2a1 1 0 0 1-1-1v-1a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v1a1 1 0 0 1-1 1"/><path d="M19 15V6.5a3.5 3.5 0 0 0-7 0v11a3.5 3.5 0 0 1-7 0V9"/><path d="M21 21v-2h-4M3 5h4V3M7 5a1 1 0 0 1 1 1v1a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a1 1 0 0 1 1-1V3"/>'),
 'clock': S('<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>'),
 'report': S('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>'),
 'map': S('<path d="M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15M15 6v15"/>'),
 'radar': S('<path d="M19.1 4.9A10 10 0 1 0 22 12"/><path d="M16.2 7.8A6 6 0 1 0 18 12"/><circle cx="12" cy="12" r="2"/><path d="m13.4 10.6 5.7-5.7"/>'),
 'cloud': S('<path d="m2 2 20 20"/><path d="M5.8 5.8A7 7 0 0 0 9 19h8.5a4.5 4.5 0 0 0 2.9-1"/><path d="M21.9 15.4A4.5 4.5 0 0 0 17.5 10h-1.8A7 7 0 0 0 10 6.1"/>'),
 'refresh': S('<path d="M21 12a9 9 0 0 1-15 6.7L3 16"/><path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M21 3v5h-5M3 21v-5h5"/>'),
 'monitor': S('<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>'),
 'mobile': S('<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M12 18h.01"/>'),
 'grid': S('<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>'),
 'users': S('<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>'),
 'key': S('<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>'),
 'send': S('<path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/>'),
 'link': S('<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>'),
 'building': S('<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M16 6h.01M12 6h.01M12 10h.01M12 14h.01M16 10h.01M16 14h.01M8 10h.01M8 14h.01"/>'),
 'home': S('<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>'),
 'store': S('<path d="M3 9h18l-2-5H5z"/><path d="M5 9v11h14V9M9 20v-6h6v6"/>'),
 'wrench': S('<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9z"/>'),
 'truck': S('<path d="M10 17h4V5H2v12h3M14 9h4l4 4v4h-2"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>'),
 'hdd': S('<path d="M22 12H2M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1z"/><path d="M6 16h.01M10 16h.01"/>'),
 'arrow': S('<path d="M5 12h14M13 5l7 7-7 7"/>'),
 'menu': S('<path d="M4 6h16M4 12h16M4 18h16"/>'),
 'mqtt': S('<path d="M4 11a9 9 0 0 1 9 9M4 4a16 16 0 0 1 16 16"/><circle cx="5" cy="19" r="1"/>'),
 'zap': S('<path d="M13 2 3 14h9l-1 8 10-12h-9z"/>'),
 'download': S('<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>'),
 'server': S('<rect x="2" y="3" width="20" height="8" rx="2"/><rect x="2" y="13" width="20" height="8" rx="2"/><path d="M6 7h.01M6 17h.01M10 7h4M10 17h4"/>'),
 'lock': S('<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>'),
 'wa': '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1-.3-.1-.5-.1-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.1-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.4-.5c.2-.2.2-.3.3-.5.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.1.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.4.2-.7.2-1.3.2-1.4-.1-.1-.3-.2-.6-.3M12 21.8c-1.8 0-3.5-.5-5-1.4l-.4-.2-3.7 1 1-3.6-.2-.4A9.8 9.8 0 0 1 12 2.2c2.6 0 5.1 1 6.9 2.9a9.7 9.7 0 0 1 2.9 6.9c0 5.4-4.4 9.8-9.8 9.8m8.4-18.2A11.8 11.8 0 0 0 12 0C5.5 0 .2 5.3.2 11.9c0 2.1.5 4.1 1.6 5.9L.1 24l6.3-1.7c1.7.9 3.7 1.4 5.7 1.4 6.5 0 11.9-5.3 11.9-11.9 0-3.2-1.2-6.2-3.5-8.4"/></svg>',
}

NAV = [('index.html', 'Home'), ('features.html', 'Features'), ('site-audit.html', 'Site Audit'), ('products.html', 'Products'), ('index.html#faq', 'FAQ'), ('contact.html', 'Contact')]

def header(cur):
    AC = ' aria-current="page"'
    links = ''.join(f'<a href="{h}"{AC if h == cur else ""}>{t}</a>' for h, t in NAV)
    return f'''<a class="skip" href="#main">Skip to content</a>
<header class="hdr"><div class="wrap">
  <a class="logo" href="index.html" aria-label="NEXORA home"><img src="img/mark.png" alt="" width="38" height="32"><span>NEXORA<small>CCTV MONITORING</small></span></a>
  <nav class="nav" id="nav" aria-label="Main">{links}</nav>
  <a class="btn btn-wa btn-sm btn-hdr" href="https://wa.me/{WA}" data-wa>{I['wa']}WhatsApp</a>
  <button class="burger" type="button" aria-label="Menu" aria-controls="nav" aria-expanded="false">{I['menu']}</button>
</div></header>'''

FOOTER = f'''<footer><div class="wrap">
  <div class="fgrid">
    <div>
      <a class="logo" href="index.html"><img src="img/mark.png" alt="" width="38" height="32"><span>NEXORA<small>CCTV MONITORING</small></span></a>
      <p style="margin-top:16px;max-width:330px">CCTV and network monitoring for every site you protect — built in Dubai by Leaders Line Trading LLC, a SIRA-approved CCTV company. Serving the UAE and Azerbaijan.</p>
    </div>
    <div><h4>Product</h4><ul>
      <li><a href="features.html">Features</a></li>
      <li><a href="features.html#agent">NEXORA Agent</a></li>
      <li><a href="features.html#master">NEXORA Master</a></li>
      <li><a href="site-audit.html">NEXORA Audit</a></li>
      <li><a href="features.html#netscan">NEXORA Scan</a></li>
      <li><a href="features.html#server">NEXORA Server (hardware)</a></li>
      <li><a href="downloads/NEXORA-Brochure.pdf" download>Brochure — print (light)</a></li>
      <li><a href="downloads/NEXORA-Brochure-Dark.pdf" download>Brochure — screen (dark)</a></li>
    </ul></div>
    <div><h4>Company</h4><ul>
      <li><a href="products.html">Products &amp; services</a></li>
      <li><a href="products.html#sira">CCTV — SIRA approved</a></li>
      <li><a href="products.html#abudhabi">CCTV — Abu Dhabi approved</a></li>
      <li><a href="https://o2iot.ae" target="_blank" rel="noopener">Oxygen O2 IoT</a></li>
      <li><a href="index.html#why">Why NEXORA</a></li>
            <li><a href="index.html#faq">FAQ</a></li>
      <li><a href="contact.html">Contact &amp; demo</a></li>
    </ul></div>
    <div><h4>Get in touch</h4><ul>
      <li><a href="https://wa.me/{WA}" data-wa>WhatsApp us</a></li>
      <li><a href="tel:+971508031282">+971 50 803 1282</a> (mobile)</li>
      <li><a href="tel:+97148805577">04 880 5577</a> (landline)</li>
      <li><a href="mailto:info@llct.net">info@llct.net</a></li>
      <li><a href="mailto:anwar@llct.net">anwar@llct.net</a></li>
      <li><a href="mailto:shafi@llct.net">shafi@llct.net</a></li>
      <li><span style="color:var(--mut);font-size:.94rem">Airport Road, Dubai, UAE</span></li>
      <li><span style="color:var(--mut);font-size:.94rem">UAE · Azerbaijan</span></li>
    </ul></div>
  </div>
  <div class="fbot"><span>© <span data-yr>2026</span> Leaders Line Trading LLC · NEXORA is a product of LLCT, Dubai.</span><span>SIRA approved since 2013 · Abu Dhabi Police (MOI) ADMCC approved</span></div>
</div></footer>
<a class="wa-float" href="https://wa.me/{WA}" data-wa aria-label="Chat with us on WhatsApp">{I['wa']}</a>
<script src="js/site.js" defer></script>'''

ORG = {
  "@type": "Organization", "@id": BASE + "/#org", "name": "Leaders Line Trading LLC", "alternateName": "LLCT",
  "url": BASE + "/", "logo": BASE + "/img/icon-512.png", "email": "info@llct.net", "telephone": "+97148805577", "contactPoint": [{"@type": "ContactPoint", "telephone": "+971552382293", "contactType": "sales", "name": "Muhammed Shafi — Sales Director", "email": "shafi@llct.net", "areaServed": ["AE", "AZ"], "availableLanguage": ["English"]}, {"@type": "ContactPoint", "telephone": "+97148805577", "contactType": "customer service", "areaServed": ["AE", "AZ"]}, {"@type": "ContactPoint", "contactType": "technical support", "telephone": "+971508031282", "name": "Anwar Hussain — Technical Director", "email": "anwar@llct.net", "areaServed": ["AE", "AZ"]}],
  "address": {"@type": "PostalAddress", "streetAddress": "Airport Road", "addressLocality": "Dubai", "addressCountry": "AE"},
  "sameAs": ["https://llct.net", "https://o2iot.ae"], "areaServed": [{"@type": "Country", "name": "United Arab Emirates"}, {"@type": "Country", "name": "Azerbaijan"}],
}

def page(fn, cur, title, desc, body, ld=None, kw='', robots='index,follow'):
    url = BASE + '/' + ('' if fn == 'index.html' else fn.replace('.html', ''))
    graph = [ORG] + (ld or [])
    graph.append({"@type": "WebPage", "@id": url + "#page", "url": url, "name": title, "description": desc, "isPartOf": {"@type": "WebSite", "@id": BASE + "/#site", "name": "NEXORA", "url": BASE + "/", "publisher": {"@id": BASE + "/#org"}}, "inLanguage": "en"})
    if fn != 'index.html':
        graph.append({"@type": "BreadcrumbList", "itemListElement": [{"@type": "ListItem", "position": 1, "name": "Home", "item": BASE + "/"}, {"@type": "ListItem", "position": 2, "name": title.split(' — ')[0].split(' | ')[0], "item": url}]})
    body = re.sub(r'\{\{i:(\w+)\}\}', lambda m: I[m.group(1)], body)
    body = body.replace('{{WA}}', WA)
    html = f'''<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
{"<base href='/'>" if fn == "404.html" else ""}
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{title}</title>
<meta name="description" content="{desc}">
{f'<meta name="keywords" content="{kw}">' if kw else ''}
<meta name="robots" content="{robots}">
<link rel="canonical" href="{url}">
<meta name="theme-color" content="#050b1a">
<meta name="geo.region" content="AE-DU"><meta name="geo.placename" content="Dubai">
<meta property="og:type" content="website"><meta property="og:site_name" content="NEXORA">
<meta property="og:title" content="{title}"><meta property="og:description" content="{desc}">
<meta property="og:url" content="{url}"><meta property="og:image" content="{BASE}/img/og-image.jpg">
<meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="en_AE"><meta property="og:locale:alternate" content="en_AZ">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="{title}">
<meta name="twitter:description" content="{desc}"><meta name="twitter:image" content="{BASE}/img/og-image.jpg">
<link rel="icon" href="favicon.ico" sizes="32x32"><link rel="icon" type="image/png" sizes="192x192" href="img/icon-192.png">
<link rel="apple-touch-icon" href="img/icon-180.png"><link rel="manifest" href="site.webmanifest">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Space+Grotesk:wght@500;600;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">
<script type="application/ld+json">{json.dumps({"@context": "https://schema.org", "@graph": graph}, ensure_ascii=False)}</script>
</head>
<body>
{header(cur)}
<main id="main">
{body}
</main>
{FOOTER}
</body>
</html>
'''
    # clean URLs (Cloudflare Pages serves /features for features.html)
    html = re.sub(r'href="index\.html(#[^"]*)?"', lambda m: f'href="/{m.group(1) or ""}"', html)
    html = re.sub(r'href="(features|site-audit|products|contact)\.html(#[^"]*)?"', lambda m: f'href="/{m.group(1)}{m.group(2) or ""}"', html)
    (OUT / fn).write_text(html)
    print('wrote', fn, len(html))

def faq_ld(body):
    qs = re.findall(r'<summary>(.*?)</summary>\s*<p>(.*?)</p>', body, re.S)
    clean = lambda s: re.sub(r'<[^>]+>', '', s).strip()
    return {"@type": "FAQPage", "mainEntity": [{"@type": "Question", "name": clean(q), "acceptedAnswer": {"@type": "Answer", "text": clean(a)}} for q, a in qs]}

APP = {"@type": "SoftwareApplication", "name": "NEXORA", "applicationCategory": "SecurityApplication", "operatingSystem": "Windows, macOS, Android, Linux (server)",
       "description": "CCTV and network monitoring software: a NEXORA Agent watches every camera, NVR, switch and router on site and reports to a central NEXORA Master dashboard with instant alerts and reports.",
       "url": BASE + "/", "image": BASE + "/img/og-image.jpg", "publisher": {"@id": BASE + "/#org"},
       "featureList": "Automatic device discovery, NVR and camera health, hard-disk status, Telegram and email alerts, offline buffering, floor plans, PDF/Excel/CSV reports, site audit app, network scan, BMS and Node-RED integration, NEXLINK secure protocol (0.2 s max), on-premises deployment with no cloud dependency, works with almost any IP CCTV",
       "offers": {"@type": "Offer", "availability": "https://schema.org/InStock", "priceCurrency": "AED", "price": "0", "description": "Pricing on request — available as SaaS subscription or outright purchase (perpetual licence)", "url": BASE + "/contact.html"}}
LOCAL = {"@type": "LocalBusiness", "@id": BASE + "/#business", "name": "NEXORA by Leaders Line Trading LLC", "image": BASE + "/img/og-image.jpg", "url": BASE + "/",
         "email": "info@llct.net", "telephone": "+97148805577", "priceRange": "$$",
         "address": {"@type": "PostalAddress", "streetAddress": "Airport Road", "addressLocality": "Dubai", "addressRegion": "Dubai", "addressCountry": "AE"},
         "areaServed": [{"@type": "Country", "name": "United Arab Emirates"}, {"@type": "Country", "name": "Azerbaijan"}], "parentOrganization": {"@id": BASE + "/#org"}}

KW = 'CCTV monitoring software, CCTV health monitoring, NVR monitoring, camera offline alert, CCTV monitoring Dubai, SIRA CCTV, network monitoring UAE, CCTV monitoring Azerbaijan, CCTV monitoring Baku, videomüşahidə monitorinqi, Hikvision Dahua monitoring, CCTV audit'

idx = (SRC / 'index.body.html').read_text()
page('index.html', 'index.html', 'NEXORA — CCTV & Network Monitoring Software | Camera Offline Alerts | UAE & Azerbaijan',
     'NEXORA watches every CCTV camera, NVR, switch and router at every site and alerts you the moment one goes offline. Central dashboard, Telegram & email alerts, NVR hard-disk health and reports. Built in Dubai by a SIRA-approved CCTV company, serving the UAE and Azerbaijan.',
     idx, [APP, LOCAL, faq_ld(idx)], KW)
fe = (SRC / 'features.body.html').read_text()
page('features.html', 'features.html', 'Features — NEXORA Agent, NEXORA Master & Network Scan',
     'Automatic discovery, NVR & camera health, hard-disk status, instant alerts, floor plans, offline buffering, reports and remote deployment — every NEXORA CCTV monitoring feature explained.',
     fe, [APP], KW)
au = (SRC / 'site-audit.body.html').read_text()
page('site-audit.html', 'site-audit.html', 'NEXORA Site Audit — CCTV Audit App for Technicians (Windows, Mac, Android)',
     'Audit a CCTV site in minutes: NEXORA Site Audit finds every NVR and camera, checks snapshots, hard disks and recording, and produces a PDF report you can e-mail or upload — on a laptop or Android phone.',
     au, [{**APP, "name": "NEXORA Site Audit", "applicationCategory": "UtilitiesApplication", "operatingSystem": "Windows, macOS, Android"}],
     'CCTV audit app, CCTV site survey, NVR audit report, camera health check, CCTV maintenance report, AMC CCTV report')
co = (SRC / 'contact.body.html').read_text()
page('contact.html', 'contact.html', 'Contact NEXORA — Book a Demo | WhatsApp, Phone & E-mail',
     'Talk to the NEXORA team in the UAE and Azerbaijan: book a live demo of CCTV monitoring for your sites, ask about pricing or become a partner. WhatsApp, phone, e-mail or the contact form.',
     co, [LOCAL])
page('products.html', 'products.html', 'Products & Services — SIRA & Abu Dhabi Approved CCTV, O2 IoT, Petromate | Leaders Line',
     'Leaders Line Trading LLC: SIRA-approved CCTV installation in Dubai, Abu Dhabi (ADMCC) approved CCTV works, Oxygen O2 IoT automation server, exit-door monitoring, industrial automation and Petromate fuel-station monitoring.',
     (SRC / 'products.body.html').read_text(), [], 'SIRA approved CCTV company Dubai, ADMCC approved CCTV Abu Dhabi, CCTV installation UAE, CCTV AMC Dubai, O2 IoT, exit door monitoring, industrial automation UAE, Petromate fuel station monitoring')
page('404.html', '', 'Page not found — NEXORA', 'This page could not be found.', (SRC / '404.body.html').read_text(), robots='noindex')
