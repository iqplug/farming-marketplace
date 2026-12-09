import os as _os
ROOT = _os.path.dirname(_os.path.dirname(_os.path.dirname(_os.path.abspath(__file__))))
W = _os.environ.get('SWEEP_DIR', '/tmp/iqp-sweep'); _os.makedirs(W, exist_ok=True)
import json, re, requests, subprocess
B = _os.environ.get('IQP_BASE', 'http://127.0.0.1:8110'); inv=json.load(open(W + '/inventory.json'))
DBN=subprocess.run(['php','-r','require "config/helpers.php"; echo DB_NAME;'],cwd=ROOT,capture_output=True,text=True).stdout.strip()
def q(s): return subprocess.run(['mysql','-N',DBN,'-e',s],capture_output=True,text=True).stdout
def snap(): return q("SELECT CONCAT_WS('|',(SELECT COUNT(*) FROM users),(SELECT GROUP_CONCAT(CONCAT(id,role,status)) FROM users),(SELECT GROUP_CONCAT(CONCAT(id,status,price)) FROM products),(SELECT GROUP_CONCAT(CONCAT(id,status,payment_status)) FROM orders ORDER BY id DESC LIMIT 50),(SELECT COUNT(*) FROM app_settings),(SELECT MD5(GROUP_CONCAT(setting_key,setting_value)) FROM app_settings),(SELECT COUNT(*) FROM categories),(SELECT COUNT(*) FROM world_markets),(SELECT COUNT(*) FROM blog_posts),(SELECT COUNT(*) FROM crm_contacts),(SELECT COUNT(*) FROM export_rules WHERE checked_at IS NOT NULL))")
ids=json.load(open(W + '/ids.json'))
proc=sum([v for k,v in inv['controllers'].items() if k.endswith('ProcessController.php')],[])
res=[]
for who in [None,'t-buyer@test.local','t-sellera@test.local']:
    s=requests.Session(); tok=s.get(B+'/api/auth.php?action=me').json()['csrf_token']
    if who:
        q('DELETE FROM rate_limits'); s.post(B+'/api/auth.php',data={'action':'login','email':who,'password':'LocalTestPass123!','csrf_token':tok}); tok=s.get(B+'/api/auth.php?action=me').json()['csrf_token']
    base=snap()
    common={'uid':ids['victim'],'id':ids['productB'],'pid':ids['productB'],'product_id':ids['productB'],'status':'suspended','role':'superadmin','price':'1','csrf_token':tok,'checked':'1','code':'ecowas','name':'X','title':'X','slug':'x','body':'x'}
    for a in inv['admin_acts']:
        r=s.post(B+'/admin/index.php',data=dict(common,act=a),allow_redirects=False)
        loc=r.headers.get('location','')
        if r.status_code!=302 or 'login' not in loc: res.append((who,'admin act',a,r.status_code,loc))
    for a in proc:
        r=s.post(B+'/actions/process.php',data=dict(common,action=a),allow_redirects=False)
        if r.status_code==200 and 'csv' in (r.headers.get('content-type') or ''): res.append((who,'process',a,'CSV'))
    for p in ['business','crm','documents','finance','hr','index','inventory','kpi','operations','sop-library','whatsapp_leads','world']:
        r=s.get(B+f'/admin/{p}.php',allow_redirects=False)
        if r.status_code!=302: res.append((who,'page',p,r.status_code))
    for sec in ['users','orders','ai','settings','logs']:
        r=s.get(B+f'/admin/?section={sec}',allow_redirects=False)
        if r.status_code!=302: res.append((who,'section',sec,r.status_code))
    if snap()!=base: res.append((who,'DB CHANGED', [x for x in snap().split('|')], base.split('|')))
print(json.dumps(res,indent=0)[:3000]); print('admin acts',len(inv['admin_acts']),'process actions',len(proc))
