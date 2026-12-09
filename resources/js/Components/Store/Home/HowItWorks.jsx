import { usePage } from '@inertiajs/react';
import { Download, Lock, MousePointerClick } from 'lucide-react';
import Reveal from '../Reveal';

const STEPS = [
    { icon: MousePointerClick, title: 'Choose', text: 'Find what you need and add it to your cart. No account needed.' },
    { icon: Lock, title: 'Pay securely', text: 'Check out in a minute. Your payment details stay private.' },
    { icon: Download, title: 'Download instantly', text: 'Your files open straight after payment, on your order page and by email.' },
];

/**
 * Pixel template (digital products): Choose → Pay → Download. Only while online
 * ordering is on, since that's what makes instant downloads possible.
 */
export default function HowItWorks() {
    const { store } = usePage().props;
    if (!store?.shop_enabled) return null;

    return (
        <section className="py-12 sm:py-20" aria-labelledby="how-it-works">
            <div className="container-page">
                <div className="relative overflow-hidden rounded-[2rem] bg-brand px-5 py-10 text-on-brand sm:px-10 sm:py-14">
                    {/* Soft glow and a dotted grid: a little texture without an image. */}
                    <div className="pointer-events-none absolute -top-24 -right-20 h-72 w-72 rounded-full bg-accent/40 blur-3xl" aria-hidden />
                    <div className="pointer-events-none absolute inset-0 [background-image:radial-gradient(currentColor_1px,transparent_1px)] [background-size:22px_22px] opacity-[0.07]" aria-hidden />
                    <Reveal className="relative max-w-xl">
                        <p className="text-xs font-semibold tracking-[0.2em] uppercase opacity-70">How it works</p>
                        <h2 id="how-it-works" className="mt-2 text-[1.75rem] leading-tight font-bold tracking-tight text-balance sm:text-4xl">
                            From checkout to download in under a minute
                        </h2>
                    </Reveal>
                    <ol className="relative mt-8 grid gap-3 sm:mt-10 sm:grid-cols-3 sm:gap-5">
                        {STEPS.map((s, i) => (
                            <Reveal as="li" key={s.title} delay={i * 90} className="rounded-2xl bg-white/10 p-5 ring-1 ring-white/15 backdrop-blur-sm ring-inset">
                                <div className="flex items-center justify-between">
                                    <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-white text-brand">
                                        <s.icon size={20} />
                                    </span>
                                    <span className="font-heading text-3xl font-bold opacity-25">0{i + 1}</span>
                                </div>
                                <h3 className="mt-4 text-lg font-semibold">{s.title}</h3>
                                <p className="mt-1 text-sm leading-relaxed opacity-80">{s.text}</p>
                            </Reveal>
                        ))}
                    </ol>
                </div>
            </div>
        </section>
    );
}
