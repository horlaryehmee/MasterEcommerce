<?php

namespace App\Mail\Concerns;

use App\Models\BusinessSetting;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

/** Sent in the store's name; replies go to the business email. */
trait StoreEnvelope
{
    protected function storeEnvelope(string $subject): Envelope
    {
        $s = BusinessSetting::current();

        return new Envelope(
            from: new Address(config('mail.from.address'), $s->business_name),
            subject: $subject,
            replyTo: filled($s->email) ? [new Address($s->email, $s->business_name)] : [],
        );
    }
}
