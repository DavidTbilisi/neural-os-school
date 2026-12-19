<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    public const ACTIVE = 'active';

    public const PAST_DUE = 'past_due';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['user_id', 'plan', 'status', 'current_period_end', 'tbc_rec_id'];

    protected function casts(): array
    {
        return ['current_period_end' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Paid up: active, or cancelled but still inside the period already paid for. */
    public function grantsAccess(): bool
    {
        return in_array($this->status, [self::ACTIVE, self::CANCELLED], true)
            && $this->current_period_end?->isFuture();
    }

    /** A month from the later of now and the current period end, so early renewals don't lose days. */
    public function extendOneMonth(): void
    {
        $from = $this->current_period_end?->isFuture() ? $this->current_period_end : now();
        $this->current_period_end = $from->copy()->addMonthNoOverflow();
        $this->status = self::ACTIVE;
        $this->save();
    }
}
