<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationScorecard extends Model
{
    protected $fillable = ['application_id', 'score', 'breakdown', 'algorithm_version', 'calculated_at'];

    protected function casts(): array
    {
        return ['breakdown' => 'array', 'calculated_at' => 'datetime'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
