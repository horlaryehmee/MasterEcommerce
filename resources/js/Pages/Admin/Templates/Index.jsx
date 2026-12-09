import { router, useForm, usePage } from '@inertiajs/react';
import { Check, Copy, ExternalLink, LayoutTemplate, PackageOpen, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useGoogleFont } from '@/Components/Admin/FontPicker';
import { Badge, Button, Card, ConfirmModal, Modal, PageHeader } from '@/Components/Admin/ui';
import AdminLayout from '@/Layouts/AdminLayout';

const FRAME_WIDTH = 1280;

/**
 * Live, scaled-down homepage in the template (a one-request preview: it doesn't
 * change anything, or the admin's own browsing). Loads when scrolled into view.
 */
function Thumbnail({ url, name }) {
    const box = useRef(null);
    const [scale, setScale] = useState(0.25);
    const [visible, setVisible] = useState(false);
    const [loaded, setLoaded] = useState(false);

    useEffect(() => {
        const el = box.current;
        if (!el) return;
        const ro = new ResizeObserver(() => setScale(el.clientWidth / FRAME_WIDTH));
        ro.observe(el);
        const io = new IntersectionObserver(([e]) => e.isIntersecting && setVisible(true), { rootMargin: '200px' });
        io.observe(el);
        return () => {
            ro.disconnect();
            io.disconnect();
        };
    }, []);

    return (
        <div ref={box} className="relative aspect-[4/3] overflow-hidden bg-zinc-100">
            {!loaded && <div className="absolute inset-0 animate-shimmer bg-zinc-200" aria-hidden />}
            {visible && (
                <iframe
                    src={url}
                    title={`${name} template preview`}
                    tabIndex={-1}
                    loading="lazy"
                    onLoad={() => setLoaded(true)}
                    className={`pointer-events-none absolute top-0 left-0 origin-top-left border-0 transition-opacity duration-500 ${loaded ? 'opacity-100' : 'opacity-0'}`}
                    style={{ width: FRAME_WIDTH, height: (FRAME_WIDTH * 3) / 4, transform: `scale(${scale})` }}
                />
            )}
        </div>
    );
}

function CopyLink({ url }) {
    const [copied, setCopied] = useState(false);
    return (
        <button
            type="button"
            onClick={() =>
                navigator.clipboard?.writeText(url).then(() => {
                    setCopied(true);
                    setTimeout(() => setCopied(false), 1800);
                })
            }
            className="inline-flex h-10 items-center gap-1.5 rounded-lg px-3 text-sm font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900"
            title="Copy a preview link you can send to anyone"
        >
            {copied ? <Check size={15} className="text-emerald-600" /> : <Copy size={15} />}
            {copied ? 'Copied' : 'Copy link'}
        </button>
    );
}

function TemplateCard({ template, current, onUse }) {
    useGoogleFont(template.fonts.url);
    const isCurrent = template.key === current;

    return (
        <article className={`flex flex-col overflow-hidden rounded-2xl border bg-white shadow-xs transition ${isCurrent ? 'border-zinc-900 ring-1 ring-zinc-900' : 'border-zinc-200 hover:border-zinc-300 hover:shadow-md'}`}>
            <a href={template.preview_url} target="_blank" rel="noopener noreferrer" className="group relative block" aria-label={`Preview ${template.name}`}>
                <Thumbnail url={template.thumbnail_url} name={template.name} />
                <span className="absolute inset-0 flex items-center justify-center bg-zinc-950/0 opacity-0 transition group-hover:bg-zinc-950/35 group-hover:opacity-100">
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-2 text-sm font-semibold text-zinc-900 shadow-lg">
                        Preview <ExternalLink size={14} />
                    </span>
                </span>
                {isCurrent && (
                    <span className="absolute top-3 left-3">
                        <Badge color="green">Current template</Badge>
                    </span>
                )}
            </a>
            <div className="flex flex-1 flex-col p-4 sm:p-5">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <h2 className="text-xl text-zinc-900" style={{ fontFamily: `'${template.fonts.heading}', serif`, fontWeight: 600 }}>
                            {template.name}
                        </h2>
                        <p className="mt-1 text-sm text-zinc-600">{template.tagline}</p>
                    </div>
                    <span className="flex shrink-0 -space-x-1.5 pt-1" aria-label="Template colours">
                        {template.colors.map((c) => (
                            <span key={c} className="h-5 w-5 rounded-full border-2 border-white shadow-sm ring-1 ring-zinc-200" style={{ backgroundColor: c }} />
                        ))}
                    </span>
                </div>
                <div className="mt-3 flex flex-wrap gap-1.5">
                    {template.best_for.map((b) => (
                        <span key={b} className="rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-medium text-zinc-700">
                            {b}
                        </span>
                    ))}
                </div>
                <p className="mt-3 text-xs text-zinc-500">
                    Fonts: {template.fonts.heading}
                    {template.fonts.body !== template.fonts.heading && ` & ${template.fonts.body}`}
                </p>
                <div className="mt-auto flex flex-wrap items-center gap-1 pt-4">
                    <a href={template.preview_url} target="_blank" rel="noopener noreferrer" className="inline-flex h-10 items-center gap-1.5 rounded-lg border border-zinc-300 px-3.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50">
                        Preview <ExternalLink size={14} />
                    </a>
                    <CopyLink url={template.preview_url} />
                    <span className="ml-auto">
                        {isCurrent ? (
                            <span className="inline-flex h-10 items-center gap-1.5 px-2 text-sm font-semibold text-emerald-700">
                                <Check size={16} /> In use
                            </span>
                        ) : (
                            <Button type="button" onClick={() => onUse(template)}>
                                Use template
                            </Button>
                        )}
                    </span>
                </div>
            </div>
        </article>
    );
}

