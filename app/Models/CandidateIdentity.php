<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateIdentity extends Model
{
    protected $fillable = ['candidate_profile_id', 'first_name_encrypted', 'last_name_encrypted', 'email_encrypted', 'phone_encrypted', 'address_encrypted'];
    protected $hidden = ['first_name_encrypted', 'last_name_encrypted', 'email_encrypted', 'phone_encrypted', 'address_encrypted'];
    public function candidateProfile(): BelongsTo { return $this->belongsTo(CandidateProfile::class); }
}
