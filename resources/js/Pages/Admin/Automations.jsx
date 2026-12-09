import { Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, BellRing, CalendarClock, Check, ChevronRight, Clock, Copy, Globe, Mail, TrendingUp } from 'lucide-react';
import { useState } from 'react';
import { Badge, Card, PageHeader, Select } from '@/Components/Admin/ui';
import AdminLayout from '@/Layouts/AdminLayout';

const GROUP_ICONS = { sales: TrendingUp, emails: Mail, alerts: BellRing, scheduled: CalendarClock, website: Globe };

const STATUS = {
    on: { label: 'On', color: 'green', dot: 'bg-emerald-500' },
    problem: { label: 'Needs attention', color: 'amber', dot: 'bg-amber-500' },
    off: { label: 'Off', color: 'gray', dot: 'bg-zinc-300' },
};

/** "5 minutes ago", "yesterday"… in plain words. */
function ago(iso) {
    const seconds = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
    const steps = [
        [60, 'second'],
        [60, 'minute'],
        [24, 'hour'],
        [30, 'day'],
        [12, 'month'],
    ];
    let value = seconds;
    for (const [size, unit] of steps) {
        if (Math.abs(value) < size) return unit === 'second' ? 'just now' : rtf.format(value, unit);
        value = Math.round(value / size);
    }
    return rtf.format(value, 'year');
}

function LastRun({ last }) {
    if (!last) return <span className="text-zinc-400">Hasn’t run yet</span>;
    return last.ok ? (
        <span className="text-zinc-500">
            Last ran {ago(last.at)}
            {last.note && <> · {last.note}</>}
        </span>
    ) : (
        <span className="text-red-600">
            Failed {ago(last.at)}
            {last.note && <>: {last.note}</>}
        </span>
    );
}

function CopyCommand({ command }) {
    const [copied, setCopied] = useState(false);
    const copy = () => {
        navigator.clipboard?.writeText(command).then(() => {
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        });
    };
    return (
        <div className="mt-3 flex items-stretch overflow-hidden rounded-xl border border-amber-200 bg-white">
            <code className="min-w-0 flex-1 overflow-x-auto px-3 py-2.5 font-mono text-xs whitespace-nowrap text-zinc-800">{command}</code>
            <button type="button" onClick={copy} className="flex shrink-0 items-center gap-1.5 border-l border-amber-200 px-3 text-sm font-medium text-zinc-700 transition hover:bg-amber-50 active:scale-95" aria-label="Copy the cron command">
                {copied ? <Check size={16} className="text-emerald-600" /> : <Copy size={16} />}
                <span className="max-sm:sr-only">{copied ? 'Copied' : 'Copy'}</span>
            </button>
        </div>
    );
}

/** The cron job that runs scheduled tasks: a calm line when it works, clear steps when it doesn't. */
function SchedulerStatus({ scheduler, needed }) {
    if (scheduler.state === 'running') {
        return (
            <p className="mb-6 flex items-center gap-2 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                <Clock size={16} className="shrink-0" />
                Scheduled tasks are running. Last check-in {ago(scheduler.last)}.
            </p>
        );
    }
    if (!needed) return null;

    return (
        <div className="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:p-5" role="status">
            <div className="flex gap-3">
                <AlertTriangle size={20} className="mt-0.5 shrink-0 text-amber-600" />
                <div className="min-w-0 flex-1">
                    <h2 className="font-semibold text-amber-900">{scheduler.state === 'stopped' ? 'Scheduled tasks have stopped' : 'Scheduled tasks aren’t running yet'}</h2>
                    <p className="mt-1 text-sm text-amber-900/80">
                        {scheduler.state === 'stopped' ? `They last ran ${ago(scheduler.last)}. ` : ''}
                        Your hosting needs a “cron job” that runs every minute. In cPanel, open <strong>Cron Jobs</strong>, choose <strong>Once Per Minute</strong> and paste this command:
                    </p>
                    <CopyCommand command={scheduler.cron} />
                    <p className="mt-2 text-xs text-amber-900/70">If your host uses a different PHP command (for example /usr/local/bin/php), use that in place of “php”. This page turns green within a minute once it works.</p>
                </div>
            </div>
        </div>
    );
}

