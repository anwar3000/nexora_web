/* NEXORA — nexoracctv.com
   Contact details come from core/data/company.json (filled in by build.py between the CFG markers). */
var NX = Object.assign({ waText: "Hello, I'm interested in NEXORA CCTV monitoring. Please share details." },
  /*CFG*/{"whatsapp": "971508031282", "phone": "+971 50 803 1282", "email": "info@llct.net"}/*CFG*/);

/* Visitor counter (shared API /api/visits — counts each visitor once a day; office previews and bots are not counted) */
(function () {
  var box = document.querySelector('[data-visits]'); if (!box || !window.fetch) return;
  var bot = navigator.webdriver || /bot|crawl|spider|headless|lighthouse/i.test(navigator.userAgent);
  fetch('/api/visits', { method: bot ? 'GET' : 'POST', headers: { 'Accept': 'application/json' }, keepalive: true })
    .then(function (r) { return r.ok ? r.json() : null; })
    .then(function (j) {
      if (!j || !j.ok || !j.visitors) return;
      box.querySelector('[data-visits-n]').textContent = j.visitors.toLocaleString('en-US');
      box.title = j.today.toLocaleString('en-US') + ' today · ' + j.views.toLocaleString('en-US') + ' page views in total';
      box.hidden = false;
    })
    .catch(function () {});
})();

(function () {
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var waURL = function (t) { return "https://wa.me/" + NX.whatsapp + "?text=" + encodeURIComponent(t || NX.waText); };

  // WhatsApp / phone / email links from the config above
  $$("[data-wa]").forEach(function (a) { a.href = waURL(a.getAttribute("data-wa") || NX.waText); a.target = "_blank"; a.rel = "noopener"; });
  $$("[data-tel]").forEach(function (a) { a.href = "tel:" + NX.phone.replace(/[^+\d]/g, ""); if (a.hasAttribute("data-show")) a.textContent = NX.phone; });
  $$("[data-mail]").forEach(function (a) { a.href = "mailto:" + NX.email; if (a.hasAttribute("data-show")) a.textContent = NX.email; });
  $$("[data-yr]").forEach(function (e) { e.textContent = new Date().getFullYear(); });

  // header
  var hdr = $(".hdr"), nav = $(".nav"), bg = $(".burger");
  var onS = function () { hdr && hdr.classList.toggle("sc", window.scrollY > 8); };
  window.addEventListener("scroll", onS, { passive: true }); onS();
  if (bg) bg.addEventListener("click", function () { var o = nav.classList.toggle("open"); bg.setAttribute("aria-expanded", o); });
  $$(".nav a").forEach(function (a) { a.addEventListener("click", function () { nav.classList.remove("open"); }); });

  // reveal on scroll
  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } }); }, { rootMargin: "0px 0px -60px 0px" });
    $$(".rv").forEach(function (e) { io.observe(e); });
  } else $$(".rv").forEach(function (e) { e.classList.add("in"); });

  // lightbox for screenshots
  var lb = document.createElement("div");
  lb.className = "lb"; lb.setAttribute("role", "dialog"); lb.setAttribute("aria-modal", "true");
  lb.innerHTML = '<button type="button" aria-label="Close">×</button><img alt=""><p></p>';
  document.body.appendChild(lb);
  var close = function () { lb.classList.remove("on"); document.body.style.overflow = ""; };
  lb.addEventListener("click", function (e) { if (e.target !== lb.querySelector("img")) close(); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape") close(); });
  $$("[data-zoom]").forEach(function (f) {
    f.setAttribute("tabindex", "0");
    var open = function () {
      var im = f.querySelector("img");
      lb.querySelector("img").src = im.currentSrc || im.src;
      lb.querySelector("img").alt = im.alt;
      lb.querySelector("p").textContent = im.alt;
      lb.classList.add("on"); document.body.style.overflow = "hidden";
    };
    f.addEventListener("click", open);
    f.addEventListener("keydown", function (e) { if (e.key === "Enter") open(); });
  });

  // contact form → contact.php, WhatsApp as a fallback
  var f = $("form.cf");
  if (f) {
    var ts = $("input[name=ts]", f); if (ts) ts.value = Math.floor(Date.now() / 1000);
    var msg = $(".msg", f);
    var summary = function () {
      var d = new FormData(f), t = "Hello NEXORA team,\n";
      ["name", "company", "phone", "email", "interest", "sites", "message"].forEach(function (k) { var v = (d.get(k) || "").toString().trim(); if (v) t += "\n" + k.charAt(0).toUpperCase() + k.slice(1) + ": " + v; });
      return t;
    };
    $$("[data-wa-form]", f).forEach(function (b) { b.addEventListener("click", function () { if (f.reportValidity()) window.open(waURL(summary()), "_blank"); }); });
    f.addEventListener("submit", function (e) {
      e.preventDefault();
      if (!f.reportValidity()) return;
      var btn = $("button[type=submit]", f); btn.disabled = true; btn.dataset.t = btn.innerHTML; btn.textContent = "Sending…";
      msg.className = "msg";
      fetch(f.action, { method: "POST", body: new FormData(f), headers: { "Accept": "application/json" } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j.ok) throw new Error(j.error || "failed");
          msg.className = "msg ok"; msg.textContent = "Thank you — your message has been sent. We'll get back to you shortly.";
          f.reset();
        })
        .catch(function () {
          msg.className = "msg err";
          msg.innerHTML = 'Sorry, the message could not be sent right now. Please <a href="' + waURL(summary()) + '" target="_blank" rel="noopener">send it on WhatsApp</a> or e-mail <a href="mailto:' + NX.email + '">' + NX.email + '</a>.';
        })
        .then(function () { btn.disabled = false; btn.innerHTML = btn.dataset.t; });
    });
  }
})();
