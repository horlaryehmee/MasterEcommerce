import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Check, Download, Loader2, ShoppingBag, SlidersHorizontal } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useAddToCart } from '@/lib/cart';
import Img from './Img';
import Reveal from './Reveal';
import { RatingLine } from './Stars';

const AVAILABILITY_STYLES = {
    in_stock: 'bg-emerald-500',
    limited: 'bg-amber-500',
    on_request: 'bg-sky-500',
    pre_order: 'bg-violet-500',
    out_of_stock: 'bg-stone-400',
    digital: 'bg-brand',
};

export function AvailabilityLabel({ value, label, className = '' }) {
    if (!label) return null;
    return (
        <span className={`inline-flex items-center gap-1.5 text-xs font-medium text-stone-600 ${className}`}>
            <span className={`h-1.5 w-1.5 rounded-full ${AVAILABILITY_STYLES[value] || 'bg-stone-400'}`} aria-hidden />
            {label}
        </span>
    );
}

/** `from`: variations have different prices, so this is the lowest ("From ₦5,000"). */
export function PriceTag({ price, compareAt, from = false, size = 'md' }) {
    const big = size === 'lg';
    return (
        <div className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
            {from && <span className={`font-medium text-stone-500 ${big ? 'text-base' : 'text-xs sm:text-[13px]'}`}>From</span>}
            <span className={`font-bold text-stone-900 ${big ? 'text-3xl tracking-tight' : 'text-[15px] sm:text-base'}`}>{price}</span>
            {compareAt && (
                <span className={`text-stone-400 line-through ${big ? 'text-lg' : 'text-xs sm:text-sm'}`}>
                    <span className="sr-only">Previous price: </span>
                    {compareAt}
                </span>
            )}
        </div>
    );
}


/**
 * Shared quick-add state: busy while posting, then a short "Added" tick.
 * Products with options (size, colour…) open the product page instead, where they're chosen.
 */
function useQuickAdd(product) {
    const { add, busy } = useAddToCart();
    const [done, setDone] = useState(false);
    const choose = !!product.has_variants;

    useEffect(() => {
        if (!done) return;
        const t = setTimeout(() => setDone(false), 1500);
        return () => clearTimeout(t);
    }, [done]);

    return {
        busy: !!busy,
        done,
        choose,
        label: done ? 'Added' : choose ? 'Choose options' : 'Add to cart',
        props: {
            type: 'button',
            onClick: () => (choose ? router.visit(product.url) : add(product.id, { onSuccess: () => setDone(true) })),
            disabled: !!busy,
            'aria-label': choose ? `Choose options for ${product.name}` : `Add ${product.name} to cart`,
        },
    };
}

function BagIcon({ busy, done, choose = false, size = 18 }) {
    if (busy) return <Loader2 size={size} className="animate-spin" />;
    if (done) return <Check size={size} strokeWidth={2.5} />;
    return choose ? <SlidersHorizontal size={size} /> : <ShoppingBag size={size} />;
}

// Class names are written out in full (no string building) so Tailwind can find them.

/** Modern: on the image. A round bag button on touch screens; a bar that slides up on hover elsewhere. */
function OverlayButton({ product, forceVisible = false }) {
    const q = useQuickAdd(product);
    return (
        <button
            {...q.props}
            className={`absolute right-2.5 bottom-2.5 z-10 flex h-10 min-w-10 items-center justify-center gap-2 rounded-full px-2.5 shadow-lg shadow-stone-900/15 backdrop-blur-md transition duration-300 ease-[cubic-bezier(.22,.61,.36,1)] active:scale-90 disabled:cursor-wait sm:right-3 sm:bottom-3 [@media(hover:hover)]:left-3 [@media(hover:hover)]:h-11 [@media(hover:hover)]:translate-y-3 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-hover:translate-y-0 [@media(hover:hover)]:group-hover:opacity-100 [@media(hover:hover)]:focus-visible:translate-y-0 [@media(hover:hover)]:focus-visible:opacity-100 ${
                q.done ? 'bg-emerald-600 text-white' : 'bg-white/95 text-stone-900 hover:bg-brand hover:text-on-brand'
            } ${q.done || forceVisible ? '[@media(hover:hover)]:translate-y-0! [@media(hover:hover)]:opacity-100!' : ''}`}
        >
            <span className="[@media(hover:hover)]:hidden">
                <BagIcon busy={q.busy} done={q.done} choose={q.choose} />
            </span>
            <span className="hidden items-center gap-2 text-sm font-semibold [@media(hover:hover)]:inline-flex">
                <BagIcon busy={q.busy} done={q.done} choose={q.choose} size={17} />
                {q.label}
            </span>
        </button>
    );
}

