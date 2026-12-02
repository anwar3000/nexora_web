"""Shared build library for all LLCT static websites.

Every site's build.py does:   import llct   (core/lib is put on sys.path)
and gets: DATA (core/data/company.json), icons (I / icons()), contact helpers,
JSON-LD builders, clean-URL rewriting, sitemap writer and the shared-asset copier.
"""
import json, pathlib, re, shutil, html as _html

ROOT = pathlib.Path(__file__).resolve().parents[2]
DATA = json.loads((ROOT / 'core' / 'data' / 'company.json').read_text())
CO, CT, PEOPLE, SITES, PRODUCTS = DATA['company'], DATA['contact'], DATA['people'], DATA['sites'], DATA['products']
WA = CT['whatsapp']

# ---------- version stamp (shown at the bottom of every page, to verify what is live) ----------
from datetime import datetime as _dt
try:
    from zoneinfo import ZoneInfo as _Z; _NOW = _dt.now(_Z('Asia/Dubai'))
except Exception:
    _NOW = _dt.now()
VERSION = (ROOT / 'core' / 'VERSION').read_text().strip()
BUILT = _NOW.strftime('%d %b %Y %H:%M')
BUILT_SHORT = _NOW.strftime('%d%m%y')   # shown on the sites: ddmmyy
def version_label(): return f'v{VERSION} · {BUILT_SHORT}'
def version_html(): return f'<span class="ver" title="Website version {VERSION}, built {BUILT} (Dubai time)">v{VERSION} · {BUILT_SHORT}</span>'

def esc(s): return _html.escape(str(s), quote=True)
def tel_href(num):
    d = re.sub(r'[^+\d]', '', num)
    if d.startswith('0'): d = '+971' + d[1:]
    return 'tel:' + d
def person(pid): return next(p for p in PEOPLE if p['id'] == pid)
def products(site=None, category=None):
    return [p for p in PRODUCTS if (site is None or p['site'] == site) and (category is None or p['category'] == category)]

# ---------- icons (Lucide-style, stroke = currentColor) ----------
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
 'mic': S('<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1M12 18v4M8 22h8"/>'),
 'lock': S('<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>'),
 'wa': '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1-.3-.1-.5-.1-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.1-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.4-.5c.2-.2.2-.3.3-.5.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.1.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.4.2-.7.2-1.3.2-1.4-.1-.1-.3-.2-.6-.3M12 21.8c-1.8 0-3.5-.5-5-1.4l-.4-.2-3.7 1 1-3.6-.2-.4A9.8 9.8 0 0 1 12 2.2c2.6 0 5.1 1 6.9 2.9a9.7 9.7 0 0 1 2.9 6.9c0 5.4-4.4 9.8-9.8 9.8m8.4-18.2A11.8 11.8 0 0 0 12 0C5.5 0 .2 5.3.2 11.9c0 2.1.5 4.1 1.6 5.9L.1 24l6.3-1.7c1.7.9 3.7 1.4 5.7 1.4 6.5 0 11.9-5.3 11.9-11.9 0-3.2-1.2-6.2-3.5-8.4"/></svg>',
}

def icons(body):
    """Replace {{i:name}} with inline SVG icons."""
    return re.sub(r'\{\{i:(\w+)\}\}', lambda m: I[m.group(1)], body)

def fill(body):
    """Replace shared placeholders in page bodies: icons + {{WA}}, {{MOBILE}}, {{LANDLINE}}, {{EMAIL}}, {{HOURS}}, {{SINCE}} ..."""
    body = icons(body)
    rep = {'WA': WA, 'MOBILE': CT['mobile'], 'LANDLINE': CT['landline'], 'EMAIL': CT['email'], 'HOURS': CO['hours'],
           'SINCE': str(CO['since']), 'COMPANY': CO['name'], 'ADDRESS': f"{CO['address']['street']}, {CO['address']['city']}, UAE",
           'VERSION': version_label(), 'TEL_MOBILE': tel_href(CT['mobile']), 'TEL_LANDLINE': tel_href(CT['landline'])}
    for p in PEOPLE:
        rep[f"{p['id'].upper()}_NAME"], rep[f"{p['id'].upper()}_PHONE"], rep[f"{p['id'].upper()}_EMAIL"], rep[f"{p['id'].upper()}_TEL"] = p['name'], p['phone'], p['email'], tel_href(p['phone'])
    for s, v in SITES.items(): rep[f"URL_{s.upper()}"] = v['url']
    return re.sub(r'\{\{([A-Z0-9_]+)\}\}', lambda m: rep.get(m.group(1), m.group(0)), body)

