#!/usr/bin/env python3
"""Chromium smoke test using shipped CSS/JS and in-memory report fixtures.

Requires Python Playwright and Chromium. No live server or network access.
"""
from __future__ import annotations

from pathlib import Path
import json
import shutil

from playwright.sync_api import sync_playwright

MEDIA = Path(__file__).resolve().parents[1] / 'com_pungaanalytics' / 'media'
CSS = (MEDIA / 'css' / 'admin-0.15.2.css').read_text()
JS = (MEDIA / 'js' / 'report-sort-0.15.2.js').read_text()


def report(descending: bool = False) -> str:
    """Simulate a server-rendered, sorted report form."""
    next_direction = 'asc' if descending else 'desc'
    arrow = '▼' if descending else '▲'
    first, second = (9, 1) if descending else (1, 9)
    return f'''<form id="adminForm" name="adminForm"><input type="hidden" name="view" value="report">
    <div class="pa-panel__body--flush" style="width:220px"><table id="pa-report-table" class="pa-table" style="width:100%">
    <thead><tr><th>Title</th><th aria-sort="{'descending' if descending else 'ascending'}"><a class="pa-sort-link" href="about:blank?view=report&amp;sort=count&amp;direction={next_direction}#pa-report-table"><span class="pa-sort-tail">Count<span class="pa-sort-indicator">{arrow}</span></span></a></th></tr></thead>
    <tbody><tr><td>Very long content which competes for width</td><td class="pa-count">{first}</td></tr><tr><td>Another row</td><td>{second}</td></tr></tbody></table></div></form>'''


def main() -> None:
    """Verify report sorting, focus preservation and nowrap header tails."""
    # The browser has an opaque about:blank origin. Stub fetch and pushState to exercise
    # the real enhancement without navigation, while leaving its DOM operations intact.
    responses = json.dumps({'asc': report(False), 'desc': report(True)})
    stub = '''window.__sortResponses = %s;
    window.fetch = async (url) => ({ok:true, redirected:false, text: async () =>
        '<aside id="sidebar">Replacement sidebar</aside>' + window.__sortResponses[url.searchParams.get('direction')]});
    history.pushState = (state, title, url) => { window.__lastSort = url.searchParams.get('direction'); };
    ''' % responses
    html = f'''<!doctype html><meta charset="utf-8"><style>{CSS}</style>
    <aside id="sidebar" data-state="expanded">Sidebar</aside>{report()}
    <div style="width:85px"><table class="pa-table" style="width:100%"><thead><tr><th><a class="pa-sort-link" href="#">Long multiword <span class="pa-sort-tail">Total<span class="pa-sort-indicator">▼</span></span></a></th></tr></thead></table></div>
    <script>{stub}\n{JS}</script>'''
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path=shutil.which('chromium'), args=['--no-sandbox'])
        page = browser.new_page(viewport={'width': 700, 'height': 800})
        page.set_content(html)
        page.evaluate("document.getElementById('sidebar').dataset.marker = 'original'")
        for i, desired in enumerate(['desc', 'asc']):
            page.locator('#adminForm .pa-sort-link').click()
            page.wait_for_function('d => window.__lastSort === d', arg=desired, timeout=5000)
            assert page.locator('#adminForm tbody tr:first-child td:last-child').inner_text() == ('9' if desired == 'desc' else '1')
            assert page.locator('#sidebar').get_attribute('data-state') == 'expanded'
            assert page.locator('#sidebar').get_attribute('data-marker') == 'original'
            assert page.locator('#adminForm th[aria-sort]').get_attribute('aria-sort') == ('descending' if desired == 'desc' else 'ascending')
            assert page.locator('#adminForm .pa-sort-link').evaluate('(el) => el === document.activeElement')
            print(f'PASS: full report sort {i+1}, original sidebar and focused heading retained')
        for width in [320, 700, 1600]:
            page.set_viewport_size({'width': width, 'height': 800})
            for label in page.locator('.pa-sort-tail').all():
                same_line = label.evaluate('''el => { const r = document.createRange(); r.selectNode(el.firstChild); const a = r.getBoundingClientRect(); const b = el.querySelector('.pa-sort-indicator').getBoundingClientRect(); return Math.min(a.bottom,b.bottom) > Math.max(a.top,b.top) && b.left >= a.right - 1; }''')
                assert same_line, f'Header wraps at viewport {width}'
            print(f'PASS: Count and multiword Total heading tails stay together at {width}px')
        browser.close()


if __name__ == '__main__':
    main()
