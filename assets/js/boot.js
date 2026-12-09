// IQP Farms: runs before the app (loaded from index.html; kept out of the page so the CSP needs no 'unsafe-inline').
// 1) Page data the server put in JSON blocks (PageRenderer) becomes window.__iqpData / window.__iqpRoute.
(function () {
  function read(id) { var el = document.getElementById(id); if (!el) return undefined; try { return JSON.parse(el.textContent); } catch (_) { return undefined; } }
  var d = read('iqp-data'); if (d !== undefined) window.__iqpData = d;
  var r = read('iqp-route'); if (r !== undefined) window.__iqpRoute = r;
})();
// 2) Error handling: report real app errors and show a "Reload" screen instead of a blank page.
window.onerror = function(msg, src, line, col, err) {
  // Opaque "Script error." (line 0, no source) = a cross-origin third-party script (Instagram embed, an extension,
  // an ad blocker) failed. It is not an app failure, so log it and keep the page running.
  if (!line && !col && !err && (!src || src.indexOf(location.origin) !== 0)) {
    try { console.warn('Ignored third-party script error:', msg, src || '(cross-origin)'); } catch (_) {}
    return true;
  }
  try {
    var body = JSON.stringify({ message: String(msg).slice(0, 500), url: location.origin + location.pathname, line: line || 0, col: col || 0, stack: err && err.stack ? String(err.stack).slice(0, 2000) : '' });
    if (!window.__iqpErrSent || window.__iqpErrSent < 3) {
      window.__iqpErrSent = (window.__iqpErrSent || 0) + 1;
      fetch('/api/client_error.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true }).catch(function(){});
    }
  } catch (_) {}
  if (!document.getElementById('iqp-err')) {
    var d = document.createElement('div'); d.id = 'iqp-err'; d.setAttribute('role', 'alert');
    d.style.cssText = 'position:fixed;inset:0;background:#fff;color:#1B1D1A;z-index:99999;display:flex;align-items:center;justify-content:center;padding:24px;font:16px/1.6 Archivo,system-ui,sans-serif;text-align:center';
    d.innerHTML = '<div style="max-width:420px"><h1 style="font:400 30px/1.15 \'Archivo Black\',Archivo,sans-serif;margin:0 0 10px">Something went wrong.</h1>' +
      '<p style="margin:0 0 18px;color:#5E655C">The page stopped working. We have been told about it. Reloading usually fixes it.</p>' +
      '<button type="button" style="min-height:48px;padding:0 28px;border:0;border-radius:10px;background:#12633A;color:#fff;font:700 16px Archivo,sans-serif;cursor:pointer">Reload</button></div>';
    d.querySelector('button').onclick = function(){ location.reload(); };
    document.body.appendChild(d);
  }
  return false;
};
window.addEventListener('unhandledrejection', function(e){
  // A failed network request in a background fetch is not a crash; only real code errors are.
  if (e && e.reason instanceof Error && !/fetch|network|load failed/i.test(e.reason.message || '')) window.onerror(e.reason.message, location.href, 1, 0, e.reason);
});
