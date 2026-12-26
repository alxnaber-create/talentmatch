<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobRequirement extends Model
{
    protected $fillable = ['job_offer_id', 'category', 'name', 'importance', 'weight', 'minimum_level'];
    public function jobOffer(): BelongsTo { return $this->belongsTo(JobOffer::class); }
}
