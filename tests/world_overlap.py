#!/usr/bin/env python3
"""Farm World HUD overlap check (Playwright + Chromium). Usage: python3 tests/world_overlap.py http://127.0.0.1:8000
Opens /world/ at 360, 390, 768, 1280 and 1920 px and fails if any two HUD controls overlap or leave the screen."""
import sys
from playwright.sync_api import sync_playwright
B=(sys.argv[1] if len(sys.argv)>1 else 'http://127.0.0.1:8000').rstrip('/'); bad=0
JS="""()=>{const sel=['#loc','#bSearch','#bMap','#bCart','#bMenu','#bAccount','#where.on','#chat','#mini','#prompt.on','#goto.on','#joy','#touchBtns','#side.on'];
const R=[];for(const s of sel){const e=document.querySelector(s);if(!e)continue;const cs=getComputedStyle(e);if(cs.display==='none'||cs.visibility==='hidden'||+cs.opacity===0)continue;const r=e.getBoundingClientRect();if(r.width<2||r.height<2)continue;R.push([s,r]);}
const out=[];for(let i=0;i<R.length;i++)for(let j=i+1;j<R.length;j++){const a=R[i][1],b=R[j][1];const ix=Math.min(a.right,b.right)-Math.max(a.left,b.left),iy=Math.min(a.bottom,b.bottom)-Math.max(a.top,b.top);if(ix>1&&iy>1)out.push(R[i][0]+' x '+R[j][0]);}
const off=R.filter(([s,r])=>r.left<-1||r.right>innerWidth+1||r.top<-1||r.bottom>innerHeight+1).map(x=>x[0]+' offscreen');return out.concat(off);}"""
with sync_playwright() as p:
    b=p.chromium.launch(args=['--use-gl=angle','--use-angle=swiftshader','--enable-unsafe-swiftshader','--ignore-gpu-blocklist'])
    for w,hh,touch in [(360,740,True),(390,844,True),(768,1024,True),(1280,760,False),(1920,1080,False)]:
        ctx=b.new_context(viewport={'width':w,'height':hh},has_touch=touch,is_mobile=touch and w<700,bypass_csp=True); pg=ctx.new_page()
        pg.add_init_script("try{localStorage.setItem('fw.q','low')}catch(e){}")
        pg.goto(B+'/world/?hour=10#ibadan'); pg.wait_for_function("!document.getElementById('loading')",timeout=90000); pg.wait_for_timeout(1500)
        r1=pg.evaluate(JS)
        pg.wait_for_timeout(9000); r2=pg.evaluate(JS)   # after the arrival card fades
        pg.screenshot(path=f'/tmp/v3/ov_{w}.png')
        print(w, 'arrival:', r1 or 'ok', '| steady:', r2 or 'ok'); bad+=len(r1)+len(r2); ctx.close()
print('OVERLAPS', bad)

sys.exit(1 if bad else 0)
