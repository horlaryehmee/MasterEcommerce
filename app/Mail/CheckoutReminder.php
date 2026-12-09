<?php

namespace App\Mail;

use App\Mail\Concerns\BrandedEmail;
use App\Mail\Concerns\StoreEnvelope;
use App\Models\AbandonedCheckout;
use App\Models\Coupon;
use App\Models\EmailOptOut;
use App\Support\EmailImage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "You left something in your cart": the first reminder is a friendly nudge,
 * the second (a day later) can include a discount code. The button refills the
 * cart and opens the checkout with the customer's details.
 */
class CheckoutReminder extends Mailable
{
    use BrandedEmail, Queueable, SerializesModels, StoreEnvelope;

    public function __construct(public AbandonedCheckout $checkout, public int $step = 1, public ?Coupon $coupon = null) {}

    public function envelope(): Envelope
    {
        $store = \App\Models\BusinessSetting::current()->business_name;

        return $this->storeEnvelope(match (true) {
            $this->coupon !== null => 'A little something to help you decide — '.$this->offer(),
            $this->step > 1 => "Your cart at {$store} is still waiting",
            default => 'You left something in your cart',
        });
    }

    public function content(): Content
    {

        return new Content(view: 'mail.checkout-reminder', text: 'mail.checkout-reminder-text', with: [
            'brand' => $this->brand(),
            'name' => \Illuminate\Support\Str::of((string) $this->checkout->customer_name)->before(' ')->value(),
            'items' => collect($this->checkout->items)->map(fn ($i) => $i + ['email_image' => EmailImage::url($i['image_path'] ?? null, 72)])->all(),
            'subtotal' => $this->checkout->money($this->checkout->subtotal),
            'url' => $this->checkout->recoveryUrl($this->coupon?->code),
            'deal' => $this->coupon ? ['code' => $this->coupon->code, 'offer' => $this->offer(), 'ends' => $this->coupon->expires_on?->format('j M')] : null,
            'step' => $this->step,
            'unsubscribe' => EmailOptOut::link($this->checkout->customer_email),
        ]);
    }

    protected function offer(): string
    {
        return $this->coupon?->offerLabel() ?? '';
    }
}
