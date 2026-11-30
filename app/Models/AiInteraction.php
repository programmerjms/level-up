<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiInteraction extends Model
{
    protected $fillable = [
        'user_id', 'purpose', 'prompt_name', 'prompt_version', 'model', 'status',
        'stop_reason', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'latency_ms', 'error',
    ];
}
