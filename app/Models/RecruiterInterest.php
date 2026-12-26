<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecruiterInterest extends Model
{
    public $timestamps = false;
    protected $fillable = ['application_id', 'company_id', 'recruiter_user_id', 'created_at'];
    protected function casts(): array { return ['created_at' => 'datetime']; }
}
