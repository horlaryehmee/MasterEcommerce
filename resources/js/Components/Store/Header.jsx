import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Menu, Phone, Search, ShoppingCart, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { WhatsAppIcon } from '@/Components/Icons';
import useHideOnScroll from '@/hooks/useHideOnScroll';
import usePhoneHidden from '@/hooks/usePhoneHidden';
import useTheme from '@/hooks/useTheme';
import { openCart } from '@/lib/cart';
import CurrencySwitcher, { CurrencyToggle } from './CurrencySwitcher';
import SearchForm from './SearchForm';
import SmartLink from './SmartLink';

/** Cart button with item count (opens the cart drawer), shown when online ordering is on. */
export function CartLink({ className = '' }) {
    const { cart } = usePage().props;
    if (!cart) return null;
    return (
        <button type="button" onClick={openCart} className={`relative rounded-full p-2.5 text-stone-700 transition hover:bg-stone-100 active:scale-90 ${className}`} aria-label={`Open cart, ${cart.count} ${cart.count === 1 ? 'item' : 'items'}`} aria-haspopup="dialog">
            <ShoppingCart size={20} />
            {cart.count > 0 && (
                <span className="absolute top-0.5 right-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-accent px-1 text-[10px] leading-none font-bold text-on-accent" aria-hidden>
                    {cart.count > 99 ? '99+' : cart.count}
                </span>
            )}
        </button>
    );
}

export function Logo({ className = '' }) {
    const { brand } = usePage().props;
    return (
        <Link href="/" className={`flex shrink-0 items-center ${className}`} aria-label={`${brand.name} — Home`}>
            {brand.logo ? (
                <img src={brand.logo} alt={brand.name} className="h-9 w-auto max-w-[180px] object-contain sm:h-10" />
            ) : (
                <span className="text-xl font-extrabold tracking-tight text-stone-900">{brand.name}</span>
            )}
        </Link>
    );
}

/** Long messages that don't fit on one line scroll gently sideways instead of being cut off. */
function AnnouncementBar({ announcement }) {
    const hide = usePhoneHidden();
    const box = useRef(null);
    const text = useRef(null);
    const [overflows, setOverflows] = useState(false);

    useEffect(() => {
        if (!box.current || !text.current || typeof ResizeObserver === 'undefined') return;
        const check = () => setOverflows(text.current.scrollWidth > box.current.clientWidth + 1);
        const ro = new ResizeObserver(check);
        ro.observe(box.current);
        check();
        return () => ro.disconnect();
    }, [announcement?.text]);

    if (!announcement) return null;

    // Measured on a hidden single-line copy; when it overflows, two copies loop seamlessly.
    const body = (
        <div ref={box} className="relative overflow-hidden">
            <span ref={text} aria-hidden className="invisible absolute whitespace-nowrap">
                {announcement.text}
            </span>
            {overflows ? (
                <>
                    <span className="sr-only">{announcement.text}</span>
                    <span aria-hidden className="flex w-max motion-safe:animate-marquee motion-reduce:w-full motion-reduce:justify-center">
                        <span className="pr-16 whitespace-nowrap">{announcement.text}</span>
                        <span className="pr-16 whitespace-nowrap motion-reduce:hidden">{announcement.text}</span>
                    </span>
                </>
            ) : (
                <span className="line-clamp-1">{announcement.text}</span>
            )}
        </div>
    );

    return (
        <div style={{ backgroundColor: announcement.bg, color: announcement.color }} className={`text-center text-xs font-medium sm:text-sm ${hide('announcement')}`}>
            <div className="container-page flex min-h-9 items-center justify-center py-2">
                {announcement.link ? (
                    <SmartLink href={announcement.link} className="block min-w-0 flex-1 underline-offset-2 hover:underline">
                        {body}
                    </SmartLink>
                ) : (
                    <div className="min-w-0 flex-1">{body}</div>
                )}
            </div>
        </div>
    );
}

function useNavLinks() {
    const { store } = usePage().props;
    const has = (slug) => store?.pages?.some((p) => p.slug === slug);
    return [
        { label: 'Home', href: '/' },
        { label: 'Shop', href: '/products' },
        { label: 'Categories', href: '/categories', dropdown: true },
        has('about') && { label: 'About', href: '/about' },
        has('contact') && { label: 'Contact', href: '/contact' },
    ].filter(Boolean);
}

