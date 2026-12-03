#!/usr/bin/env node
// Browser check of the real upstream interactive graph with every bundled and
// example skin, including the publisher's mirrored modes. Local dev only.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const root = path.resolve(__dirname, '..');
const target = new URL(process.argv[2] || 'http://127.0.0.1:8000');
assert(['127.0.0.1', 'localhost', '[::1]'].includes(target.hostname), 'Use a localhost dev instance');
const base = fs.readFileSync(path.join(root, 'base/base.css'), 'utf8');
const lightBase = base.replace(/\/\* ts:dark-only[^*]*\*\/[\s\S]*?\/\* ts:end-dark-only \*\/\n?/g, '')
    .replaceAll('html.dark:has(link[data-ts-orn])', 'html.dark:has(link[data-ts-orn-light])')
    .replaceAll('html.dark', 'html:not(.dark)') + '\n' + fs.readFileSync(path.join(root, 'base/light.css'), 'utf8');
const skins = [];
for (const kind of ['skins', 'examples']) {
    for (const entry of fs.readdirSync(path.join(root, kind), { withFileTypes: true })) {
        const file = path.join(root, kind, entry.name, 'skin.css');
        if (!entry.isDirectory() || !fs.existsSync(file)) continue;
        const css = fs.readFileSync(file, 'utf8');
        const native = /^html\.dark \{$/m.test(css) ? 'dark' : 'light';
        const mirrored = native === 'dark' ? css.replace(/^html\.dark \{$/gm, 'html:not(.dark) {')
            : css.replace(/^html:not\(\.dark\) \{$/gm, 'html.dark {');
        skins.push({ name: `${kind}/${entry.name}`, dark: native === 'dark' ? css : mirrored,
            light: native === 'light' ? css : mirrored });
    }
}

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        await page.goto(new URL('/graphs?type=port_bits&id=1', target).href, { waitUntil: 'networkidle' });
        if (!(await page.locator('canvas').count())) {
            await page.getByRole('button', { name: 'Graph settings' }).click();
            await page.getByText('Interactive graphs', { exact: true }).click();
            await page.waitForLoadState('networkidle');
        }
        await page.locator('canvas').first().waitFor({ timeout: 15000 });
        const box = page.locator('[x-data^="timeSeriesGraph("] > [x-ref="box"]').first();
        assert(await box.count(), 'The upstream interactive graph was not found');
        assert(await box.locator('canvas').count(), 'The interactive graph has no canvas');
        for (const skin of skins) {
            for (const mode of ['dark', 'light']) {
                await page.evaluate(mode => {
                    document.querySelectorAll('link[data-theme-selector], style[data-graph-test]').forEach(el => el.remove());
                    document.documentElement.classList.toggle('dark', mode === 'dark');
                }, mode);
                for (const content of [mode === 'dark' ? base : lightBase, skin[mode]]) {
                    const style = await page.addStyleTag({ content });
                    await style.evaluate(el => el.setAttribute('data-graph-test', ''));
                }
                const result = await box.evaluate(el => {
                    const style = getComputedStyle(el);
                    const pixel = color => {
                        const canvas = document.createElement('canvas');
                        canvas.width = canvas.height = 1;
                        const ctx = canvas.getContext('2d');
                        ctx.fillStyle = color;
                        ctx.fillRect(0, 0, 1, 1);
                        return Array.from(ctx.getImageData(0, 0, 1, 1).data);
                    };
                    return { background: pixel(style.backgroundColor), color: pixel(style.color) };
                });
                const bg = result.background, fg = result.color;
                assert(bg[3] === 255, `${skin.name} ${mode}: graph background is transparent: ${bg}`);
                const luminance = rgb => rgb.slice(0, 3).map(c => c / 255).map(c => c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)
                    .reduce((sum, c, i) => sum + c * [0.2126, 0.7152, 0.0722][i], 0);
                const a = luminance(bg), b = luminance(fg);
                const contrast = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
                assert(contrast >= 4.5, `${skin.name} ${mode}: graph foreground contrast ${contrast.toFixed(2)}:1`);
                console.log(`ok: ${skin.name} ${mode}: opaque plot surface, ${contrast.toFixed(2)}:1 text contrast`);
            }
        }
        await page.evaluate(() => document.documentElement.style.setProperty('--ts-surface', 'rgba(16, 24, 32, .4)'));
        const custom = await box.evaluate(el => {
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 1;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = getComputedStyle(el).backgroundColor;
            ctx.fillRect(0, 0, 1, 1);
            return Array.from(ctx.getImageData(0, 0, 1, 1).data);
        });
        assert.deepEqual(custom, [16, 24, 32, 255], 'A translucent custom skin surface must not reveal the page texture');
        await page.evaluate(() => document.documentElement.style.removeProperty('--ts-surface'));
        console.log('ok: translucent custom surface is made opaque');
        await page.setViewportSize({ width: 390, height: 844 });
        await page.waitForTimeout(500); // Let the graph's resize observer settle.
        assert(!await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), 'Narrow viewport overflows');
        console.log('ok: narrow viewport has no document overflow');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
