# One-off: maps the old dark-theme inline colours in src/app/*.js to Design B tokens. Kept for the record.
import re, glob, sys
M = {
 '#22c55e':'var(--green)', '#d1fae5':'var(--ink)', '#6b7280':'var(--muted)', '#166534':'var(--line)', '#86efac':'var(--green-dark)',
 '#052e16':'var(--field)', '#0f1f0f':'var(--card)', '#f0fdf0':'var(--ink)', '#0a0f0a':'var(--paper)', '#031808':'var(--board)',
 '#16a34a':'var(--green)', '#15803d':'var(--green-dark)', '#f59e0b':'var(--plantain-ink)', '#ef4444':'var(--pepper)', '#fca5a5':'#8A220F',
 '#450a0a':'var(--pepper-tint)', '#7f1d1d':'var(--pepper-tint)', '#9ca3af':'var(--muted)', '#4b5563':'var(--muted)', '#fde68a':'var(--plantain-ink)',
 '#d97706':'var(--plantain-ink)', '#14532d':'var(--line)', '#16442d':'var(--line)', '#0a1a0a':'var(--field)', '#06160f':'var(--field)',
 '#050d05':'var(--paper)', '#bbf7d0':'var(--green-dark)', '#133e2a':'var(--green-tint)', '#1f3d2e':'var(--edge)', '#2d4a38':'var(--muted)',
 '#93c5fd':'var(--info)', '#3b82f6':'var(--info)', '#60a5fa':'var(--info)', '#0c2444':'var(--info-tint)', '#d8b4fe':'#5B2C91', '#2e1065':'#F1EAFB',
 '#3d1f00':'var(--plantain-tint)', '#a7f3d0':'var(--green-dark)', '#4ade80':'var(--green)', '#065f46':'var(--line)', '#064e3b':'var(--field)',
 '#facc15':'var(--plantain)', '#eab308':'var(--plantain-ink)', '#f87171':'var(--pepper)', '#dc2626':'var(--pepper)', '#b45309':'var(--plantain-ink)',
 '#3b0764':'#F1EAFB', '#0b1f14':'var(--field)', '#0d1f0d':'var(--card)', '#1e3a2a':'var(--line)', '#374151':'var(--muted)', '#e5e7eb':'var(--line)',
 '#9333ea':'#5B2C91','#a855f7':'#5B2C91','#7c3aed':'#5B2C91','#c084fc':'#5B2C91','#26a17b':'var(--green)','#1a8c6a':'var(--green-dark)',
}
RGBA = [(r'rgba\(34,\s*197,\s*94,\s*(\.\d+|0?\.\d+|1)\)', lambda m: 'rgba(18,99,58,%s)' % m.group(1)),
        (r'rgba\(22,\s*67,\s*52,\s*(\.\d+)\)', lambda m: 'rgba(27,29,26,.12)'),
        (r'rgba\(5,\s*46,\s*22,\s*(\.\d+)\)', lambda m: 'rgba(255,255,255,.96)'),
        (r'rgba\(0,\s*0,\s*0,\s*\.(5|4|7)\)', lambda m: 'rgba(27,29,26,.%s)' % m.group(1))]
KEEP_BG = re.compile(r'background\s*:\s*["\']?(#25d366|#229ed9|#ff0000|#010101|#c13584|var\(--green|var\(--green-dark|var\(--pepper\)|var\(--board|var\(--info\)|linear-gradient|rgba\(27,29,26,\.(5|4|7)\)|#833ab4|#000)', re.I)
FS = {9:12,10:13,11:14,12:14,13:15}
def fix(src):
    for k, v in M.items():
        src = re.sub(re.escape(k) + r'(?![0-9a-fA-F])', v, src, flags=re.I)
    for pat, rep in RGBA: src = re.sub(pat, rep, src)
    # white text: keep on coloured buttons, otherwise it was white-on-dark and becomes ink
    def wtxt(m):
        obj = m.group(0)
        return obj if KEEP_BG.search(obj) else re.sub(r'color\s*:\s*"#fff"', 'color: "var(--ink)"', obj)
    src = re.sub(r'\{[^{}]*color\s*:\s*"#fff"[^{}]*\}', wtxt, src)
    src = re.sub(r'fontSize\s*:\s*(9|10|11|12|13)\b', lambda m: 'fontSize: %d' % FS[int(m.group(1))], src)
    src = re.sub(r',?\s*textTransform\s*:\s*"uppercase"', '', src)
    src = re.sub(r',?\s*letterSpacing\s*:\s*"?[0-9.]+(px)?"?(?=\s*[,}])', '', src)
    return src
for f in sorted(glob.glob('src/app/[0-9]*.js')):
    s = open(f, encoding='utf8').read(); n = fix(s)
    if n != s: open(f, 'w', encoding='utf8').write(n); print('updated', f)
