<?php

namespace App\Mail;

use App\Mail\Concerns\BrandedEmail;
use App\Mail\Concerns\StoreEnvelope;
use App\Models\BusinessSetting;
use App\Models\EmailOptOut;
use App\Models\Order;
use App\Support\EmailImage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/**
 * "How was your order?" a few days after it was completed: each product with
 * five tappable stars. A star opens the review form with the rating, name and
 * email filled in, so the review counts as a verified purchase.
 */
class ReviewRequest extends Mailable
{
    use BrandedEmail, Queueable, SerializesModels, StoreEnvelope;

    /** Star links keep working this long. */
    public const LINK_DAYS = 60;

    /** @param \App\Models\Product[] $products */
    public function __construct(public Order $order, public array $products) {}

    public function envelope(): Envelope
    {
        $first = $this->products[0]->name ?? 'your order';

        return $this->storeEnvelope(count($this->products) === 1 ? "How do you like your {$first}?" : 'How was your order? Tell us in one tap');
    }

    public function content(): Content
    {
        $expires = now()->addDays(self::LINK_DAYS);

        return new Content(view: 'mail.review-request', text: 'mail.review-request-text', with: [
            'brand' => $this->brand(),
            'name' => \Illuminate\Support\Str::of($this->order->customer_name)->before(' ')->value() ?: $this->order->customer_name,
            'number' => $this->order->number,
            'rows' => collect($this->products)->map(fn ($p) => [
                'name' => $p->name,
                'image' => EmailImage::url($p->primaryImage?->path, 72),
                'stars' => collect([1, 2, 3, 4, 5])->mapWithKeys(fn ($r) => [$r => URL::temporarySignedRoute('reviews.start', $expires, [
                    'token' => $this->order->token, 'product' => $p->id, 'rating' => $r,
                ])])->all(),
            ])->all(),
            'unsubscribe' => EmailOptOut::link($this->order->customer_email),
            'settings' => BusinessSetting::current(),
        ]);
    }
}
