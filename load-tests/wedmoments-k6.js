import http from 'k6/http';
import { check, sleep } from 'k6';

/**
 * Progressive load-test profile for WedMoments staging verification.
 * Run progressively before live events:
 *   k6 run -e BASE_URL=https://staging.example.com -e EVENT_SLUG=ayu-dimas-wedding -e TARGET_VUS=50 load-tests/wedmoments-k6.js
 *   k6 run -e BASE_URL=https://staging.example.com -e EVENT_SLUG=ayu-dimas-wedding -e TARGET_VUS=100 load-tests/wedmoments-k6.js
 *   k6 run -e BASE_URL=https://staging.example.com -e EVENT_SLUG=ayu-dimas-wedding -e TARGET_VUS=300 load-tests/wedmoments-k6.js
 *   k6 run -e BASE_URL=https://staging.example.com -e EVENT_SLUG=ayu-dimas-wedding -e TARGET_VUS=500 load-tests/wedmoments-k6.js
 *
 * NOTE: 500-1,000 total event attendees != 500-1,000 simultaneous active users.
 * Always use measured staging telemetry (not VPS specs alone) to define safe operating range.
 */
const targetVus = Number(__ENV.TARGET_VUS || 50);
const baseUrl = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const slug = __ENV.EVENT_SLUG || 'ayu-dimas-wedding';

export const options = {
    stages: [
        { duration: '30s', target: Math.max(10, Math.floor(targetVus / 2)) },
        { duration: '2m', target: targetVus },
        { duration: '30s', target: 0 },
    ],
    thresholds: {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<800', 'p(99)<1800'],
    },
};

export default function () {
    const landing = http.get(`${baseUrl}/e/${slug}`);
    check(landing, {
        'landing page 200': (r) => r.status === 200,
    });

    const gallery = http.get(`${baseUrl}/e/${slug}/gallery`);
    check(gallery, {
        'gallery 200': (r) => r.status === 200,
    });

    const feed = http.get(`${baseUrl}/e/${slug}/gallery/feed`, {
        headers: { Accept: 'application/json' },
    });
    check(feed, {
        'feed json 200': (r) => r.status === 200,
    });

    sleep(1);
}
