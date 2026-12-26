// Load tests may only run against this machine. There is no option to turn this off.
const allowed = /^http:\/\/(app|localhost|127\.0\.0\.1)(:\d+)?$/;

export const target = __ENV.TARGET || 'http://app:8080';

if (!allowed.test(target)) {
    throw new Error(`Refusing to load test ${target}: only a local address is allowed.`);
}

export const summary = (name) => (data) => ({
    stdout: `${JSON.stringify(report(data), null, 2)}\n`,
    [`/results/${name}.json`]: JSON.stringify(report(data), null, 2),
});

const report = ({ metrics, state }) => {
    const round = (value) => Math.round(value * 10) / 10;
    const duration = metrics.http_req_duration.values;
    const custom = Object.fromEntries(Object.entries(metrics)
        .filter(([name]) => name.startsWith('gather_'))
        .map(([name, { values }]) => [name.slice(7), values.count ?? { median_ms: round(values.med), p95_ms: round(values['p(95)']), max_ms: round(values.max) }]));

    return {
        seconds: round(state.testRunDurationMs / 1000),
        most_users_at_once: metrics.vus_max.values.max,
        requests: metrics.http_reqs.values.count,
        requests_per_second: round(metrics.http_reqs.values.rate),
        failed_percent: round(metrics.http_req_failed.values.rate * 100),
        median_ms: round(duration.med),
        p95_ms: round(duration['p(95)']),
        max_ms: round(duration.max),
        ...custom,
    };
};
