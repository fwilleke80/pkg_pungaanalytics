#!/usr/bin/env python3
"""Exercise the shipped SVG templates and CSS/JS against real Bootstrap 5.

Usage: python tests/chart_browser.py /path/to/bootstrap.bundle.min.js /path/to/bootstrap.min.css
Bootstrap is a test dependency only; Joomla supplies it at runtime.
"""
from __future__ import annotations

from pathlib import Path
import shutil
import subprocess
import sys

from playwright.sync_api import Page, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
MEDIA = ROOT / 'com_pungaanalytics' / 'media'
CSS = (MEDIA / 'css' / 'admin-0.15.4.css').read_text()
JS = (MEDIA / 'js' / 'chart-interaction-0.15.4.js').read_text()
SORT_JS = (MEDIA / 'js' / 'report-sort-0.15.4.js').read_text()
MARKUP = subprocess.check_output(['php', str(ROOT / 'tests' / 'chart_fixture.php')], text=True)


def html(bootstrap: str = '', bootstrap_css: str = '', extra: str = '') -> str:
    """Return a page using the shipped templates, core Bootstrap and JS."""
    return f'''<!doctype html><meta charset="utf-8"><style>{bootstrap_css}\n{CSS}\nbody{{padding:30px;}} #bars,#sentinel{{width:100%;}} #pie,#single{{width:340px;display:inline-block;vertical-align:top}}</style>
    <aside id="sidebar">Original sidebar</aside><form id="adminForm"><input type="hidden" name="view" value="report"><a class="pa-sort-link" href="about:blank?view=report&amp;sort=count">Count</a>{MARKUP}</form><script>{bootstrap}</script><script>{extra}\n{JS}\n{SORT_JS}</script>'''


def tooltip(page: Page, expected: str) -> None:
    """Check that Bootstrap has rendered exactly the expected plain text."""
    tip = page.locator('.pa-chart-tooltip.show .tooltip-inner')
    tip.wait_for(timeout=1000)
    assert tip.inner_text() == expected, tip.inner_text()
    assert page.locator('.pa-chart-tooltip').count() == 1
    assert tip.locator('b').count() == 0


def main() -> None:
    """Validate hover, keyboard, hit areas, fallback and replacement cleanup."""
    bootstrap, bootstrap_css = (Path(arg).read_text() for arg in sys.argv[1:3])
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path=shutil.which('chromium'), args=['--no-sandbox'])
        page = browser.new_page(viewport={'width': 1200, 'height': 1200}, reduced_motion='reduce')
        errors: list[str] = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        # Return a fresh copy of the server-rendered form for the sorting test.
        stub = '''window.fetch = async () => ({ok:true, redirected:false, text: async () => window.__report});
        history.pushState = () => {};'''
        page.set_content(html(bootstrap, bootstrap_css, stub))
        page.evaluate('window.__report = document.querySelector("#adminForm").outerHTML')
        assert page.locator('.pa-chart-datum[tabindex="0"] title').count() == 0
        assert page.locator('#bars .pa-chart-datum[tabindex="0"]').count() == 2
        assert page.locator('#pie path.pa-chart-datum').count() == 3
        assert page.locator('#single circle.pa-chart-datum').count() == 1
        bar = page.locator('#bars .pa-chart-datum').first
        sibling = page.locator('#bars .pa-chart-datum').nth(1)
        before = bar.bounding_box()
        bar.hover()
        assert bar.evaluate('el => getComputedStyle(el).filter') != 'none'
        assert float(sibling.evaluate('el => getComputedStyle(el).opacity')) < .6
        assert before == bar.bounding_box()
        tooltip(page, 'Monday · Visits: 80')
        print('PASS: real Bootstrap bar tooltip, immediate highlight, sibling dimming, unchanged geometry')
        page.mouse.move(1, 1)
        assert page.locator('.pa-chart-tooltip').count() == 0
        # Hit-test actual sector midpoints rather than path bounding-box centres.
        pie_svg = page.locator('#pie .pa-pie-chart svg')
        box = pie_svg.bounding_box()
        import math
        for fraction, label in [(0.30, '<b>Chrome</b>: 60 (60.0%)'), (0.725, 'Safari: 25 (25.0%)'), (0.925, 'Other: 15 (15.0%)')]:
            angle = fraction * 2 * math.pi - math.pi / 2
            x = box['x'] + box['width'] * (.5 + .32 * math.cos(angle))
            y = box['y'] + box['height'] * (.5 + .32 * math.sin(angle))
            page.mouse.move(x, y)
            tooltip(page, label)
            assert page.locator('#pie .pa-chart-datum:hover').count() == 1
            assert page.locator('#pie .pa-chart-datum:hover').evaluate('el => getComputedStyle(el).filter') != 'none'
        print('PASS: all pie sectors hit-test independently, show count and percentage, escape HTML')
        page.locator('#single circle.pa-chart-datum').hover()
        tooltip(page, 'Only: 10 (100.0%)')
        print('PASS: single-slice 100% pie and zero-count handling')
        page.mouse.move(1, 1)
        bar.focus()
        tooltip(page, 'Monday · Visits: 80')
        page.keyboard.press('Escape')
        assert page.locator('.pa-chart-tooltip').count() == 0
        assert bar.get_attribute('aria-label') == 'Monday · Visits: 80'
        print('PASS: keyboard focus, accessible name and Escape dismissal')
        page.locator('#sentinel .pa-chart-datum').first.hover()
        tooltip(page, '2026-12-01 UTC · Blocked: 80')
        print('PASS: Sentinel protection activity tooltip')
        # Use the actual report-sort code with a simulated response; active tooltip is cleared.
        page.evaluate('''() => {
            const next = document.querySelector('#adminForm').cloneNode(true);
            next.querySelectorAll('[data-pa-chart-tip]').forEach(el => {
                const t = document.createElementNS('http://www.w3.org/2000/svg', 'title');
                t.textContent = el.dataset.paChartTip; el.append(t); delete el.dataset.paChartTip;
                el.removeAttribute('aria-describedby');
            });
            window.__report = next.outerHTML;
            document.querySelector('#adminForm .pa-sort-link').click();
        }''')
        page.wait_for_function("!document.querySelector('.pa-chart-tooltip')")
        assert page.locator('#sidebar').inner_text() == 'Original sidebar'
        page.mouse.move(1, 1)
        page.locator('#bars .pa-chart-datum').nth(1).hover()
        tooltip(page, 'Tuesday · Visits: 50')
        print('PASS: in-place report sorting cleans up active tooltip and prepares new SVG elements')
        assert not errors, errors
        fallback = browser.new_page(viewport={'width': 1200, 'height': 1200})
        fallback.set_content(html())
        assert fallback.locator('#bars .pa-chart-datum').first.locator('title').text_content() == 'Monday · Visits: 80'
        fallback.locator('#bars .pa-chart-datum').first.hover()
        assert fallback.locator('.pa-chart-tooltip').count() == 0
        print('PASS: missing Bootstrap asset retains native SVG title')
        browser.close()


if __name__ == '__main__':
    main()
