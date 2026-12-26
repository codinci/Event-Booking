<?php

namespace App\Http\Controllers;

use App\Payments\PayoutManager;
use App\Payments\WithdrawalPayouts;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PayoutCallbackController extends Controller
{
    public function result(Request $request, string $reference, WithdrawalPayouts $payouts, PayoutManager $gateways): Response
    {
        if ($gateways->enabled()) {
            $payouts->handleResult($reference, $request->all());
        }

        return response()->noContent();
    }

    public function timeout(string $reference, WithdrawalPayouts $payouts, PayoutManager $gateways): Response
    {
        if ($gateways->enabled()) {
            $payouts->handleTimeout($reference);
        }

        return response()->noContent();
    }
}
