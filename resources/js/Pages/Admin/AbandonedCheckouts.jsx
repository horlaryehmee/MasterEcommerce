import { Link, router } from '@inertiajs/react';
import { Check, Copy, Mail, ShoppingCart, Undo2, X } from 'lucide-react';
import { useState } from 'react';
import { WhatsAppIcon } from '@/Components/Icons';
import { AdminEmpty, AdminPagination, Badge, Card, FilterChips, PageHeader } from '@/Components/Admin/ui';
import AdminLayout from '@/Layouts/AdminLayout';

/** "5 minutes ago", "yesterday"… */
function ago(iso) {
    const seconds = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
    let value = seconds;
    for (const [size, unit] of [
        [60, 'second'],
        [60, 'minute'],
        [24, 'hour'],
        [30, 'day'],
        [12, 'month'],
    ]) {
        if (Math.abs(value) < size) return unit === 'second' ? 'just now' : rtf.format(value, unit);
        value = Math.round(value / size);
    }
    return rtf.format(value, 'year');
}

function CopyLink({ url }) {
    const [copied, setCopied] = useState(false);
    return (
        <button
            type="button"
            onClick={() => navigator.clipboard?.writeText(url).then(() => (setCopied(true), setTimeout(() => setCopied(false), 2000)))}
            className="inline-flex h-10 items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 text-sm font-medium text-zinc-700 transition hover:border-zinc-300 active:scale-95"
        >
            {copied ? <Check size={16} className="text-emerald-600" /> : <Copy size={16} />} {copied ? 'Copied' : 'Copy link'}
        </button>
    );
}

function Reminders({ checkout }) {
    if (!checkout.email) return <span className="text-zinc-400">No email given: message them on WhatsApp</span>;
    if (checkout.reminders === 0) return <span className="text-zinc-500">Reminder email not sent yet</span>;
    return (
        <span className="inline-flex items-center gap-1 text-zinc-500">
            <Mail size={13} /> {checkout.reminders === 1 ? '1 reminder sent' : '2 reminders sent'}
        </span>
    );
}

/** Customers who started checking out but didn't finish: reach them on WhatsApp in one tap. */
export default function AbandonedCheckouts({ status, enabled, counts, checkouts }) {
    const filter = (key) => router.get('/admin/abandoned-checkouts', key === 'open' ? {} : { status: key }, { preserveScroll: true, preserveState: true });
    const tabs = [
        ['open', 'Not finished', counts.open],
        ['recovered', 'Recovered', counts.recovered],
        ['dismissed', 'Dismissed'],
        ['all', 'All'],
    ];

    return (
        <AdminLayout title="Abandoned checkouts">
            <PageHeader
                title="Abandoned checkouts"
                description="Customers who started checking out but didn’t finish. A quick, friendly message often wins the sale back."
                back={{ href: '/admin/automations', label: 'Automations' }}
            />

            {!enabled && (
                <p className="mb-5 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Abandoned checkout recovery is off, so new checkouts aren’t being saved.{' '}
                    <Link href="/admin/automations" className="font-semibold underline underline-offset-2">
                        Switch it on in Automations
                    </Link>
                </p>
            )}

            <div className="mb-4">
                <FilterChips label="Filter checkouts" value={status} onChange={filter} options={tabs} />
            </div>

            <Card padded={false}>
                {checkouts.data.length === 0 ? (
                    <AdminEmpty
                        icon={ShoppingCart}
                        title={status === 'recovered' ? 'No recovered checkouts yet' : 'Nothing here'}
                        message={status === 'open' ? 'When a customer leaves the checkout without ordering, they’ll appear here (after an hour).' : 'Checkouts will appear here as customers use your shop.'}
                    />
                ) : (
                    <ul className="divide-y divide-zinc-100">
                        {checkouts.data.map((c) => (
                            <li key={c.id} className="px-4 py-4 sm:px-5">
                                <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                                    <div className="min-w-0">
                                        <p className="flex flex-wrap items-center gap-2 text-[15px] font-semibold text-zinc-900 sm:text-sm">
                                            {c.name || 'No name given'}
                                            {c.status === 'recovered' && <Badge color="green">Recovered{c.order ? ` · #${c.order.number}` : ''}</Badge>}
                                            {c.status === 'dismissed' && <Badge>Dismissed</Badge>}
                                        </p>
                                        <p className="mt-0.5 text-[13px] break-all text-zinc-500">{[c.phone, c.email].filter(Boolean).join(' · ')}</p>
                                    </div>
                                    <div className="text-right">
                                        <p className="text-[15px] font-semibold text-zinc-900 sm:text-sm">{c.subtotal}</p>
                                        <p className="text-xs text-zinc-500">{ago(c.active_at)}</p>
                                    </div>
                                </div>

                                <p className="mt-2 text-[13px] leading-snug text-zinc-700">
                                    {c.items.map((i) => `${i.quantity} × ${i.name}${i.variant ? ` (${i.variant})` : ''}`).join(', ')}
                                </p>
                                {c.status === 'open' && (
                                    <p className="mt-1 text-xs">
                                        <Reminders checkout={c} />
                                    </p>
                                )}

                                {c.status === 'open' && (
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        {c.whatsapp && (
                                            <a href={c.whatsapp} target="_blank" rel="noopener noreferrer" className="btn-whatsapp h-10 px-4 text-sm">
                                                <WhatsAppIcon size={17} /> Message on WhatsApp
                                            </a>
                                        )}
                                        {c.link && <CopyLink url={c.link} />}
                                        <button
                                            type="button"
                                            onClick={() => router.patch(`/admin/abandoned-checkouts/${c.id}`, {}, { preserveScroll: true })}
                                            className="inline-flex h-10 items-center gap-1.5 rounded-xl px-3 text-sm font-medium text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 active:scale-95"
                                        >
                                            <X size={16} /> Dismiss
                                        </button>
                                    </div>
                                )}
                                {c.status === 'recovered' && c.order && (
                                    <Link href={c.order.url} className="mt-2 inline-block text-sm font-semibold text-zinc-900 underline-offset-2 hover:underline">
                                        View order #{c.order.number} →
                                    </Link>
                                )}
                                {c.status === 'dismissed' && (
                                    <button type="button" onClick={() => router.patch(`/admin/abandoned-checkouts/${c.id}`, {}, { preserveScroll: true })} className="mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-zinc-600 hover:text-zinc-900">
                                        <Undo2 size={15} /> Move back to the list
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <AdminPagination paginator={checkouts} />
            </Card>
        </AdminLayout>
    );
}
