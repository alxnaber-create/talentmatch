<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateCvAccessGrant extends Model
{
    protected $fillable = ['application_id', 'company_id', 'candidate_profile_id', 'candidate_document_id', 'granted_by_user_id', 'granted_at', 'expires_at', 'revoked_at', 'grant_reason'];

    protected function casts(): array
    {
        return ['granted_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function candidateDocument(): BelongsTo
    {
        return $this->belongsTo(CandidateDocument::class);
    }

    public function isActive(): bool
    {
        return $this->candidate_document_id !== null
            && $this->revoked_at === null
            && $this->expires_at?->isFuture() === true;
    }
}
