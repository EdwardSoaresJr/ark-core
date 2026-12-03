/**
 * Resolve a form's submit URL without reading `form.action`.
 *
 * Named controls such as `<input name="action">` shadow HTMLFormElement.action and
 * stringify as "[object HTMLInputElement]", which breaks worksheet POSTs
 * (e.g. warranty assign → /app/repair-orders/[object%20HTMLInputElement]).
 */
export function formSubmitUrl(form, base = (typeof window !== 'undefined' ? window.location.href : 'http://localhost/')) {
    if (! (form instanceof HTMLFormElement)) {
        return base;
    }

    const raw = form.getAttribute('action');

    if (raw === null || String(raw).trim() === '') {
        return base;
    }

    try {
        return new URL(raw, base).href;
    } catch {
        return String(raw);
    }
}
