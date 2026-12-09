import os as _os
ROOT = _os.path.dirname(_os.path.dirname(_os.path.dirname(_os.path.abspath(__file__))))
W = _os.environ.get('SWEEP_DIR', '/tmp/iqp-sweep'); _os.makedirs(W, exist_ok=True)
import json, re, requests, subprocess, sys
sys.path.insert(0,_os.path.join(ROOT, 'tests'))
B = _os.environ.get('IQP_BASE', 'http://127.0.0.1:8110'); inv=json.load(open(W + '/inventory.json'))
DBN=subprocess.run(['php','-r','require "config/helpers.php"; echo DB_NAME;'],cwd=ROOT,capture_output=True,text=True).stdout.strip()
subprocess.run(['mysql',DBN,'-e','DELETE FROM rate_limits'])
from playwright.sync_api import sync_playwright
from admin_login import admin_login
with sync_playwright() as p:
    b=p.chromium.launch(); pg=b.new_page(); assert admin_login(pg,B)
    cookies={c['name']:c['value'] for c in pg.context.cookies()}
    tok=pg.evaluate("() => (document.querySelector('input[name=csrf_token]')||{}).value || ''")
    if not tok: pg.goto(B+'/admin/?section=users'); tok=pg.evaluate("() => document.querySelector('input[name=csrf_token]').value")
s=requests.Session(); s.cookies.update(cookies)
KEYS=['id','uid','pid','product_id','order_id','status','role','price','name','title','slug','body','code','note','amount','city_id','market_id','category_id','value','email','phone','reason','level','month','checked']
bad=[]
for a in inv['admin_acts']:
    for name,val in [('empty',''),('text','zz<script>x</script>'),('neg','-5'),('huge','99999999999'),('long','A'*5000)]:
        r=s.post(B+'/admin/index.php',data=dict({k:val for k in KEYS},act=a,csrf_token=tok),allow_redirects=False,timeout=30)
        if r.status_code>=500 or re.search('SQLSTATE|Fatal error|Stack trace',r.text): bad.append((a,name,r.status_code,r.text[:120]))
        if r.status_code==302 and 'login' in r.headers.get('location',''): bad.append((a,name,'LOGGED OUT')); break
from collections import Counter; proc=sum([v for k,v in inv['controllers'].items() if k.endswith('ProcessController.php')],[])
import re as _re
wacts=sorted(set(_re.findall(r"\$act\s*===\s*'([a-z0-9_]+)'", open(_os.path.join(ROOT, 'admin/world.php')).read())))
for a in proc:
    for name,val in [('empty',''),('text','zz<b>x</b>'),('huge','99999999999'),('long','A'*5000)]:
        r=s.post(B+'/actions/process.php',data=dict({k:val for k in KEYS},action=a,csrf_token=tok),allow_redirects=False,timeout=30)
        if r.status_code>=500: bad.append(('process:'+a,name,r.status_code))
for a in wacts:
    for name,val in [('empty',''),('text','zz<b>x</b>'),('huge','99999999999'),('long','A'*5000)]:
        r=s.post(B+'/admin/world.php',data=dict({k:val for k in KEYS},act=a,csrf_token=tok),allow_redirects=False,timeout=60)
        if r.status_code>=500: bad.append(('world:'+a,name,r.status_code))
print('process',len(proc),'world acts',len(wacts))
print(sorted(Counter(x[0] for x in bad).items())); print('acts',len(inv['admin_acts']))
