import { FilePlus2, FileText, Link2, Lock, Trash2, Undo2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button, Card, TextInput } from '@/Components/Admin/ui';

const fileLabel = (name) => name.replace(/\.[^.]+$/, '');

function humanSize(bytes) {
    if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(1)} MB`;
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** Physical (shipped) or digital (downloaded): changes what the rest of the form asks for. */
export function ProductTypePicker({ value, onChange, types }) {
    const help = {
        physical: 'Shipped or picked up. Uses your shipping settings.',
        digital: 'E-books, courses, templates, music, software… Buyers download files after paying. No shipping.',
    };
    return (
        <Card title="Product type">
            <div className="grid gap-2" role="radiogroup" aria-label="Product type">
                {Object.entries(types).map(([key, label]) => (
                    <label key={key} className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition-colors ${value === key ? 'border-zinc-900 bg-zinc-50 ring-1 ring-zinc-900' : 'border-zinc-200 hover:border-zinc-300'}`}>
                        <input type="radio" name="type" value={key} checked={value === key} onChange={() => onChange(key)} className="mt-0.5 h-4 w-4 border-zinc-300 text-zinc-900 focus:ring-zinc-900" />
                        <span>
                            <span className="block text-sm font-semibold text-zinc-900">{label} product</span>
                            <span className="mt-0.5 block text-xs leading-relaxed text-zinc-500">{help[key]}</span>
                        </span>
                    </label>
                ))}
            </div>
        </Card>
    );
}

function Row({ icon: Icon, children, meta, onRemove, removed = false, error }) {
    return (
        <li className={`rounded-xl border p-3 ${removed ? 'border-dashed border-zinc-300 bg-zinc-50' : 'border-zinc-200'}`}>
            <div className="flex items-start gap-3">
                <span className={`mt-1 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${removed ? 'bg-zinc-100 text-zinc-400' : 'bg-violet-50 text-violet-700'}`}>
                    <Icon size={17} />
                </span>
                <div className={`min-w-0 flex-1 space-y-2 ${removed ? 'opacity-50' : ''}`}>
                    {children}
                    {meta && <p className="truncate text-xs text-zinc-500">{meta}</p>}
                </div>
                <button
                    type="button"
                    onClick={onRemove}
                    className={`mt-1 rounded-lg p-2 hover:bg-zinc-100 ${removed ? 'text-zinc-700' : 'text-red-600'}`}
                    aria-label={removed ? 'Undo remove' : 'Remove'}
                    title={removed ? 'Undo' : 'Remove'}
                >
                    {removed ? <Undo2 size={16} /> : <Trash2 size={16} />}
                </button>
            </div>
            {error && <p className="mt-2 text-xs font-medium text-red-600">{error}</p>}
        </li>
    );
}

/**
 * Digital products: the files (stored privately) and links buyers receive once
 * their order is paid, plus how many times and for how long they can download.
 */
