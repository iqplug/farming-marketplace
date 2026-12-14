import sys, base64
from playwright.sync_api import sync_playwright
W, H = int(sys.argv[1]), int(sys.argv[2]); out = sys.argv[3]; fmt = sys.argv[4] if len(sys.argv) > 4 else 'jpeg'
with sync_playwright() as p:
    b = p.chromium.launch(args=['--use-gl=angle','--use-angle=swiftshader','--enable-unsafe-swiftshader','--ignore-gpu-blocklist'])
    ctx = b.new_context(viewport={'width': W, 'height': H}, bypass_csp=True); pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e))); pg.on('console', lambda m: m.type == 'error' and errs.append(m.text))
    pg.goto('http://127.0.0.1:8110/gari-harness.html?frame=' + (sys.argv[5] if len(sys.argv) > 5 else 'side')); pg.wait_for_function('window.ready===true || window.failed', timeout=180000)
    for i in range(10):
        url = pg.evaluate(f"() => window.story.snapshot({i}, {0.0 if i == 1 else 2.3}).toDataURL('image/{fmt}', 0.82)")
        open(f'{out}/s{i}.{"jpg" if fmt == "jpeg" else fmt}', 'wb').write(base64.b64decode(url.split(',')[1]))
    print('errors', errs[:5])