/** Order emails switched on but the website can't send email yet. */
function MailStatus() {
    return (
        <div className="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:p-5" role="status">
            <div className="flex gap-3">
                <AlertTriangle size={20} className="mt-0.5 shrink-0 text-amber-600" />
                <div className="min-w-0 flex-1">
                    <h2 className="font-semibold text-amber-900">Emails aren’t being delivered yet</h2>
                    <p className="mt-1 text-sm text-amber-900/80">Your order emails are switched on, but email sending is off, so neither you nor your customers receive them. Connect your email account (SMTP or PHP mail), then send yourself a test email.</p>
                    <Link href="/admin/settings?tab=email" className="mt-3 inline-flex h-10 items-center gap-1.5 rounded-xl bg-zinc-900 px-4 text-sm font-semibold text-white transition hover:bg-zinc-800 active:scale-95">
                        <Mail size={16} /> Set up email
                    </Link>
                </div>
            </div>
        </div>
    );
}

/** Big, thumb-friendly switch that saves straight away. */
function Switch({ checked, onChange, label, disabled }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={`relative inline-flex h-7 w-12 shrink-0 items-center rounded-full transition-colors duration-200 focus-visible:ring-2 focus-visible:ring-zinc-900/30 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 ${checked ? 'bg-emerald-600' : 'bg-zinc-300'}`}
        >
            <span className={`absolute left-0.5 h-6 w-6 rounded-full bg-white shadow transition-transform duration-200 ease-[cubic-bezier(.34,1.4,.64,1)] ${checked ? 'translate-x-5' : ''}`} />
        </button>
    );
}

const DAYS = [1, 2, 3, 5, 7, 10, 14].map((d) => ({ value: d, label: `${d} ${d === 1 ? 'day' : 'days'} after it’s completed` }));

