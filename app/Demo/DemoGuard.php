<?php

namespace App\Demo;

use Illuminate\Config\Repository;
use RuntimeException;

/**
 * Makes demo mode fail closed. It runs before anything can open a connection:
 * first it refuses to continue when real credentials are configured, then it
 * removes every way out of the demo that is left.
 */
class DemoGuard
{
    /** Settings that would give a public demo access to something real. */
    private const MUST_BE_EMPTY = [
        'payments.daraja.key', 'payments.daraja.secret', 'payments.daraja.passkey',
        'payments.daraja_b2c.shortcode', 'payments.daraja_b2c.initiator_name', 'payments.daraja_b2c.security_credential',
        'payments.sms.key',
        'database.connections.mysql.url', 'database.connections.mysql.password',
        'database.redis.default.url', 'database.redis.default.password',
        'filesystems.disks.s3.key', 'filesystems.disks.s3.secret',
        'mail.mailers.smtp.url', 'mail.mailers.smtp.password',
        'services.postmark.key', 'services.resend.key', 'services.ses.key', 'services.ses.secret',
        'services.slack.notifications.bot_user_oauth_token', 'logging.channels.slack.url',
    ];

    public static function secure(Repository $config, string $environment): void
    {
        if (! in_array($environment, ['demo', 'testing'], true)) {
            throw new RuntimeException('DEMO_MODE needs APP_ENV=demo, so that it can never be switched on by accident elsewhere.');
        }

        if ($environment === 'demo' && $config->get('app.debug')) {
            throw new RuntimeException('DEMO_MODE needs APP_DEBUG=false: error pages would show this server\'s settings.');
        }

        // Only names, never values: this message can end up in a log.
        $found = array_filter(self::MUST_BE_EMPTY, fn (string $key) => filled($config->get($key)));

        if ($found !== []) {
            throw new RuntimeException('DEMO_MODE refuses to run with real credentials configured. Remove: '.implode(', ', $found).'.');
        }

        $config->set([
            'database.default' => 'demo',
            // Replaces every other connection, so none of them can be opened by name either.
            'database.connections' => ['demo' => DemoWorkspace::connection()],
            'database.redis' => [],
            'cache.default' => $environment === 'testing' ? $config->get('cache.default') : 'file',
            'session.driver' => $environment === 'testing' ? $config->get('session.driver') : 'file',
            'queue.default' => 'sync',
            'queue.connections' => ['sync' => ['driver' => 'sync']],
            'queue.failed.driver' => 'null',
            'mail.default' => 'array',
            // Mail is made and thrown away.
            'mail.mailers' => ['array' => ['transport' => 'array'], 'payment_sandbox' => ['transport' => 'array']],
            'filesystems.default' => 'local',
            'filesystems.cloud' => 'local',
            'payments.payouts.gateway' => 'fake',
            'payments.payouts.fake_outcome' => 'completed',
        ]);
    }
}