function isActive(url, href) {
    const path = url.split('?')[0];
    return href === '/' ? path === '/' : path === href || path.startsWith(href + '/');
}

/** Main menu links for the centred and marketplace headers. */
function NavLinks({ links, store, url, linkClass, activeClass, skipDropdown = false, plain = false }) {
    return links.map((l) => {
        if (l.dropdown) {
            if (skipDropdown) return null;
            if (store?.categories?.length) return <CategoriesDropdown key={l.href} categories={store.categories} active={isActive(url, l.href)} className={`flex items-center gap-1 ${linkClass} ${isActive(url, l.href) ? 'text-stone-900' : 'text-stone-600 hover:text-stone-900'}`} />;
        }
        const on = isActive(url, l.href);
        return (
            <Link key={l.href} href={l.href} className={`${linkClass} transition-colors ${plain ? (on ? activeClass : '') : on ? 'text-stone-900' : 'text-stone-600 hover:text-stone-900'}`}>
                {l.label}
            </Link>
        );
    });
}

function CategoriesDropdown({ categories, active, label = 'Categories', className }) {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);

    useEffect(() => {
        const close = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false);
        document.addEventListener('click', close);
        return () => document.removeEventListener('click', close);
    }, []);

    return (
        <div ref={ref} className="relative" onMouseEnter={() => setOpen(true)} onMouseLeave={() => setOpen(false)}>
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                aria-expanded={open}
                className={className || `flex items-center gap-1 rounded-full px-3 py-2 text-sm font-medium transition-colors hover:text-stone-900 ${active ? 'text-stone-900' : 'text-stone-600'}`}
            >
                {label} <ChevronDown size={15} className={`transition-transform ${open ? 'rotate-180' : ''}`} />
            </button>
            {open && (
                <div className={`absolute top-full z-50 w-64 pt-2 ${className ? 'left-0' : 'left-1/2 -translate-x-1/2'}`}>
                    <div className="rounded-2xl border border-stone-200 bg-white p-2 shadow-xl shadow-stone-900/10">
                        {categories.map((c) => (
                            <Link key={c.url} href={c.url} onClick={() => setOpen(false)} className="block rounded-xl px-3 py-2 text-sm text-stone-700 hover:bg-stone-100 hover:text-stone-900">
                                {c.name}
                            </Link>
                        ))}
                        <Link href="/categories" onClick={() => setOpen(false)} className="mt-1 block rounded-xl border-t border-stone-100 px-3 py-2.5 text-sm font-semibold text-stone-900 hover:bg-stone-100">
                            View all categories →
                        </Link>
                    </div>
                </div>
            )}
        </div>
    );
}

function MobileMenu({ open, onClose, links }) {
    const page = usePage();
    const store = page.props.store;
    const pageUrl = page.url;

    useEffect(() => {
        document.body.style.overflow = open ? 'hidden' : '';
        const esc = (e) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', esc);
        return () => {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', esc);
        };
    }, [open, onClose]);

    if (!open) return null;

    return (
        <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="Menu">
            <div className="absolute inset-0 bg-stone-900/40 backdrop-blur-[2px] transition-opacity duration-300 starting:opacity-0" onClick={onClose} />
            <div className="absolute inset-y-0 right-0 flex w-[88%] max-w-sm flex-col rounded-l-3xl bg-white shadow-2xl transition-transform duration-300 ease-[cubic-bezier(.22,.61,.36,1)] starting:translate-x-full">
                <div className="flex h-16 items-center justify-between border-b border-stone-100 px-4">
                    <Logo />
                    <button type="button" onClick={onClose} className="rounded-full p-2 text-stone-600 hover:bg-stone-100" aria-label="Close menu">
                        <X size={22} />
                    </button>
                </div>
                <div className="flex-1 overflow-y-auto px-4 py-5">
                    <SearchForm onDone={onClose} />
                    <nav className="mt-6 flex flex-col">
                        {links
                            .filter((l) => !l.dropdown)
                            .map((l) => (
                                <Link key={l.href} href={l.href} onClick={onClose} className={`rounded-xl px-3 py-3 text-base font-medium transition active:scale-[0.98] active:bg-stone-100 ${isActive(pageUrl, l.href) ? 'bg-stone-100 text-stone-900' : 'text-stone-700'}`}>
                                    {l.label}
                                </Link>
                            ))}
                    </nav>
                    {store?.categories?.length > 0 && (
                        <div className="mt-6">
                            <p className="px-3 text-xs font-semibold tracking-wider text-stone-400 uppercase">Categories</p>
                            <div className="mt-2 flex flex-col">
                                {store.categories.map((c) => (
                                    <Link key={c.url} href={c.url} onClick={onClose} className="rounded-xl px-3 py-2.5 text-[15px] text-stone-700 transition hover:bg-stone-50 active:scale-[0.98] active:bg-stone-100">
                                        {c.name}
                                    </Link>
                                ))}
                            </div>
                        </div>
                    )}
                    <CurrencyToggle />
                </div>
                <div className="space-y-2 border-t border-stone-100 p-4">
                    {store?.whatsapp_url && (
                        <a href={store.whatsapp_url} target="_blank" rel="noopener noreferrer" className="btn-whatsapp w-full">
                            <WhatsAppIcon size={18} /> Chat on WhatsApp
                        </a>
                    )}
                    {store?.phone && (
                        <a href={`tel:${store.phone.replace(/[^\d+]/g, '')}`} className="btn-outline w-full">
                            <Phone size={16} /> {store.phone}
                        </a>
                    )}
                </div>
            </div>
        </div>
    );
}

