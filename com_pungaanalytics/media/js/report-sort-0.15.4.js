/**
 * Sort full reports without replacing Joomla's administrator sidebar.
 * Ordinary links remain the fallback for modified clicks, errors and disabled JS.
 * @return {void}
 */
(() =>
{
    let pending = null;
    let lastReportLocation = location.pathname + location.search;
    document.addEventListener('click', async (event) =>
    {
        const link = event.target.closest('a.pa-sort-link');
        const form = document.getElementById('adminForm');
        if (!link || !form?.contains(link) || event.defaultPrevented || event.button !== 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target)
        {
            return;
        }
        const url = new URL(link.href, location.href);
        if (url.origin !== location.origin || url.searchParams.get('view') !== 'report')
        {
            return;
        }
        event.preventDefault();
        if (pending)
        {
            pending.abort();
        }
        const controller = new AbortController();
        pending = controller;
        form.setAttribute('aria-busy', 'true');
        try
        {
            const response = await fetch(url, { credentials: 'same-origin', signal: controller.signal, cache: 'no-store' });
            if (!response.ok || response.redirected)
            {
                throw new Error('Report navigation required');
            }
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = page.getElementById('adminForm');
            if (!next || next.querySelector('input[name="view"]')?.value !== 'report')
            {
                throw new Error('Report not available');
            }
            if (controller.signal.aborted)
            {
                return;
            }
            // Keep the surrounding Joomla menu, its current expansion state and toolbar intact.
            const replacement = document.importNode(next, true);
            form.dispatchEvent(new CustomEvent('pa:report-before-replace', { bubbles: true }));
            form.replaceWith(replacement);
            replacement.dispatchEvent(new CustomEvent('pa:report-after-replace', { bubbles: true }));
            history.pushState({ paReportSort: true }, '', url);
            lastReportLocation = location.pathname + location.search;
            const selectedSort = url.searchParams.get('sort');
            const newLink = Array.from(replacement.querySelectorAll('a.pa-sort-link')).find((candidate) =>
                new URL(candidate.href, location.href).searchParams.get('sort') === selectedSort);
            newLink?.focus({ preventScroll: true });
        }
        catch (error)
        {
            if (!controller.signal.aborted)
            {
                location.assign(url);
            }
        }
        finally
        {
            if (pending === controller)
            {
                pending = null;
                form.removeAttribute('aria-busy');
            }
        }
    });
    window.addEventListener('popstate', () =>
    {
        if (location.pathname + location.search !== lastReportLocation)
        {
            location.reload();
        }
    });
})();
