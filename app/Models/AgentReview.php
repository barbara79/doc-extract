<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentReview extends Model
{
    protected $fillable = [
        'extraction_id', 'status', 'verdict', 'summary', 'suggested_changes', 'steps',
        'input_tokens', 'output_tokens', 'cost_usd', 'latency_ms',
    ];

    protected $casts = [
        'suggested_changes' => 'array',
        'steps' => 'array',
    ];

    public function extraction(): BelongsTo
    {
        return $this->belongsTo(Extraction::class);
    }
}
