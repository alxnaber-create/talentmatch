<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanySubscription extends Model
{
    protected $fillable = [
        'company_id', 'plan', 'billing_interval', 'stripe_customer_id',
        'stripe_subscription_id', 'stripe_price_id', 'status', 'trial_ends_at',
        'current_period_starts_at', 'current_period_ends_at', 'cancel_at_period_end',
        'canceled_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'current_period_starts_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'canceled_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function grantsPaidAccess(): bool
    {
        if (!in_array($this->status, ['active', 'trialing', 'past_due'], true)) {
            return false;
        }

        return !$this->current_period_ends_at || $this->current_period_ends_at->isFuture();
    }
}
