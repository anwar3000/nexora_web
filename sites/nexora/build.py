#!/usr/bin/env python3
"""Builds nexoracctv.com: sites/nexora/src/pages/*.body.html -> sites/nexora/public/*.html (shared data from core/data/company.json)."""
import re, json, pathlib, sys
HERE = pathlib.Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[1] / 'core' / 'lib'))
import llct
from llct import I, WA, CT, CO
SRC = HERE / 'src' / 'pages'
OUT = HERE / 'public'
BASE = llct.SITES['nexora']['url']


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
      <li><a href="{llct.SITES['o2iot']['url']}" target="_blank" rel="noopener">Oxygen O2 IoT</a></li>
      <li><a href="{llct.SITES['ae']['url']}" target="_blank" rel="noopener">Leaders Line (llct.ae)</a></li>
      <li><a href="index.html#why">Why NEXORA</a></li>
            <li><a href="index.html#faq">FAQ</a></li>
      <li><a href="contact.html">Contact &amp; demo</a></li>
    </ul></div>
    <div><h4>Get in touch</h4><ul>
      <li><a href="https://wa.me/{WA}" data-wa>WhatsApp us</a></li>
      <li><a href="{llct.tel_href(CT['mobile'])}">{CT['mobile']}</a> (phone &amp; WhatsApp)</li>
      <li><a href="{llct.tel_href(CT['landline'])}">{CT['landline']}</a> (landline)</li>
      {''.join(f'<li><a href="mailto:{e}">{e}</a></li>' for e in CT['emails'])}
      <li><span style="color:var(--mut);font-size:.94rem">{CO['address']['street']}, {CO['address']['city']}, UAE</span></li>
      <li><span style="color:var(--mut);font-size:.94rem">{' · '.join(['UAE' if m.startswith('United Arab') else m for m in CO['markets']])}</span></li>
    </ul></div>
  </div>
  <div class="fbot"><span>© <span data-yr>2026</span> Leaders Line Trading LLC · NEXORA is a product of LLCT, Dubai. · {llct.version_html()}<span class="visits" data-visits hidden> · <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="vertical-align:-2px"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg> <b data-visits-n></b> visitors</span></span><span>SIRA approved since 2013 · Abu Dhabi Police (MOI) ADMCC approved</span></div>
</div></footer>
<a class="wa-float" href="https://wa.me/{WA}" data-wa aria-label="Chat with us on WhatsApp">{I['wa']}</a>
<script src="js/site.js" defer></script>'''

ORG = llct.org_ld(BASE)

def page(fn, cur, title, desc, body, ld=None, kw='', robots='index,follow'):
    url = BASE + '/' + ('' if fn == 'index.html' else fn.replace('.html', ''))
    graph = [ORG] + (ld or [])
    graph.append({"@type": "WebPage", "@id": url + "#page", "url": url, "name": title, "description": desc, "isPartOf": {"@type": "WebSite", "@id": BASE + "/#site", "name": "NEXORA", "url": BASE + "/", "publisher": {"@id": BASE + "/#org"}}, "inLanguage": "en"})
    if fn != 'index.html':
        graph.append({"@type": "BreadcrumbList", "itemListElement": [{"@type": "ListItem", "position": 1, "name": "Home", "item": BASE + "/"}, {"@type": "ListItem", "position": 2, "name": title.split(' — ')[0].split(' | ')[0], "item": url}]})
    body = llct.fill(body)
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
{llct.ld_script(graph)}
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
    html = llct.clean_urls(html, ['features', 'site-audit', 'products', 'contact'])
    (OUT / fn).write_text(html)
    print('wrote', fn, len(html))

faq_ld = llct.faq_ld

APP = {"@type": "SoftwareApplication", "name": "NEXORA", "applicationCategory": "SecurityApplication", "operatingSystem": "Windows, macOS, Android, Linux (server)",
       "description": "CCTV and network monitoring software: a NEXORA Agent watches every camera, NVR, switch and router on site and reports to a central NEXORA Master dashboard with instant alerts and reports.",
       "url": BASE + "/", "image": BASE + "/img/og-image.jpg", "publisher": {"@id": BASE + "/#org"},
       "featureList": "Automatic device discovery, NVR and camera health, hard-disk status, Telegram and email alerts, offline buffering, floor plans, PDF/Excel/CSV reports, site audit app, network scan, BMS and Node-RED integration, NEXLINK secure protocol (0.2 s max), on-premises deployment with no cloud dependency, works with almost any IP CCTV",
       "offers": {"@type": "Offer", "availability": "https://schema.org/InStock", "priceCurrency": "AED", "price": "0", "description": "Pricing on request — available as SaaS subscription or outright purchase (perpetual licence)", "url": BASE + "/contact.html"}}
LOCAL = llct.local_ld(BASE, "NEXORA by Leaders Line Trading LLC", BASE + "/img/og-image.jpg")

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

llct.write_version(OUT, 'nexora')
llct.sitemap(OUT, BASE, ['', 'features', 'site-audit', 'products', 'contact'])
llct.htaccess(OUT, 'nexoracctv.com')
llct.copy_shared_assets(OUT)
llct.site_js_config(OUT / 'js' / 'site.js')