/** Classic: a full-width button under the details. */
function BlockButton({ product }) {
    const q = useQuickAdd(product);
    return (
        <button {...q.props} className={`relative z-10 mt-3 flex h-10 w-full items-center justify-center gap-2 rounded-full border text-[13px] font-semibold transition active:scale-[0.97] disabled:cursor-wait sm:h-11 sm:text-sm ${q.done ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-stone-900 text-stone-900 hover:bg-stone-900 hover:text-white'}`}>
            <BagIcon busy={q.busy} done={q.done} choose={q.choose} size={16} />
            {q.label}
        </button>
    );
}

/** Boxed: a round bag button beside the price. */
function IconButton({ product }) {
    const q = useQuickAdd(product);
    return (
        <button {...q.props} className={`relative z-10 flex h-10 w-10 shrink-0 items-center justify-center rounded-full transition active:scale-90 disabled:cursor-wait ${q.done ? 'bg-emerald-600 text-white' : 'bg-brand text-on-brand hover:opacity-90'}`}>
            <BagIcon busy={q.busy} done={q.done} choose={q.choose} size={17} />
        </button>
    );
}

function Badges({ product }) {
    return (
        <div className="pointer-events-none absolute top-2.5 left-2.5 flex flex-wrap items-start gap-1.5 sm:top-3 sm:left-3">
            {product.discount_percent > 0 && <span className="rounded-full bg-accent px-2.5 py-1 text-[11px] leading-none font-bold text-on-accent">-{product.discount_percent}%</span>}
            {/* At most two badges: discount, then "New" or "Featured". */}
            {product.is_new_arrival ? (
                <span className="rounded-full bg-white/90 px-2.5 py-1 text-[11px] leading-none font-semibold text-stone-900 backdrop-blur">New</span>
            ) : (
                product.is_featured && <span className="rounded-full bg-brand px-2.5 py-1 text-[11px] leading-none font-semibold text-on-brand">Featured</span>
            )}
        </div>
    );
}

function Picture({ product, eager, soldOut, className }) {
    return (
        <Img
            image={product.image}
            eager={eager}
            sizes="(min-width: 1280px) 300px, (min-width: 1024px) 25vw, (min-width: 768px) 33vw, 50vw"
            className={`h-full w-full object-cover transition-transform duration-700 ease-[cubic-bezier(.22,.61,.36,1)] group-hover:scale-[1.06] ${soldOut ? 'opacity-50 grayscale' : ''} ${className || ''}`}
        />
    );
}

/** Product name. Its link covers the whole card (after:inset-0); buttons sit above it with z-10. */
function Title({ product, rounded = 'after:rounded-3xl', className = '' }) {
    return (
        <>
            <h3 className={`line-clamp-2 text-sm leading-snug font-medium text-stone-800 sm:text-[15px] ${className}`}>
                <Link href={product.url} prefetch="hover" className={`card-link underline-offset-4 after:absolute after:inset-0 ${rounded} group-hover:text-stone-950 group-hover:underline focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-accent focus-visible:after:ring-offset-4`}>
                    {product.name}
                </Link>
            </h3>
            <RatingLine rating={product.rating} className="mt-1" />
        </>
    );
}

function Category({ product }) {
    return product.category ? <p className="text-[11px] font-medium tracking-wider text-stone-500 uppercase">{product.category}</p> : null;
}

function SoldOutChip() {
    return <span className="pointer-events-none absolute right-2.5 bottom-2.5 left-2.5 rounded-full bg-white/95 py-2 text-center text-xs font-semibold text-stone-700 backdrop-blur sm:right-3 sm:bottom-3 sm:left-3">Sold out</span>;
}

