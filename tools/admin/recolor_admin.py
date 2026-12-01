# One-off (S2-7): maps the old dark admin colours in admin/*.php and admin/sections/*.php to Design B colours.
# Uses the SPA map from tools/build/recolor.py (tokens written out as hex, so it also works inside <script>), then a
# lightness rule for colours that map does not list. Kept for the record.
import re, glob, colorsys, os
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
TOK = {'paper':'#FFFFFF','ink':'#1B1D1A','muted':'#5E655C','line':'#E2E6DF','edge':'#C9D1C5','field':'#F3F5F1','card':'#FFFFFF',
       'green':'#12633A','green-dark':'#0D4D2C','green-tint':'#E8F0EB','pepper':'#C8341C','pepper-tint':'#FBEAE6','plantain':'#F2C230',
       'plantain-ink':'#7A5A00','plantain-tint':'#FDF4D6','board':'#1F2A22','board-ink':'#F2F5F0','info':'#1F5FA8','info-tint':'#E7F0FA'}
src = open(os.path.join(ROOT, 'tools/build/recolor.py')).read()
M = eval(src[src.index('M = {') + 4: src.index('\n}', src.index('M = {')) + 2])
M = {k.lower(): re.sub(r'var\(--([a-z-]+)\)', lambda m: TOK[m.group(1)], v) for k, v in M.items()}
def fallback(h):
    h6 = h if len(h) == 7 else '#' + ''.join(c * 2 for c in h[1:])
    r, g, b = (int(h6[i:i + 2], 16) / 255 for i in (1, 3, 5))
    hh, l, s = colorsys.rgb_to_hls(r, g, b)
    if l < 0.16: return TOK['field'] if l < 0.07 else TOK['line']      # old dark backgrounds and borders
    if l > 0.80: return TOK['ink'] if s < 0.5 else TOK['green-dark']  # old light text
    if s < 0.18: return TOK['muted']                                    # greys
    deg = hh * 360
    if deg < 20 or deg > 330: return TOK['pepper']
    if deg < 65: return TOK['plantain-ink']
    if deg < 170: return TOK['green']
    if deg < 260: return TOK['info']
    return '#5B2C91'
KEEP = {'#fff', '#ffffff', '#000', '#000000', '#25d366'}
def fix(text):
    def rep(m):
        h = m.group(0).lower()
        if h in KEEP: return m.group(0)
        return M.get(h) or fallback(h)
    text = re.sub(r'#[0-9a-fA-F]{6}(?![0-9a-fA-F])|#[0-9a-fA-F]{3}(?![0-9a-fA-F])', rep, text)
    text = re.sub(r'rgba\(\s*5\s*,\s*46\s*,\s*22\s*,\s*[.\d]+\)', 'rgba(18,99,58,.06)', text)
    text = re.sub(r'rgba\(\s*34\s*,\s*197\s*,\s*94\s*,\s*([.\d]+)\)', lambda m: 'rgba(18,99,58,%s)' % m.group(1), text)
    text = re.sub(r'rgba\(\s*5\s*,\s*13\s*,\s*5\s*,\s*[.\d]+\)', '#FFFFFF', text)
    return text
if __name__ == '__main__':
    for f in sorted(glob.glob(ROOT + '/admin/*.php') + glob.glob(ROOT + '/admin/sections/*.php')):
        s = open(f).read(); t = fix(s)
        if t != s: open(f, 'w').write(t); print('recoloured', os.path.relpath(f, ROOT))
