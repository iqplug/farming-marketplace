#!/usr/bin/env python3
"""Accessibility scan (Stage 2, S2-6): labels, one h1, names on buttons/images, tap targets >= 44 px, text >= 14 px.
Needs Python Playwright + Chromium.  Usage: python3 tests/a11y_scan.py http://127.0.0.1:8110"""
import sys, json, urllib.request
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else ' ' + json.dumps(detail)[:400]))
    if not ok: fails.append(name)

slug = next(p['slug'] for p in json.loads(urllib.request.urlopen(B + '/api/marketplace.php?action=products&listing=company').read())['products'] if p.get('slug'))
post = json.loads(urllib.request.urlopen(B + '/api/blog.php?action=list').read())['posts'][0]['slug']
PAGES = ['/', '/shop', '/product/' + slug, '/b2b', '/blog', '/blog/' + post, '/login', '/register', '/contact', '/cart', '/farm-world', '/tracking']

SCAN = r"""() => {
  const vis = e => { const r = e.getBoundingClientRect(), s = getComputedStyle(e); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && !e.closest('[aria-hidden=true]'); };
  const name = e => (e.getAttribute('aria-label') || '').trim() || (e.getAttribute('aria-labelledby') ? 'x' : '') || (e.getAttribute('title') || '').trim()
      || (e.labels && [...e.labels].map(l => l.innerText).join('').trim()) || '';
  const desc = e => (e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + ' "' + ((e.innerText || e.value || e.placeholder || '').trim().slice(0, 30)) + '"');
  const out = { h1: [...document.querySelectorAll('h1')].filter(vis).length, unlabeled: [], noname: [], noalt: [], small: [], tiny: [] };
  for (const f of document.querySelectorAll('input:not([type=hidden]), select, textarea')) if (vis(f) && !name(f)) out.unlabeled.push(desc(f));
  for (const b of document.querySelectorAll('button, [role=button], a[href]')) if (vis(b) && !((b.innerText || '').trim() || name(b) || b.querySelector('img[alt]:not([alt=""])'))) out.noname.push(desc(b));
  for (const i of document.querySelectorAll('img')) if (!i.hasAttribute('alt')) out.noalt.push(i.src.slice(-40));
  for (const t of document.querySelectorAll('button, input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select, [role=button], [role=menuitem], nav a, header a, .bottom-bar a, a.btn')) {
    if (!vis(t)) continue; const r = t.getBoundingClientRect();
    if (r.height < 44 || r.width < 44) out.small.push(desc(t) + ' ' + Math.round(r.width) + 'x' + Math.round(r.height));
  }
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  const seen = new Set();
  while (walker.nextNode()) {
    const n = walker.currentNode, p = n.parentElement; if (!p || !n.textContent.trim() || seen.has(p)) continue; seen.add(p);
    if (!vis(p) || p.closest('svg, script, style, #root > .ssr')) continue;
    const fs = parseFloat(getComputedStyle(p).fontSize); if (fs < 14) out.tiny.push(desc(p) + ' ' + fs + 'px');
  }
  return out;
}"""

with sync_playwright() as pw:
    br = pw.chromium.launch()
    for vw in (390, 1280):
        pg = br.new_page(viewport={'width': vw, 'height': 900})
        for path in PAGES:
            pg.goto(B + path, wait_until='networkidle'); pg.wait_for_timeout(300)
            r = pg.evaluate(SCAN)
            tag = '%s @%d' % (path, vw)
            check('one h1 ' + tag, r['h1'] == 1, r['h1'])
            check('fields labelled ' + tag, not r['unlabeled'], r['unlabeled'])
            check('buttons and links named ' + tag, not r['noname'], r['noname'])
            check('images have alt ' + tag, not r['noalt'], r['noalt'])
            check('tap targets >= 44 px ' + tag, not r['small'], r['small'][:8])
            check('text >= 14 px ' + tag, not r['tiny'], r['tiny'][:8])
        pg.close()
    pg = br.new_page()
    pg.goto(B + '/', wait_until='networkidle'); pg.keyboard.press('Tab')
    check('first Tab reaches the skip link', pg.evaluate("() => document.activeElement && document.activeElement.className === 'skip'"))
    ring = pg.evaluate("() => getComputedStyle(document.activeElement).outlineStyle + ' ' + getComputedStyle(document.activeElement).outlineWidth")
    pg.goto(B + '/shop', wait_until='networkidle'); pg.keyboard.press('Tab'); pg.keyboard.press('Enter'); pg.wait_for_timeout(400)
    sk = pg.evaluate("() => ({ path: location.pathname, focus: document.activeElement && document.activeElement.id })")
    check('skip link stays on the page and moves focus to the content', sk['path'] == '/shop' and sk['focus'] == 'main', sk)
    pg.goto(B + '/', wait_until='networkidle'); pg.keyboard.press('Tab')
    check('focus is visible', not ring.startswith('none') and not ring.endswith(' 0px'), ring)
    rm = br.new_page(reduced_motion='reduce')
    rm.goto(B + '/', wait_until='networkidle')
    dur = rm.evaluate("() => { const b = document.querySelector('.btn'); return b ? getComputedStyle(b).transitionDuration : '0s' }")
    check('reduced motion turns transitions off', all(float(x.strip().rstrip('s') or 0) <= 0.01 for x in dur.split(',')), dur)
    br.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