function ModernCard({ product, eager, quickAdd, soldOut, note, preview, frame }) {
    return (
        <article {...frame} className="group relative flex flex-col transition-transform duration-200 ease-out [@media(hover:none)]:active:scale-[0.98]">
            <div className="card-media relative aspect-square overflow-hidden rounded-3xl bg-stone-100 ring-1 ring-stone-900/5 ring-inset">
                <Picture product={product} eager={eager} soldOut={soldOut} />
                <Badges product={product} />
                {soldOut && <SoldOutChip />}
                {quickAdd && <OverlayButton product={product} forceVisible={preview} />}
            </div>
            <div className="mt-3 flex flex-1 flex-col px-1">
                <Category product={product} />
                <Title product={product} className="mt-1" />
                <div className="mt-1.5">
                    <PriceTag price={product.price} compareAt={product.compare_at_price} from={product.price_from} />
                </div>
                {note && <AvailabilityLabel value={product.is_digital ? 'digital' : product.availability} label={note} className="mt-1.5" />}
            </div>
        </article>
    );
}

function ClassicCard({ product, eager, quickAdd, soldOut, note, frame }) {
    return (
        <article {...frame} className="group relative flex flex-col transition-transform duration-200 ease-out [@media(hover:none)]:active:scale-[0.98]">
            <div className="card-media relative aspect-square overflow-hidden rounded-2xl bg-stone-100">
                <Picture product={product} eager={eager} soldOut={soldOut} />
                <Badges product={product} />
            </div>
            <div className="mt-3 flex flex-1 flex-col">
                <Category product={product} />
                <Title product={product} rounded="after:rounded-2xl" className="mt-1" />
                <div className="mt-1.5">
                    <PriceTag price={product.price} compareAt={product.compare_at_price} from={product.price_from} />
                </div>
                {(note || soldOut) && <AvailabilityLabel value={product.is_digital && !soldOut ? 'digital' : product.availability} label={soldOut ? 'Out of stock' : note} className="mt-1.5" />}
                <div className="mt-auto">
                    {quickAdd ? (
                        <BlockButton product={product} />
                    ) : (
                        // Not a link itself: the title's link already covers the card.
                        <span className="mt-3 flex h-10 w-full items-center justify-center gap-1.5 rounded-full border border-stone-300 text-[13px] font-semibold text-stone-700 transition-colors group-hover:border-stone-900 group-hover:text-stone-900 sm:h-11 sm:text-sm">
                            View details <ArrowRight size={15} />
                        </span>
                    )}
                </div>
            </div>
        </article>
    );
}

function BoxedCard({ product, eager, quickAdd, soldOut, note, frame }) {
    return (
        <article {...frame} className="card-box group relative flex flex-col rounded-3xl border border-stone-200 bg-white p-2 transition duration-300 hover:-translate-y-0.5 [@media(hover:none)]:active:scale-[0.98] hover:border-stone-300 hover:shadow-xl hover:shadow-stone-900/5 sm:p-2.5">
            <div className="card-media relative aspect-square overflow-hidden rounded-2xl bg-stone-100">
                <Picture product={product} eager={eager} soldOut={soldOut} />
                <Badges product={product} />
                {soldOut && <SoldOutChip />}
            </div>
            <div className="flex flex-1 flex-col px-1.5 pt-3 pb-1.5">
                <Category product={product} />
                <Title product={product} className="mt-1" />
                {note && <AvailabilityLabel value={product.is_digital ? 'digital' : product.availability} label={note} className="mt-1.5" />}
                <div className="mt-auto flex items-end justify-between gap-2 pt-3">
                    <PriceTag price={product.price} compareAt={product.compare_at_price} from={product.price_from} />
                    {quickAdd ? (
                        <IconButton product={product} />
                    ) : (
                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-stone-100 text-stone-700 transition-colors group-hover:bg-stone-900 group-hover:text-white" aria-hidden>
                            <ArrowRight size={17} />
                        </span>
                    )}
                </div>
            </div>
        </article>
    );
}

