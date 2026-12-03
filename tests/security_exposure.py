#!/usr/bin/env python3
"""Security audit (December 2026), part 1: nothing private can be downloaded over HTTP.
Every path below must answer 403 or 404 (never 200), for GET and HEAD. Public pages must still answer 200.
Usage: python3 tests/security_exposure.py http://127.0.0.1:8110"""
import sys, urllib.request, urllib.error
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:200])); ok or fails.append(name)
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
op = urllib.request.build_opener(NoRedirect)
def status(path, method='GET'):
    try: return op.open(urllib.request.Request(B + path, method=method), timeout=15).status
    except urllib.error.HTTPError as e: return e.code

PRIVATE = [
    # secrets and settings
    '/.env', '/.env.example', '/.env.bak', '/.user.ini', '/.htaccess', '/.gitignore',
    '/.git/config', '/.git/HEAD', '/.git/logs/HEAD',
    # code and data that is not meant to be fetched
    '/config/env.php', '/config/helpers.php', '/app/Services/AuthService.php', '/routes/web.php', '/partials/header.php',
    '/database/schema.sql', '/database/migrations/016_security.sql', '/database/osm_markets.json',
    '/scripts/seed_world.php', '/scripts/world/fetch_osm.py', '/cron/run.php', '/actions/missing.php',
    '/storage/logs/app.log', '/logs/error.log', '/logs/php_errors.log',
    '/docs/GO_LIVE_IQPBOX.md', '/README.md', '/CHANGELOG.md',
    '/tests/seo_v11.py', '/tests/php/run.php',
    '/tools/build/build.mjs', '/tools/build/package.json', '/tools/build/package-lock.json', '/tools/build/world-vendor.mjs',
    '/src/app/00-core.js', '/src/app/index.template.html',
    '/realtime/server.js', '/realtime/package.json',
    '/catalog.json', '/world.json',
    # uploads only ever serve images
    '/uploads/products/x.php', '/uploads/x.phtml', '/uploads/.htaccess',
    # admin building blocks are only included by the admin pages, never requested on their own
    '/admin/sections/users.php', '/admin/sections/settings.php', '/admin/partials/top.php',
]
for p in PRIVATE:
    g, h = status(p), status(p, 'HEAD')
    check('private: %s (GET %s, HEAD %s)' % (p, g, h), g in (403, 404) and h in (403, 404), (g, h))
for p in ['/', '/shop', '/faq', '/robots.txt', '/sitemap.xml', '/assets/app/manifest.json', '/world/', '/admin/login.php']:
    s = status(p)
    check('public: %s (%s)' % (p, s), s == 200, s)
s = status('/admin/')
check('admin without a session redirects to the login (%s)' % s, s in (302, 303), s)
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
