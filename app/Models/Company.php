<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    protected $fillable = ['name', 'slug', 'registration_number', 'website', 'country_code', 'status', 'created_by'];

    public function members(): HasMany { return $this->hasMany(CompanyMember::class); }
    public function offers(): HasMany { return $this->hasMany(JobOffer::class); }
    public function invitations(): HasMany { return $this->hasMany(CompanyInvitation::class); }
    public function subscription(): HasOne { return $this->hasOne(CompanySubscription::class); }
}
