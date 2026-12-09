<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCheckout;
use App\Models\BusinessSetting;
use App\Models\Coupon;
use App\Support\Automations;
use App\Support\MailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Automations: everything the website does by itself, at a glance. */
class AutomationController extends Controller
{
    /** Sales automations that are switched on and set up from this page. */
    public const SETTINGS = [
        'review_requests' => 'Review requests',
        'cart_recovery' => 'Abandoned checkout recovery',
        'payment_reminders' => 'Payment reminders',
    ];

    public function index(): Response
    {
        return Inertia::render('Admin/Automations', [
            'groups' => Automations::all(),
            'scheduler' => Automations::scheduler(),
            'mailDelivers' => MailSettings::status()['delivers'],
            // Codes that can be offered in the last cart reminder.
            'coupons' => Coupon::query()->latest()->get()
                ->filter(fn (Coupon $c) => in_array($c->status(), ['active', 'scheduled'], true))
                ->map(fn (Coupon $c) => ['id' => $c->id, 'label' => $c->code.' — '.$c->offerLabel()])
                ->values(),
        ]);
    }

    public function update(Request $request, string $setting): RedirectResponse
    {
        abort_unless(isset(self::SETTINGS[$setting]), 404);
        $request->merge(['enabled' => $request->boolean('enabled')]);

        $data = $request->validate(match ($setting) {
            'review_requests' => ['enabled' => ['boolean'], 'review_request_days' => ['sometimes', 'integer', 'min:1', 'max:30']],
            'cart_recovery' => ['enabled' => ['boolean'], 'cart_recovery_coupon_id' => ['sometimes', 'nullable', 'integer', Rule::exists('coupons', 'id')]],
            'payment_reminders' => ['enabled' => ['boolean']],
        }, [], ['review_request_days' => 'number of days', 'cart_recovery_coupon_id' => 'discount code']);

        $enabled = $data['enabled'];
        unset($data['enabled']);
        BusinessSetting::current()->update([$setting.'_enabled' => $enabled] + $data);

        return back()->with('success', self::SETTINGS[$setting].($enabled ? ' is on.' : ' is off.'));
    }

    /** Admin → Orders → Abandoned checkouts. */
    public function checkouts(Request $request): Response
    {
        $status = in_array($request->query('status'), ['open', 'recovered', 'dismissed', 'all'], true) ? $request->query('status') : 'open';
        $query = AbandonedCheckout::query()->with('order:id,number,token,total,currency')
            // "Not finished": only once the customer has had time to finish (still typing otherwise).
            ->when($status === 'open', fn ($q) => $q->abandoned())
            ->when(in_array($status, ['recovered', 'dismissed'], true), fn ($q) => $q->where('status', $status))
            ->latest('active_at');

        return Inertia::render('Admin/AbandonedCheckouts', [
            'status' => $status,
            'enabled' => (bool) BusinessSetting::current()->cart_recovery_enabled,
            'counts' => [
                'open' => AbandonedCheckout::query()->abandoned()->count(),
                'recovered' => AbandonedCheckout::query()->where('status', 'recovered')->count(),
            ],
            'checkouts' => $query->paginate(20)->withQueryString()->through(fn (AbandonedCheckout $c) => [
                'id' => $c->id,
                'name' => $c->customer_name,
                'phone' => $c->customer_phone,
                'email' => $c->customer_email,
                'items' => $c->items,
                'count' => $c->itemCount(),
                'subtotal' => $c->money($c->subtotal),
                'status' => $c->status,
                'reminders' => $c->reminders_sent,
                'active_at' => $c->active_at->toIso8601String(),
                'whatsapp' => $c->status === 'open' ? $c->whatsappUrl() : null,
                'link' => $c->status === 'open' ? $c->recoveryUrl() : null,
                'order' => $c->order ? ['number' => $c->order->number, 'url' => route('admin.orders.show', $c->order_id, false)] : null,
            ]),
        ]);
    }

    public function dismiss(AbandonedCheckout $checkout): RedirectResponse
    {
        abort_if($checkout->status === 'recovered', 404);
        $checkout->update(['status' => $checkout->status === 'dismissed' ? 'open' : 'dismissed']);

        return back()->with('success', $checkout->status === 'dismissed' ? 'Removed from the list. No more reminders will be sent.' : 'Moved back to the list.');
    }
}
