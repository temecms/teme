// Benchmark only: one URL at a fixed number of virtual users.
import http from 'k6/http';
import { check } from 'k6';

export const options = {
    vus: Number(__ENV.VUS || 1),
    duration: __ENV.DURATION || '20s',
    summaryTrendStats: ['avg', 'p(50)', 'p(95)', 'p(99)', 'max'],
    discardResponseBodies: true,
    noConnectionReuse: false,
};

const headers = __ENV.COOKIE ? { Cookie: __ENV.COOKIE } : {};

export default function () {
    const res = http.get(__ENV.URL, { headers, redirects: 0, timeout: '30s' });
    check(res, { ok: (r) => r.status === 200 });
}

export function handleSummary(data) {
    const out = {};
    if (__ENV.OUTFILE) {
        out[__ENV.OUTFILE] = JSON.stringify(data.metrics);
    }
    return out;
}
