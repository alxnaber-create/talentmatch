<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateLanguageAssessment extends Model
{
    protected $fillable = [
        'candidate_profile_id', 'native_language', 'audio_paths', 'audio_submitted_at',
        'quiz_questions', 'quiz_answers', 'quiz_started_at', 'quiz_completed_at',
        'quiz_score', 'english_level', 'native_level', 'status',
    ];

    protected function casts(): array
    {
        return [
            'audio_paths' => 'array', 'quiz_questions' => 'array', 'quiz_answers' => 'array',
            'audio_submitted_at' => 'datetime', 'quiz_started_at' => 'datetime',
            'quiz_completed_at' => 'datetime',
        ];
    }

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