/** Portrait (Atelier): a full-width "Add to cart" bar that slides up over the photo on hover. */
function BarButton({ product, forceVisible = false }) {
    const q = useQuickAdd(product);
    return (
        <button
            {...q.props}
            className={`absolute inset-x-0 bottom-0 z-10 flex h-11 items-center justify-center gap-2 text-[13px] font-semibold tracking-wide uppercase transition duration-300 disabled:cursor-wait [@media(hover:hover)]:translate-y-full [@media(hover:hover)]:group-hover:translate-y-0 [@media(hover:hover)]:focus-visible:translate-y-0 ${
                q.done ? 'bg-emerald-600 text-white' : 'bg-white/95 text-stone-900 backdrop-blur hover:bg-brand hover:text-on-brand'
            } ${q.done || forceVisible ? '[@media(hover:hover)]:translate-y-0!' : ''} max-[639px]:right-2 max-[639px]:bottom-2 max-[639px]:left-auto max-[639px]:h-9 max-[639px]:w-9 max-[639px]:rounded-full max-[639px]:shadow-md`}
        >
            <BagIcon busy={q.busy} done={q.done} choose={q.choose} size={16} />
            <span className="hidden sm:inline">{q.label}</span>
        </button>
    );
}

/** Portrait: tall 3:4 photos, square corners, quiet text — lets clothing take the stage. */
function PortraitCard({ product, eager, quickAdd, soldOut, note, preview, frame }) {
    return (
        <article {...frame} className="group relative flex flex-col">
            <div className="card-media card-sharp relative aspect-[3/4] overflow-hidden bg-stone-100">
                <Picture product={product} eager={eager} soldOut={soldOut} />
                <Badges product={product} />
                {soldOut && <SoldOutChip />}
                {quickAdd && !soldOut && <BarButton product={product} forceVisible={preview} />}
            </div>
            <div className="mt-3 flex flex-1 flex-col">
                <Title product={product} rounded="after:rounded-none card-sharp" className="text-[13px] tracking-wide sm:text-sm" />
                <div className="mt-1">
                    <PriceTag price={product.price} compareAt={product.compare_at_price} from={product.price_from} />
                </div>
                {note && <AvailabilityLabel value={product.is_digital ? 'digital' : product.availability} label={note} className="mt-1" />}
            </div>
        </article>
    );
}

/** Soft (Glow): a rounded tinted card, centred text and a round add button. */
function SoftCard({ product, eager, quickAdd, soldOut, note, frame }) {
    return (
        <article {...frame} className="card-box group relative flex flex-col rounded-[1.75rem] bg-surface/70 p-2 text-center transition duration-300 hover:bg-surface sm:p-2.5">
            <div className="card-media relative aspect-square overflow-hidden rounded-[1.4rem] bg-white">
                <Picture product={product} eager={eager} soldOut={soldOut} />
                <Badges product={product} />
                {soldOut && <SoldOutChip />}
            </div>
            <div className="flex flex-1 flex-col items-center px-2 pt-3 pb-2">
                <Title product={product} rounded="after:rounded-[1.75rem]" />
                <div className="mt-1.5 flex justify-center">
                    <PriceTag price={product.price} compareAt={product.compare_at_price} from={product.price_from} />
                </div>
                {note && <AvailabilityLabel value={product.is_digital ? 'digital' : product.availability} label={note} className="mt-1.5" />}
                <div className="mt-auto pt-3">{quickAdd ? <IconButton product={product} /> : <span className="block h-10" aria-hidden />}</div>
            </div>
        </article>
    );
}

/** File formats on the cover ("PDF", "ZIP"): digital products only. */
function Formats({ product }) {
    if (!product.formats?.length) return null;
    return (
        <div className="pointer-events-none absolute right-2.5 bottom-2.5 flex flex-wrap justify-end gap-1">
            {product.formats.slice(0, 3).map((f) => (
                <span key={f} className="rounded-md bg-stone-950/75 px-1.5 py-0.5 font-mono text-[10px] leading-4 font-semibold tracking-wide text-white backdrop-blur">
                    {f}
                </span>
            ))}
        </div>
    );
}

/**
 * Digital (Pixel template): a landscape cover like a course or template preview,
 * file formats on the image, and "Instant download" under the price.
 */
