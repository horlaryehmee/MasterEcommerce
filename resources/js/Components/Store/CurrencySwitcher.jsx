import { router, usePage } from '@inertiajs/react';
import { Check, ChevronDown, Loader2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

function choose(code, setBusy) {
    router.post('/currency', { currency: code }, { preserveScroll: true, preserveState: false, onStart: () => setBusy(code), onFinish: () => setBusy(null) });
}

/**
 * Header pill: "₦ NGN ▾" with a small menu. Shown only when the shop offers a
 * second currency (Admin → Settings → Currency).
 */
export default function CurrencySwitcher({ className = '' }) {
    const currency = usePage().props.currency;
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(null);
    const ref = useRef(null);

    useEffect(() => {
        if (!open) return;
        const close = (e) => !ref.current?.contains(e.target) && setOpen(false);
        const esc = (e) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', esc);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', esc);
        };
    }, [open]);

    if (!currency) return null;
    const active = currency.options.find((o) => o.code === currency.active) ?? currency.options[0];

    return (
        <div ref={ref} className={`relative ${className}`}>
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                aria-haspopup="listbox"
                aria-expanded={open}
                aria-label={`Currency: ${active.name}. Change currency`}
                className="flex h-10 items-center gap-1 rounded-full px-2.5 text-sm font-semibold text-stone-700 transition hover:bg-stone-100 active:scale-95"
            >
                {busy ? <Loader2 size={15} className="animate-spin" /> : <span className="text-base leading-none">{active.symbol}</span>}
                <span className="hidden sm:inline">{active.code}</span>
                <ChevronDown size={14} className={`transition ${open ? 'rotate-180' : ''}`} />
            </button>
            {open && (
                <div role="listbox" aria-label="Currency" className="absolute right-0 z-50 mt-1.5 w-60 overflow-hidden rounded-2xl border border-stone-200 bg-white p-1.5 shadow-xl">
                    <p className="px-3 pt-1.5 pb-1 text-[11px] font-semibold tracking-wider text-stone-400 uppercase">Show prices in</p>
                    {currency.options.map((o) => {
                        const on = o.code === currency.active;
                        return (
                            <button
                                key={o.code}
                                type="button"
                                role="option"
                                aria-selected={on}
                                onClick={() => {
                                    setOpen(false);
                                    if (!on) choose(o.code, setBusy);
                                }}
                                className={`flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition ${on ? 'bg-stone-100' : 'hover:bg-stone-50'}`}
                            >
                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white text-base font-semibold text-stone-800 ring-1 ring-stone-200">{o.symbol}</span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-semibold text-stone-900">{o.code}</span>
                                    <span className="block text-xs text-stone-500">{o.name}</span>
                                </span>
                                {on && <Check size={16} className="text-stone-900" />}
                            </button>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

/** Phone menu: a full-width two-way toggle. */
export function CurrencyToggle() {
    const currency = usePage().props.currency;
    const [busy, setBusy] = useState(null);
    if (!currency) return null;

    return (
        <div className="mt-6">
            <p className="px-3 text-xs font-semibold tracking-wider text-stone-400 uppercase">Currency</p>
            <div role="radiogroup" aria-label="Currency" className="mt-2 grid grid-cols-2 gap-1 rounded-2xl bg-stone-100 p-1">
                {currency.options.map((o) => {
                    const on = o.code === currency.active;
                    return (
                        <button
                            key={o.code}
                            type="button"
                            role="radio"
                            aria-checked={on}
                            onClick={() => !on && choose(o.code, setBusy)}
                            className={`flex items-center justify-center gap-2 rounded-xl py-2.5 text-sm font-semibold transition active:scale-[0.98] ${on ? 'bg-white text-stone-900 shadow-sm' : 'text-stone-500'}`}
                        >
                            {busy === o.code ? <Loader2 size={15} className="animate-spin" /> : <span className="text-base leading-none">{o.symbol}</span>}
                            {o.code}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
