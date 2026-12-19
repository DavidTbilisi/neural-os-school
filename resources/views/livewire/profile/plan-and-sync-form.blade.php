<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    /** Shown once, right after it is made; only its hash is stored. */
    public ?string $code = null;

    public function makeCode(): void
    {
        abort_unless(Auth::user()->hasActivePlan(), 402);
        $this->code = Auth::user()->newSyncCode();
    }

    public function with(): array
    {
        return ['subscription' => Auth::user()->subscription, 'active' => Auth::user()->hasActivePlan()];
    }
}; ?>

<section>
    <header>
        <h2 class="text-lg font-medium text-fg">{{ __('Plan and grep_train sync') }}</h2>
        <p class="mt-1 text-sm text-muted">
            {{ __('The plan is :price GEL a month. It keeps your grep_train progress on your account, so it follows you to every device.', ['price' => config('services.tbc.price')]) }}
        </p>
    </header>

    <div class="mt-6 space-y-4">
        @if ($active)
            <p class="text-sm text-fg">
                @if ($subscription->status === \App\Models\Subscription::CANCELLED)
                    {{ __('Cancelled. You keep the plan until :date.', ['date' => $subscription->current_period_end->toFormattedDateString()]) }}
                @else
                    {{ __('Active. Renews on :date.', ['date' => $subscription->current_period_end->toFormattedDateString()]) }}
                @endif
            </p>

            <div>
                <x-secondary-button wire:click="makeCode">{{ __('Make a sync code') }}</x-secondary-button>
                @if ($code)
                    <label for="sync-code" class="mt-3 block text-sm text-fg">
                        {{ __('Paste this into grep_train → Settings → Account sync. It is shown only now; making a new one disconnects the old one.') }}
                    </label>
                    <textarea id="sync-code" readonly rows="2" class="mt-1 w-full rounded-md border-border bg-surface text-fg font-mono text-xs" onclick="this.select()">{{ $code }}</textarea>
                @endif
            </div>

            @if ($subscription->status !== \App\Models\Subscription::CANCELLED)
                <form method="POST" action="{{ route('subscription.cancel') }}">
                    @csrf
                    <x-danger-button>{{ __('Cancel plan') }}</x-danger-button>
                </form>
            @endif
        @else
            @if ($subscription?->status === \App\Models\Subscription::PAST_DUE)
                <p class="text-sm text-fg">{{ __('The last monthly payment did not go through.') }}</p>
            @endif
            <form method="POST" action="{{ route('subscription.start') }}">
                @csrf
                <x-primary-button>{{ __('Subscribe with TBC') }}</x-primary-button>
            </form>
        @endif
    </div>
</section>
