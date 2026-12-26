<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateDocument extends Model
{
    protected $casts = ['processing_metadata' => 'array'];

    protected $fillable = [
        'candidate_profile_id', 'document_type', 'original_disk', 'original_path',
        'original_filename', 'mime_type', 'size_bytes', 'sha256', 'processing_status',
    ];

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
