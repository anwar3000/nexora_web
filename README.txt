NEXORA website — nexoracctv.com
================================

1) CONTACT DETAILS (already filled in)
   WhatsApp / mobile: +971 50 803 1282   Landline: 04 880 5577
   E-mail: info@llct.net, anwar@llct.net, shafi@llct.net
   To change later: js/site.js (top), contact.php ($TO) and the .html files.
   Check the working hours on contact.html (Mon–Sat 9:00–18:00).

2) UPLOAD
   Copy everything in this folder (including the hidden .htaccess) to the
   web root of nexoracctv.com, e.g. /var/www/nexoracctv.com/
   Apache vhost needs:  AllowOverride All   (for .htaccess)
   Enable modules:      sudo a2enmod rewrite headers deflate
   HTTPS:               sudo certbot --apache -d nexoracctv.com -d www.nexoracctv.com

3) CONTACT FORM
   contact.php needs PHP with mail() working (sendmail/postfix or msmtp).
   If mail is not set up, the form tells the visitor to send the message on
   WhatsApp instead, and a copy of every enquiry is written to
   ../nexora-enquiries.log (one folder above the web root).

4) BROCHURE
   downloads/NEXORA-Brochure.pdf (light, print) and NEXORA-Brochure-Dark.pdf (screen) — linked from the home, features, site-audit
   and contact pages and the footer. Replace the file to update it.

5) GOOGLE
   Add the site in Google Search Console and submit
   https://nexoracctv.com/sitemap.xml
   Create a Google Business Profile for NEXORA / LLCT at Airport Road, Dubai.

6) SOURCE FILES (_src/, blocked from the web by _src/.htaccess)
   _src/pages/*.body.html + build.py  -> run: python3 _src/pages/build.py
      (regenerates the .html pages in the site root)
   _src/brochure/brochure.html / brochure-dark.html -> open in Chrome and
      "Print > Save as PDF" (A4, margins none, background graphics on)
      to remake downloads/NEXORA-Brochure*.pdf

7) DEPLOY FROM GITHUB ON THE SERVER
   sudo git clone https://github.com/anwar3000/nexora_web.git /var/www/nexoracctv.com
   later updates:  cd /var/www/nexoracctv.com && sudo git pull
   (keep "AllowOverride All" so .htaccess and _src/ blocking work)
