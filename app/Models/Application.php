<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Application extends Model
{
    protected $fillable = ['job_offer_id','candidate_profile_id','status','submitted_at','withdrawn_at'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function jobOffer(): BelongsTo { return $this->belongsTo(JobOffer::class); }
    public function candidateProfile(): BelongsTo { return $this->belongsTo(CandidateProfile::class); }
    public function events(): HasMany { return $this->hasMany(ApplicationEvent::class); }
    public function cvPublications(): HasMany { return $this->hasMany(CandidateCvPublication::class); }
    public function scorecard(): HasOne { return $this->hasOne(ApplicationScorecard::class); }
}
