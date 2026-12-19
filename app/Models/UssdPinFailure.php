<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UssdPinFailure extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'phone_number',
        'attempted_at',
    ];

    protected $casts = [
        'attempted_at' => 'datetime',
    ];

    /**
     * Count failures for a phone in a rolling window.
     */
    public static function countRecent(string $phone, int $minutes = 60): int
    {
        return static::where('phone_number', $phone)
            ->where('attempted_at', '>=', now()->subMinutes($minutes))
            ->count();
    }

    /**
     * Prune failures older than the window (called by a scheduled command).
     */
    public static function prune(int $minutes = 60): int
    {
        return static::where('attempted_at', '<', now()->subMinutes($minutes))->delete();
    }
}
