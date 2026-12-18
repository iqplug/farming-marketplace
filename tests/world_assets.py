#!/usr/bin/env python3
"""Farm World CC0 assets (Stage 3, S3-1): every shipped model/env file is in the manifest with a CC0 source and a
licence file; no combat animation clips; Low-tier bytes within budget. No dependencies. Usage: python3 tests/world_assets.py"""
import json, os, struct, sys
ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..')
M = os.path.join(ROOT, 'world', 'models')
LOW_BUDGET = 450_000
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
man = json.load(open(os.path.join(M, 'manifest.json')))['models']
files = {m['file'] for m in man}
shipped = {f for f in os.listdir(M) if f.endswith('.glb')} | {'../env/' + f for f in os.listdir(os.path.join(ROOT, 'world', 'env'))}
check('every shipped file is in the manifest', shipped <= files, sorted(shipped - files))
check('every manifest file exists', all(os.path.exists(os.path.join(M, f)) for f in files), [f for f in files if not os.path.exists(os.path.join(M, f))])
check('every entry is CC0 with a source', all(m['licence'] == 'CC0 1.0' and m['source'] for m in man))
check('every licence file exists', all(os.path.exists(os.path.join(M, m['licence_file'])) for m in man))
check('manifest sizes are current', all(os.path.getsize(os.path.join(M, m['file'])) == m['bytes'] for m in man))
def clips(path):
    with open(path, 'rb') as f:
        magic, ver, length = struct.unpack('<4sII', f.read(12)); clen, ctype = struct.unpack('<II', f.read(8))
        j = json.loads(f.read(clen))
    return [a.get('name', '') for a in j.get('animations', [])]
bad = {}
for m in man:
    if m['file'].endswith('.glb'):
        c = [x for x in clips(os.path.join(M, m['file'])) if any(w in x.lower() for w in ('death', 'punch', 'sword', 'shoot', 'kill', 'attack'))]
        if c: bad[m['name']] = c
check('no combat animation clips', not bad, bad)
low = sum(m['bytes'] for m in man if m['tier'] == 'low')
print('low-tier model bytes:', low)
check('Low-tier models within %d bytes' % LOW_BUDGET, low <= LOW_BUDGET, low)
check('people have Idle and Walk', all({'Idle', 'Walk'} <= set(clips(os.path.join(M, n + '.glb'))) for n in ('man_casual', 'woman_casual', 'human_man', 'human_woman')))
check('lifelike people also talk', all('Talk' in clips(os.path.join(M, n + '.glb')) for n in ('human_man', 'human_woman')))
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
