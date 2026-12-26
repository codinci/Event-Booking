<?php

namespace App\Payments;

use App\Demo\DemoMode;
use Illuminate\Support\Manager;

class PayoutManager extends Manager
{
    /** Payouts are a sandbox feature. Nothing is reserved or sent anywhere else. */
    public function enabled(): bool
    {
        return DemoMode::allowsSimulatedMoney();
    }

    /** Fake unless the sandbox was explicitly asked for. */
    public function getDefaultDriver(): string
    {
        return $this->config->get('payments.payouts.gateway') === 'daraja' ? 'daraja' : 'fake';
    }

    protected function createFakeDriver(): PayoutGateway
    {
        return new FakePayoutGateway((string) $this->config->get('payments.payouts.fake_outcome'));
    }

    protected function createDarajaDriver(): PayoutGateway
    {
        return new DarajaPayoutGateway(
            $this->config->get('payments.daraja'),
            $this->config->get('payments.daraja_b2c'),
            $this->config->get('payments.payouts.sandbox_recipients'),
        );
    }
}
