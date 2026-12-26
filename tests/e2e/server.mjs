// Starts a throwaway demo for the browser tests, in a folder of its own.
import { spawn, spawnSync } from 'node:child_process';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { randomBytes } from 'node:crypto';
import { resolve } from 'node:path';

const port = process.argv[2];
const folder = resolve('test-results-demo');
rmSync(folder, { recursive: true, force: true });
mkdirSync(folder, { recursive: true });

// Set here, so the values in .env are never used.
const env = {
    ...process.env,
    APP_ENV: 'demo',
    APP_DEBUG: 'false',
    APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    APP_URL: `http://127.0.0.1:${port}`,
    DEMO_MODE: 'true',
    DEMO_PATH: folder,
    DEMO_NEW_PER_HOUR: '1000',
    LOG_CHANNEL: 'json',
    LOG_LEVEL: 'warning',
    // Several at once, where PHP can: Windows can't.
    PHP_CLI_SERVER_WORKERS: process.platform === 'win32' ? '' : '4',
};
for (const name of ['DB_PASSWORD', 'DB_URL', 'REDIS_PASSWORD', 'REDIS_URL', 'MAIL_PASSWORD', 'MAIL_URL', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY',
    'DARAJA_CONSUMER_KEY', 'DARAJA_CONSUMER_SECRET', 'DARAJA_PASSKEY', 'AFRICASTALKING_API_KEY']) {
    env[name] = '';
}

for (const args of [['artisan', 'demo:prepare'], ['tests/e2e/ticket.php', resolve(folder, 'ticket.json')]]) {
    const { status } = spawnSync('php', args, { env, stdio: 'inherit' });
    if (status !== 0) process.exit(status ?? 1);
}
writeFileSync(resolve(folder, 'ready'), '');

const server = spawn('php', ['-S', `127.0.0.1:${port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], {
    cwd: 'public',
    env,
    stdio: ['ignore', 'ignore', 'pipe'],
});
// Only our own log lines: PHP prints one for every request.
server.stderr.on('data', (data) => {
    for (const line of String(data).split('\n')) if (line.includes('{"message"')) console.error(line);
});
server.on('exit', (code) => process.exit(code ?? 0));
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => server.kill());
