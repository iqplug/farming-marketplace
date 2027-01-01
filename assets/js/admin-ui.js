// v15.13 Everything the admin pages used to do with inline scripts and onclick="…", so the admin can run under a
// Content-Security-Policy without 'unsafe-inline' (injected script then cannot run).
//   data-confirm="Question?"   on a button or a form: asks first, stops if the answer is no
//   data-drawer="toggle|close" opens or closes the mobile menu
//   data-href="/admin/…"       a table row that opens a page
//   data-hide-broken           an image that hides itself if it fails to load
//   data-toggle-pw="id"        shows or hides the password in that field
//   data-scroll-top            back to the top of the page
//   data-upload-photo="id"     uploads a product photo when a file is chosen
//   data-qr="text"             draws a QR code (needs qrcode.min.js)
//   data-busy="Signing in…"    on a form: disables its submit button and shows the text while it sends
//   <script type="application/json" id="adm-charts"> dashboard chart data
(function () {
  document.addEventListener('click', function (e) {
    var t = e.target;
    var c = t.closest && t.closest('button[data-confirm], a[data-confirm], input[data-confirm]');
    if (c && !window.confirm(c.getAttribute('data-confirm'))) { e.preventDefault(); e.stopImmediatePropagation(); return; }
    var d = t.closest && t.closest('[data-drawer]');
    if (d) { if (d.getAttribute('data-drawer') === 'close') document.body.classList.remove('adm-drawer-open'); else document.body.classList.toggle('adm-drawer-open'); return; }
    var pw = t.closest && t.closest('[data-toggle-pw]');
    if (pw) { var i = document.getElementById(pw.getAttribute('data-toggle-pw')); if (i) { i.type = i.type === 'password' ? 'text' : 'password'; pw.textContent = i.type === 'password' ? '👁' : '🙈'; pw.setAttribute('aria-label', i.type === 'password' ? 'Show password' : 'Hide password'); } return; }
    if (t.closest && t.closest('[data-scroll-top]')) { window.scrollTo({ top: 0, behavior: 'smooth' }); return; }
    var row = t.closest && t.closest('tr[data-href]');
    if (row && !t.closest('a,button,input,select,textarea,label')) { window.location = row.getAttribute('data-href'); }
  }, true);
  // v15.24 dashboard: the Sales / Orders switch on the 30-day chart
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-gk-trend]'); if (!b || typeof Chart === 'undefined') return;
    var ch = Chart.getChart('chTrend'), k = +b.getAttribute('data-gk-trend'); if (!ch) return;
    ch.data.datasets.forEach(function (d, i) { d.hidden = i !== k; });
    ch.options.scales.y.ticks.callback = function (v) { return (k === 0 ? '₦' : '') + Number(v).toLocaleString(); };
    ch.update();
    b.parentNode.querySelectorAll('button').forEach(function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    var t = document.getElementById('gkTrendTitle'); if (t) t.textContent = k === 0 ? 'Sales' : 'Orders';
  });
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.hasAttribute && f.hasAttribute('data-confirm') && !window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); return; }
    if (f.hasAttribute && f.hasAttribute('data-busy')) {
      var b = f.querySelector('[type=submit], button:not([type])');
      if (b) { setTimeout(function () { b.disabled = true; b.textContent = f.getAttribute('data-busy'); }, 0); }
    }
  }, true);
  document.addEventListener('keydown', function (e) {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('tr[data-href]')) { e.preventDefault(); window.location = e.target.getAttribute('data-href'); }
  });
  document.addEventListener('error', function (e) { if (e.target && e.target.hasAttribute && e.target.hasAttribute('data-hide-broken')) e.target.style.display = 'none'; }, true);
  document.addEventListener('change', function (e) {
    var inp = e.target; if (!inp.hasAttribute || !inp.hasAttribute('data-upload-photo')) return;
    var id = inp.getAttribute('data-upload-photo'), f = inp.files && inp.files[0];
    if (!f) return;
    if (f.size > 5 * 1024 * 1024) { alert('Max 5MB — choose a smaller image.'); inp.value = ''; return; }
    var img = document.getElementById('pimg' + id), em = document.getElementById('pemoji' + id), lbl = document.getElementById('plbl' + id);
    var r = new FileReader();
    r.onload = function (ev) { img.src = ev.target.result; img.style.display = 'block'; if (em) em.style.display = 'none'; };
    r.readAsDataURL(f);
    lbl.firstChild.textContent = '⏳ Uploading… ';
    var fd = new FormData();
    fd.append('csrf_token', (document.querySelector('meta[name=csrf]') || {}).content || (document.querySelector('input[name=csrf_token]') || {}).value || '');
    fd.append('product_id', id); fd.append('image_file', f);
    fetch('/admin/product_image.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (res) { return res.json(); })
      .then(function (j) {
        if (j && j.success) { img.src = j.url + '?v=' + Date.now(); lbl.firstChild.textContent = '✅ Photo '; setTimeout(function () { lbl.firstChild.textContent = '📷 Photo '; }, 2500); }
        else { alert((j && j.message) || 'Upload failed.'); lbl.firstChild.textContent = '📷 Photo '; }
      })
      .catch(function () { alert('Network error during upload — try again.'); lbl.firstChild.textContent = '📷 Photo '; });
    inp.value = '';
  });
  function ready() {
    document.querySelectorAll('[data-qr]').forEach(function (el) {
      try { var q = qrcode(0, 'M'); q.addData(el.getAttribute('data-qr')); q.make(); el.innerHTML = q.createSvgTag(4, 0); } catch (x) {}
    });
    document.querySelectorAll('tr[data-href]').forEach(function (r) { if (!r.hasAttribute('tabindex')) r.setAttribute('tabindex', '0'); });
    var cd = document.getElementById('adm-charts');
    if (cd) {
      var go = function () {
        if (typeof Chart === 'undefined') return;
        var d; try { d = JSON.parse(cd.textContent); } catch (x) { return; }
        Chart.defaults.color = '#0D4D2C'; Chart.defaults.borderColor = 'rgba(22,101,52,.25)'; Chart.defaults.font.family = 'inherit';
        Object.keys(d).forEach(function (id) {
          var cfg = d[id], y = cfg.options && cfg.options.scales && cfg.options.scales.y;
          if (y && y.ticks && y.ticks.naira) { delete y.ticks.naira; y.ticks.callback = function (v) { return '₦' + Number(v).toLocaleString(); }; }
          if (id === 'chTrend') {   // v15.24: money for Sales, whole numbers for Orders, in the axis and the hover label
            cfg.options.plugins.tooltip = { callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + (c.datasetIndex === 0 ? '₦' : '') + Number(c.parsed.y).toLocaleString(); } } };
          }
          var el = document.getElementById(id); if (el) new Chart(el, cfg);
        });
      };
      if (document.readyState === 'complete') go(); else window.addEventListener('load', go);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
