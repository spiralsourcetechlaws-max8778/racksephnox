<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UssdLog extends Model
{
    protected $fillable = [
        'session_id',
        'phone_number',
        'text_input',
        'response',
        'action',
        'flow',
        'duration_ms',
        'result',
        'error_code',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
