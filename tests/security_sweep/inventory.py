"""Lists every API action, controller action and admin action from the code."""
import os as _os
ROOT = _os.path.dirname(_os.path.dirname(_os.path.dirname(_os.path.abspath(__file__))))
W = _os.environ.get('SWEEP_DIR', '/tmp/iqp-sweep'); _os.makedirs(W, exist_ok=True)
_os.chdir(ROOT)
# Inventory every API action by reading the code: api/*.php dispatch ($action === '...'), controllers (match arms), admin acts.
import re,glob,json,os
inv={}
def acts(text):
    a=set(re.findall(r"\$action\s*===\s*'([a-z0-9_]+)'",text))|set(re.findall(r"\$action\s*===\s*\"([a-z0-9_]+)\"",text))
    a|=set(re.findall(r"in_array\(\$action,\s*\[([^\]]+)\]",text) and sum([re.findall(r"'([a-z0-9_]+)'",x) for x in re.findall(r"in_array\(\$action,\s*\[([^\]]+)\]",text)],[]))
    a|=set(re.findall(r"^\s*'([a-z0-9_]+)'\s*=>\s*\$this->",text,re.M))
    a|=set(re.findall(r"case\s*'([a-z0-9_]+)'\s*:",text))
    return sorted(a)
for f in sorted(glob.glob('api/*.php')+glob.glob('api/v1/*.php')):
    t=open(f).read()
    if 'dispatchRoute' in t:
        name=re.search(r"dispatchRoute\('([^']+)'",t).group(1); inv[f]={'route':name}
    else: inv[f]={'actions':acts(t)}
ctrl={}
for f in glob.glob('app/Controllers/**/*.php',recursive=True):
    ctrl[f]=acts(open(f).read())
adm=sorted(set(re.findall(r"\$act\s*===\s*'([a-z0-9_]+)'",open('admin/index.php').read())))
json.dump({'api':inv,'controllers':ctrl,'admin_acts':adm},open(W + '/inventory.json','w'),indent=1)
n=sum(len(v.get('actions',[])) for v in inv.values())+sum(len(v) for v in ctrl.values())
print('api files',len(inv),'api actions',sum(len(v.get('actions',[])) for v in inv.values()),'controller actions',sum(len(v) for v in ctrl.values()),'admin acts',len(adm))
for f,v in inv.items():
    if 'actions' in v and not v['actions']: print('no action names found:',f)
for f,v in ctrl.items(): print(f, len(v))