# ---------- SEO / JSON-LD ----------
def org_ld(base):
    a = CO['address']
    return {"@type": "Organization", "@id": base + "/#org", "name": CO['name'], "alternateName": CO['short'],
            "url": base + "/", "logo": base + "/img/icon-512.png", "email": CT['email'], "telephone": tel_href(CT['mobile']).replace('tel:',''),
            "foundingDate": str(CO['since']),
            "contactPoint": [{"@type": "ContactPoint", "telephone": re.sub(r'[^+\d]', '', p['phone']), "contactType": p['contactType'],
                              "name": f"{p['name']} — {p['role']}", "email": p['email'], "areaServed": CO['marketCodes'], "availableLanguage": ["English"]} for p in PEOPLE]
                            + [{"@type": "ContactPoint", "telephone": tel_href(CT['mobile']).replace('tel:',''), "contactType": "customer service", "areaServed": CO['marketCodes']}],
            "address": {"@type": "PostalAddress", "streetAddress": a['street'], "addressLocality": a['city'], "addressCountry": a['country']},
            "sameAs": [v['url'] for k, v in SITES.items() if v['url'] != base],
            "areaServed": [{"@type": "Country", "name": n} for n in CO['markets']]}

def local_ld(base, name, image):
    a = CO['address']
    return {"@type": "LocalBusiness", "@id": base + "/#business", "name": name, "image": image, "url": base + "/",
            "email": CT['email'], "telephone": tel_href(CT['mobile']).replace('tel:',''), "priceRange": "$$",
            "address": {"@type": "PostalAddress", "streetAddress": a['street'], "addressLocality": a['city'], "addressRegion": a['region'], "addressCountry": a['country']},
            "areaServed": [{"@type": "Country", "name": n} for n in CO['markets']], "parentOrganization": {"@id": base + "/#org"}}

def faq_ld(body):
    qs = re.findall(r'<summary>(.*?)</summary>\s*<p>(.*?)</p>', body, re.S)
    clean = lambda s: re.sub(r'<[^>]+>', '', s).strip()
    return {"@type": "FAQPage", "mainEntity": [{"@type": "Question", "name": clean(q), "acceptedAnswer": {"@type": "Answer", "text": clean(a)}} for q, a in qs]}

def ld_script(graph):
    return '<script type="application/ld+json">' + json.dumps({"@context": "https://schema.org", "@graph": graph}, ensure_ascii=False) + '</script>'

def clean_urls(html, pages):
    """index.html -> /, about.html -> /about (Apache serves .html for extension-less URLs)."""
    html = re.sub(r'href="index\.html(#[^"]*)?"', lambda m: f'href="/{m.group(1) or ""}"', html)
    alt = '|'.join(re.escape(p) for p in pages)
    return re.sub(rf'href="({alt})\.html(#[^"]*)?"', lambda m: f'href="/{m.group(1)}{m.group(2) or ""}"', html)

def sitemap(out, base, paths):
    from datetime import date
    d = date.today().isoformat()
    urls = ''.join(f'  <url><loc>{base}/{p}</loc><lastmod>{d}</lastmod></url>\n' for p in paths)
    (out / 'sitemap.xml').write_text(f'<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n{urls}</urlset>\n')
    (out / 'robots.txt').write_text(f'User-agent: *\nAllow: /\nDisallow: /api/\n\nSitemap: {base}/sitemap.xml\n')

def htaccess(out, domain, extra=''):
    """Per-site .htaccess. HTTPS + www are handled by Cloudflare (tunnel talks plain HTTP to the Pi), so no https redirect here."""
    (out / '.htaccess').write_text(f'''# {domain} — generated by build.py (Apache on the Raspberry Pi, behind Cloudflare Tunnel)
ErrorDocument 404 /404.html
Options -Indexes

<IfModule mod_rewrite.c>
  RewriteEngine On
  # www -> apex (Cloudflare normally does this too)
  RewriteCond %{{HTTP_HOST}} ^www\\.(.+)$ [NC]
  RewriteRule ^ https://%1%{{REQUEST_URI}} [L,R=301]
  # /index.html -> /
  RewriteCond %{{THE_REQUEST}} \\s/index\\.html[\\s?] [NC]
  RewriteRule ^index\\.html$ / [L,R=301]
  # /page.html -> /page  (old links keep working, Google moves to the clean address)
  RewriteCond %{{THE_REQUEST}} \\s/+([^?\\s]+?)\\.html[\\s?] [NC]
  RewriteRule ^ /%1 [R=301,L,NE]
  # clean URLs: /about -> about.html
  RewriteCond %{{REQUEST_FILENAME}} !-f
  RewriteCond %{{REQUEST_FILENAME}}.html -f
  RewriteRule ^(.+)$ $1.html [L]
{extra}</IfModule>

<IfModule mod_headers.c>
  Header always set X-Content-Type-Options "nosniff"
  Header always set Referrer-Policy "strict-origin-when-cross-origin"
  Header always set X-Frame-Options "SAMEORIGIN"
  <FilesMatch "\\.(css|js|webp|jpg|png|ico|svg|woff2)$">
    Header set Cache-Control "public, max-age=2592000"
  </FilesMatch>
</IfModule>

<IfModule mod_deflate.c>
  AddOutputFilterByType DEFLATE text/html text/css application/javascript application/json image/svg+xml application/xml text/plain
</IfModule>
''')

