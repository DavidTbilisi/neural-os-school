<?php

namespace App\Filament\Resources\SubscriptionResource\Widgets;

use App\Models\Payment;
use App\Models\Subscription;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RevenueOverview extends BaseWidget
{
    protected function getStats(): array
    {
        $paidSince = fn ($from) => (float) Payment::where('status', Payment::SUCCEEDED)
            ->where('paid_at', '>=', $from)->sum('amount');
        $paying = Subscription::all()->filter->grantsAccess()->count();

        return [
            Stat::make('Paying learners', number_format($paying))
                ->description(Subscription::where('status', Subscription::PAST_DUE)->count().' past due'),
            Stat::make('Revenue this month', number_format($paidSince(now()->startOfMonth()), 2).' GEL'),
            Stat::make('Last month', number_format((float) Payment::where('status', Payment::SUCCEEDED)
                ->whereBetween('paid_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->startOfMonth()])
                ->sum('amount'), 2).' GEL'),
        ];
    }
}
