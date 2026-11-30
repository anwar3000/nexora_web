#!/usr/bin/env python3
"""Builds o2iot.ae (Oxygen O2 IoT): sites/o2iot/src/pages/*.body.html -> sites/o2iot/public/*.html.
Shared company data and product catalogue: core/data/company.json."""
import pathlib, sys
HERE = pathlib.Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[1] / 'core' / 'lib'))
import llct
from llct import I, WA, CT, CO, SITES, esc

NAV = [('index.html', 'Home'), ('solutions.html', 'Solutions'), ('index.html#how', 'How it works'), ('index.html#faq', 'FAQ'), ('contact.html', 'Contact')]
MARK = '<span class="o2mark" aria-hidden="true">O<sub>2</sub></span>'

def header(cur):
    links = ''.join(f'<a href="{h}"{" aria-current=page" if h == cur else ""}>{t}</a>' for h, t in NAV)
    return f'''<header class="hdr"><div class="wrap">
  <a class="logo" href="index.html" aria-label="Oxygen O2 home">{MARK}<span>Oxygen O2<small>MONITOR &amp; CONTROL</small></span></a>
  <nav class="nav" id="nav" aria-label="Main">{links}</nav>
  <a class="btn btn-p btn-sm btn-hdr" href="contact.html">Book a demo</a>
  <button class="burger" type="button" aria-label="Menu" aria-controls="nav" aria-expanded="false">{I['menu']}</button>
</div></header>'''

FOOTER = f'''<footer><div class="wrap">
  <div class="fgrid">
    <div>
      <a class="logo" href="index.html">{MARK}<span>Oxygen O2<small>MONITOR &amp; CONTROL</small></span></a>
      <p style="margin-top:16px;max-width:340px">An IoT automation server designed and made in the UAE by {esc(CO['name'])}.</p>
    </div>
    <div><h4>Solutions</h4><ul>
      <li><a href="solutions.html#exit-door">Exit-door monitoring</a></li>
      <li><a href="solutions.html#smart-home">Smart home</a></li>
      <li><a href="solutions.html#industrial">Industrial automation</a></li>
      <li><a href="solutions.html#nexora-server">NEXORA Server</a></li>
    </ul></div>
    <div><h4>Leaders Line</h4><ul>
      <li><a href="{SITES['ae']['url']}">llct.ae — company</a></li>
      <li><a href="{SITES['nexora']['url']}">NEXORA — CCTV monitoring</a></li>
      <li><a href="{SITES['ae']['url']}/cctv">SIRA approved CCTV</a></li>
      <li><a href="{SITES['net']['url']}">llct.net</a></li>
    </ul></div>
    <div><h4>Contact</h4><ul>
      <li><a href="https://wa.me/{WA}" data-wa>WhatsApp {esc(CT['mobile'])}</a></li>
      <li><a href="{{{{TEL_LANDLINE}}}}">Tel {esc(CT['landline'])}</a></li>
      <li><a href="mailto:{CT['email']}">{CT['email']}</a></li>
      <li>{{{{ADDRESS}}}}</li>
    </ul></div>
  </div>
  <div class="fbot"><span>© <span data-yr>2026</span> {esc(CO['name'])} · Oxygen O2 is designed and made in the UAE.</span><span>Serving the UAE &amp; Azerbaijan</span></div>
</div></footer>
<a class="wa-float" href="https://wa.me/{WA}" data-wa aria-label="Chat with us on WhatsApp">{I['wa']}</a>'''

HEAD = '''<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Plus+Jakarta+Sans:wght@700;800&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="/css/style.css">'''

BASE = SITES['o2iot']['url']
PRODUCT = {"@type": "Product", "name": "Oxygen O2 IoT automation server", "brand": {"@type": "Brand", "name": "Oxygen O2"},
           "manufacturer": {"@id": BASE + "/#org"}, "url": BASE + "/", "image": BASE + "/img/og-image.jpg",
           "description": "Multi-purpose IoT automation server designed and made in the UAE: inputs, relays, local logic and event log, Telegram and camera integration — works locally without the cloud."}
INTERESTS = ['Exit-door monitoring', 'Smart home', 'Industrial automation', 'NEXORA Server', 'Partner / reseller', 'Other']
KW = 'IoT automation UAE, smart home Dubai, exit door monitoring, door alarm with camera snapshot, industrial automation Dubai, Telegram alerts IoT, local smart home no cloud, Oxygen O2, O2 IoT'

llct.build_site('o2iot', HERE, [
    dict(file='index.html', title='Oxygen O2 — IoT Automation Server | Smart Home, Exit-Door Monitoring & Industry | UAE',
         desc='Oxygen O2 is a multi-purpose IoT automation server designed and made in the UAE. Exit-door monitoring with camera snapshots, smart home, industrial control and Telegram alerts — working locally, free from the cloud.',
         kw=KW, ld=[PRODUCT]),
    dict(file='solutions.html', title='O2 Solutions — Exit-Door Monitoring, Smart Home, Industrial Automation & NEXORA Server', crumb='Solutions',
         desc='What one Oxygen O2 box can do: alert security when exit doors open (with a camera snapshot), run a smart home, control pumps and tanks, and power the rack-mount NEXORA Server.',
         kw=KW, ld=[PRODUCT]),
    dict(file='contact.html', title='Contact Oxygen O2 — Demo, Quote & Partners | Dubai', crumb='Contact',
         desc='Book an Oxygen O2 demo, ask for a quote or become a partner. WhatsApp, phone, e-mail or the form — Leaders Line Trading LLC, Dubai.',
         ld=[llct.local_ld(BASE, 'Oxygen O2 by Leaders Line Trading LLC', BASE + '/img/og-image.jpg')], interests=INTERESTS),
    dict(file='404.html', title='Page not found — Oxygen O2', desc='This page could not be found.', robots='noindex'),
], HEAD, header, FOOTER, theme='#ffffff', wa_text="Hello, I'm interested in Oxygen O2. Please share details.")
