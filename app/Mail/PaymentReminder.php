<?php

namespace App\Mail;

use App\Mail\Concerns\BrandedEmail;
use App\Mail\Concerns\StoreEnvelope;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** An online-payment order that wasn't paid: one reminder with a link to pay. */
class PaymentReminder extends Mailable
{
    use BrandedEmail, Queueable, SerializesModels, StoreEnvelope;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return $this->storeEnvelope("Complete your payment — order #{$this->order->number}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.payment-reminder', text: 'mail.payment-reminder-text', with: [
            'brand' => $this->brand(),
            'detail' => $this->order->loadMissing('items')->toDetail(),
            'items' => $this->emailItems($this->order),
            'orderUrl' => $this->order->url(),
            'hours' => Order::UNPAID_CANCEL_HOURS,
        ]);
    }
}
