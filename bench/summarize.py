"""Benchmark only: turns k6 summaries and docker stats into results.json and results.md."""
import json, os, re, sys

out = sys.argv[1]
images = ['fpm', 'franken', 'octane']
labels = {'fpm': 'nginx + PHP-FPM (today)', 'franken': 'FrankenPHP classic', 'octane': 'FrankenPHP + Octane worker'}
scenarios = ['up', 'home_miss', 'article_miss', 'api_list', 'admin_list', 'editor', 'article_hit']
rows = []
for f in sorted(os.listdir(out)):
    m = re.match(r'^(fpm|franken|octane)-([a-z_]+)-(\d+)\.json$', f)
    if not m:
        continue
    data = {k: v.get('values', {}) for k, v in json.load(open(os.path.join(out, f))).items()}
    d = data.get('http_req_duration', {})
    reqs = data.get('http_reqs', {})
    checks = data.get('checks', {})
    total = (checks.get('passes', 0) + checks.get('fails', 0)) or 1
    rows.append({
        'image': m[1], 'scenario': m[2], 'vus': int(m[3]),
        'rps': round(reqs.get('rate', 0), 1),
        'p50': round(d.get('p(50)', 0), 1), 'p95': round(d.get('p(95)', 0), 1), 'p99': round(d.get('p(99)', 0), 1),
        'errors_pct': round(100 * checks.get('fails', 0) / total, 2),
    })

def mib(v):
    n = float(re.match(r'[\d.]+', v).group())
    return n * 1024 if v.endswith('GiB') else n / 1024 if v.endswith('KiB') else n

mem = {}
for img in images:
    p = os.path.join(out, f'{img}-stats.txt')
    if not os.path.exists(p):
        continue
    phases = {}
    for line in open(p):
        parts = line.split()
        if len(parts) < 3:
            continue
        phase, cpu, used = parts[0], float(parts[1].rstrip('%') or 0), mib(parts[2])
        phases.setdefault(phase, []).append((cpu, used))
    mem[img] = {ph: {'mem_mib_max': round(max(u for _, u in v), 1), 'mem_mib_avg': round(sum(u for _, u in v) / len(v), 1),
                     'cpu_pct_avg': round(sum(c for c, _ in v) / len(v), 1), 'samples': len(v)} for ph, v in phases.items()}

json.dump({'rows': rows, 'resources': mem}, open(os.path.join(out, 'results.json'), 'w'), indent=2)

lines = ['## Requests (k6, after a 5 s warm-up)', '', '| Scenario | Users | ' + ' | '.join(labels[i] + ' rps / p50 / p95 ms / err%' for i in images) + ' |', '|---|---|' + '---|' * len(images)]
for s in scenarios:
    for vus in sorted({r['vus'] for r in rows}):
        cells = []
        for img in images:
            r = next((x for x in rows if x['image'] == img and x['scenario'] == s and x['vus'] == vus), None)
            cells.append(f"{r['rps']} / {r['p50']} / {r['p95']} / {r['errors_pct']}" if r else '-')
        lines.append(f'| {s} | {vus} | ' + ' | '.join(cells) + ' |')
lines += ['', '## Container memory and CPU (whole container, 2 CPUs / 1 GB)', '', '| Image | Phase | Memory max MiB | Memory avg MiB | CPU avg % | Samples |', '|---|---|---|---|---|---|']
for img in images:
    for ph, v in mem.get(img, {}).items():
        lines.append(f"| {labels[img]} | {ph} | {v['mem_mib_max']} | {v['mem_mib_avg']} | {v['cpu_pct_avg']} | {v['samples']} |")
for extra in ['people.txt', 'urls.txt', 'versions.txt']:
    p = os.path.join(out, extra)
    if os.path.exists(p):
        lines += ['', f'## {extra}', '', '```', open(p).read().strip(), '```']
open(os.path.join(out, 'results.md'), 'w').write('\n'.join(lines) + '\n')
print('\n'.join(lines))
