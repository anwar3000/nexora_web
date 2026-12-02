#!/usr/bin/env python3
"""Builds llct.ae (Leaders Line corporate site): sites/ae/src/pages/*.body.html -> sites/ae/public/*.html.
Company facts, contacts and the product catalogue come from core/data/company.json (shared with all sites)."""
import pathlib, sys
HERE = pathlib.Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[1] / 'core' / 'lib'))
import llct
from llct import I, WA, CT, CO, SITES, esc

NAV = [('index.html', 'Home'), ('cctv.html', 'CCTV'), ('solutions.html', 'Solutions'), ('about.html', 'About'), ('contact.html', 'Contact')]

def header(cur):
    links = ''.join(f'<a href="{h}"{" aria-current=page" if h == cur else ""}>{t}</a>' for h, t in NAV)
    return f'''<header class="hdr"><div class="wrap">
  <a class="logo" href="index.html" aria-label="Leaders Line home"><img src="/img/shared/llct-logo.png" alt="" width="38" height="38"><span>Leaders Line<small>TRADING LLC · DUBAI</small></span></a>
  <nav class="nav" id="nav" aria-label="Main">{links}</nav>
  <a class="btn btn-p btn-sm btn-hdr" href="contact.html">Get a quote</a>
  <button class="burger" type="button" aria-label="Menu" aria-controls="nav" aria-expanded="false">{I['menu']}</button>
</div></header>'''

FOOTER = f'''<footer><div class="wrap">
  <div class="fgrid">
    <div>
      <a class="logo" href="index.html"><img src="/img/shared/llct-logo.png" alt="" width="38" height="38"><span>Leaders Line<small>TRADING LLC · DUBAI</small></span></a>
      <p style="margin-top:16px;max-width:340px">{esc(CO['name'])} — approved CCTV, IoT and automation from Dubai since {CO['since']}. Serving the UAE and Azerbaijan.</p>
    </div>
    <div><h4>Solutions</h4><ul>
      <li><a href="cctv.html#sira">CCTV — SIRA approved</a></li>
      <li><a href="cctv.html#abudhabi">CCTV — Abu Dhabi approved</a></li>
      <li><a href="cctv.html#amc">CCTV maintenance (AMC)</a></li>
      <li><a href="solutions.html#industrial">Industrial automation</a></li>
      <li><a href="solutions.html#petromate">Petromate</a></li>
    </ul></div>
    <div><h4>Our brands</h4><ul>
      <li><a href="{SITES['nexora']['url']}" rel="noopener">NEXORA — CCTV monitoring</a></li>
      <li><a href="{SITES['o2iot']['url']}" rel="noopener">Oxygen O2 IoT</a></li>
      <li><a href="{SITES['net']['url']}" rel="noopener">llct.net</a></li>
      <li><a href="about.html">About us</a></li>
    </ul></div>
    <div><h4>Contact</h4><ul>
      <li><a href="https://wa.me/{WA}" data-wa>WhatsApp {esc(CT['mobile'])}</a></li>
      <li><a href="{{{{TEL_MOBILE}}}}">Phone {esc(CT['mobile'])}</a></li>
      <li><a href="{{{{TEL_LANDLINE}}}}">Landline {esc(CT['landline'])}</a></li>
      <li><a href="mailto:{CT['email']}">{CT['email']}</a></li>
      <li>{{{{ADDRESS}}}}</li>
      <li>{{{{HOURS}}}}</li>
    </ul></div>
  </div>
  <div class="fbot"><span>© <span data-yr>2026</span> {esc(CO['name'])}. All rights reserved. · {llct.version_html()}</span><span>SIRA approved since 2013 · Abu Dhabi Police (MOI) ADMCC approved</span></div>
</div></footer>
<a class="wa-float" href="https://wa.me/{WA}" data-wa aria-label="Chat with us on WhatsApp">{I['wa']}</a>'''

HEAD = '''<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Manrope:wght@700;800&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="/css/style.css">'''

BASE = SITES['ae']['url']
LOCAL = llct.local_ld(BASE, CO['name'], BASE + '/img/og-image.jpg')
INTERESTS = ['CCTV installation (SIRA / Dubai)', 'CCTV — Abu Dhabi (ADMCC)', 'CCTV maintenance (AMC)', 'NEXORA CCTV monitoring', 'Oxygen O2 IoT / smart home', 'Industrial automation', 'Petromate fuel stations', 'Other']
KW = 'SIRA approved CCTV company Dubai, CCTV installation Dubai, ADMCC approved CCTV Abu Dhabi, CCTV AMC UAE, CCTV maintenance Dubai, IoT automation UAE, Leaders Line Trading, LLCT'

llct.build_site('ae', HERE, [
    dict(file='index.html', title='Leaders Line Trading LLC — SIRA Approved CCTV, IoT & Automation | Dubai, UAE',
         desc=f'Leaders Line (LLCT) is a SIRA-approved CCTV installation company in Dubai since 2013 and Abu Dhabi (ADMCC) approved. CCTV, AMC, NEXORA monitoring, Oxygen O2 IoT and automation across the UAE and Azerbaijan.',
         kw=KW, ld=[LOCAL]),
    dict(file='cctv.html', title='CCTV Installation & AMC — SIRA Approved (Dubai) & ADMCC (Abu Dhabi) | Leaders Line', crumb='CCTV',
         desc='SIRA-approved CCTV design, installation and annual maintenance in Dubai since 2013, and ADMCC-approved CCTV works in Abu Dhabi. Hikvision, Dahua, Hanwha, Uniview — with NEXORA health monitoring.',
         kw=KW, ld=[LOCAL], interests=INTERESTS),
    dict(file='solutions.html', title='Solutions — NEXORA, Oxygen O2 IoT, Industrial Automation & Petromate | Leaders Line', crumb='Solutions',
         desc='Everything Leaders Line builds and installs: approved CCTV, NEXORA CCTV monitoring, Oxygen O2 IoT automation, exit-door monitoring, smart home, industrial automation and Petromate fuel-station monitoring.',
         kw=KW),
    dict(file='about.html', title=f'About Leaders Line Trading LLC — Dubai since {CO["since"]}', crumb='About',
         desc=f'Leaders Line Trading LLC (LLCT) has served the UAE from Airport Road, Dubai since {CO["since"]}: SIRA- and ADMCC-approved CCTV, our own NEXORA and Oxygen O2 products, serving the UAE and Azerbaijan.'),
    dict(file='contact.html', title='Contact Leaders Line — Quote, Site Survey & Support | Dubai', crumb='Contact',
         desc='Ask for a CCTV quote, a free site survey or support. WhatsApp, phone, e-mail or the contact form — Leaders Line Trading LLC, Airport Road, Dubai.',
         ld=[LOCAL], interests=INTERESTS),
    dict(file='404.html', title='Page not found — Leaders Line', desc='This page could not be found.', robots='noindex'),
], HEAD, header, FOOTER, theme='#ffffff', wa_text="Hello Leaders Line, I'd like a quote.")
