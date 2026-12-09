"""Turns the inventory into the list of (API file -> actions) the sweeps call; uses the same rules as sweep.py."""
import json, os
W = os.environ.get('SWEEP_DIR', '/tmp/iqp-sweep')
src = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'sweep.py')).read()
g = {'inv': json.load(open(W + '/inventory.json')), 'json': json}
exec(src[src.index("ROUTES = "):src.index("# Parameter sets")], g)
json.dump({'targets': g['targets'], 'skip': sorted(g['skip'])}, open(W + '/targets.json', 'w'))
print('targets:', len(g['targets']), 'files,', sum(len(v) for v in g['targets'].values()), 'actions')
