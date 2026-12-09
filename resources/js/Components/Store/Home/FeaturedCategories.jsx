import { Link } from '@inertiajs/react';
import { ArrowUpRight, ChevronLeft, ChevronRight } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import useTheme from '@/hooks/useTheme';
import CategoryCard from '../CategoryCard';
import Img from '../Img';
import Reveal from '../Reveal';
import SectionHeading from '../SectionHeading';

const sizes = '(min-width: 1024px) 25vw, (min-width: 768px) 33vw, 45vw';

/** Essential: square image cards (a swipeable row on phones). */
function Cards({ items }) {
    return (
        <>
            <div className="no-scrollbar flex snap-x snap-mandatory scroll-px-4 gap-3 overflow-x-auto overscroll-x-contain px-4 pb-2 sm:hidden">
                {items.map((c, i) => (
                    <Reveal key={c.id} delay={Math.min(i, 3) * 60} className="w-[40%] shrink-0 snap-start">
                        <CategoryCard category={c} />
                    </Reveal>
                ))}
            </div>
            <div className="container-page hidden gap-6 sm:grid sm:grid-cols-3 lg:grid-cols-4">
                {items.map((c, i) => (
                    <Reveal key={c.id} delay={(i % 4) * 70}>
                        <CategoryCard category={c} />
                    </Reveal>
                ))}
            </div>
        </>
    );
}

/** Atelier tile: a tall photo with the name over it. */
function EditorialTile({ category: c, sizes: tileSizes = sizes }) {
    return (
        <Link href={c.url} prefetch="hover" className="group relative block h-full overflow-hidden bg-surface">
            <div className="aspect-[3/4]">
                <Img image={c.image} sizes={tileSizes} className="h-full w-full object-cover transition-transform duration-700 group-hover:scale-[1.04]" />
            </div>
            <div className="absolute inset-0 bg-gradient-to-t from-black/55 via-black/5 to-transparent" aria-hidden />
            <div className="absolute inset-x-0 bottom-0 flex items-end justify-between gap-2 p-3 text-white sm:p-5">
                <span>
                    <span className="font-heading block text-lg leading-tight sm:text-2xl">{c.name}</span>
                    <span className="mt-1 block text-[11px] tracking-[0.18em] text-white/80 uppercase underline-offset-4 group-hover:underline">Shop now</span>
                </span>
            </div>
        </Link>
    );
}

/** Carousel: about 1.5 tiles in view on phones, three on tablets, four on desktop; arrows from tablet up. */
function EditorialCarousel({ items }) {
    const track = useRef(null);
    const [edges, setEdges] = useState({ start: true, end: true });

    const measure = useCallback(() => {
        const el = track.current;
        if (!el) return;
        setEdges({ start: el.scrollLeft <= 2, end: el.scrollLeft + el.clientWidth >= el.scrollWidth - 2 });
    }, []);

    useEffect(() => {
        measure();
        window.addEventListener('resize', measure);
        return () => window.removeEventListener('resize', measure);
    }, [measure, items.length]);

    // One tile (plus the gap) per click.
    const move = (dir) => {
        const el = track.current;
        const tile = el?.firstElementChild;
        if (!tile) return;
        const gap = parseFloat(getComputedStyle(el).columnGap) || 0;
        el.scrollBy({ left: dir * (tile.getBoundingClientRect().width + gap), behavior: 'smooth' });
    };

    const arrow = 'absolute top-1/2 z-10 hidden h-12 w-12 -translate-y-1/2 items-center justify-center bg-white/95 text-stone-900 shadow-lg shadow-stone-900/10 backdrop-blur transition hover:bg-brand hover:text-on-brand disabled:pointer-events-none disabled:opacity-0 sm:flex';

    return (
        <div className="container-page relative">
            {/* Phones: edge to edge with the next tile peeking in. Tablets: three in view. Desktop: four. */}
            <div
                ref={track}
                onScroll={measure}
                className="no-scrollbar -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-2.5 overflow-x-auto overscroll-x-contain px-4 sm:mx-0 sm:scroll-px-0 sm:gap-4 sm:px-0"
                role="list"
                aria-label="Categories"
            >
                {items.map((c, i) => (
                    <Reveal key={c.id} role="listitem" delay={Math.min(i, 3) * 70} className="w-[62%] shrink-0 snap-start sm:w-[calc((100%-2rem)/3)] lg:w-[calc((100%-3rem)/4)]">
                        <EditorialTile category={c} sizes="(min-width: 1280px) 300px, (min-width: 1024px) 25vw, (min-width: 640px) 33vw, 62vw" />
                    </Reveal>
                ))}
            </div>
            <button type="button" onClick={() => move(-1)} disabled={edges.start} aria-label="Previous categories" className={`${arrow} left-2 xl:-left-2`}>
                <ChevronLeft size={22} />
            </button>
            <button type="button" onClick={() => move(1)} disabled={edges.end} aria-label="More categories" className={`${arrow} right-2 xl:-right-2`}>
                <ChevronRight size={22} />
            </button>
        </div>
    );
}

/** Atelier: tall editorial tiles with the name over the photo, in a carousel on every screen size. */
const Editorial = EditorialCarousel;

