<?php

namespace App\Http\Controllers;

use App\Support\SalaryPayouts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * RazorpayX's webhook (public) — POST /api/razorpay/payouts/webhook, signed
 * with the webhook secret saved in Payroll Settings: a salary transfer moved
 * on (payout.processed, .reversed, .failed …). See App\Support\SalaryPayouts.
 */
class RazorpayPayoutWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $secret = SalaryPayouts::config()['webhook_secret'];
        if ($secret === '' || !hash_equals(hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Razorpay-Signature'))) {
            Log::warning('Razorpay payout webhook: bad or missing signature', ['ip' => $request->ip(), 'configured' => $secret !== '']);
            return response()->json(['success' => false], 401);
        }

        $entity = $request->input('payload.payout.entity');

        // Another account's payouts (not a salary of ours) are fine to ignore; a failure here is retried by Razorpay.
        return response()->json(['success' => true, 'known' => is_array($entity) && SalaryPayouts::fromWebhook($entity)]);
    }
}
