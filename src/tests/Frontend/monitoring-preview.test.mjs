import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';
import { chromium } from '@playwright/test';
import postcss from 'postcss';
import tailwindcss from 'tailwindcss';
import loadConfig from 'tailwindcss/loadConfig.js';

const read = (path) => readFileSync(resolve(path), 'utf8').replaceAll('\r\n', '\n');
const fixtureDirectory = resolve(process.env.ATHENA_MONITORING_BROWSER_FIXTURE_DIRECTORY || '../tmp');
const app = read('resources/js/app.js');
const previewSource = app.slice(app.indexOf('const documentPreviewForm ='), app.indexOf("Alpine.data('monitoringToolForm',"));
const controllers = app.slice(app.indexOf("Alpine.data('monitoringToolForm',"), app.indexOf("Alpine.data('noticeToProceedForm',"));
const datePicker = app.slice(app.indexOf("Alpine.data('datePicker',"), app.indexOf("Alpine.data('dateTimePicker',"));
const dateHelpers = app.slice(app.indexOf('function normalizeIsoDate('), app.indexOf("Alpine.data('notificationMenu',"));
const previewHelpers = read('resources/js/document-writing-toolbar.js').replaceAll('export ', '')
    + read('resources/js/proposal-preview-workspace.js').replaceAll('export ', '')
    + read('resources/js/proposal-paper-workspace.js').replace(/^import .+;\n/gm, '').replaceAll('export ', '');
const image = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jz1kAAAAASUVORK5CYII=', 'base64');

const longEvidenceName = '918849501_1471841044880672_9045385176500915426_'.repeat(3) + 'evidence.png';

async function assertFilenameFits(locator) {
    await locator.waitFor();
    const fits = await locator.evaluate(element => {
        const bounds = element.getBoundingClientRect();
        const range = element.ownerDocument.createRange();
        range.selectNodeContents(element);

        return [...range.getClientRects()].every(rect => rect.left >= bounds.left - 1 && rect.right <= bounds.right + 1);
    });
    assert.ok(fits, 'The full filename should wrap inside its control');
}

const fitStylesheet = 'resources/css/report-preview-fit.css';
function inlinePreviewStyles(path) {
    const template = read(path);

    return template.match(/<style>([\s\S]*?)<\/style>/)[1]
        + (template.includes(fitStylesheet) ? read(fitStylesheet) : '');
}

const previewSheets = [
    ['Monitoring Tool', 'monitoring-preview-page', 'monitoring-sheet', 1248, read('resources/css/monitoring-tool-print.css')],
    ['Progress Report', 'progress-report-preview-page', 'progress-report-sheet', 816, read('resources/css/progress-report-print.css')],
    ['Terminal Report', '', 'sheet', 794, inlinePreviewStyles('resources/views/faculty/progress-reports/terminal-preview.blade.php')],
    ['Coordinator Quarterly Report', '', '', 816, inlinePreviewStyles('resources/views/research_coordinator/report-print.blade.php')],
];

