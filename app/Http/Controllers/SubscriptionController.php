<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Services\Billing;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function subscribe(Request $request, Billing $billing)
    {
        if ($request->user()->hasActivePlan()) {
            return redirect()->route('dashboard')->with('status', 'Your plan is already active.');
        }

        return redirect()->away($billing->start(
            $request->user(), route('subscription.returned'), route('webhooks.tbc'),
        ));
    }

    /** Where TBC sends the learner back. The callback, not this page, activates the plan. */
    public function returned()
    {
        return redirect()->route('dashboard')->with('status', 'Thanks! Your plan turns on as soon as TBC confirms the payment.');
    }

    /** Stops renewals; access lasts until the end of the month already paid for. */
    public function cancel(Request $request)
    {
        $request->user()->subscription?->update(['status' => Subscription::CANCELLED]);

        return redirect()->route('dashboard')->with('status', 'Plan cancelled. You keep access until the end of this period.');
    }

    /** TBC callback: {"PaymentId": "..."}. TBC expects 200 for a payment it knows we started. */
    public function webhook(Request $request, Billing $billing)
    {
        $payId = $request->input('PaymentId');
        abort_unless(is_string($payId) && $payId !== '', 400);
        abort_unless($billing->settle($payId), 404);

        return response()->noContent(200);
    }
}
