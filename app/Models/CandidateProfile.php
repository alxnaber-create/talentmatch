<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CandidateProfile extends Model
{
    protected $fillable = ['user_id', 'public_id', 'native_language', 'headline', 'summary', 'city', 'country_code', 'availability', 'visibility', 'skills', 'languages', 'years_experience'];

    protected function casts(): array
    {
        return ['skills' => 'array', 'languages' => 'array'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function identity(): HasOne { return $this->hasOne(CandidateIdentity::class); }
    public function documents(): HasMany { return $this->hasMany(CandidateDocument::class); }
    public function languageAssessment(): HasOne { return $this->hasOne(CandidateLanguageAssessment::class); }
}