for (const [name, bodyClass, sheetClass, paperWidth, css] of previewSheets) {
    test('the ' + name + ' fits the iframe before preview scripts run and prints at normal scale', async () => {
        const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
        try {
            const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
            await page.setContent('<iframe style="width: 377px; height: 520px; border: 0"></iframe>');
            const frame = page.locator('iframe');
            await frame.evaluate((element, { css, bodyClass, sheetClass }) => {
                element.srcdoc = '<!doctype html><style>' + css + '</style>'
                    + '<body class="' + bodyClass + '"><main data-paper-sheet class="' + sheetClass + '">'
                    + '<table><tr><td>Activities</td><td>Findings and recommendations</td></tr></table></main></body>';
            }, {
                css: css.replace(/@import ['"]\.\/report-preview-fit\.css['"];/, () => read(fitStylesheet)),
                bodyClass,
                sheetClass,
            });
            const sheet = frame.contentFrame().locator('[data-paper-sheet]');
            await sheet.waitFor();
            for (const width of [377, 310, 516, 900, 1350]) {
                await frame.evaluate((element, width) => { element.style.width = width + 'px'; }, width);
                const size = await sheet.evaluate(element => {
                    const bounds = element.getBoundingClientRect();
                    const root = element.ownerDocument.documentElement;
                    return {
                        left: bounds.left, right: bounds.right, width: bounds.width,
                        paperWidth: element.offsetWidth, viewport: root.clientWidth, scroll: root.scrollWidth,
                    };
                });
                assert.ok(size.left >= 0 && size.right <= size.viewport + 1, 'The full sheet should be visible at ' + width + 'px: ' + JSON.stringify(size));
                assert.ok(Math.abs(size.paperWidth - paperWidth) <= 1, 'The sheet should retain its paper layout at ' + width + 'px');
                assert.ok(size.width >= Math.min(size.viewport, paperWidth) * 0.9, 'The sheet should use the available preview width');
                assert.ok(size.scroll <= size.viewport + 1, 'Fit width should avoid horizontal scrolling');
            }
            await frame.evaluate(element => { element.contentDocument.body.style.zoom = '0.3'; });
            await page.emulateMedia({ media: 'print' });
            assert.equal(await sheet.evaluate(element => getComputedStyle(element.ownerDocument.body).zoom), '1');
        } finally {
            await browser.close();
        }
    });
}

test('monitoring previews use the proposal paper panel with live edits, images and accessible full view', async () => {
    if (!process.env.ATHENA_MONITORING_USE_EXISTING_FIXTURES) {
        execFileSync('php', ['artisan', 'test', '--compact', 'tests/Feature/MonitoringPageLoadingTest.php', '--filter=monitoring report forms share'], {
            cwd: resolve('.'), encoding: 'utf8', maxBuffer: 3 * 1024 * 1024,
            env: { ...process.env, ATHENA_TEST_PRESERVE_DATABASE: '1', ATHENA_MONITORING_BROWSER_FIXTURE_DIRECTORY: fixtureDirectory },
        });
    }
    const styles = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(read('resources/css/app.css'), { from: undefined });
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const type of ['monitoring', 'progress', 'terminal']) {
            for (const width of [1440, 390]) {
                for (const dark of [false, true]) {
                    const page = await browser.newPage({ viewport: { width, height: 1000 }, reducedMotion: 'reduce' });
                    const errors = [];
                    page.on('pageerror', (error) => errors.push(error.message));
                    await page.setContent(`<html class="${dark ? 'dark' : ''}"><style>${styles.css}\n${read('resources/css/proposal-paper-workspace.css')}</style>
                        <body data-app-shell><div style="height:120px">Application header</div>
                        <main class="mx-auto max-w-[90rem] p-4">${readFileSync(resolve(fixtureDirectory, `monitoring-preview-${type}.html`), 'utf8')}</main></body></html>`);
                    await page.locator('[data-assistant-report-editor]').evaluateAll(editors => editors.forEach(editor => editor.remove()));
                    await page.addScriptTag({ content: `${previewHelpers}\n${previewSource}\n${dateHelpers}
                        const uploadRequest=(url,options)=>window.fetch(url,options);
                        const submitFileUploadForm=async(form)=>{form.submit();return true;};
                        window.previewRequests=[];window.savedDrafts=[];window.previewFailure=false;window.previewDelay=0;
                        window.fetch=async(url,options)=>{
                            const fields=[...options.body.entries()];
                            if(url.includes('/draft')) {
                                window.savedDrafts.push(fields);
                                return {ok:true,status:200,json:async()=>({draft_version:window.savedDrafts.length,draft_id:12345})};
                            }
                            window.previewRequests.push(fields);
                            await new Promise(resolve=>setTimeout(resolve,window.previewDelay));
                            if(window.previewFailure) return {ok:false,status:422,json:async()=>({errors:{report:['Please review the report details.']}})};
                            const photo=fields.find(([name,value])=>value instanceof File && value.size && name!=='attachment');
                            const text=fields.filter(([,value])=>typeof value==='string').map(([,value])=>value).join(' ');
                            return {ok:true,status:200,text:async()=>'<html><style>body{margin:0;padding:20px;background:#e2e8f0}.sheet{box-sizing:border-box;width:${type === 'monitoring' ? '297mm' : '210mm'};min-height:297mm;padding:24mm;background:white;font:16px Arial}img{width:80px;height:80px}</style><body><article class="sheet"><h1>${type} report</h1><p>'+text+'</p>'+(photo?'<figure><img data-preview-file-input="'+photo[0]+'"><figcaption>Field evidence</figcaption></figure>':'')+'</article></body></html>'};
                        };
                        document.addEventListener('alpine:init',()=>{
                            ${datePicker}
                            const register=Alpine.data.bind(Alpine);
                            Alpine.data=(name,factory)=>register(name,(config)=>{
                                const state=factory(config);const initialize=state.init;
                                state.init=function(){window.monitorState=this;initialize.call(this)};
                                return state;
                            });
                            ${controllers}
                        });
                    ` });
                    await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.min.js') });
                    await page.waitForFunction(() => Boolean(window.monitorState));
                    const workspace = page.locator('[data-monitoring-paper-workspace]');
                    const form = workspace.locator('form[x-ref="form"]');
                    const back = workspace.getByRole('link', { name: 'Back to monitoring', exact: true });
                    await back.waitFor();
                    assert.equal(await back.evaluate(element => getComputedStyle(element).position), 'fixed');
                    assert.ok((await back.getAttribute('href')).endsWith('#project-monitoring'));
                    const draftDock = workspace.locator('.proposal-preview-dock');
                    await draftDock.waitFor({ state: width >= 1024 ? 'visible' : 'hidden' });
                    assert.equal(await draftDock.getByRole('button', { name: 'Print', exact: true }).count(), 0);
                    if (type === 'monitoring') {
                        const activity = form.locator('[data-monitoring-activity]').first();
                        const accomplishment = activity.locator('textarea[name$="[actual_accomplishment]"]');
                        const evidence = activity.locator('[data-monitoring-evidence] input[type="file"]');
                        const cardBounds = await activity.boundingBox();
                        const accomplishmentBounds = await accomplishment.boundingBox();
                        const evidenceBounds = await evidence.boundingBox();
                        assert.ok(accomplishmentBounds.width >= cardBounds.width - 42, 'The accomplishment field should span the available card width');
                        assert.ok(evidenceBounds.y > accomplishmentBounds.y + accomplishmentBounds.height, 'The evidence field should sit below the accomplishment');
                        assert.ok(Math.abs(evidenceBounds.width - accomplishmentBounds.width) <= 1, 'The evidence field should span the same width');
                    }
                    if (type === 'terminal') {
                        const objectives = form.locator('#terminal-accomplishments');
                        const first = objectives.locator('article').first();
                        const plan = first.locator('[data-terminal-plan]');
                        const result = first.getByLabel('Final result', { exact: true });
                        await result.waitFor();
                        const planBox = await plan.boundingBox();
                        const resultBox = await result.boundingBox();
                        assert.ok(resultBox.y > planBox.y + planBox.height);
                        assert.ok(Math.abs(resultBox.width - planBox.width) <= 1);
                        assert.equal(await result.getAttribute('rows'), '2');
                        assert.equal(await objectives.getByRole('button', { name: 'Remove objective' }).count(), 0);
                        await result.fill('All 20 interviews were completed.');
                        await objectives.getByRole('button', { name: 'Add another objective' }).click();
                        await objectives.locator('article').nth(1).getByRole('button', { name: 'Remove objective' }).click();
                        assert.equal(await result.inputValue(), 'All 20 interviews were completed.');
                        assert.equal(await first.evaluate(element => element.scrollWidth <= element.clientWidth), true);
                    }
                    if (type === 'monitoring' || type === 'progress') {
                        await page.evaluate(({ type, name }) => {
                            const row = (type === 'monitoring' ? window.monitorState.entries : window.monitorState.accomplishmentRows)[0];
                            (row.evidence ??= []).push({ id: 'filename-test', name });
                        }, { type, name: longEvidenceName });
                        const file = form.getByRole('link', { name: longEvidenceName, exact: true });
                        await assertFilenameFits(file);
                        const remove = form.getByRole('button', { name: 'Remove ' + longEvidenceName, exact: true });
                        const fileBounds = await file.boundingBox();
                        const removeBounds = await remove.boundingBox();
                        assert.ok(fileBounds.x + fileBounds.width <= removeBounds.x && removeBounds.width >= 35);
                        await page.evaluate(type => {
                            const row = (type === 'monitoring' ? window.monitorState.entries : window.monitorState.accomplishmentRows)[0];
                            row.evidence.pop();
                        }, type);
                    }
                    if (width >= 1024) {
                        await page.waitForFunction(() => window.monitorState.previewReady);
                        await draftDock.getByRole('button', { name: 'Collapse preview', exact: true }).click();
                        await draftDock.waitFor({ state: 'hidden' });
                    } else {
                        assert.equal(await page.evaluate(() => window.previewRequests.length), 0);
                    }
                    if (type === 'monitoring') {
                        const accomplishments = form.locator('textarea[name$="[actual_accomplishment]"]');
                        assert.ok(await accomplishments.count() > 0);
                        for (const accomplishment of await accomplishments.all()) await accomplishment.fill('');
                        assert.equal(await form.evaluate(element => element.checkValidity()), false);
                        await workspace.locator('[data-proposal-preview-toggle]').click();
                        await page.waitForFunction(() => window.monitorState.previewReady && !window.monitorState.previewLoading, null, { timeout: 5000 });
                        const draftPreview = workspace.locator('.proposal-preview-dock');
                        await draftPreview.waitFor({ state: 'visible' });
                        if (width < 1024) await draftPreview.getByRole('button', { name: 'Back to editor', exact: true }).click();
                        await accomplishments.first().fill('Started the field interviews.');
                        if (width < 1024) await workspace.locator('[data-proposal-preview-toggle]').click();
                        await page.waitForFunction(() => window.monitorState.previewHtml.includes('Started the field interviews.') && window.monitorState.previewReady && !window.monitorState.previewLoading);
                        await draftPreview.frameLocator('iframe').getByText(/Started the field interviews/).waitFor();
                        assert.equal(await form.evaluate(element => element.checkValidity()), false);
                        assert.equal(await accomplishments.first().getAttribute('required'), '');
                        await draftPreview.getByRole('button', { name: width < 1024 ? 'Back to editor' : 'Collapse preview', exact: true }).click();
                    }
                    if (type === 'progress') await page.getByRole('button', { name: 'Add figure', exact: true }).click();
                    const fileName = type === 'progress' ? 'figures[0][image]' : 'cover_image';
                    if (type !== 'monitoring') {
                        await form.locator(`input[name="${fileName}"]`).setInputFiles({ name: 'field-evidence.png', mimeType: 'image/png', buffer: image });
                    }
                    await form.evaluate((element) => {
                        for (const picker of element.querySelectorAll('[x-data^="datePicker("]')) {
                            const state = window.Alpine.$data(picker);
                            if (state.required && !state.value) state.value = state.min > '2026-03-31' ? state.min : state.max < '2026-03-31' ? state.max : '2026-03-31';
                        }
                        for (const field of element.querySelectorAll('[required]')) {
                            if (field.value || field.type === 'file' || field.type === 'hidden') continue;
                            if (field.tagName === 'SELECT') {
                                field.value = [...field.options].find((option) => option.value)?.value || '';
                            } else if (field.type === 'date') {
                                field.value = '2026-03-31';
                                if (field.min && field.value < field.min) field.value = field.min;
                                if (field.max && field.value > field.max) field.value = field.max;
                            } else if (field.type === 'number') {
                                const minimum = Number(field.min || 0);
                                const maximum = field.max === '' ? Infinity : Number(field.max);
                                field.value = String(Math.min(maximum, Math.max(minimum, 1)));
                            } else if (field.type === 'checkbox') field.checked = true;
                            else field.value = 'Recorded results';
                            field.dispatchEvent(new Event('input', { bubbles: true }));
                            field.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    });
                    const field = form.locator('textarea:not([readonly])').first();
                    await field.fill('First field notes.');
                    const invalid = await form.evaluate((element) => [...element.elements].filter((control) => control.willValidate && !control.validity.valid).map((control) => [control.name, control.validationMessage]));
                    assert.deepEqual(invalid, [], `${type} fixture must be valid before previewing`);
                    const toolbar = workspace.locator('[data-proposal-workspace-toolbar]');
                    assert.equal(await toolbar.isVisible(), true);
                    assert.equal(await form.locator('[data-monitoring-action-dock-fixed]').count(), 0);
                    await toolbar.locator('[data-writing-toolbar-close]').click();
                    await toolbar.locator('[data-writing-toolbar-controls]').waitFor({ state: 'hidden' });
                    await page.waitForFunction(() => document.activeElement?.hasAttribute('data-writing-toolbar-open'));
                    assert.equal(await toolbar.locator('[data-writing-toolbar-controls]').isVisible(), false);
                    assert.equal(await back.isVisible(), true);
                    assert.equal(await toolbar.locator('[data-writing-toolbar-open]').evaluate((element) => element === document.activeElement), true);
                    assert.equal(await field.inputValue(), 'First field notes.');
                    await toolbar.locator('[data-writing-toolbar-open]').click();
                    await toolbar.locator('[data-writing-toolbar-controls]').waitFor({ state: 'visible' });
                    await page.waitForFunction(() => document.activeElement?.hasAttribute('data-writing-toolbar-close'));
                    assert.equal(await toolbar.locator('[data-writing-toolbar-controls]').isVisible(), true);
                    assert.equal(await toolbar.locator('[data-writing-toolbar-close]').evaluate((element) => element === document.activeElement), true);
                    const previewButton = toolbar.locator('[data-proposal-preview-toggle]');
                    await previewButton.click();
                    await page.waitForFunction(() => window.monitorState.previewReady && !window.monitorState.previewLoading, null, { timeout: 10000 }).catch(async (error) => {
                        assert.fail(`${type}/${width}/${dark ? 'dark' : 'light'}: ${error.message}; ${JSON.stringify(await page.evaluate(() => ({ ready: window.monitorState.previewReady, loading: window.monitorState.previewLoading, error: window.monitorState.previewError, html: window.monitorState.previewHtml, requests: window.previewRequests.length })))}; browser errors: ${errors.join('; ')}`);
                    });
                    const dock = workspace.locator('.proposal-preview-dock');
                    const frame = dock.frameLocator('iframe');
                    await frame.getByText(/First field notes/).waitFor();
                    assert.equal(await dock.getByRole('button', { name: 'Refresh preview', exact: true }).count(), 0);
                    assert.equal(await dock.getByRole('button', { name: 'Retry preview', exact: true }).isVisible(), false);
                    if (type !== 'monitoring') {
                        assert.equal(await frame.locator('img').evaluate((element) => element.naturalWidth), 1, 'Uploaded images must be hydrated inside the paper iframe');
                    }
                    if (width >= 1024) {
                        assert.equal(await page.evaluate(() => window.monitorState.previewFullscreen), false);
                        await field.scrollIntoViewIfNeeded();
                        const pane = await workspace.locator('.proposal-edit-pane').boundingBox();
                        const bounds = await dock.boundingBox();
                        assert.ok(bounds.x >= pane.x + pane.width, 'Preview must be beside the editing form');
                        await dock.getByRole('button', { name: 'Enlarge the paper preview', exact: true }).click();
                    }
                    assert.equal(await dock.locator('[role="dialog"][aria-modal="true"]').count(), 1);
                    assert.equal(await back.isVisible(), false);
                    assert.equal(await workspace.locator('.proposal-edit-pane').evaluate((element) => element.inert), true);
                    assert.equal(await toolbar.evaluate((element) => element.inert), true);
                    const zoom = dock.locator('.proposal-preview-zoom output');
                    await dock.getByRole('button', { name: 'Zoom in', exact: true }).click();
                    assert.equal(await zoom.innerText(), '110%');
                    await dock.getByRole('button', { name: 'Zoom out', exact: true }).click();
                    assert.equal(await zoom.innerText(), '100%');
                    const paperAtFullSize = await frame.locator('.sheet').boundingBox();
                    for (let step = 0; step < 5; step++) await dock.getByRole('button', { name: 'Zoom out', exact: true }).click();
                    assert.equal(await zoom.innerText(), '50%');
                    const paperAtHalfSize = await frame.locator('.sheet').boundingBox();
                    assert.ok(paperAtHalfSize.width > 0 && paperAtHalfSize.width < paperAtFullSize.width * 0.75, 'The report paper must shrink with the preview zoom control');
                    assert.equal(await frame.locator('html').evaluate(element => element.scrollWidth <= element.clientWidth + 1), true);
                    if (process.env.MONITORING_PREVIEW_SCREENSHOT_DIRECTORY) {
                        await dock.screenshot({ path: resolve(process.env.MONITORING_PREVIEW_SCREENSHOT_DIRECTORY, `preview-zoom-50-${type}-${width}-${dark ? 'dark' : 'light'}.png`) });
                    }
                    for (let step = 0; step < 5; step++) await dock.getByRole('button', { name: 'Zoom in', exact: true }).click();
                    const backToEditor = dock.getByRole('button', { name: 'Back to editor', exact: true });
                    await backToEditor.focus();
                    await page.keyboard.press('Shift+Tab');
                    assert.equal(await dock.getByRole('button', { name: 'Fit width', exact: true }).evaluate((element) => element === document.activeElement), true);
                    await page.keyboard.press('Tab');
                    assert.equal(await backToEditor.evaluate((element) => element === document.activeElement), true);
                    await frame.locator('body').press('Escape');
                    assert.equal(await page.evaluate(() => window.monitorState.previewFullscreen), false);
                    await back.waitFor();
                    assert.equal(await field.inputValue(), 'First field notes.');
                    assert.equal(await workspace.locator('.proposal-edit-pane').getAttribute('inert'), null);
                    assert.equal(await toolbar.evaluate((element) => element.inert), false);
                    await page.evaluate(() => { window.previewDelay = 400; });
                    await field.fill('Updated field notes.');
                    assert.equal(await page.evaluate(() => window.monitorState.previewStale), true);
                    if (width < 1024) await previewButton.click();
                    assert.equal(await dock.getByRole('button', { name: 'Print', exact: true }).count(), 0);
                    await page.waitForFunction(() => window.monitorState.previewHtml.includes('Updated field notes.') && window.monitorState.previewReady && !window.monitorState.previewLoading);
                    await frame.getByText(/Updated field notes/).waitFor();
                    await page.waitForFunction(() => window.savedDrafts.some((fields) => fields.some(([,value]) => value === 'Updated field notes.')));
                    await page.waitForFunction(() => document.querySelector('[name="draft_id"]').value === '12345');
                    assert.equal(await form.locator('[name="draft_id"]').inputValue(), '12345');
                    await page.evaluate(() => { window.previewFailure = true; });
                    if (width < 1024) await frame.locator('body').press('Escape');
                    await field.fill('Final field notes.');
                    if (width < 1024) await previewButton.click();
                    await dock.getByRole('alert').getByText('Please review the report details.').waitFor();
                    assert.equal(await field.inputValue(), 'Final field notes.');
                    assert.equal(await dock.getByRole('button', { name: 'Retry preview', exact: true }).isVisible(), true);
                    await page.evaluate(() => { window.previewFailure = false; });
                    await dock.getByRole('button', { name: 'Retry preview', exact: true }).click();
                    await page.waitForFunction(() => !window.monitorState.previewError && !window.monitorState.validationMessage && window.monitorState.previewReady && !window.monitorState.previewLoading);
                    await frame.getByText(/Final field notes/).waitFor();
                    assert.equal(await dock.getByRole('button', { name: 'Retry preview', exact: true }).isVisible(), false);
                    assert.equal(await page.getByRole('button', { name: 'View full paper', exact: true }).count(), 0);
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                    assert.deepEqual(errors, []);
                    if (process.env.MONITORING_PREVIEW_SCREENSHOT_DIRECTORY) {
                        if (width >= 1024) await field.scrollIntoViewIfNeeded();
                        await page.screenshot({ path: resolve(process.env.MONITORING_PREVIEW_SCREENSHOT_DIRECTORY, `monitoring-paper-${type}-${width}-${dark ? 'dark' : 'light'}.png`) });
                    }
                    await page.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
});

test('terminal poster and figure uploads show saved state and delayed text saves preserve image removal', async () => {
    const styles = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(read('resources/css/app.css'), { from: undefined });
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const width of [1440, 390]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 1000 }, reducedMotion: 'reduce' });
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.setContent(`<html class="${dark ? 'dark' : ''}"><style>${styles.css}</style><body data-app-shell>${read(resolve(fixtureDirectory, 'monitoring-preview-terminal.html'))}</body></html>`);
                await page.locator('[data-assistant-report-editor]').evaluateAll(editors => editors.forEach(editor => editor.remove()));
                await page.addScriptTag({ content: `${previewHelpers}\n${previewSource}\n${dateHelpers}
                    const uploadRequest=(url,options)=>window.fetch(url,options);
                    const submitFileUploadForm=async(form)=>{form.submit();return true;};
                    window.savedImages={};window.saveCount=0;window.gateSave=true;
                    window.fetch=async(url,options)=>{
                        if (url.includes('/preview')) return {ok:true,status:200,text:async()=>'<p>Terminal Report preview</p>'};
                        const fields=[...options.body.entries()];const images={};
                        for(const key of ['cover_image','photo_1']) {
                            const file=fields.find(([name])=>name===key)?.[1];
                            const retained=fields.find(([name])=>name===('saved_'+key))?.[1];
                            if(file instanceof File&&file.size) images[key]={id:'00000000-0000-4000-8000-'+String(++window.saveCount).padStart(12,'0'),name:file.name,preview_url:'data:image/png;base64,${image.toString('base64')}'};
                            else if(retained&&window.savedImages[key]) images[key]=window.savedImages[key];
                        }
                        if(window.gateSave){window.gateSave=false;await new Promise(resolve=>window.releaseSave=resolve)}
                        window.savedImages=images;
                        return {ok:true,status:200,json:async()=>({draft_version:++window.saveCount,draft_id:12345,images})};
                    };
                    document.addEventListener('alpine:init',()=>{
                        ${datePicker}
                        const register=Alpine.data.bind(Alpine);
                        Alpine.data=(name,factory)=>register(name,(config)=>{
                            const state=factory(config);const initialize=state.init;
                            state.init=function(){window.monitorState=this;initialize.call(this)};return state;
                        });
                        ${controllers}
                    });` });
                await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.min.js') });
                await page.waitForFunction(() => Boolean(window.monitorState));
                const cover = page.locator('[data-terminal-cover-image]');
                const figure = page.locator('#terminal-figures [data-report-image]').first();
                await cover.locator('input[type=file]').setInputFiles({ name: longEvidenceName, mimeType: 'image/png', buffer: image });
                await figure.locator('input[type=file]').setInputFiles({ name: longEvidenceName, mimeType: 'image/png', buffer: image });
                await page.evaluate(() => { void window.monitorState.saveNarrativeDraft(); });
                await page.waitForFunction(() => typeof window.releaseSave === 'function');
                await cover.getByText('Image waiting to save…', { exact: true }).waitFor();
                await page.evaluate(() => window.releaseSave());
                assert.equal(await page.evaluate(() => window.monitorState.finishNarrativeDraftAutoSave()), true);
                assert.equal(await page.locator('[name="draft_id"]').inputValue(), '12345');
                await assertFilenameFits(cover.getByText('Saved with draft: ' + longEvidenceName, { exact: true }));
                await assertFilenameFits(figure.getByText('Saved with draft: ' + longEvidenceName, { exact: true }));
                assert.equal(await cover.locator('input[type=file]').evaluate(field => field.files.length), 0);
                assert.equal(await figure.locator('input[type=file]').evaluate(field => field.files.length), 0);
                const savedFigure = await figure.locator('input[name=saved_photo_1]').inputValue();
                await page.evaluate(() => { window.gateSave=true;delete window.releaseSave; });
                await cover.locator('input[name=cover_image_caption]').fill('Updated poster caption');
                await page.evaluate(() => { void window.monitorState.saveNarrativeDraft(); });
                await page.waitForFunction(() => typeof window.releaseSave === 'function');
                await cover.getByRole('button', { name: 'Remove image', exact: true }).click();
                await page.evaluate(() => window.releaseSave());
                assert.equal(await page.evaluate(() => window.monitorState.finishNarrativeDraftAutoSave()), true);
                assert.equal(await cover.locator('input[name=saved_cover_image]').inputValue(), '');
                assert.equal(await cover.locator('img').isVisible(), false);
                assert.equal(await figure.locator('input[name=saved_photo_1]').inputValue(), savedFigure);
                assert.equal(await page.evaluate(() => Boolean(window.savedImages.cover_image)), false);
                assert.deepEqual(errors, []);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});
