<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CandidateNotification extends Model
{
    protected $fillable = ['candidate_profile_id', 'type', 'title', 'body', 'data', 'read_at'];
    protected function casts(): array { return ['data' => 'array', 'read_at' => 'datetime']; }
}
