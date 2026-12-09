<?php

namespace App\Services\Concerns;

use App\Models\Order;
use App\Models\Payment;
use App\Services\AdminAlerts;
use App\Services\OrderMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Shared by the online payment gateways (Paystack, Flutterwave): records a
 * transaction the gateway's API has confirmed, and marks the order paid only
 * when every detail matches what we asked for.
 */
trait SettlesPayments
{
    /** The gateway's name, for messages and logs. */
    abstract public function name(): string;

    /** 12345.6 / "12345.60" → 1234560 (kobo/cents), exactly — no floating-point rounding. */
    public static function toSubunit(string|int|float $amount): int
    {
        $text = is_string($amount) ? trim($amount) : number_format((float) $amount, 2, '.', '');
        if (! preg_match('/^(\d{1,15})(?:\.(\d{1,2})\d*)?$/', $text, $m)) {
            throw new RuntimeException('Invalid amount.');
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /**
     * Record a verified transaction. $data is normalised to:
     *  status (success|failed|abandoned|pending), reference, amount (subunit),
     *  currency, and optionally id, channel, gateway_response, domain (test|live).
     */
    protected function settle(Payment $payment, array $data): Payment
    {
        return DB::transaction(function () use ($payment, $data) {
            /** @var Payment $payment */
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'success') {
                return $payment;
            }
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);

            $status = (string) ($data['status'] ?? '');
            $paid = (int) ($data['amount'] ?? 0);
            $payment->forceFill([
                'gateway_id' => isset($data['id']) ? (string) $data['id'] : null,
                'channel' => isset($data['channel']) ? Str::limit((string) $data['channel'], 40, '') : null,
                'amount_paid' => $paid ?: null,
                'message' => Str::limit((string) ($data['gateway_response'] ?? ''), 250) ?: null,
                'verified_at' => now(),
            ]);

            if ($status !== 'success') {
                $payment->status = in_array($status, ['failed', 'abandoned'], true) ? $status : 'pending';
                $payment->save();

                return $payment;
            }

            $problems = array_filter([
                ($data['reference'] ?? null) !== $payment->reference ? 'reference' : null,
                $paid !== $payment->amount ? 'amount' : null,
                strtoupper((string) ($data['currency'] ?? '')) !== $payment->currency ? 'currency' : null,
                $payment->mode && isset($data['domain']) && $data['domain'] !== $payment->mode ? 'mode' : null,
            ]);

            if ($problems) {
                $payment->status = 'flagged';
                $payment->message = 'Mismatch: '.implode(', ', $problems).'. Not marked as paid; check in your '.$this->name().' dashboard.';
                $payment->save();
                Log::critical($this->name().' payment mismatch', ['order' => $order->number, 'reference' => $payment->reference, 'problems' => $problems, 'expected' => $payment->amount, 'paid' => $paid]);
                DB::afterCommit(fn () => app(AdminAlerts::class)->paymentFlagged($payment->setRelation('order', $order)));

                return $payment;
            }

            $payment->status = 'success';
            $payment->save();

            if ($order->payment_status !== 'paid') {
                $wasAwaiting = in_array($order->status, ['awaiting_payment', 'cancelled'], true);
                $order->payment_status = 'paid';
                $order->paid_at = now();
                // Now a real order to fulfil. (Even one auto-cancelled while unpaid: the money arrived.)
                if ($wasAwaiting) {
                    $order->status = 'pending';
                }
                $order->save();
                // First confirmation for the customer and the owner, now that it's paid.
                DB::afterCommit(function () use ($order, $wasAwaiting) {
                    if ($wasAwaiting) {
                        app(OrderMailer::class)->placed($order->load('items'));
                        app(AdminAlerts::class)->newOrder($order);
                    } else {
                        app(OrderMailer::class)->updated($order);
                    }
                });
            }

            return $payment;
        });
    }
}
