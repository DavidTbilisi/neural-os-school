<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Services\Billing;
use Illuminate\Console\Command;

class RenewSubscriptions extends Command
{
    protected $signature = 'subscriptions:renew';

    protected $description = 'Charge saved cards for active plans whose period ends within a day';

    public function handle(Billing $billing): int
    {
        Subscription::where('status', Subscription::ACTIVE)
            ->whereNotNull('tbc_rec_id')
            ->where('current_period_end', '<=', now()->addDay())
            ->each(function (Subscription $subscription) use ($billing) {
                $this->line("user {$subscription->user_id}: ".$billing->renew($subscription));
            });

        return self::SUCCESS;
    }
}
