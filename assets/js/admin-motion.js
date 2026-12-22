// v15.12 Admin motion: presses ripple from the click point, stat cards tilt toward the mouse, the page rises in once.
// Off for people who ask for less motion; tilt only with a mouse or trackpad.
(function () {
  var reduce = function () { try { return matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) { return false; } };
  var fine = function () { try { return matchMedia('(hover: hover) and (pointer: fine)').matches; } catch (e) { return false; } };
  var PRESS = 'button, .btn, .nav-item, .admin-top a, [role=button], .stat-card, .tab';
  document.addEventListener('pointerdown', function (e) {
    if (reduce() || e.button > 0) return;
    var el = e.target.closest && e.target.closest(PRESS);
    if (!el || el.disabled) return;
    var r = el.getBoundingClientRect(); if (r.width < 24 || r.height < 18) return;
    var size = Math.max(r.width, r.height) * 2.2;
    var box = document.createElement('span'); box.className = 'rpl-box'; box.setAttribute('aria-hidden', 'true');
    var dot = document.createElement('span'); dot.className = 'rpl';
    dot.style.cssText = 'width:' + size + 'px;height:' + size + 'px;left:' + (e.clientX - r.left - size / 2) + 'px;top:' + (e.clientY - r.top - size / 2) + 'px';
    box.appendChild(dot);
    if (getComputedStyle(el).position === 'static') el.classList.add('rpl-host');
    el.appendChild(box);
    setTimeout(function () { box.remove(); }, 700);
  }, { passive: true });
  var cur = null, raf = 0, last = null;
  document.addEventListener('pointermove', function (e) {
    if (reduce() || !fine()) return;
    var el = e.target.closest && e.target.closest('.stat-card, .stats-grid .card, .card-grid .card');
    if (el !== cur) { if (cur) { cur.classList.remove('tilting'); } cur = el; }
    if (!el) return; last = e;
    if (raf) return;
    raf = requestAnimationFrame(function () {
      raf = 0; if (!cur || !last) return;
      var r = cur.getBoundingClientRect(), x = (last.clientX - r.left) / r.width, y = (last.clientY - r.top) / r.height;
      cur.style.setProperty('--rx', ((0.5 - y) * 8).toFixed(2) + 'deg');
      cur.style.setProperty('--ry', ((x - 0.5) * 10).toFixed(2) + 'deg');
      cur.style.setProperty('--gx', (x * 100).toFixed(1) + '%'); cur.style.setProperty('--gy', (y * 100).toFixed(1) + '%');
      cur.classList.add('tilting');
    });
  }, { passive: true });
  // links to other admin pages fade the page out first, so moving around feels like one app
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || reduce() || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || a.target === '_blank' || a.hasAttribute('download')) return;
    var u; try { u = new URL(a.href, location.href); } catch (x) { return; }
    if (u.origin !== location.origin || u.pathname.indexOf('/admin') !== 0 || (u.pathname === location.pathname && u.search === location.search && u.hash)) return;
    document.documentElement.classList.add('leaving');
  });
  window.addEventListener('pageshow', function () { document.documentElement.classList.remove('leaving'); });
})();