/**
 * Load a ready-made demo store (products, photos, homepage and matching
 * template) to show how the site can look, or remove it before adding real
 * products. Only available while the site has no products of its own.
 */
function DemoContent({ demo }) {
    const { errors } = usePage().props;
    const [loading, setLoading] = useState(null);
    const [confirm, setConfirm] = useState(null); // { type: 'load', option } | { type: 'remove' }
    const current = demo.options.find((o) => o.key === demo.current);

    const run = () => {
        const opts = { preserveScroll: true, onFinish: () => (setLoading(null), setConfirm(null)) };
        if (confirm.type === 'remove') {
            setLoading('remove');
            router.delete('/admin/demo', opts);
        } else {
            setLoading(confirm.option.key);
            router.post('/admin/demo', { niche: confirm.option.key }, opts);
        }
    };

    return (
        <Card
            className="mt-8"
            title="Demo content"
            description="Fill the website with a sample store (products, photos, homepage and the matching template) to see how it can look. Remove it before adding your own products."
        >
            {demo.blocked ? (
                <p className="rounded-xl bg-zinc-50 p-3.5 text-sm text-zinc-600">
                    Demo content is switched off because this website already has its own content ({demo.blocked.replace(/\.$/, '')}). Your products and settings are never touched by demos.
                </p>
            ) : (
                <>
                    {errors.demo && <p className="mb-4 rounded-xl bg-red-50 p-3.5 text-sm text-red-700">{errors.demo}</p>}
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {demo.options.map((o) => {
                            const on = o.key === demo.current;
                            return (
                                <div key={o.key} className={`flex flex-col rounded-xl border p-4 ${on ? 'border-zinc-900 ring-1 ring-zinc-900' : 'border-zinc-200'}`}>
                                    <div className="flex items-start justify-between gap-2">
                                        <span className="font-semibold text-zinc-900">{o.name}</span>
                                        {on && <Badge color="green">Loaded</Badge>}
                                    </div>
                                    <span className="mt-1 text-sm text-zinc-600">{o.label.replace(/\s*\(.*\)$/, '')}</span>
                                    <span className="mt-1 text-xs text-zinc-500">Template: {o.template}</span>
                                    <span className="mt-auto pt-3">
                                        {on ? (
                                            <a href="/" target="_blank" rel="noopener noreferrer" className="inline-flex h-10 items-center gap-1.5 text-sm font-semibold text-zinc-800 hover:underline">
                                                View website <ExternalLink size={14} />
                                            </a>
                                        ) : (
                                            <Button type="button" variant="secondary" loading={loading === o.key} disabled={!!loading} onClick={() => setConfirm({ type: 'load', option: o })}>
                                                <PackageOpen size={15} /> Load demo
                                            </Button>
                                        )}
                                    </span>
                                </div>
                            );
                        })}
                    </div>
                    {current && (
                        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4">
                            <p className="text-sm text-zinc-600">Ready to add your own products? Remove the demo first so customers never see sample items.</p>
                            <Button type="button" variant="secondary" className="text-red-600" loading={loading === 'remove'} disabled={!!loading} onClick={() => setConfirm({ type: 'remove' })}>
                                <Trash2 size={15} /> Remove demo content
                            </Button>
                        </div>
                    )}
                </>
            )}

            <ConfirmModal
                open={confirm?.type === 'remove'}
                onClose={() => setConfirm(null)}
                onConfirm={run}
                processing={loading === 'remove'}
                title="Remove demo content?"
                message="All demo products, categories, reviews, slides and their photos are deleted, the homepage goes back to its starting text, and the demo’s business name, logo and contact details are cleared. Your template and other settings stay."
                confirmLabel="Remove demo"
            />
            <Modal
                open={confirm?.type === 'load'}
                onClose={() => !loading && setConfirm(null)}
                title={confirm?.option ? `Load the ${confirm.option.name} demo?` : ''}
                footer={
                    <>
                        <Button type="button" variant="secondary" disabled={!!loading} onClick={() => setConfirm(null)}>
                            Cancel
                        </Button>
                        <Button type="button" loading={!!loading} onClick={run}>
                            Load demo
                        </Button>
                    </>
                }
            >
                {confirm?.option && (
                    <div className="space-y-3">
                        <p>
                            Adds sample products, photos, reviews and homepage content, and switches the website to the {confirm.option.template} template. It takes up to a minute.
                        </p>
                        {current && <p className="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">The {current.name} demo that’s loaded now is removed first.</p>}
                    </div>
                )}
            </Modal>
        </Card>
    );
}