/** A sales automation: switched on and set up right here (each change saves on its own). */
function SalesRow({ item, coupons }) {
    const [enabled, setEnabled] = useState(item.enabled);
    const [saving, setSaving] = useState(false);
    const st = STATUS[item.status];
    const save = (data) => {
        setSaving(true);
        router.put(`/admin/automations/${item.setting}`, { enabled, ...item.options, ...data }, { preserveScroll: true, onFinish: () => setSaving(false), onError: () => setEnabled(item.enabled) });
    };
    const toggle = (on) => {
        setEnabled(on);
        save({ enabled: on });
    };

    return (
        <li className="px-4 py-4 sm:px-5">
            <div className="flex items-start gap-3">
                <span className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${st.dot}`} aria-hidden />
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span className="text-[15px] font-semibold text-zinc-900 sm:text-sm">{item.title}</span>
                        <Badge color={st.color}>{st.label}</Badge>
                    </div>
                    <p className="mt-1 text-[13px] leading-snug text-zinc-500">{item.when}</p>
                    {item.note && <p className={`mt-1 text-[13px] leading-snug ${item.status === 'problem' ? 'font-medium text-amber-700' : 'text-zinc-600'}`}>{item.note}</p>}
                    {item.stats && <p className="mt-1.5 inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-800"><TrendingUp size={13} /> {item.stats}</p>}
                    {enabled && item.status !== 'off' && (
                        <p className="mt-1 text-xs">
                            <LastRun last={item.last} />
                        </p>
                    )}

                    {enabled && item.available && item.setting === 'review_requests' && (
                        <div className="mt-3 max-w-xs">
                            <Select label="When to ask" value={item.options.review_request_days} options={DAYS} onChange={(e) => save({ review_request_days: Number(e.target.value) })} disabled={saving} />
                        </div>
                    )}
                    {enabled && item.available && item.setting === 'cart_recovery' && (
                        <div className="mt-3 space-y-2">
                            <div className="max-w-sm">
                                <Select
                                    label="Discount code in the last reminder"
                                    help={coupons.length ? 'A small discount often wins back customers who were unsure.' : 'Create a code in Coupons to offer one here.'}
                                    value={item.options.cart_recovery_coupon_id ?? ''}
                                    options={[{ value: '', label: 'No discount code' }, ...coupons.map((c) => ({ value: c.id, label: c.label }))]}
                                    onChange={(e) => save({ cart_recovery_coupon_id: e.target.value ? Number(e.target.value) : null })}
                                    disabled={saving}
                                />
                            </div>
                            <Link href="/admin/abandoned-checkouts" className="inline-flex items-center gap-1 text-sm font-semibold text-zinc-900 underline-offset-2 hover:underline">
                                See unfinished checkouts <ArrowRight size={15} />
                            </Link>
                        </div>
                    )}
                </div>
                <Switch checked={enabled} onChange={toggle} label={`${item.title}: ${enabled ? 'on' : 'off'}`} disabled={saving || (!item.available && !enabled)} />
            </div>
        </li>
    );
}

export default function Automations({ groups, scheduler, mailDelivers, coupons = [] }) {
    const items = groups.flatMap((g) => g.items);
    const count = (status) => items.filter((i) => i.status === status).length;
    const needed = items.some((i) => i.scheduled && i.status !== 'off');
    const emailsWaiting = !mailDelivers && items.some((i) => (i.key.startsWith('email.') || i.setting) && i.status !== 'off');
    const summary = [
        [count('on'), 'on', 'green'],
        [count('problem'), 'need attention', 'amber'],
        [count('off'), 'off', 'gray'],
    ].filter(([n]) => n > 0);

    return (
        <AdminLayout title="Automations">
            <PageHeader title="Automations" description="Everything your website does by itself to win sales and keep you posted. Switch the sales boosters on here; tap any other row to change it." />

            {emailsWaiting && <MailStatus />}
            <SchedulerStatus scheduler={scheduler} needed={needed} />

            <div className="mb-5 flex flex-wrap gap-2" aria-label="Summary">
                {summary.map(([n, label, color]) => (
                    <Badge key={label} color={color}>
                        {n} {label}
                    </Badge>
                ))}
            </div>

            <div className="space-y-6">
                {groups.map((group) => {
                    const Icon = GROUP_ICONS[group.key] ?? CalendarClock;
                    return (
                        <Card key={group.key} padded={false} title={<span className="flex items-center gap-2"><Icon size={17} className="text-zinc-500" />{group.title}</span>}>
                            <ul className="divide-y divide-zinc-100">
                                {group.items.map((item) => {
                                    if (item.setting) return <SalesRow key={item.key} item={item} coupons={coupons} />;
                                    const st = STATUS[item.status];
                                    return (
                                        <li key={item.key}>
                                            <Link href={item.link} className="flex items-start gap-3 px-4 py-4 transition hover:bg-zinc-50 active:bg-zinc-100 sm:px-5">
                                                <span className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${st.dot}`} aria-hidden />
                                                <span className="min-w-0 flex-1">
                                                    <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                        <span className="text-[15px] font-medium text-zinc-900 sm:text-sm">{item.title}</span>
                                                        <Badge color={st.color}>{st.label}</Badge>
                                                    </span>
                                                    <span className="mt-1 block text-[13px] leading-snug text-zinc-500">{item.when}</span>
                                                    {item.note && <span className={`mt-1 block text-[13px] leading-snug ${item.status === 'problem' ? 'font-medium text-amber-700' : 'text-zinc-600'}`}>{item.note}</span>}
                                                    {item.tracked && item.status !== 'off' && (
                                                        <span className="mt-1 block text-xs">
                                                            <LastRun last={item.last} />
                                                        </span>
                                                    )}
                                                </span>
                                                <ChevronRight size={18} className="mt-0.5 shrink-0 text-zinc-300" aria-hidden />
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        </Card>
                    );
                })}
            </div>
        </AdminLayout>
    );
}
