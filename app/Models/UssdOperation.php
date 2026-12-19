<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UssdOperation extends Model
{
    protected $fillable = [
        'idempotency_key',
        'session_id',
        'operation_type',
        'user_id',
        'amount',
        'result_payload',
        'status',
        'error_code',
    ];

    protected $casts = [
        'amount'         => 'float',
        'result_payload' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function completed(string $key): ?self
    {
        return static::where('idempotency_key', $key)
            ->where('status', 'completed')
            ->first();
    }

    public static function makeKey(string $sessionId, string $type, array $params = []): string
    {
        // Deterministic key — same session + same type + same essential params
        // produce the same key across retries. That's what makes it idempotent.
        $payload = $sessionId . '|' . $type . '|' . json_encode($params, JSON_UNESCAPED_SLASHES);
        return hash('sha256', $payload);
    }
}