export default function TemplatesIndex({ templates, current, apply, demo }) {
    const [choosing, setChoosing] = useState(() => templates.find((t) => t.key === apply && t.key !== current) || null);
    const form = useForm({ theme: '', with_style: true });

    const open = (template) => {
        form.setData({ theme: template.key, with_style: true });
        setChoosing(template);
    };
    useEffect(() => {
        if (choosing) form.setData({ theme: choosing.key, with_style: true });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const submit = () => form.put('/admin/templates', { preserveScroll: true, onSuccess: () => setChoosing(null) });

    return (
        <AdminLayout title="Templates">
            <PageHeader title="Templates" description="Choose the design of your website. Previews use your own products and content — nothing changes until you pick one." />

            <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                {templates.map((t) => (
                    <TemplateCard key={t.key} template={t} current={current} onUse={open} />
                ))}
            </div>

            <p className="mt-6 flex items-start gap-2 text-sm text-zinc-500">
                <LayoutTemplate size={17} className="mt-0.5 shrink-0" />
                Preview links can be sent to anyone (a client or colleague). They show the template on this website without changing it.
            </p>

            <DemoContent demo={demo} />

            <Modal
                open={!!choosing}
                onClose={() => setChoosing(null)}
                title={choosing ? `Use ${choosing.name}?` : ''}
                footer={
                    <>
                        <Button type="button" variant="secondary" onClick={() => setChoosing(null)}>
                            Cancel
                        </Button>
                        <Button type="button" loading={form.processing} onClick={submit}>
                            Use {choosing?.name}
                        </Button>
                    </>
                }
            >
                {choosing && (
                    <div className="space-y-4">
                        <p>Your website switches to the {choosing.name} layout right away. Your products, photos, pages, prices and settings stay exactly as they are.</p>
                        <label className="flex cursor-pointer items-start gap-3 rounded-xl border border-zinc-200 p-3.5">
                            <input type="checkbox" className="mt-0.5 h-4 w-4 rounded border-zinc-300" checked={form.data.with_style} onChange={(e) => form.setData('with_style', e.target.checked)} />
                            <span>
                                <span className="block font-medium text-zinc-900">Also use its colours, fonts and product cards</span>
                                <span className="mt-0.5 block text-sm text-zinc-500">Recommended — it’s how the preview looks. Untick to keep your current brand colours and fonts. You can fine-tune everything later in Website Settings → Branding.</span>
                                <span className="mt-2 flex gap-1.5">
                                    {choosing.colors.map((c) => (
                                        <span key={c} className="h-5 w-5 rounded-full ring-1 ring-zinc-200" style={{ backgroundColor: c }} />
                                    ))}
                                </span>
                            </span>
                        </label>
                    </div>
                )}
            </Modal>
        </AdminLayout>
    );
}
