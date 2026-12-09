"""Bad-input sweep: every API action with hostile values. Flags 5xx, PHP errors in the log, HTML content type with reflected input."""
import os as _os
ROOT = _os.path.dirname(_os.path.dirname(_os.path.dirname(_os.path.abspath(__file__))))
W = _os.environ.get('SWEEP_DIR', '/tmp/iqp-sweep'); _os.makedirs(W, exist_ok=True)

import json, requests, subprocess, sys, re
sys.path.insert(0, _os.path.dirname(_os.path.abspath(__file__)))
B = _os.environ.get('IQP_BASE', 'http://127.0.0.1:8110')
T=json.load(open(W + '/targets.json')); targets=T['targets']; skip=set(T['skip'])
DBN=subprocess.run(['php','-r','require "config/helpers.php"; echo DB_NAME;'],cwd=ROOT,capture_output=True,text=True).stdout.strip()
def clear(): subprocess.run(['mysql',DBN,'-e','DELETE FROM rate_limits'])
KEYS=['id','ref','order_ref','order_id','product_id','qty','price','amount','text','title','description','name','email','phone','message','city','city_id','slug','month','q','query','page','limit','lat','lng','code','rating','body','currency','destination','unit','note','reason','target_price','budget','quantity']
P=[('long','A'*20000),('quote',"x' OR '1'='1"),('script','<script>alert(1)</script>"><img src=x onerror=alert(1)>'),('neg','-99999999'),('nan','NaN'),('huge','99999999999999999999'),('unicode','𝔘𝔫𝔦‮\u0000null'),('empty','')]
def sess(email):
    s=requests.Session(); tok=s.get(B+'/api/auth.php?action=me').json().get('csrf_token','')
    if email: clear(); s.post(B+'/api/auth.php',data={'action':'login','email':email,'password':'LocalTestPass123!','csrf_token':tok}); tok=s.get(B+'/api/auth.php?action=me').json().get('csrf_token','')
    s.tok=tok; return s
found=[]; n=0
for who in [None,'t-buyer@test.local','t-sellera@test.local']:
    s=sess(who)
    for f,acts in sorted(targets.items()):
        if f in skip: continue
        for a in acts:
            if (f,a)==('api/auth.php','logout'): continue
            for name,val in P+[('array',None)]:
                n+=1
                if n%40==0: clear()
                if val is None: data=[(k+'[]','x') for k in KEYS]
                else: data=[(k,val) for k in KEYS]
                data=data+[('action',a)] if a else data
                for m in ('GET','POST'):
                    try:
                        if m=='GET':
                            if name=='long': continue
                            r=s.get(B+'/'+f,params=data,timeout=30,allow_redirects=False)
                        else: r=s.post(B+'/'+f,data=data+[('csrf_token',s.tok)],headers={'X-CSRF-Token':s.tok},timeout=30,allow_redirects=False)
                    except Exception as e: found.append((who,f,a,name,m,'EXC',str(e)[:80])); continue
                    ct=r.headers.get('content-type','')
                    if r.status_code>=500: found.append((who,f,a,name,m,r.status_code,r.text[:120]))
                    if name=='script' and 'text/html' in ct and '<script>alert(1)' in r.text: found.append((who,f,a,name,m,'REFLECTED-HTML',ct))
                    if re.search(r'SQLSTATE|Stack trace|\.php on line|PDOException|Fatal error', r.text): found.append((who,f,a,name,m,'LEAK',r.text[:160]))
    print(who,'done',n,file=sys.stderr)
json.dump(found,open(W + '/fuzz.json','w'),indent=0); print('requests ~',n*2,'issues',len(found))
