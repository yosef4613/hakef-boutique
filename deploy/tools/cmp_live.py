"""Compares live files (raw download) with the local files of a manifest, and prints the ones that differ.
usage: python3 cmp_live.py CREDS_JSON MANIFEST_JSON  (the same files as upload.py)"""
import json, subprocess, sys, urllib.parse, concurrent.futures, hashlib
creds = json.load(open(sys.argv[1])); man = json.load(open(sys.argv[2]))
API = creds['url'].split('/api/')[0] + '/api'
H = ['-H', 'X-Auth: ' + creds['auth_key'], '-H', 'X-Auth-Rest: ' + creds['rest_auth_key']]
def get(item):
    url = API + '/raw/public_html/' + urllib.parse.quote(item['remote'], safe='/')
    r = subprocess.run(['curl', '-s', '--max-time', '120'] + H + [url], capture_output=True)
    try:
        loc = open(item['local'], 'rb').read()
    except FileNotFoundError:
        loc = None
    return item['remote'], r.stdout == loc, len(r.stdout), (len(loc) if loc is not None else -1)
with concurrent.futures.ThreadPoolExecutor(6) as ex:
    res = list(ex.map(get, man))
diff = [x for x in res if not x[1]]
print(f'same {len(res)-len(diff)}/{len(res)}')
for d in diff: print('DIFF', d[0], 'live', d[2], 'local', d[3])
