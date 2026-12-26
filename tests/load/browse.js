// People looking around: they open a page, read it for a few seconds and go on.
import { check, sleep } from 'k6';
import http from 'k6/http';
import { summary, target } from './target.js';

const users = Number(__ENV.USERS || 1000);

export const options = {
    stages: [
        { duration: '30s', target: users },
        { duration: '60s', target: users },
        { duration: '10s', target: 0 },
    ],
    thresholds: { http_req_failed: ['rate<0.01'], checks: ['rate>0.99'] },
};

const pick = (list) => list[Math.floor(Math.random() * list.length)];

export default function () {
    const page = pick([
        '/',
        '/events',
        '/events?page=2',
        '/events?category=music',
        '/events?location=Kisumu&max_price=2000',
        '/events?search=Hall',
        ...Array(4).fill(`/events/${1 + Math.floor(Math.random() * 300)}`),
    ]);
    const response = http.get(`${target}${page}`, { tags: { name: page.split('?')[0].replace(/\d+$/, ':id') } });
    check(response, { 'is the page': (r) => r.status === 200 && r.body.includes('data-page') });
    sleep(2 + Math.random() * 6);
}

export const handleSummary = summary('browse');
