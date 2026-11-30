/* Shared front-end script for LLCT static sites (llct.ae, o2iot.ae).
   Contact details are filled in from core/data/company.json by the build (between the CFG markers). */
var LL = Object.assign({ waText: "Hello Leaders Line, I'd like to know more." }, /*CFG*/{"whatsapp": "971508031282", "phone": "+971 50 803 1282", "email": "info@llct.net"}/*CFG*/);
(function () {
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  if (document.body.dataset.wa) LL.waText = document.body.dataset.wa;
  var waURL = function (t) { return "https://wa.me/" + LL.whatsapp + "?text=" + encodeURIComponent(t || LL.waText); };

  $$("[data-wa]").forEach(function (a) { a.href = waURL(a.getAttribute("data-wa") || LL.waText); a.target = "_blank"; a.rel = "noopener"; });
  $$("[data-yr]").forEach(function (e) { e.textContent = new Date().getFullYear(); });

  var hdr = $(".hdr"), nav = $(".nav"), bg = $(".burger");
  var onS = function () { hdr && hdr.classList.toggle("sc", window.scrollY > 8); };
  window.addEventListener("scroll", onS, { passive: true }); onS();
  if (bg) bg.addEventListener("click", function () { var o = nav.classList.toggle("open"); bg.setAttribute("aria-expanded", o); });
  $$(".nav a").forEach(function (a) { a.addEventListener("click", function () { nav.classList.remove("open"); }); });

  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } }); }, { rootMargin: "0px 0px -50px 0px" });
    $$(".rv").forEach(function (e) { io.observe(e); });
  } else $$(".rv").forEach(function (e) { e.classList.add("in"); });

  // contact form → shared API (/api/contact), WhatsApp as a fallback
  $$("form.cf").forEach(function (f) {
    var ts = $("input[name=ts]", f); if (ts) ts.value = Math.floor(Date.now() / 1000);
    var pg = $("input[name=page]", f); if (pg) pg.value = location.pathname;
    var msg = $(".msg", f);
    var summary = function () {
      var d = new FormData(f), t = LL.waText + "\n";
      ["name", "company", "phone", "email", "interest", "message"].forEach(function (k) { var v = (d.get(k) || "").toString().trim(); if (v) t += "\n" + k.charAt(0).toUpperCase() + k.slice(1) + ": " + v; });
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
          msg.className = "msg ok"; msg.textContent = "Thank you — your message has been received. We'll get back to you shortly.";
          f.reset();
        })
        .catch(function (err) {
          msg.className = "msg err";
          msg.innerHTML = (err && err.message && err.message.length > 12 ? err.message + " " : "Sorry, the message could not be sent right now. ") +
            'Please <a href="' + waURL(summary()) + '" target="_blank" rel="noopener">send it on WhatsApp</a> or e-mail <a href="mailto:' + LL.email + '">' + LL.email + "</a>.";
        })
        .then(function () { btn.disabled = false; btn.innerHTML = btn.dataset.t; });
    });
  });
})();
