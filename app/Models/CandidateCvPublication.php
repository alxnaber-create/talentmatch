<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateCvPublication extends Model
{
    protected $fillable = [
        'application_id', 'candidate_document_id', 'company_id',
        'published_by_user_id', 'published_at', 'revoked_at', 'publication_reason',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function application(): BelongsTo { return $this->belongsTo(Application::class); }
    public function document(): BelongsTo { return $this->belongsTo(CandidateDocument::class, 'candidate_document_id'); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
