"""Benchmark only: turns k6 summaries and docker stats into results.json and results.md."""
import json, os, re, sys

out = sys.argv[1]
labels = {'fpm': 'nginx + PHP-FPM (today)', 'franken': 'FrankenPHP classic', 'octane': 'FrankenPHP + Octane worker',
          'nginx_octane': 'nginx + Octane worker (10 workers)', 'nginx_octane_small': 'nginx + Octane worker (2 workers)',
          'fpm_valkey': 'PHP-FPM, Valkey cache and queue', 'octane_valkey': 'Octane worker, Valkey cache and queue',
          'fpm_pagecache_valkey': 'PHP-FPM, page cache in Valkey'}
scenarios = ['up', 'home_miss', 'article_miss', 'api_list', 'admin_list', 'editor', 'article_hit']
rows = []
for f in sorted(os.listdir(out)):
    m = re.match(r'^([a-z_]+)-(' + '|'.join(scenarios) + r')-(\d+)\.json$', f)
    if not m:
        continue
    data = {k: v.get('values', {}) for k, v in json.load(open(os.path.join(out, f))).items()}
    d, reqs, checks = data.get('http_req_duration', {}), data.get('http_reqs', {}), data.get('checks', {})
    total = (checks.get('passes', 0) + checks.get('fails', 0)) or 1
    rows.append({'image': m[1], 'scenario': m[2], 'vus': int(m[3]), 'rps': round(reqs.get('rate', 0), 1),
                 'p50': round(d.get('p(50)', 0), 1), 'p95': round(d.get('p(95)', 0), 1), 'p99': round(d.get('p(99)', 0), 1),
                 'errors_pct': round(100 * checks.get('fails', 0) / total, 2)})

def mib(v):
    n = float(re.match(r'[\d.]+', v).group())
    return n * 1024 if v.endswith('GiB') else n / 1024 if v.endswith('KiB') else n / 1048576 if v.endswith('B') and not v.endswith('iB') else n

mem = {}
for f in sorted(os.listdir(out)):
    if not f.endswith('-stats.txt'):
        continue
    img, phases = f[:-10], {}
    for line in open(os.path.join(out, f)):
        parts = line.split()
        if len(parts) < 4:
            continue
        phases.setdefault((parts[0], parts[1]), []).append((float(parts[2].rstrip('%') or 0), mib(parts[3])))
    mem[img] = [{'phase': ph, 'container': c, 'mem_mib_max': round(max(u for _, u in v), 1), 'mem_mib_avg': round(sum(u for _, u in v) / len(v), 1),
                 'cpu_pct_avg': round(sum(x for x, _ in v) / len(v), 1), 'samples': len(v)} for (ph, c), v in phases.items()]

json.dump({'rows': rows, 'resources': mem}, open(os.path.join(out, 'results.json'), 'w'), indent=2)

def table(images, title):
    images = [i for i in images if any(r['image'] == i for r in rows)]
    if not images:
        return []
    lines = [f'## {title}', '', 'Each cell: requests/s, p50 / p95 / p99 ms, errors %.', '', '| Scenario | Users | ' + ' | '.join(labels.get(i, i) for i in images) + ' |', '|---|---|' + '---|' * len(images)]
    for s in scenarios:
        for vus in sorted({r['vus'] for r in rows}):
            cells = []
            for img in images:
                r = next((x for x in rows if x['image'] == img and x['scenario'] == s and x['vus'] == vus), None)
                cells.append(f"{r['rps']} rps, {r['p50']} / {r['p95']} / {r['p99']}, {r['errors_pct']}%" if r else '-')
            if any(c != '-' for c in cells):
                lines.append(f'| {s} | {vus} | ' + ' | '.join(cells) + ' |')
    return lines + ['']

lines = table(['fpm', 'franken', 'octane', 'nginx_octane', 'nginx_octane_small'], 'Runtimes (2 CPUs, 1 GB each)')
lines += table(['fpm', 'fpm_valkey', 'octane', 'octane_valkey', 'fpm_pagecache_valkey'], 'Valkey for cache and queue (sessions stay in PostgreSQL: Teme refuses any other store in production)')
lines += ['## Memory and CPU per container', '', '| Variant | Phase | Container | Memory max MiB | Memory avg MiB | CPU avg % | Samples |', '|---|---|---|---|---|---|---|']
for img, items in mem.items():
    for v in items:
        lines.append(f"| {labels.get(img, img)} | {v['phase']} | {v['container']} | {v['mem_mib_max']} | {v['mem_mib_avg']} | {v['cpu_pct_avg']} | {v['samples']} |")
for extra in ['queue.txt', 'people.txt', 'urls.txt', 'versions.txt']:
    p = os.path.join(out, extra)
    if os.path.exists(p):
        lines += ['', f'## {extra}', '', '```', open(p).read().strip(), '```']
open(os.path.join(out, 'results.md'), 'w').write('\n'.join(lines) + '\n')
print('\n'.join(lines))