export default function DigitalFilesEditor({ form, existing = [], maxFiles, maxUploadMb }) {
    const input = useRef(null);
    const [dragging, setDragging] = useState(false);
    const d = form.data;
    const e = form.errors;
    const removed = d.remove_files;
    const total = existing.filter((f) => !removed.includes(f.id)).length + d.new_files.length + d.new_links.length;
    const room = Math.max(0, maxFiles - total);
    const nameOf = (id) => d.files.find((f) => f.id === id)?.name ?? '';
    const urlOf = (id) => d.files.find((f) => f.id === id)?.url ?? '';

    const setExisting = (id, key, value) => form.setData('files', d.files.map((f) => (f.id === id ? { ...f, [key]: value } : f)));
    const toggleRemove = (id) => form.setData('remove_files', removed.includes(id) ? removed.filter((r) => r !== id) : [...removed, id]);

    const addFiles = (list) => {
        const files = Array.from(list).slice(0, room);
        const tooBig = files.filter((f) => f.size > maxUploadMb * 1048576);
        const ok = files.filter((f) => f.size <= maxUploadMb * 1048576);
        if (tooBig.length) form.setError('new_files', `${tooBig.map((f) => f.name).join(', ')}: larger than ${maxUploadMb} MB. Add a link (Google Drive, Dropbox…) for big files.`);
        else form.clearErrors('new_files');
        form.setData((data) => ({ ...data, new_files: [...data.new_files, ...ok], new_file_names: [...data.new_file_names, ...ok.map((f) => fileLabel(f.name))] }));
    };
    const removeNew = (i) =>
        form.setData((data) => ({ ...data, new_files: data.new_files.filter((_, x) => x !== i), new_file_names: data.new_file_names.filter((_, x) => x !== i) }));
    const setNewName = (i, v) => form.setData('new_file_names', d.new_file_names.map((n, x) => (x === i ? v : n)));
    const addLink = () => form.setData('new_links', [...d.new_links, { name: '', url: '' }]);
    const setLink = (i, key, v) => form.setData('new_links', d.new_links.map((l, x) => (x === i ? { ...l, [key]: v } : l)));
    const removeLink = (i) => form.setData('new_links', d.new_links.filter((_, x) => x !== i));

    return (
        <Card
            title="Files & downloads"
            description="What buyers receive once their order is paid: on their order page and in their confirmation email."
        >
            <p className="mb-4 flex items-start gap-2 rounded-xl bg-zinc-50 px-3 py-2.5 text-xs leading-relaxed text-zinc-600">
                <Lock size={14} className="mt-0.5 shrink-0" />
                Files are stored privately. Only customers with a paid order can download them, through their own personal links.
            </p>

            {total > 0 || removed.length > 0 ? (
                <ul className="space-y-2.5">
                    {existing.map((f, i) => {
                        const isRemoved = removed.includes(f.id);
                        const index = d.files.findIndex((x) => x.id === f.id);
                        return (
                            <Row
                                key={`e${f.id}`}
                                icon={f.kind === 'link' ? Link2 : FileText}
                                removed={isRemoved}
                                onRemove={() => toggleRemove(f.id)}
                                meta={f.kind === 'link' ? null : [f.original_name, f.size].filter(Boolean).join(' · ')}
                                error={e[`files.${index}.name`] || e[`files.${index}.url`]}
                            >
                                <TextInput aria-label="File name shown to buyers" value={nameOf(f.id)} onChange={(ev) => setExisting(f.id, 'name', ev.target.value)} maxLength={160} disabled={isRemoved} />
                                {f.kind === 'link' && <TextInput aria-label="Link address" type="url" value={urlOf(f.id)} onChange={(ev) => setExisting(f.id, 'url', ev.target.value)} maxLength={2048} disabled={isRemoved} />}
                            </Row>
                        );
                    })}
                    {d.new_files.map((file, i) => (
                        <Row key={`n${i}`} icon={FileText} onRemove={() => removeNew(i)} meta={`${file.name} · ${humanSize(file.size)} · uploads when you save`} error={e[`new_files.${i}`] || e[`new_file_names.${i}`]}>
                            <TextInput aria-label="File name shown to buyers" value={d.new_file_names[i] ?? ''} onChange={(ev) => setNewName(i, ev.target.value)} maxLength={160} />
                        </Row>
                    ))}
                    {d.new_links.map((link, i) => (
                        <Row key={`l${i}`} icon={Link2} onRemove={() => removeLink(i)} error={e[`new_links.${i}.name`] || e[`new_links.${i}.url`]}>
                            <TextInput aria-label="Link name shown to buyers" placeholder="Name, e.g. Video course" value={link.name} onChange={(ev) => setLink(i, 'name', ev.target.value)} maxLength={160} />
                            <TextInput aria-label="Link address" type="url" placeholder="https://" value={link.url} onChange={(ev) => setLink(i, 'url', ev.target.value)} maxLength={2048} />
                        </Row>
                    ))}
                </ul>
            ) : null}

            {room > 0 && (
                <div
                    onDragOver={(ev) => {
                        ev.preventDefault();
                        setDragging(true);
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={(ev) => {
                        ev.preventDefault();
                        setDragging(false);
                        addFiles(ev.dataTransfer.files);
                    }}
                    className={`mt-3 flex flex-col items-center gap-3 rounded-xl border-2 border-dashed px-4 py-6 text-center transition-colors ${dragging ? 'border-zinc-900 bg-zinc-100' : 'border-zinc-300'}`}
                >
                    <FilePlus2 size={24} strokeWidth={1.6} className="text-zinc-400" />
                    <p className="text-sm text-zinc-600">
                        Drop files here: PDF, EPUB, ZIP, MP3, MP4, PSD and more, up to <strong>{maxUploadMb} MB</strong> each.
                    </p>
                    <div className="flex flex-wrap justify-center gap-2">
                        <Button type="button" variant="secondary" onClick={() => input.current?.click()}>
                            <FilePlus2 size={16} /> Upload files
                        </Button>
                        <Button type="button" variant="secondary" onClick={addLink}>
                            <Link2 size={16} /> Add a link
                        </Button>
                    </div>
                    <p className="text-xs text-zinc-500">Links suit large files or courses hosted elsewhere (Google Drive, Dropbox, Vimeo, Notion…).</p>
                </div>
            )}
            <input
                ref={input}
                type="file"
                multiple
                className="hidden"
                onChange={(ev) => {
                    addFiles(ev.target.files);
                    ev.target.value = '';
                }}
            />
            {e.new_files && <p className="mt-3 text-xs font-medium text-red-600">{e.new_files}</p>}
            {removed.length > 0 && <p className="mt-3 text-xs text-amber-700">{removed.length} file(s) will be removed when you save. Customers who already bought it lose access to them.</p>}
            {form.progress && d.new_files.length > 0 && (
                <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-zinc-100">
                    <div className="h-full bg-zinc-900 transition-all" style={{ width: `${form.progress.percentage}%` }} />
                </div>
            )}

            <div className="mt-6 grid gap-4 border-t border-zinc-100 pt-5 sm:grid-cols-2">
                <TextInput
                    label="Download limit"
                    type="number"
                    inputMode="numeric"
                    min="1"
                    max="10000"
                    value={d.download_limit}
                    onChange={(ev) => form.setData('download_limit', ev.target.value)}
                    error={e.download_limit}
                    help="Times each file can be downloaded per purchase. Blank = unlimited."
                    optional
                />
                <TextInput
                    label="Links expire after (days)"
                    type="number"
                    inputMode="numeric"
                    min="1"
                    max="3650"
                    value={d.download_expiry_days}
                    onChange={(ev) => form.setData('download_expiry_days', ev.target.value)}
                    error={e.download_expiry_days}
                    help="Counted from payment. Blank = never expire."
                    optional
                />
            </div>
        </Card>
    );
}
