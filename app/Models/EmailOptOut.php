<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Customers who asked for no more reminder or review-request emails.
 * Order confirmations and updates still go out: those are about their order.
 */
class EmailOptOut extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    public static function has(?string $email): bool
    {
        return filled($email) && static::query()->where('email', mb_strtolower(trim($email)))->exists();
    }

    public static function add(string $email): void
    {
        static::query()->firstOrCreate(['email' => mb_strtolower(trim($email))]);
    }

    /** Signed, permanent link for the email footer: one tap, no login. */
    public static function link(string $email): string
    {
        return \Illuminate\Support\Facades\URL::signedRoute('emails.unsubscribe', ['email' => mb_strtolower(trim($email))]);
    }
}