function DigitalCard({ product, eager, quickAdd, soldOut, note, frame }) {
    return (
        <article {...frame} className="card-box group relative flex flex-col overflow-hidden rounded-2xl border border-stone-200 bg-white transition duration-300 hover:-translate-y-1 hover:border-stone-300 hover:shadow-xl hover:shadow-stone-900/10 [@media(hover:none)]:active:scale-[0.98]">
            <div className="card-media relative aspect-[4/3] overflow-hidden bg-surface">
                <Picture product={product} eager={eager} soldOut={soldOut} />
                <Badges product={product} />
                {soldOut ? <SoldOutChip /> : <Formats product={product} />}
            </div>
            <div className="flex flex-1 flex-col p-3 sm:p-4">
                <Category product={product} />
                <Title product={product} rounded="after:rounded-2xl" className="mt-1 font-semibold" />
                <div className="mt-auto flex items-end justify-between gap-2 pt-3">
                    <div className="min-w-0">
                        <PriceTag price={product.price} compareAt={product.compare_at_price} from={product.price_from} />
                        {product.is_digital ? (
                            <span className="mt-1 flex items-center gap-1 text-[11px] font-medium text-stone-500">
                                <Download size={12} className="shrink-0" /> Instant download
                            </span>
                        ) : (
                            note && <AvailabilityLabel value={product.is_digital ? 'digital' : product.availability} label={note} className="mt-1" />
                        )}
                    </div>
                    {quickAdd ? (
                        <IconButton product={product} />
                    ) : (
                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-stone-100 text-stone-700 transition-colors group-hover:bg-brand group-hover:text-on-brand" aria-hidden>
                            <ArrowRight size={17} />
                        </span>
                    )}
                </div>
            </div>
        </article>
    );
}

const CARDS = { modern: ModernCard, classic: ClassicCard, boxed: BoxedCard, portrait: PortraitCard, soft: SoftCard, digital: DigitalCard };

/**
 * Product card in the design chosen in Admin → Website Settings → Branding.
 * `variant`, `shape`, `corners`, `quickAdd` and `preview` (buttons always visible) are for the admin previews.
 */
export default function ProductCard({ product, eager = false, variant, shape, corners, quickAdd, preview = false }) {
    const { store } = usePage().props;
    const Card = CARDS[variant || store?.card_style] || ModernCard;
    // Image shape and corners chosen on top of the design ("auto" = as the design does it).
    const s = shape || store?.card_shape;
    const c = corners || store?.card_corners;
    const frame = { 'data-card-shape': s && s !== 'auto' ? s : undefined, 'data-card-corners': c && c !== 'auto' ? c : undefined };
    const soldOut = product.availability === 'out_of_stock';
    // Digital products: "Instant download" instead of a stock note.
    const note = soldOut ? null : product.is_digital ? 'Instant download' : product.availability !== 'in_stock' ? product.availability_label : null;
    const canQuickAdd = quickAdd ?? (!!store?.shop_enabled && !!product.purchasable);

    return <Card product={product} eager={eager} quickAdd={canQuickAdd} soldOut={soldOut} note={note} preview={preview} frame={frame} />;
}

export function ProductGrid({ products, eagerCount = 0 }) {
    return (
        <div className="grid grid-cols-2 gap-x-3 gap-y-8 sm:gap-x-6 sm:gap-y-10 md:grid-cols-3 lg:grid-cols-4">
            {products.map((p, i) => (
                <Reveal key={p.id} delay={(i % 4) * 70} className="flex flex-col [&>article]:flex-1">
                    <ProductCard product={p} eager={i < eagerCount} />
                </Reveal>
            ))}
        </div>
    );
}

/**
 * Phones: a swipeable row with the next card peeking in (snaps card by card).
 * Larger screens: the usual grid.
 */
export function ProductRail({ products, label }) {
    return (
        <div
            className="no-scrollbar -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-3 overflow-x-auto overscroll-x-contain px-4 pb-2 sm:mx-0 sm:grid sm:snap-none sm:grid-cols-3 sm:gap-x-6 sm:gap-y-10 sm:overflow-visible sm:px-0 sm:pb-0 lg:grid-cols-4"
            role="list"
            aria-label={label}
        >
            {products.map((p, i) => (
                <Reveal key={p.id} role="listitem" delay={(i % 4) * 70} className="flex w-[46%] shrink-0 snap-start flex-col sm:w-auto [&>article]:flex-1">
                    <ProductCard product={p} />
                </Reveal>
            ))}
        </div>
    );
}