def copy_shared_assets(out):
    """Copies core/assets into <site>/img/shared/ so every site can use the same logos."""
    dst = out / 'img' / 'shared'; dst.mkdir(parents=True, exist_ok=True)
    for f in (ROOT / 'core' / 'assets').iterdir():
        if f.is_file(): shutil.copy2(f, dst / f.name)

def site_js_config(out_js):
    """Rewrites the CONFIG block at the top of a site's js file from company.json (between /*CFG*/ markers)."""
    p = pathlib.Path(out_js); s = p.read_text()
    cfg = json.dumps({"whatsapp": WA, "phone": CT['mobile'], "email": CT['email']})
    s2 = re.sub(r'/\*CFG\*/.*?/\*CFG\*/', '/*CFG*/' + cfg + '/*CFG*/', s, flags=re.S)
    if s2 != s: p.write_text(s2)

# ---------- generic static-site builder (used by llct.ae and o2iot.ae) ----------
def product_card(p, cls='card'):
    pts = ''.join(f'<li>{I["check"]}{esc(x)}</li>' for x in p['points'])
    return (f'<article class="{cls} rv" id="{esc(p["id"])}"><div class="ic">{I.get(p["icon"], I["zap"])}</div>'
            f'<span class="tag">{esc(p["category"])}</span><h3>{esc(p["name"])}</h3><p>{esc(p["summary"])}</p>'
            f'<ul class="ticks">{pts}</ul><a class="more" href="{esc(p["url"])}">Learn more {I["arrow"]}</a></article>')

def render_products(body, here_site):
    """{{products}} / {{products:site=o2iot}} / {{products:category=CCTV}} / {{products:id=o2,o2-exit}} → product cards from company.json.
    Links to the current site become relative so visitors stay on the same domain."""
    def rep(m):
        flt = dict(kv.split('=', 1) for kv in (m.group(1) or '').split(';') if '=' in kv)
        items = PRODUCTS
        if 'site' in flt: items = [p for p in items if p['site'] in flt['site'].split(',')]
        if 'category' in flt: items = [p for p in items if p['category'] in flt['category'].split(',')]
        if 'id' in flt: ids = flt['id'].split(','); items = sorted([p for p in items if p['id'] in ids], key=lambda p: ids.index(p['id']))
        own = SITES[here_site]['url']
        out = []
        for p in items:
            p = dict(p); p['url'] = p['url'].replace(own, '') or '/'
            out.append(product_card(p))
        return ''.join(out)
    return re.sub(r'\{\{products(?::([^}]*))?\}\}', rep, body)

def contact_form(interests, wa_label='Send via WhatsApp'):
    opts = ''.join(f'<option>{esc(x)}</option>' for x in interests)
    return f'''<form class="cf rv" action="/api/contact" method="post" novalidate>
  <input type="hidden" name="ts"><input type="hidden" name="page">
  <div class="hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
  <div class="frow"><label>Name *<input name="name" required maxlength="100" autocomplete="name"></label>
  <label>Company<input name="company" maxlength="120" autocomplete="organization"></label></div>
  <div class="frow"><label>Phone / WhatsApp *<input name="phone" type="tel" required maxlength="40" autocomplete="tel"></label>
  <label>E-mail<input name="email" type="email" maxlength="120" autocomplete="email"></label></div>
  <label>I'm interested in<select name="interest">{opts}</select></label>
  <label>Message<textarea name="message" rows="5" maxlength="3000" placeholder="Tell us about your site or project"></textarea></label>
  <div class="cta-row"><button class="btn btn-p" type="submit">{I["send"]}Send message</button>
  <button class="btn btn-wa" type="button" data-wa-form>{I["wa"]}{wa_label}</button></div>
  <p class="msg" role="status" aria-live="polite"></p>
  <p class="fine">We only use your details to reply to your enquiry.</p>
</form>'''

