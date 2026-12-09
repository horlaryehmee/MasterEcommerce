import { usePage } from '@inertiajs/react';

/**
 * Website Content → Phone view: parts the owner hides on phones.
 * Returns `hide(key)`: a class that hides the element below 768px (the same
 * "phone" as useIsMobile), or '' when it shows. Desktop and tablet are never affected.
 */
export default function usePhoneHidden() {
    const hidden = usePage().props.store?.mobile_hidden ?? [];
    const hide = (key) => (hidden.includes(key) ? 'max-md:hidden' : '');
    hide.has = (key) => hidden.includes(key);
    return hide;
}
