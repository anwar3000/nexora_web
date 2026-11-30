O2 IoT website — deployment notes
==================================

Upload everything in this folder to the root of o2iot.ae (the same place the current index.html lives).

1. Keep your existing "assets/images" and "assets/files" folders on the server.
   Photos and PDFs load from https://o2iot.ae/assets/images/ and /assets/files/.
   The new design lives in its own folder, assets/o2/, so it won't overwrite anything.

2. Page file names match the old site, so Google results and old links keep working:
   index.html, o2_smart_home_automation_dubai.html, Exit_door_Monitoring_o2_Dubai.html,
   what_is_o2_iot.html, CCTV_Dubai_SIRA.html, petromate_petrol_station_automation.html,
   clients.html, aboutus.html, contactus.html, downloads_o2_dubai.html, page9.html

3. New pages: industrial_automation_o2_dubai.html, gallery.html (photos and videos), 404.html

4. Old pages that redirect: o2_home_automation_dubai.html, homeautomation.html, page8.html

5. sitemap.xml and robots.txt are included. Submit sitemap.xml in Google Search Console.
   .htaccess sets the 404 page (Apache servers only; ignore it on other servers).

To change the WhatsApp number used by all forms, edit the WA line at the top of assets/o2/main.js.
Colours and fonts are set at the top of assets/o2/style.css.
