<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobOffer extends Model
{
    protected $fillable = ['company_id', 'created_by', 'title', 'slug', 'description', 'contract_type', 'workplace_type', 'country_code', 'city', 'status', 'published_at', 'expires_at'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function requirements(): HasMany { return $this->hasMany(JobRequirement::class); }
}
