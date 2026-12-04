#!/usr/bin/env python3
"""Farm World budgets (Stage 3, S3-9): bytes over the network for the first view per tier (Low ≤ 1.5 MB, Medium ≤ 3 MB)
and frames per second on software rendering (logged only; the real check is a mid-range Android phone).
Usage: python3 tests/world_budget.py http://127.0.0.1:8110"""
import sys
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
BUDGET = {'low': 1_500_000, 'medium': 3_000_000}
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    for tier, vp in (('low', {'width': 390, 'height': 844}), ('medium', {'width': 1280, 'height': 800})):
        ctx = b.new_context(viewport=vp); ctx.add_init_script("try { localStorage.setItem('fw.q', '%s') } catch (e) {}" % tier)
        pg = ctx.new_page(); cdp = ctx.new_cdp_session(pg); cdp.send('Network.enable'); sizes, urls = {}, {}
        cdp.on('Network.responseReceived', lambda e: urls.__setitem__(e['requestId'], e['response']['url']))
        cdp.on('Network.loadingFinished', lambda e: sizes.__setitem__(e['requestId'], e['encodedDataLength']))
        pg.goto(B + '/world/?hour=11#ibadan'); pg.wait_for_function(READY, timeout=200000); pg.wait_for_timeout(5000)
        total = sum(sizes.values())
        top = sorted(((v, urls.get(k, '?').split('/')[-1][:40]) for k, v in sizes.items()), reverse=True)[:6]
        fps = pg.evaluate("() => new Promise(ok => { let n = 0; const t0 = performance.now(); const f = () => { n++; if (performance.now() - t0 < 5000) requestAnimationFrame(f); else ok(n / ((performance.now() - t0) / 1000)); }; requestAnimationFrame(f); })")
        print('%s: %d bytes, %.1f fps on software GL; largest %s' % (tier, total, fps, top))
        check('%s first view within %d bytes' % (tier, BUDGET[tier]), total <= BUDGET[tier], total)
        ctx.close()
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
