#!/usr/bin/env node
// Serve the repository on localhost (python -m http.server 8777).
// Run with Playwright and Chrome. An optional directory receives screenshots.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const host = new URL(process.argv[2] || 'http://127.0.0.1:8777');
assert(['127.0.0.1', 'localhost', '[::1]'].includes(host.hostname), 'Use a localhost harness');
const shots = process.argv[3];
if (shots) fs.mkdirSync(shots, { recursive: true });
const bundled = fs.readdirSync(path.join(__dirname, '../skins'), { withFileTypes: true })
    .filter(entry => entry.isDirectory()).map(entry => entry.name);

async function inspectPalette(page) {
    return page.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 1;
        const ctx = canvas.getContext('2d');
        const rgba = color => {
            ctx.clearRect(0, 0, 1, 1);
            ctx.fillStyle = color;
            ctx.fillRect(0, 0, 1, 1);
            return Array.from(ctx.getImageData(0, 0, 1, 1).data);
        };
        const over = (fg, bg) => bg.slice(0, 3).map((c, i) => (fg[i] * fg[3] + c * (255 - fg[3])) / 255).concat(255);
        const luminance = rgb => rgb.slice(0, 3).reduce((l, byte, i) => {
            const c = byte / 255;
            return l + [0.2126, 0.7152, 0.0722][i] * (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
        }, 0);
        function contrast(el) {
            const fg = rgba(getComputedStyle(el).color);
            const layers = [];
            for (let parent = el; parent; parent = parent.parentElement) {
                const bg = rgba(getComputedStyle(parent).backgroundColor);
                layers.unshift(bg);
                if (bg[3] === 255) break;
            }
            const bg = layers.reduce((back, front) => over(front, back), [255, 255, 255, 255]);
            const values = [luminance(over(fg, bg)), luminance(bg)].sort((a, b) => a - b);
            return (values[1] + 0.05) / (values[0] + 0.05);
        }
        const rows = [...document.querySelectorAll('[data-callout], [data-outcome]')].map(el => [
            el.dataset.callout || el.dataset.outcome,
            contrast(el.querySelector(':scope > div:last-child, :scope > span:last-child')),
            contrast(el.querySelector('i')),
        ]);
        const search = document.getElementById('mock-search-results');
        search.hidden = false;
        const searchContrast = contrast(search.querySelector('button'));
        search.hidden = true;
        return { rows, searchContrast };
    });
}

async function inspectMap(page, stock, mode, legacy) {
    const result = await page.evaluate(() => {
        const pane = document.querySelector('.leaflet-tile-pane');
        const probe = document.createElement('div');
        probe.style.filter = 'var(--ts-map-tile-filter)';
        document.body.append(probe);
        const result = {
            expected: getComputedStyle(probe).filter,
            pane: getComputedStyle(pane).filter,
            tile: getComputedStyle(pane.querySelector('.leaflet-tile')).filter,
            other: [...document.querySelectorAll('.leaflet-marker-pane, .leaflet-popup-pane, .leaflet-overlay-pane')]
                .map(el => getComputedStyle(el).filter),
        };
        probe.remove();
        return result;
    });
    assert.equal(result.other.length, 3);
    assert(result.other.every(filter => filter === 'none'), 'A non-tile pane is filtered');
    if (!stock) {
        assert.equal(result.pane, result.expected, 'The tile pane must use the skin token');
        assert.equal(result.tile, 'none', 'A tile must never add a second filter');
    } else if (mode === 'dark' && legacy) {
        assert.equal(result.pane, 'none');
        assert.notEqual(result.tile, 'none');
    } else {
        assert.equal(result.pane, mode === 'dark' ? 'brightness(0.65)' : 'none');
        assert.equal(result.tile, 'none');
    }
}

