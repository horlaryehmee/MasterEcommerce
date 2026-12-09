import { Link, useForm } from '@inertiajs/react';
import { CheckCircle2, Loader2, MailX } from 'lucide-react';
import StoreLayout from '@/Layouts/StoreLayout';

/**
 * "Don't send me review or reminder emails" from an email footer. A button
 * confirms it (mail scanners that open links never unsubscribe anyone).
 */
export default function Unsubscribe({ email, done, action }) {
    const form = useForm({});

    return (
        <StoreLayout>
            <div className="container-page flex justify-center py-16 sm:py-24">
                <div className="w-full max-w-md rounded-3xl border border-stone-200 bg-white p-6 text-center sm:p-8">
                    {done ? (
                        <>
                            <CheckCircle2 size={40} className="mx-auto text-emerald-600" />
                            <h1 className="mt-4 text-2xl font-bold tracking-tight text-stone-950">You’re unsubscribed</h1>
                            <p className="mt-2 text-[15px] text-stone-600">
                                We won’t send review requests or cart reminders to <strong className="break-all text-stone-900">{email}</strong>. You’ll still get emails about orders you place.
                            </p>
                        </>
                    ) : (
                        <>
                            <MailX size={40} className="mx-auto text-stone-400" />
                            <h1 className="mt-4 text-2xl font-bold tracking-tight text-stone-950">Stop these emails?</h1>
                            <p className="mt-2 text-[15px] text-stone-600">
                                We’ll stop sending review requests and cart reminders to <strong className="break-all text-stone-900">{email}</strong>. You’ll still get emails about orders you place.
                            </p>
                            <button type="button" disabled={form.processing} onClick={() => form.post(action, { preserveScroll: true })} className="btn-primary mt-6 h-12 w-full text-base">
                                {form.processing && <Loader2 size={18} className="animate-spin" />} Yes, stop these emails
                            </button>
                        </>
                    )}
                    <Link href="/" className="mt-4 inline-block text-sm font-medium text-stone-600 underline-offset-2 hover:underline">
                        Back to the shop
                    </Link>
                </div>
            </div>
        </StoreLayout>
    );
}
