<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CandidateCvAccessGrant extends Model
{
    protected $fillable = ['application_id', 'company_id', 'candidate_profile_id', 'granted_by_user_id', 'granted_at', 'expires_at', 'revoked_at', 'grant_reason'];

    protected function casts(): array
    {
        return ['granted_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at?->isFuture() === true;
    }
}