/** Glow: round "story" bubbles in a swipeable row. */
function Circles({ items }) {
    return (
        <div className="no-scrollbar flex snap-x gap-4 overflow-x-auto overscroll-x-contain px-4 pb-2 sm:justify-center sm:gap-8 sm:px-6">
            {items.map((c, i) => (
                <Reveal key={c.id} delay={Math.min(i, 5) * 50} className="shrink-0 snap-start">
                    <Link href={c.url} prefetch="hover" className="group flex w-24 flex-col items-center text-center sm:w-32">
                        <span className="rounded-full bg-gradient-to-tr from-accent via-brand/60 to-surface p-[3px] transition-transform duration-300 group-hover:scale-[1.04]">
                            <span className="block h-[5.5rem] w-[5.5rem] overflow-hidden rounded-full border-[3px] border-white bg-surface sm:h-[7.25rem] sm:w-[7.25rem]">
                                <Img image={c.image} sizes="120px" className="h-full w-full object-cover" />
                            </span>
                        </span>
                        <span className="mt-3 line-clamp-2 text-[13px] font-medium text-stone-800 sm:text-sm">{c.name}</span>
                    </Link>
                </Reveal>
            ))}
        </div>
    );
}

/** Volt: compact tiles, many per row, like a marketplace's category bar. */
function Tiles({ items }) {
    return (
        <div className="container-page grid grid-cols-3 gap-2.5 sm:grid-cols-4 sm:gap-4 lg:grid-cols-6">
            {items.map((c, i) => (
                <Reveal key={c.id} delay={(i % 6) * 40}>
                    <Link href={c.url} prefetch="hover" className="group flex h-full flex-col items-center rounded-xl border border-stone-200 bg-white p-3 text-center transition hover:-translate-y-0.5 hover:border-accent hover:shadow-md sm:p-4">
                        <span className="aspect-square w-full overflow-hidden rounded-lg bg-surface">
                            <Img image={c.image} sizes="160px" className="h-full w-full object-contain p-1 transition-transform duration-300 group-hover:scale-105" />
                        </span>
                        <span className="mt-2.5 line-clamp-2 text-xs font-semibold text-stone-900 sm:text-sm">{c.name}</span>
                        {c.products_count != null && <span className="mt-0.5 text-[11px] text-stone-500">{c.products_count} items</span>}
                    </Link>
                </Reveal>
            ))}
        </div>
    );
}

/** Bloom: arch-topped photos with centred names. */
function Arches({ items }) {
    return (
        <div className="no-scrollbar flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pb-2 sm:container-page sm:grid sm:grid-cols-3 sm:gap-6 sm:overflow-visible lg:grid-cols-4">
            {items.map((c, i) => (
                <Reveal key={c.id} delay={(i % 4) * 70} className="w-[44%] shrink-0 snap-start sm:w-auto">
                    <Link href={c.url} prefetch="hover" className="group block text-center">
                        <span className="block aspect-[4/5] overflow-hidden rounded-t-full bg-surface">
                            <Img image={c.image} sizes={sizes} className="h-full w-full object-cover transition-transform duration-700 group-hover:scale-[1.05]" />
                        </span>
                        <span className="font-heading mt-3 block text-lg text-stone-900 sm:text-xl">{c.name}</span>
                        <span className="mt-0.5 inline-flex items-center gap-1 text-xs font-medium text-accent">
                            Shop now <ArrowUpRight size={13} />
                        </span>
                    </Link>
                </Reveal>
            ))}
        </div>
    );
}

/** Pixel: compact topic tiles (thumbnail, name, count) — browsing by subject, like a course library. */
function Topics({ items }) {
    return (
        <div className="container-page grid grid-cols-1 gap-2.5 min-[420px]:grid-cols-2 sm:gap-4 lg:grid-cols-4">
            {items.map((c, i) => (
                <Reveal key={c.id} delay={(i % 4) * 50}>
                    <Link
                        href={c.url}
                        prefetch="hover"
                        className="group flex h-full items-center gap-3 rounded-2xl border border-stone-200 bg-white p-2.5 pr-4 transition duration-300 hover:-translate-y-0.5 hover:border-accent/60 hover:shadow-lg hover:shadow-stone-900/5 sm:gap-4 sm:p-3"
                    >
                        <span className="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-surface sm:h-16 sm:w-16">
                            <Img image={c.image} sizes="64px" className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-110" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="font-heading line-clamp-2 text-[15px] leading-snug font-semibold text-stone-900 sm:text-base">{c.name}</span>
                            {c.products_count != null && (
                                <span className="mt-0.5 block text-xs text-stone-500">
                                    {c.products_count} {c.products_count === 1 ? 'product' : 'products'}
                                </span>
                            )}
                        </span>
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-surface text-stone-700 transition-colors group-hover:bg-accent group-hover:text-on-accent">
                            <ArrowUpRight size={15} />
                        </span>
                    </Link>
                </Reveal>
            ))}
        </div>
    );
}

const DESIGNS = { cards: Cards, editorial: Editorial, circles: Circles, tiles: Tiles, arches: Arches, topics: Topics };

export default function FeaturedCategories({ section }) {
    const theme = useTheme();
    if (!section) return null;
    const Design = DESIGNS[theme.categories] || Cards;

    return (
        <section className={theme.categories === 'circles' ? 'py-10 sm:py-16' : 'py-12 sm:py-20'}>
            <div className="container-page">
                <SectionHeading title={section.heading} subtitle={section.subheading} link="/categories" linkLabel="All categories" />
            </div>
            <Design items={section.items} />
        </section>
    );
}
