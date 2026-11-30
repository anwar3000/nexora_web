/* O2 IoT — shared script */
(function () {
  var WA = '971508031282';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

  // year
  $$('[data-year]').forEach(function (e) { e.textContent = new Date().getFullYear(); });

  // mobile menu
  var t = $('.menu-toggle'), m = $('#mainmenu');
  if (t && m) {
    t.addEventListener('click', function () {
      var o = m.classList.toggle('open');
      t.setAttribute('aria-expanded', o);
    });
  }

  // toast
  function toast(msg) {
    var el = $('.toast');
    if (!el) { el = document.createElement('div'); el.className = 'toast'; el.setAttribute('role', 'status'); document.body.appendChild(el); }
    el.textContent = msg; el.classList.add('show');
    clearTimeout(el._t); el._t = setTimeout(function () { el.classList.remove('show'); }, 2600);
  }

  // Every enquiry is also saved in the shared LLCT inbox (/api/contact → /api/admin/) — WhatsApp / e-mail still open as before
  function saveToInbox(f, text) {
    try {
      var g = function (n) { var el = f.querySelector('[name="' + n + '"]'); return el ? el.value.trim() : ''; };
      var fd = new FormData();
      fd.append('name', g('name') || g('installer') || g('client') || 'o2iot.ae visitor');
      fd.append('phone', g('phone') || g('installer_phone') || '-');
      fd.append('company', g('company') || g('installer_company') || g('client'));
      fd.append('interest', f.getAttribute('data-wa') || 'Website form');
      fd.append('message', text);
      fd.append('page', location.pathname);
      fetch('/api/contact', { method: 'POST', body: fd, keepalive: true }).catch(function () {});
    } catch (err) {}
  }

  // Generic WhatsApp enquiry forms: <form data-wa="Title">
  $$('form[data-wa]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!f.reportValidity()) return;
      var lines = [f.getAttribute('data-wa')];
      $$('input,select,textarea', f).forEach(function (el) {
        if (!el.name || el.type === 'submit') return;
        if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) return;
        if (!el.value) return;
        var lab = el.getAttribute('data-label') || (f.querySelector('label[for="' + el.id + '"]') || {}).textContent || el.name;
        lines.push(lab.replace(/\s+/g, ' ').trim() + ': ' + el.value);
      });
      var text = lines.join('\n');
      var how = (e.submitter && e.submitter.getAttribute('data-send')) || 'wa';
      if (how !== 'copy') saveToInbox(f, text);
      if (how === 'mail') {
        location.href = 'mailto:anwar@llct.net?subject=' + encodeURIComponent(f.getAttribute('data-wa')) + '&body=' + encodeURIComponent(text);
      } else if (how === 'copy') {
        if (navigator.clipboard) navigator.clipboard.writeText(text).then(function () { toast('Copied to clipboard'); });
      } else {
        window.open('https://wa.me/' + WA + '?text=' + encodeURIComponent(text), '_blank', 'noopener');
      }
    });
  });

  // Lightbox for [data-lb] groups
  var groups = {};
  $$('[data-lb]').forEach(function (el) {
    var g = el.getAttribute('data-lb');
    (groups[g] = groups[g] || []).push(el);
  });
  if (Object.keys(groups).length) {
    var lb = document.createElement('div');
    lb.className = 'lb'; lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true'); lb.setAttribute('aria-label', 'Image viewer');
    lb.innerHTML = '<button class="x" aria-label="Close">&times;</button><button class="prev" aria-label="Previous">&#8249;</button><figure style="margin:0"><img alt=""><p></p></figure><button class="next" aria-label="Next">&#8250;</button>';
    document.body.appendChild(lb);
    var cur = null, idx = 0, last = null;
    var show = function () {
      var el = cur[idx];
      $('img', lb).src = el.getAttribute('data-src');
      $('img', lb).alt = el.getAttribute('data-cap') || '';
      $('p', lb).textContent = el.getAttribute('data-cap') || '';
    };
    var close = function () { lb.classList.remove('open'); if (last) last.focus(); };
    Object.keys(groups).forEach(function (g) {
      groups[g].forEach(function (el, i) {
        el.addEventListener('click', function () { cur = groups[g]; idx = i; last = el; show(); lb.classList.add('open'); $('.x', lb).focus(); });
      });
    });
    $('.x', lb).onclick = close;
    $('.prev', lb).onclick = function () { idx = (idx - 1 + cur.length) % cur.length; show(); };
    $('.next', lb).onclick = function () { idx = (idx + 1) % cur.length; show(); };
    lb.addEventListener('click', function (e) { if (e.target === lb) close(); });
    document.addEventListener('keydown', function (e) {
      if (!lb.classList.contains('open')) return;
      if (e.key === 'Escape') close();
      if (e.key === 'ArrowLeft') $('.prev', lb).click();
      if (e.key === 'ArrowRight') $('.next', lb).click();
    });
  }

  // Brand filter (Petromate)
  $$('[data-filter]').forEach(function (inp) {
    var list = document.getElementById(inp.getAttribute('data-filter'));
    var count = document.getElementById(inp.getAttribute('data-count'));
    inp.addEventListener('input', function () {
      var q = inp.value.trim().toLowerCase(), n = 0;
      $$('li', list).forEach(function (li) {
        var hit = !q || li.textContent.toLowerCase().indexOf(q) > -1;
        li.hidden = !hit; if (hit) n++;
      });
      if (count) count.textContent = n + (n === 1 ? ' brand' : ' brands');
    });
  });

  // Live door board (home + exit door page)
  var box = document.getElementById('doors');
  if (box) {
    var names = (box.getAttribute('data-names') || 'Fire exit A,Fire exit B,Lobby,Car park,Roof access,Stair 2,Service door,Loading bay').split(',');
    var doors = names.map(function (n, i) {
      var d = document.createElement('div');
      d.className = 'door';
      d.innerHTML = '<div class="n">Door ' + (i + 1) + '</div><div class="name">' + n + '</div><div class="st">Closed</div>';
      box.appendChild(d); return d;
    });
    var scansEl = document.getElementById('scans'), clock = document.getElementById('clock');
    var start = new Date(); start.setHours(0, 0, 0, 0);
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var hms = function (d) { return pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds()); };
    var tick = function () {
      var now = new Date();
      if (scansEl) scansEl.textContent = Math.floor((now - start) / 1000 * 2000).toLocaleString('en-US');
      if (clock) clock.textContent = hms(now);
    };
    tick();
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setInterval(tick, 80);
      var alertEl = document.getElementById('alert');
      var cycle = function () {
        var i = Math.floor(Math.random() * doors.length), d = doors[i];
        d.classList.add('open'); $('.st', d).textContent = 'Open';
        if (alertEl) {
          $('#alert-t').textContent = names[i] + ' opened at ' + hms(new Date());
          $('#alert-s').textContent = 'Camera snapshot sent to Security group';
          alertEl.classList.add('show');
        }
        setTimeout(function () {
          d.classList.remove('open'); $('.st', d).textContent = 'Closed';
          if (alertEl) alertEl.classList.remove('show');
        }, 3600);
      };
      setTimeout(cycle, 1400);
      setInterval(cycle, 6000);
    }
  }

  // Installation form: door rows
  var dc = document.getElementById('door-count');
  if (dc) {
    var wrap = document.getElementById('door-rows');
    var build = function () {
      var n = Math.max(0, Math.min(8, parseInt(dc.value, 10) || 0));
      var old = {};
      $$('input', wrap).forEach(function (i) { old[i.name] = i.value; });
      wrap.innerHTML = '';
      for (var i = 1; i <= n; i++) {
        var r = document.createElement('div'); r.className = 'dr';
        r.innerHTML = '<span>Input ' + i + '</span>' +
          '<input name="door' + i + '_name" data-label="Input ' + i + ' door name" placeholder="Door name, e.g. Fire exit A" value="' + (old['door' + i + '_name'] || '').replace(/"/g, '&quot;') + '">' +
          '<input name="door' + i + '_cam" data-label="Input ' + i + ' camera" placeholder="Camera IP (optional)" value="' + (old['door' + i + '_cam'] || '').replace(/"/g, '&quot;') + '">';
        wrap.appendChild(r);
      }
    };
    dc.addEventListener('input', build); build();
  }
})();