async function inspectSemanticTokens(page, mode) {
    const differences = await page.evaluate(mode => {
        const root = document.documentElement;
        root.style.setProperty('--ts-info', '#678fb0');
        root.style.setProperty('--ts-link', '#c00055');
        root.style.setProperty('--ts-accent', '#dfa000');
        root.style.setProperty('--ts-map-tile-filter', 'grayscale(0.6)');
        const probe = document.createElement('div');
        document.body.append(probe);
        const color = value => {
            probe.style.color = value;
            return getComputedStyle(probe).color;
        };
        const expected = mode === 'dark' ? {
            'sky-100': 'color-mix(in srgb, var(--ts-info) 25%, var(--ts-text-bright))',
            'sky-300': 'var(--ts-info)', 'sky-400': 'var(--ts-info)', 'sky-950': 'var(--ts-info-deep)',
        } : {
            'sky-50': 'color-mix(in srgb, var(--ts-info) 8%, var(--ts-surface))',
            'sky-100': 'color-mix(in srgb, var(--ts-info) 14%, var(--ts-surface))',
            'sky-200': 'color-mix(in srgb, var(--ts-info) 24%, var(--ts-surface))',
            'sky-600': 'color-mix(in srgb, var(--ts-info) 40%, var(--ts-text))',
            'sky-800': 'color-mix(in srgb, var(--ts-info) 18%, var(--ts-text))',
            'sky-900': 'color-mix(in srgb, var(--ts-info) 12%, var(--ts-text))',
        };
        const differences = Object.entries(expected).filter(([shade, expression]) => color('var(--tw-color-' + shade + ')') !== color(expression));
        probe.remove();
        return differences;
    }, mode);
    assert.deepEqual(differences, [], 'Sky must derive from information, independently of link and accent');
    await inspectMap(page, false, mode, false);
}

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const failures = [];
    try {
        const page = await browser.newPage({ viewport: { width: 1500, height: 1120 } });
        const mockup = (skin, mode, extra = '') => page.goto(new URL('/harness/mockup.html?skin=' + skin + '&mode=' + mode + extra, host).href);
        for (const skin of [...bundled, 'example', 'example-light', 'defaults', 'stock']) {
            for (const mode of ['light', 'dark']) {
                await mockup(skin, mode);
                const { rows, searchContrast } = await inspectPalette(page);
                assert.equal(rows.length, 7);
                if (searchContrast < 4.5) failures.push(skin + ' ' + mode + ' View all: text ' + searchContrast.toFixed(2));
                for (const [name, text, icon] of rows) {
                    // The stock amber icon is decorative (aria-hidden); the
                    // notice itself must still meet the text threshold.
                    if (text < 4.5 || (skin !== 'stock' && icon < 3)) failures.push(skin + ' ' + mode + ' ' + name + ': text ' + text.toFixed(2) + ', icon ' + icon.toFixed(2));
                }
                await inspectMap(page, skin === 'stock', mode, false);
                const capture = skin === 'terran' || skin === 'clock-tower-daylight' || skin === 'stock';
                if (shots && capture) {
                    await page.locator('#mock-first-run').screenshot({ path: path.join(shots, skin + '-' + mode + '-first-run.png') });
                    await page.locator('.mock-map').evaluate(el => el.scrollIntoView({ block: 'center' }));
                    await page.locator('.mock-map').screenshot({ path: path.join(shots, skin + '-' + mode + '-map.png') });
                }
            }
        }
        for (const mode of ['dark', 'light']) {
            await mockup('stock', mode, '&tiles=legacy');
            await inspectMap(page, true, mode, true);
            await mockup('terran', mode, '&tiles=legacy');
            await inspectMap(page, false, mode, true);
            await inspectSemanticTokens(page, mode);
        }
        await mockup('terran', 'dark', '&menu=search');
        await page.locator('#gsearch').focus();
        await page.keyboard.press('Tab');
        const button = page.getByRole('button', { name: 'View all' });
        assert(await button.evaluate(el => el.matches(':focus-visible')), 'View all must be reachable by Tab');
        assert(await button.evaluate(el => getComputedStyle(el).outlineStyle !== 'none'), 'View all needs a visible focus indicator');
        if (shots) await page.screenshot({ path: path.join(shots, 'search-focus.png'), clip: { x: 0, y: 0, width: 1500, height: 180 } });

        await page.getByRole('link', { name: 'stock', exact: true }).click();
        assert.equal(await page.locator('#skin-name').textContent(), 'stock');
        await inspectMap(page, true, 'dark', false);
        await page.getByRole('link', { name: 'terran', exact: true }).click();
        assert.equal(await page.locator('#skin-name').textContent(), 'terran');
        await inspectMap(page, false, 'dark', false);
        await page.locator('#skin-switcher').getByRole('link', { name: 'light', exact: true }).click();
        assert.equal(await page.locator('#skin-name').textContent(), 'terran');
        assert.equal(await page.locator('html').evaluate(el => el.classList.contains('dark')), false);
        await mockup('unlisted-skin', 'unlisted-mode');
        assert.equal(await page.locator('#skin-name').textContent(), 'terran');
        assert.equal(await page.locator('html').evaluate(el => el.classList.contains('dark')), true);

        await page.setViewportSize({ width: 1366, height: 900 });
        for (const skin of ['stock', 'clock-tower-daylight', 'organic']) {
            for (const mode of ['light', 'dark']) {
                await mockup(skin, mode, '&menu=api');
                await page.locator('#mock-api-menu .dropdown-submenu > a').hover();
                const menu = page.locator('#mock-api-menu .dropdown-submenu > .dropdown-menu');
                assert(await menu.isVisible(), 'The API submenu must open on hover');
                const bounds = await menu.evaluate(el => {
                    const rect = el.getBoundingClientRect();
                    return { left: rect.left, right: rect.right, viewport: innerWidth, width: el.clientWidth, content: el.scrollWidth };
                });
                assert(bounds.left >= 0 && bounds.right <= bounds.viewport && bounds.width >= bounds.content,
                    skin + ' ' + mode + ' API submenu clips: ' + JSON.stringify(bounds));
                if (shots && skin === 'organic') {
                    await page.screenshot({ path: path.join(shots, 'api-' + mode + '.png'), clip: { x: 0, y: 0, width: 1366, height: 260 } });
                }
            }
        }
        assert.deepEqual(failures, [], 'Callout and discovery contrast (4.5:1 text, 3:1 icons)');
        console.log('Pass: palettes, contrast, map filters, navbar focus and submenu layout, skin switching');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
