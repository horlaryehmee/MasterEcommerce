import { Link, usePage } from '@inertiajs/react';
import useTheme from '@/hooks/useTheme';
import Breadcrumbs from './Breadcrumbs';
import Img from './Img';

const crumbs = (category) => [{ label: 'Home', href: '/' }, { label: 'Categories', href: '/categories' }, { label: category.name }];

/** Default: a tinted band with the title, description and a small square photo. */
function Simple({ category }) {
    return (
        <div className="bg-surface text-on-surface">
            <div className={`container-page grid items-center gap-6 py-6 sm:py-10 ${category.image ? 'md:grid-cols-[1fr_auto]' : ''}`}>
                <div>
                    <Breadcrumbs items={crumbs(category)} />
                    <h1 className="mt-3 text-[1.75rem] leading-tight font-bold tracking-tight text-stone-900 sm:mt-4 sm:text-4xl">{category.name}</h1>
                    {category.description && <p className="mt-3 max-w-2xl text-[15px] leading-relaxed text-stone-600">{category.description}</p>}
                </div>
                {category.image && (
                    <div className="hidden h-40 w-40 overflow-hidden rounded-3xl bg-white/60 md:block lg:h-48 lg:w-48">
                        <Img image={category.image} eager sizes="192px" className="h-full w-full object-cover" />
                    </div>
                )}
            </div>
        </div>
    );
}

/**
 * Atelier: editorial, text only. A centred serif title framed by an eyebrow and
 * an accent rule and the description, then the other categories as
 * a row of links (swipeable on phones) so shoppers can hop between collections.
 */
function Editorial({ category }) {
    const { store } = usePage().props;
    const others = store?.categories || [];

    return (
        <section className="border-b border-stone-200 bg-surface text-on-surface">
            <div className="container-page flex flex-col items-center pt-5 pb-7 text-center sm:pt-6 sm:pb-9">
                <Breadcrumbs items={crumbs(category)} className="text-xs tracking-wide [&_ol]:justify-center" />
                <p className="mt-5 text-[11px] font-medium tracking-[0.3em] text-accent uppercase sm:mt-7">The collection</p>
                <h1 className="font-heading mt-2 text-4xl leading-[1.05] font-medium tracking-tight text-balance text-stone-900 sm:text-5xl lg:text-6xl">{category.name}</h1>
                <span className="mt-4 flex items-center gap-3 text-accent" aria-hidden>
                    <span className="h-px w-10 bg-current" />
                    <span className="h-1.5 w-1.5 rotate-45 bg-current" />
                    <span className="h-px w-10 bg-current" />
                </span>
                {category.description && <p className="mt-4 max-w-xl text-[15px] leading-relaxed text-pretty text-stone-600">{category.description}</p>}
            </div>

            {others.length > 1 && (
                <nav aria-label="Collections" className="border-t border-stone-900/10">
                    <ul className="no-scrollbar container-page flex gap-7 overflow-x-auto sm:justify-center sm:gap-10">
                        {others.map((c) => {
                            const active = c.url === category.url;
                            return (
                                <li key={c.url} className="shrink-0">
                                    <Link
                                        href={c.url}
                                        prefetch="hover"
                                        aria-current={active ? 'page' : undefined}
                                        className={`-mb-px block border-b py-3 text-[12px] font-medium tracking-[0.18em] uppercase transition-colors ${active ? 'border-stone-900 text-stone-900' : 'border-transparent text-stone-500 hover:text-stone-900'}`}
                                    >
                                        {c.name}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>
            )}
        </section>
    );
}

/** Category page header in the template's style. */
export default function CategoryHeader({ category }) {
    const theme = useTheme();
    return theme.category_header === 'editorial' ? <Editorial category={category} /> : <Simple category={category} />;
}
