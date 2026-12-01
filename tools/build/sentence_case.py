# One-off (S2-8): headings to sentence case in src/app/*.js ("Track Your Order" -> "Track your order"). Kept for the record.
import re, glob, os
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PROPER = {'IQP', 'Farms', 'Farm', 'World', 'Nigeria', 'Nigerian', 'Ibadan', 'Oyo', 'Ondo', 'NAFDAC', 'AI', 'FAQ', 'WhatsApp', 'Instagram', 'TikTok',
          'YouTube', 'Africa', 'African', 'Limited', 'Lagos', 'Europe', 'EU', 'UK', 'US', 'USA', 'RFQ', 'RFQs', 'NGN', 'USD', 'GBP', 'IQPScore', 'Telegram'}
def sentence(t):
    words = t.split(' '); out = []; first = True
    for w in words:
        core = re.sub(r'^[^A-Za-z]+|[^A-Za-z]+$', '', w)
        if not core: out.append(w); continue
        if first: out.append(w); first = False; continue
        if core in PROPER or (core.isupper() and len(core) > 1) or re.search(r'\d', w) or core[1:] != core[1:].lower(): out.append(w); continue
        out.append(w.replace(core, core[0].lower() + core[1:], 1))
    return ' '.join(out)
PATS = [r'(SH, \{ title: ")([^"]+)(")', r'(createElement\("h[1-3]", ?\{(?:[^{}]|\{[^{}]*\})*\}, ?")([^"]+)(")', r'(\[")(\d+\. [^"]+)(",)']
for f in sorted(glob.glob(ROOT + '/src/app/[0-9]*.js')):
    s = open(f).read(); t = s
    for p in PATS: t = re.sub(p, lambda m: m.group(1) + sentence(m.group(2)) + m.group(3), t)
    if t != s: open(f, 'w').write(t); print('sentence case:', os.path.basename(f))
