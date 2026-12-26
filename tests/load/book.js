// Everybody signs in, and then they all press "book" at the same moment.
import exec from 'k6/execution';
import { check, sleep } from 'k6';
import http from 'k6/http';
import { Counter, Trend } from 'k6/metrics';
import { summary, target } from './target.js';

const users = Number(__ENV.USERS || 500);
const booked = new Counter('gather_booked');
const soldOut = new Counter('gather_sold_out');
const broken = new Counter('gather_unexpected');
const duration = new Trend('gather_booking_request', true);

export const options = {
    scenarios: { rush: { executor: 'per-vu-iterations', vus: users, iterations: 1, maxDuration: '3m' } },
    // Exactly as many bookings as there are tickets, and a clear answer for everyone else.
    thresholds: { gather_booked: ['count==100'], gather_unexpected: ['count==0'], checks: ['rate==1'] },
};

export const setup = () => ({ at: Date.now() + 45000 });

const token = () => decodeURIComponent(http.cookieJar().cookiesForURL(target)['XSRF-TOKEN'][0]);
const post = (path, body) => http.post(`${target}${path}`, JSON.stringify(body), {
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token() },
    redirects: 0,
    responseCallback: http.expectedStatuses(200, 302, 422),
});

export default function ({ at }) {
    // Spread out, because this part isn't what is being measured.
    sleep(Math.random() * 20);
    http.get(`${target}/login`);
    const login = post('/login', { email: `load${exec.vu.idInTest}@load.example`, password: 'load-test' });
    check(login, { 'signed in': (r) => r.status === 200 || (r.status === 302 && !r.headers.Location.endsWith('/login')) });

    const early = at - Date.now();
    check(early, { 'ready in time': (ms) => ms > 0 });
    sleep(Math.max(0, early) / 1000);

    const response = post('/events/1/bookings', { items: [{ ticket_type_id: 1, quantity: 1 }] });
    duration.add(response.timings.duration);

    if (response.status === 302 && response.headers.Location.includes('/bookings/')) booked.add(1);
    else if (response.status === 422 && response.body.includes('available')) soldOut.add(1);
    else broken.add(1);
}

export const handleSummary = summary('book');
