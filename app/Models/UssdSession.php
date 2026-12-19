<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UssdSession extends Model
{
    protected $fillable = [
        'session_id',
        'phone_number',
        'user_id',
        'flow',
        'state',
        'context',
        'phone_hash',
        'locked_until',
        'expires_at',
        'last_activity_at',
        'result',
    ];

    protected $casts = [
        'context'          => 'array',
        'locked_until'     => 'datetime',
        'expires_at'       => 'datetime',
        'last_activity_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * HMAC of phone number for session hijack guard.
     * Session IDs are public (sent over the AT wire); phone hashes are not.
     * If session_id matches but phone_hash does not, we have a hijack attempt.
     */
    public static function hashPhone(string $phone): string
    {
        return hash_hmac('sha256', $phone, (string) config('app.key'));
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function isLocked(): bool
    {
        return $this->locked_until && $this->locked_until->isFuture();
    }

    public function scopeActive($q)
    {
        return $q->whereNull('result')->where(function ($w) {
            $w->whereNull('expires_at')->orWhere('expires_at', '>', now());
        });
    }
}