export default function Header() {
    const page = usePage();
    const store = page.props.store;
    const url = page.url;
    const links = useNavLinks();
    const [menuOpen, setMenuOpen] = useState(false);
    const closeMenu = useCallback(() => setMenuOpen(false), []);
    const [searchOpen, setSearchOpen] = useState(false);
    const currentSearch = new URLSearchParams(url.split('?')[1] || '').get('search') || '';
    // Phones: slides away while scrolling down, back on scroll up (desktop stays put).
    const { hidden, scrolled } = useHideOnScroll(menuOpen || searchOpen);

    // Lets other sticky bars (e.g. the shop filters) sit under the header, or at the top while it's away.
    useEffect(() => {
        document.documentElement.toggleAttribute('data-header-hidden', hidden);
        return () => document.documentElement.removeAttribute('data-header-hidden');
    }, [hidden]);

    const theme = useTheme();
    const navProps = { links, store, url };
    const searchToggle = (
        <button type="button" onClick={() => setSearchOpen((o) => !o)} className="rounded-full p-2.5 text-stone-700 transition hover:bg-stone-100 active:scale-90" aria-label="Search products" aria-expanded={searchOpen}>
            {searchOpen ? <X size={20} /> : <Search size={20} />}
        </button>
    );
    const menuButton = (
        <button type="button" onClick={() => setMenuOpen(true)} className="rounded-full p-2.5 text-stone-700 transition hover:bg-stone-100 active:scale-90 lg:hidden" aria-label="Open menu">
            <Menu size={22} />
        </button>
    );
    const shell = `sticky top-0 z-40 border-b bg-white/90 backdrop-blur-md backdrop-saturate-150 transition-[transform,box-shadow,border-color] duration-300 ease-[cubic-bezier(.22,.61,.36,1)] ${
        scrolled ? 'border-stone-200/40 shadow-[0_6px_24px_-14px_rgba(28,25,23,0.25)]' : 'border-stone-200/70'
    } ${hidden ? 'max-lg:-translate-y-full max-lg:shadow-none' : ''}`;
    const searchPanel = searchOpen && (
        <div className="border-t border-stone-100 bg-white">
            <div className="container-page py-3">
                <SearchForm initial={currentSearch} autoFocus onDone={() => setSearchOpen(false)} className="mx-auto max-w-2xl" />
            </div>
        </div>
    );

    if (theme.header === 'centered') {
        return (
            <>
                <AnnouncementBar announcement={store?.announcement} />
                <header className={shell}>
                    {/* Equal side columns keep the logo exactly in the middle. On phones it's just
                        menu | logo | cart: search lives in the bottom bar and the menu, and the
                        currency choice is in the menu. */}
                    <div className="container-page grid h-16 grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 lg:h-20">
                        <div className="flex items-center gap-1">
                            {menuButton}
                            <span className="hidden lg:block">{searchToggle}</span>
                        </div>
                        <Logo className="justify-self-center" />
                        <div className="flex items-center justify-end gap-1">
                            {store?.whatsapp_url && (
                                <a href={store.whatsapp_url} target="_blank" rel="noopener noreferrer" className="hidden rounded-full p-2.5 text-stone-700 transition hover:bg-stone-100 sm:inline-flex" aria-label="Chat on WhatsApp">
                                    <WhatsAppIcon size={20} />
                                </a>
                            )}
                            <CurrencySwitcher className="hidden sm:block" />
                            <CartLink />
                        </div>
                    </div>
                    {/* Desktop: the menu on its own row, centred under the logo. */}
                    <nav className="hidden border-t border-stone-100 lg:block" aria-label="Main">
                        <div className="container-page flex h-11 items-center justify-center gap-6">
                            <NavLinks {...navProps} linkClass="text-[13px] font-medium tracking-[0.12em] uppercase" />
                        </div>
                    </nav>
                    {searchPanel}
                </header>
                <MobileMenu open={menuOpen} onClose={closeMenu} links={links} />
            </>
        );
    }

    // Pixel (digital products): a floating, rounded bar with a search pill and a "Browse" button.
    if (theme.header === 'studio') {
        return (
            <>
                <AnnouncementBar announcement={store?.announcement} />
                <header
                    className={`sticky top-0 z-40 bg-gradient-to-b from-white via-white/80 to-transparent px-3 pt-2.5 pb-1 transition-transform duration-300 ease-[cubic-bezier(.22,.61,.36,1)] sm:px-5 sm:pt-3 ${hidden ? 'max-lg:-translate-y-[calc(100%+0.75rem)]' : ''}`}
                >
                    <div
                        className={`mx-auto max-w-7xl rounded-2xl border bg-white/85 backdrop-blur-xl backdrop-saturate-150 transition-[box-shadow,border-color] duration-300 ${
                            scrolled ? 'border-stone-200/70 shadow-[0_12px_32px_-18px_rgba(30,27,75,0.35)]' : 'border-stone-200/80 shadow-[0_4px_18px_-14px_rgba(30,27,75,0.25)]'
                        }`}
                    >
                        <div className="flex h-14 items-center gap-3 px-3 sm:h-16 sm:px-4 lg:gap-6">
                            <Logo />
                            <nav className="mx-auto hidden items-center gap-1 lg:flex" aria-label="Main">
                                <NavLinks {...navProps} linkClass="rounded-xl px-3 py-2 text-sm font-medium hover:bg-stone-100" />
                            </nav>
                            <div className="ml-auto flex items-center gap-1 lg:ml-0">
                                {/* Desktop: a search "field" that opens the search panel. */}
                                <button
                                    type="button"
                                    onClick={() => setSearchOpen((o) => !o)}
                                    className="hidden h-10 w-52 items-center gap-2 rounded-xl border border-stone-200 bg-stone-50 px-3 text-left text-sm text-stone-500 transition hover:border-stone-300 hover:bg-white xl:flex"
                                    aria-label="Search products"
                                    aria-expanded={searchOpen}
                                >
                                    <Search size={16} /> Search products…
                                </button>
                                <span className="xl:hidden">{searchToggle}</span>
                                <CurrencySwitcher />
                                <CartLink />
                                <Link href="/products" prefetch="hover" className="btn-primary ml-1 hidden h-10 px-4 text-sm sm:inline-flex">
                                    Browse all
                                </Link>
                                {menuButton}
                            </div>
                        </div>
                        {searchOpen && (
                            <div className="border-t border-stone-100 px-3 py-3 sm:px-4">
                                <SearchForm initial={currentSearch} autoFocus onDone={() => setSearchOpen(false)} className="mx-auto max-w-2xl" />
                            </div>
                        )}
                    </div>
                </header>
                <MobileMenu open={menuOpen} onClose={closeMenu} links={links} />
            </>
        );
    }

    if (theme.header === 'marketplace') {
        return (
            <>
                <AnnouncementBar announcement={store?.announcement} />
                <header className={shell}>
                    <div className="container-page flex h-16 items-center gap-3 lg:h-20 lg:gap-8">
                        <Logo />
                        {/* Desktop: search is always visible — busy shops are browsed by searching. */}
                        <SearchForm initial={currentSearch} className="hidden max-w-2xl flex-1 lg:block" />
                        <div className="ml-auto flex items-center gap-1">
                            {store?.phone && (
                                <a href={`tel:${store.phone.replace(/[^\d+]/g, '')}`} className="mr-2 hidden items-center gap-2 text-sm xl:flex">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-full bg-surface text-accent">
                                        <Phone size={16} />
                                    </span>
                                    <span className="leading-tight">
                                        <span className="block text-[11px] text-stone-500">Call or WhatsApp</span>
                                        <span className="font-semibold text-stone-900">{store.phone}</span>
                                    </span>
                                </a>
                            )}
                            <span className="lg:hidden">{searchToggle}</span>
                            <CurrencySwitcher />
                            <CartLink />
                            {menuButton}
                        </div>
                    </div>
                    {/* Desktop: a coloured category row. */}
                    <nav className="hidden bg-brand text-on-brand lg:block" aria-label="Main">
                        <div className="container-page flex h-11 items-center gap-1">
                            {store?.categories?.length > 0 && (
                                <CategoriesDropdown categories={store.categories} label="All categories" className="mr-3 flex h-11 items-center gap-2 bg-black/15 px-4 text-sm font-semibold" />
                            )}
                            <NavLinks {...navProps} skipDropdown linkClass="rounded-md px-3 py-1.5 text-sm font-medium opacity-90 hover:bg-white/10 hover:opacity-100" activeClass="bg-white/15 opacity-100" plain />
                            {store?.categories?.slice(0, 4).map((c) => (
                                <Link key={c.url} href={c.url} className="hidden rounded-md px-3 py-1.5 text-sm opacity-80 hover:bg-white/10 hover:opacity-100 xl:block">
                                    {c.name}
                                </Link>
                            ))}
                        </div>
                    </nav>
                    {searchPanel}
                </header>
                <MobileMenu open={menuOpen} onClose={closeMenu} links={links} />
            </>
        );
    }

    return (
        <>
            <AnnouncementBar announcement={store?.announcement} />
            <header className={shell}>
                <div className="container-page flex h-16 items-center gap-4 lg:h-[72px]">
                    <Logo />

                    <nav className="mx-auto hidden items-center gap-1 lg:flex" aria-label="Main">
                        {links.map((l) =>
                            l.dropdown && store?.categories?.length ? (
                                <CategoriesDropdown key={l.href} categories={store.categories} active={isActive(url, l.href)} />
                            ) : (
                                <Link
                                    key={l.href}
                                    href={l.href}
                                    className={`rounded-full px-3 py-2 text-sm font-medium transition-colors hover:text-stone-900 ${isActive(url, l.href) ? 'text-stone-900' : 'text-stone-600'}`}
                                >
                                    {l.label}
                                </Link>
                            ),
                        )}
                    </nav>

                    <div className="ml-auto flex items-center gap-1 lg:ml-0">
                        <button
                            type="button"
                            onClick={() => setSearchOpen((o) => !o)}
                            className="rounded-full p-2.5 text-stone-700 transition hover:bg-stone-100 active:scale-90"
                            aria-label="Search products"
                            aria-expanded={searchOpen}
                        >
                            {searchOpen ? <X size={20} /> : <Search size={20} />}
                        </button>
                        <CurrencySwitcher />
                        <CartLink />
                        {store?.whatsapp_url && (
                            <a href={store.whatsapp_url} target="_blank" rel="noopener noreferrer" className="btn-whatsapp ml-1 hidden h-10 px-4 sm:inline-flex">
                                <WhatsAppIcon size={18} />
                                <span>Chat with us</span>
                            </a>
                        )}
                        <button type="button" onClick={() => setMenuOpen(true)} className="rounded-full p-2.5 text-stone-700 transition hover:bg-stone-100 active:scale-90 lg:hidden" aria-label="Open menu">
                            <Menu size={22} />
                        </button>
                    </div>
                </div>

                {searchOpen && (
                    <div className="border-t border-stone-100 bg-white">
                        <div className="container-page py-3">
                            <SearchForm initial={currentSearch} autoFocus onDone={() => setSearchOpen(false)} className="mx-auto max-w-2xl" />
                        </div>
                    </div>
                )}
            </header>
            <MobileMenu open={menuOpen} onClose={closeMenu} links={links} />
        </>
    );
}
