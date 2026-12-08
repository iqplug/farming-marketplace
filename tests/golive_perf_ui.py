"""v12 browser check: Farm World sends one speed report per visit; the go-live and speed admin pages render it."""
import sys, os, subprocess, time
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login, ROOT
BASE = (sys.argv[1] if len(sys.argv) > 1 else os.environ.get('BASE', 'http://127.0.0.1:8110')).rstrip('/')
def q(sql): return subprocess.run(['php', '-r', 'require "config/helpers.php"; echo json_encode(\\DB::fetchAll($argv[1]));', sql], capture_output=True, text=True, cwd=ROOT).stdout
ok = True
def check(c, m):
    global ok; print(('PASS ' if c else 'FAIL ') + m); ok = ok and bool(c)
subprocess.run(['php', '-r', 'require "config/helpers.php"; \\DB::run("DELETE FROM world_perf"); \\DB::run("DELETE FROM rate_limits WHERE bucket=\'world_perf\'");'], cwd=ROOT)
with sync_playwright() as p:
    b = p.chromium.launch(args=['--use-gl=swiftshader', '--enable-unsafe-swiftshader'])
    pg = b.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(BASE + '/world/?perftest', wait_until='domcontentloaded')
    for _ in range(90):
        if '"n":"1"' in q('SELECT COUNT(*) n FROM world_perf') or '"n":1' in q('SELECT COUNT(*) n FROM world_perf'): break
        time.sleep(1)
    rows = q('SELECT device, os, browser, quality, fps_median, fps_low FROM world_perf')
    check('"device"' in rows, 'one speed report stored: ' + rows[:160])
    check(not [e for e in errs if 'WebGL' not in e], 'no page errors: ' + '; '.join(errs)[:200])
    pg.reload(wait_until='domcontentloaded'); time.sleep(8)
    check(q('SELECT COUNT(*) n FROM world_perf').count('1') >= 1 and '"2"' not in q('SELECT COUNT(*) n FROM world_perf'), 'reload in the same tab sends no second report')
    ad = b.new_page()
    check(admin_login(ad, BASE), 'admin signed in')
    ad.goto(BASE + '/admin/?section=golive'); t = ad.inner_text('body')
    check('Go-live checklist' in t and 'Security' in t and 'Payments' in t and 'Fix:' in t, 'go-live page shows groups and fixes')
    env = open('/home/claude/.env').read() if os.path.exists('/home/claude/.env') else ''
    secrets = [l.split('=', 1)[1].strip().strip('"') for l in env.splitlines() if '=' in l and any(k in l for k in ('KEY', 'PASS', 'SECRET', 'TOKEN', 'HASH')) and len(l.split('=', 1)[1].strip()) >= 8]
    check(not any(s in ad.content() for s in secrets), 'go-live page shows no secret value (%d checked)' % len(secrets))
    ad.goto(BASE + '/admin/?section=worldperf'); t = ad.inner_text('body')
    check('Farm World speed' in t and 'Last 30 days' in t and ('desktop' in t or 'phone' in t), 'speed page lists the report')
    b.close()
print('ALL PASS' if ok else 'SOME FAILED'); sys.exit(0 if ok else 1)