def people_cards():
    return ''.join(f'''<div class="person rv"><div class="av">{esc("".join(w[0] for w in p["name"].split()[:2]))}</div><div><b>{esc(p["name"])}</b><span>{esc(p["role"])}</span>
  <a href="{tel_href(p["phone"])}">{I["phone"]}{esc(p["phone"])}</a><a href="mailto:{esc(p["email"])}">{I["mail"]}{esc(p["email"])}</a></div></div>''' for p in PEOPLE)

def build_site(key, here, pages, head_extra, header_fn, footer_html, theme='#ffffff', og_image='/img/og-image.jpg', wa_text=None):
    """pages: list of dicts {file, title, desc, kw?, ld?(list), robots?, nav?}. Body from here/src/pages/<name>.body.html."""
    S = SITES[key]; BASE = S['url']; OUT = here / 'public'; SRC = here / 'src' / 'pages'
    names = [p['file'][:-5] for p in pages if p['file'] not in ('index.html', '404.html')]
    for pg in pages:
        fn = pg['file']; url = BASE + '/' + ('' if fn == 'index.html' else fn[:-5])
        body = (SRC / (fn[:-5] + '.body.html')).read_text()
        body = render_products(body, key)
        body = body.replace('{{form}}', contact_form(pg.get('interests', ['General enquiry'])))
        body = body.replace('{{people}}', people_cards())
        body = fill(body)
        graph = [org_ld(BASE)] + (pg.get('ld') or [])
        if '<details' in body: graph.append(faq_ld(body))
        graph.append({"@type": "WebPage", "@id": url + "#page", "url": url, "name": pg['title'], "description": pg['desc'], "inLanguage": "en",
                      "isPartOf": {"@type": "WebSite", "@id": BASE + "/#site", "name": S['name'], "url": BASE + "/", "publisher": {"@id": BASE + "/#org"}}})
        if fn not in ('index.html', '404.html'):
            graph.append({"@type": "BreadcrumbList", "itemListElement": [{"@type": "ListItem", "position": 1, "name": "Home", "item": BASE + "/"},
                          {"@type": "ListItem", "position": 2, "name": pg.get('crumb', pg['title'].split(' — ')[0].split(' | ')[0]), "item": url}]})
        html = f'''<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
{"<base href='/'>" if fn == "404.html" else ""}
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{esc(pg['title'])}</title>
<meta name="description" content="{esc(pg['desc'])}">
{f'<meta name="keywords" content="{esc(pg["kw"])}">' if pg.get('kw') else ''}
<meta name="robots" content="{pg.get('robots', 'index,follow')}">
<link rel="canonical" href="{url}">
<meta name="theme-color" content="{theme}">
<meta name="geo.region" content="AE-DU"><meta name="geo.placename" content="Dubai">
<meta property="og:type" content="website"><meta property="og:site_name" content="{esc(S['name'])}">
<meta property="og:title" content="{esc(pg['title'])}"><meta property="og:description" content="{esc(pg['desc'])}">
<meta property="og:url" content="{url}"><meta property="og:image" content="{BASE}{og_image}"><meta property="og:locale" content="en_AE">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" type="image/svg+xml" href="/img/icon.svg">
{head_extra}
{ld_script(graph)}
</head>
<body{f' data-wa="{esc(wa_text)}"' if wa_text else ''}>
<a class="skip" href="#main">Skip to content</a>
{header_fn(fn)}
<main id="main">
{body}
</main>
{fill(footer_html)}
<script src="/js/llct.js" defer></script>
</body>
</html>
'''
        html = clean_urls(html, names)
        (OUT / fn).write_text(html)
        print(f'  {key}: wrote {fn} ({len(html)} bytes)')
    (OUT / 'js').mkdir(exist_ok=True)
    shutil.copy2(ROOT / 'core' / 'js' / 'llct.js', OUT / 'js' / 'llct.js')
    site_js_config(OUT / 'js' / 'llct.js')
    write_version(OUT, key)
    sitemap(OUT, BASE, [''] + names)
    htaccess(OUT, S['domain'])
    copy_shared_assets(OUT)

def write_version(out, key):
    """/version.json on every site — quick check of what is deployed (deploy.sh adds the git commit)."""
    (out / 'version.json').write_text(json.dumps({"site": key, "version": VERSION, "built": BUILT, "tz": "Asia/Dubai"}) + "\n")
