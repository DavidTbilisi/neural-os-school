<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Turns TBC payment outcomes into subscription state. */
class Billing
{
    public function __construct(private TbcCheckout $tbc) {}

    /** First payment: record it as Created and return TBC's checkout page URL. */
    public function start(User $user, string $returnUrl, string $callbackUrl): string
    {
        $price = config('services.tbc.price');
        [$payId, $url] = $this->tbc->createPayment($price, $returnUrl, $callbackUrl, (string) Str::uuid());
        Payment::create(['user_id' => $user->id, 'tbc_pay_id' => $payId, 'amount' => $price, 'status' => 'Created']);

        return $url;
    }

    /**
     * A callback said payId reached a final status. Ask TBC what it really is
     * (callbacks are unsigned) and credit a month once, however often it repeats.
     * Returns false for a payId this app never started.
     */
    public function settle(string $payId): bool
    {
        $payment = Payment::where('tbc_pay_id', $payId)->first();
        if (! $payment) {
            return false;
        }
        if ($payment->status === Payment::SUCCEEDED) {
            return true; // already credited
        }

        ['status' => $status, 'recId' => $recId] = $this->tbc->payment($payId);
        DB::transaction(function () use ($payment, $status, $recId) {
            $payment->update(['status' => $status ?? $payment->status]);
            if ($status !== Payment::SUCCEEDED) {
                return;
            }
            $payment->update(['paid_at' => now()]);
            $subscription = Subscription::firstOrNew(['user_id' => $payment->user_id]);
            if ($recId) {
                $subscription->tbc_rec_id = $recId;
            }
            $subscription->extendOneMonth();
        });

        return true;
    }

    /** Monthly charge on the saved card; a failed charge means past_due (no access). */
    public function renew(Subscription $subscription): string
    {
        $price = config('services.tbc.price');
        [$payId, $status] = $this->tbc->chargeSavedCard($subscription->tbc_rec_id, $price, (string) Str::uuid());
        $succeeded = $status === Payment::SUCCEEDED;
        Payment::create([
            'user_id' => $subscription->user_id, 'tbc_pay_id' => $payId, 'amount' => $price,
            'status' => $status ?? 'Unknown', 'paid_at' => $succeeded ? now() : null,
        ]);
        if ($succeeded) {
            $subscription->extendOneMonth();
        } else {
            $subscription->update(['status' => Subscription::PAST_DUE]);
        }

        return $status ?? 'Unknown';
    }
}
