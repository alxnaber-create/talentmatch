<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationLanguageReview extends Model
{
    protected $fillable = [
        'application_id', 'company_id', 'reviewed_by_user_id',
        'fluency_score', 'pronunciation_score', 'vocabulary_score',
        'grammar_score', 'comprehension_score', 'english_level',
        'native_level', 'evidence_notes', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function application(): BelongsTo { return $this->belongsTo(Application::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by_user_id'); }
}
