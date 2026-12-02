/**
 * Enhance SVG chart data with Joomla's Bootstrap tooltip, creating at most one
 * tooltip instance at a time even for long date ranges. Keep native SVG titles
 * when the core asset is unavailable.
 * @return {void}
 */
(() =>
{
    const selector = 'svg .pa-chart-datum[tabindex="0"]';
    let hovered = null;
    let focused = null;
    let active = null;
    let tooltip = null;
    let timer = null;

    /**
     * Remove the current tooltip and cancel any pending show operation.
     * @return {void}
     */
    const clear = () =>
    {
        window.clearTimeout(timer);
        timer = null;
        if (tooltip)
        {
            tooltip.hide();
            tooltip.dispose();
            tooltip = null;
        }
        active = null;
    };

    /**
     * Set accessible labels and suppress duplicate native tooltips only if the
     * Joomla tooltip API is available.
     * @param {Document|Element} root Chart container.
     * @return {void}
     */
    const prepare = (root) =>
    {
        root.querySelectorAll(selector).forEach((datum) =>
        {
            const title = datum.querySelector('title');
            if (!title)
            {
                return;
            }
            datum.setAttribute('aria-label', title.textContent);
            if (window.bootstrap?.Tooltip)
            {
                datum.dataset.paChartTip = title.textContent;
                title.remove();
            }
        });
    };

    /**
     * Select a data point and schedule its tooltip. Highlighting is pure CSS
     * and does not wait for this delay.
     * @param {SVGElement|null} datum Selected chart datum.
     * @return {void}
     */
    const select = (datum) =>
    {
        if (datum === active)
        {
            return;
        }
        clear();
        if (!datum?.dataset.paChartTip || !window.bootstrap?.Tooltip)
        {
            return;
        }
        active = datum;
        timer = window.setTimeout(() =>
        {
            if (active !== datum || !datum.isConnected)
            {
                clear();
                return;
            }
            try
            {
                tooltip = new window.bootstrap.Tooltip(datum,
                {
                    title: datum.dataset.paChartTip,
                    trigger: 'manual',
                    placement: 'auto',
                    container: document.body,
                    html: false,
                    animation: false,
                    customClass: 'pa-chart-tooltip',
                });
                tooltip.show();
            }
            catch (error)
            {
                // A custom administrator template may lack a working tooltip
                // asset. Fall back to the original native tooltip for this datum.
                clear();
                const title = document.createElementNS('http://www.w3.org/2000/svg', 'title');
                title.textContent = datum.dataset.paChartTip;
                datum.prepend(title);
                delete datum.dataset.paChartTip;
            }
        }, 100);
    };

    /**
     * Resolve delegated events to a focusable chart mark.
     * @param {EventTarget|null} target Event target.
     * @return {SVGElement|null}
     */
    const findDatum = (target) => target instanceof Element ? target.closest(selector) : null;

    const initialise = () =>
    {
        prepare(document);
        document.addEventListener('pointerover', (event) =>
        {
            const datum = findDatum(event.target);
            if (datum && datum !== findDatum(event.relatedTarget) && event.pointerType !== 'touch')
            {
                hovered = datum;
                select(datum);
            }
        });
        document.addEventListener('pointerout', (event) =>
        {
            const datum = findDatum(event.target);
            if (datum && datum === hovered && datum !== findDatum(event.relatedTarget))
            {
                hovered = null;
                select(focused);
            }
        });
        document.addEventListener('focusin', (event) =>
        {
            focused = findDatum(event.target);
            if (focused)
            {
                select(focused);
            }
        });
        document.addEventListener('focusout', (event) =>
        {
            if (findDatum(event.target) === focused && focused)
            {
                focused = null;
                select(hovered);
            }
        });
        document.addEventListener('keydown', (event) =>
        {
            if (event.key === 'Escape')
            {
                clear();
            }
        });
        document.addEventListener('pa:report-before-replace', () =>
        {
            hovered = null;
            focused = null;
            clear();
        });
        document.addEventListener('pa:report-after-replace', (event) => prepare(event.target));
        window.addEventListener('blur', () =>
        {
            hovered = null;
            focused = null;
            clear();
        });
    };

    // Joomla's Bootstrap assets are ES modules; DOMContentLoaded follows them.
    if (document.readyState === 'complete')
    {
        initialise();
    }
    else
    {
        document.addEventListener('DOMContentLoaded', initialise, { once: true });
    }
})();
