import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';
import { chromium, expect } from '@playwright/test';
import postcss from 'postcss';
import tailwindcss from 'tailwindcss';
import loadConfig from 'tailwindcss/loadConfig.js';

test('final deliverables keep document rows compact and use a full-width form for the active file', async () => {
    if (process.env.ATHENA_FILES_FIXTURE_READY !== '1') {
        execFileSync('php', ['artisan', 'test', '--compact', 'tests/Feature/FinalProjectDeliverablesTest.php', '--filter=the project explorer lists'], {
            encoding: 'utf8', maxBuffer: 3 * 1024 * 1024,
            env: { ...process.env, ATHENA_TEST_PRESERVE_DATABASE: '1', ATHENA_EXPORT_PROJECT_FILES: '1' },
        });
    }
    const styles = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(['app', 'project-workspace', 'proposal-paper-workspace'].map(name => readFileSync(resolve('resources/css/' + name + '.css'), 'utf8')).join('\n'), { from: undefined });
    const workspace = readFileSync(resolve('resources/js/pdf-annotation-workspace.js'), 'utf8')
        .replaceAll('export default ', '').replaceAll('export ', '')
        .replace("import('pdfjs-dist')", "import('/pdf.mjs')")
        .replace("import('pdfjs-dist/build/pdf.worker.mjs?url')", "Promise.resolve({ default: '/pdf.worker.mjs' })");
    const controls = readFileSync(resolve('resources/js/final-deliverables.js'), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replaceAll('export ', '');
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        const sheet = await browser.newPage();
        await sheet.setContent('<main style="margin:60px;font:20px sans-serif"><h1>Integrity Overview</h1><hr><h2>0% Overall Similarity</h2><p>0% Internet Sources</p></main>');
        const pdf = await sheet.pdf();
        await sheet.close();
        for (const role of ['leader', 'office', 'head']) {
            const html = readFileSync(resolve('storage/framework/testing/final-' + role + '.html'), 'utf8');
            for (const width of [1120, 720, 360]) {
                const page = await browser.newPage({ viewport: { width, height: 1000 } });
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                const block = await page.evaluate(source => new DOMParser().parseFromString(source, 'text/html')
                    .querySelector('[data-final-deliverables]').outerHTML, html);
                await page.route('**/*', route => {
                    const path = new URL(route.request().url()).pathname;
                    if (path === '/pdf.mjs' || path === '/pdf.worker.mjs') {
                        return route.fulfill({ contentType: 'text/javascript', body: readFileSync(resolve('node_modules/pdfjs-dist/build', path.slice(1))) });
                    }
                    if (path === '/workspace') {
                        return route.fulfill({ contentType: 'text/html', body: '<!DOCTYPE html><html class="' + (width < 640 ? 'dark' : '') + '"><head><meta charset="utf-8"><style>' + styles.css
                            + '\n[x-cloak]{display:none!important}</style></head><body data-app-shell><main class="p-4">' + block + '</main></body></html>' });
                    }
                    return route.fulfill({ contentType: 'application/pdf', body: pdf });
                });
                await page.goto('http://localhost/workspace');
                await page.addScriptTag({ content: workspace + '\n' + controls + '\n'
                    + 'document.addEventListener("alpine:init", () => { registerPdfAnnotationWorkspace(Alpine);'
                    + 'for (const factory of [finalDeliverables, deliverableUpload, deliverableThumbnail]) Alpine.data(factory.name, factory); });' });
                await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.min.js') });
                const capture = async state => {
                    const folder = process.env.PROJECT_FILES_SCREENSHOT_DIRECTORY;
                    if (!folder) return;
                    mkdirSync(folder, { recursive: true });
                    const target = page.locator(state === 'preview' ? '[role="dialog"]' : '[data-final-deliverables]');
                    await target.screenshot({ path: resolve(folder, 'final-' + role + '-' + width + '-' + state + '.png'), animations: 'disabled' });
                };
                const openPdf = async name => {
                    const trigger = page.getByRole('button', { name, exact: true });
                    await trigger.click();
                    const dialog = page.getByRole('dialog');
                    await expect(dialog.locator('.pdf-annotation-page canvas').first()).toBeVisible();
                    await expect(dialog.getByRole('link', { name: 'Download PDF' })).toHaveAttribute('download', await dialog.getByRole('heading').innerText());
                    assert.equal(await dialog.locator('header').evaluate(el => el.scrollWidth <= el.clientWidth), true);
                    if (name === 'Preview similarity.pdf') await capture('preview');
                    await dialog.getByRole('button', { name: 'Close PDF preview' }).click();
                    await expect(dialog).toBeHidden();
                    await expect(trigger).toBeFocused();
                };
                await expect(page.locator('[data-final-filename]')).toHaveCount(role === 'leader' ? 1 : role === 'head' ? 2 : 3);
                await expect(page.locator('[data-final-deliverable] a[data-final-filename], [data-final-deliverable] a [data-final-filename]')).toHaveCount(0);
                await expect(page.locator('[data-final-deliverable] canvas:visible')).toHaveCount(role === 'leader' ? 1 : role === 'head' ? 2 : 3);
                const layout = await page.locator('[data-deliverable-card]').evaluateAll(cards => cards.map(card => {
                    const bounds = card.getBoundingClientRect();
                    const rect = selector => card.querySelector(selector)?.getBoundingClientRect();
                    const status = rect('[data-deliverable-status]');
                    const preview = rect('[data-deliverable-actions] [aria-haspopup]');
                    const actions = rect('[data-deliverable-actions]');
                    return {
                        top: bounds.top, bottom: bounds.bottom, left: bounds.left, right: bounds.right,
                        border: getComputedStyle(card).borderLeftWidth,
                        name: rect('th > div > span:last-child').left, status: status.left,
                        preview: preview?.left, actions: actions.right,
                        centerOffset: status.top + status.height / 2 - actions.top - actions.height / 2,
                    };
                }));
                assert.equal(layout.length, 3);
                for (const [index, card] of layout.entries()) {
                    assert.equal(card.border, '1px');
                    if (index) assert.ok(card.top - layout[index - 1].bottom >= 10, 'Each document needs a visible gap');
                    for (const key of ['left', 'right', 'name', 'status', 'actions']) {
                        assert.ok(Math.abs(card[key] - layout[0][key]) < 1, key + ' should align across documents');
                    }
                    if (card.preview) assert.ok(Math.abs(card.preview - layout[0].preview) < 1, 'Preview controls should line up');
                    if (width === 1120) assert.ok(Math.abs(card.centerOffset) < 1, 'Score must not shift the status');
                }
                await capture('files');
                await openPdf('Preview signed-terminal.pdf');
                if (role !== 'leader') await openPdf('Preview similarity.pdf');
                if (role === 'office') await openPdf('Preview manuscript.pdf');
                const toggle = page.locator('#final-toggle-turnitin');
                const row = page.locator('[data-final-deliverable="turnitin"]');
                const panel = page.locator('#final-form-turnitin');
                await expect(panel).toBeHidden();
                const rowHeight = (await row.boundingBox()).height;
                await toggle.press('Enter');
                await expect(panel).toBeVisible();
                assert.equal(await panel.evaluate(el => el.closest('[data-deliverable-card]').dataset.deliverableCard), 'turnitin');
                await expect(toggle).toHaveAttribute('aria-expanded', 'true');
                assert.ok(Math.abs((await row.boundingBox()).height - rowHeight) <= 1, 'Opening the panel must not stretch the document row');
                assert.ok((await panel.boundingBox()).width >= (await row.boundingBox()).width - 1);
                if (role === 'leader') {
                    const upload = panel.locator('input[type="file"]');
                    await expect(panel.locator('input[name="similarity_percentage"]')).toHaveCount(0);
                    const send = panel.getByRole('button', { name: 'Send to secretary' });
                    await expect(send).toBeDisabled();
                    const chooser = page.waitForEvent('filechooser');
                    await panel.getByText('Choose PDF', { exact: true }).click();
                    await (await chooser).setFiles({ name: 'similarity.pdf', mimeType: 'application/pdf', buffer: pdf });
                    await expect(panel.getByText('similarity.pdf', { exact: true })).toBeVisible();
                    await expect(send).toBeEnabled();
                    await expect(panel.locator('canvas')).toBeVisible();
                    if (width >= 720) {
                        const selected = await panel.locator('canvas').boundingBox();
                        const button = await send.boundingBox();
                        assert.ok(Math.abs(selected.y + selected.height / 2 - button.y - button.height / 2) < 1,
                            'Upload hint must not shift the Send button');
                    }
                    await capture('selected');
                    await openPdf('Preview selected PDF');
                    assert.equal(await panel.locator('form').evaluate(el => el.checkValidity()), true);
                    await page.locator('#final-toggle-manuscript').click();
                    await expect(panel).toBeHidden();
                    await expect(page.locator('#final-form-manuscript')).toBeVisible();
                    await expect(page.locator('#final-form-manuscript input[type="number"]')).toHaveCount(0);
                    await toggle.click();
                    assert.equal(await upload.evaluate(el => el.files[0].name), 'similarity.pdf');
                    await panel.getByRole('button', { name: 'Remove selected PDF' }).click();
                    await expect(send).toBeDisabled();
                    await expect(upload).toBeFocused();
                    await upload.setInputFiles({ name: 'Full-report-'.repeat(13) + '.pdf', mimeType: 'application/pdf', buffer: pdf });
                    await openPdf('Preview selected PDF');
                } else {
                    await expect(panel.locator('input[type="file"]')).toHaveCount(0);
                    const remarks = panel.locator('textarea[name="review_remarks"]');
                    const accept = panel.getByRole('button', { name: role === 'office' ? 'Forward to Research Head' : 'Accept', exact: true });
                    const corrections = panel.getByRole('button', { name: 'Request corrections' });
                    await expect(remarks).toBeHidden();
                    await expect(remarks).toBeDisabled();
                    await expect(accept).toBeVisible();
                    await capture('review');
                    await corrections.click();
                    await expect(remarks).toBeFocused();
                    await capture('corrections');
                    await expect(accept).toBeHidden();
                    assert.equal(await remarks.evaluate(el => el.validity.valueMissing), true);
                    await remarks.fill('Include the appendix.');
                    await panel.getByRole('button', { name: 'Back' }).click();
                    await expect(corrections).toBeFocused();
                    await expect(remarks).toBeHidden();
                    assert.equal(await panel.locator('form').evaluate(el => new FormData(el).has('review_remarks')), false);
                }
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                await page.keyboard.press('Escape');
                await expect(panel).toBeHidden();
                await expect(toggle).toBeFocused();
                assert.deepEqual(errors, []);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});

test('project folders preserve the folder grid, mouse scrolling, previews and read-only browsing', async () => {
    if (process.env.ATHENA_FILES_FIXTURE_READY !== '1') {
        execFileSync('php', ['vendor/pestphp/pest/bin/pest', '--compact', 'tests/Feature/ProjectDocumentLibraryTest.php', '--filter=faculty researcher files use an inline'], {
            encoding: 'utf8', maxBuffer: 2 * 1024 * 1024,
            env: { ...process.env, ATHENA_TEST_PRESERVE_DATABASE: '1', ATHENA_EXPORT_PROJECT_FILES: '1' },
        });
    }
    const fixturePath = resolve('storage/framework/testing/project-files-faculty.html');
    assert.ok(existsSync(fixturePath), 'Export the ProjectDocumentLibraryTest faculty Files fixture before running this browser test.');
    const html = readFileSync(fixturePath, 'utf8');
    const readerHtml = readFileSync(resolve('storage/framework/testing/project-files-reader.html'), 'utf8');
    const styles = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(readFileSync(resolve('resources/css/app.css'), 'utf8') + '\n' + readFileSync(resolve('resources/css/project-workspace.css'), 'utf8'), { from: undefined });
    const module = readFileSync(resolve('resources/js/report-library.js'), 'utf8').replaceAll('export ', '') + '\n'
        + readFileSync(resolve('resources/js/project-library-upload.js'), 'utf8').replace(/^import .+;\r?\n/gm, '').replaceAll('export ', '') + '\n'
        + readFileSync(resolve('resources/js/project-document-drawer.js'), 'utf8').replace(/^import .*;\r?\n/gm, '').replaceAll('export ', '');
    const posterImage = readFileSync(resolve('public/images/sample-maintenance-poster.png'));
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });

    try {
        for (const width of [390, 1440]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 1000 }, reducedMotion: 'reduce' });
                const errors = [];
                let posts = 0;
                page.on('pageerror', error => errors.push(error.message));
                page.on('console', message => {
                    if (message.type() === 'warning' && message.text().startsWith('Alpine Expression Error')) errors.push(message.text());
                });
                const fixture = await page.evaluate(source => {
                    const document = new DOMParser().parseFromString(source, 'text/html');
                    const root = document.querySelector('[data-topic-workspace]');
                    const files = root.querySelector('#project-files-tab');
                    const navigation = root.querySelector('[data-project-workspace-navigation]') || root.querySelector('nav[aria-label="Proposal workspace sections"]');
                    const reducedRoot = root.cloneNode(false);
                    reducedRoot.append(navigation.cloneNode(true));
                    for (const panel of root.querySelectorAll(':scope > section[role="tabpanel"]')) {
                        if (panel === files) {
                            reducedRoot.append(panel.cloneNode(true));
                        } else {
                            const reducedPanel = panel.cloneNode(false);
                            reducedPanel.removeAttribute('x-data');
                            const heading = panel.querySelector('h2, h3');
                            if (heading) reducedPanel.append(heading.cloneNode(true));
                            reducedRoot.append(reducedPanel);
                        }
                    }
                    const poster = files.querySelector('[data-project-document-key^="terminal-report-poster-"]');
                    const posterSelection = files.querySelector(`[data-project-file-selection="${poster.dataset.projectDocumentKey}"]`);
                    return {
                        html: reducedRoot.outerHTML,
                        floatingTriggers: document.querySelectorAll('[data-project-documents-floating-trigger]').length,
                        fileBrowsers: document.querySelectorAll('[data-project-document-browser]').length,
                        posterKey: poster.dataset.projectDocumentKey,
                        posterView: poster.querySelector('img').getAttribute('src'),
                        posterDownload: posterSelection.querySelector('a').getAttribute('href'),
                    };
                }, html);
                let pageHtml = fixture.html;
                assert.equal(fixture.floatingTriggers, 0);
                assert.equal(fixture.fileBrowsers, 1);
                await page.route('**/*', route => {
                    const request = route.request();
                    if (request.method() === 'POST') {
                        posts++;
                        return route.abort();
                    }
                    if (request.url() === fixture.posterView) {
                        return route.fulfill({ contentType: 'image/png', body: posterImage });
                    }
                    if (request.url() === fixture.posterDownload) {
                        return route.fulfill({ contentType: 'image/png', headers: { 'content-disposition': 'attachment; filename="sample-project-poster.png"' }, body: posterImage });
                    }
                    if (request.url().endsWith('/project-files-test')) {
                        return route.fulfill({ contentType: 'text/html; charset=utf-8', body: `<html class="${dark ? 'dark' : ''}"><head><meta charset="utf-8"><meta name="csrf-token" content="files-test-token"><style>${styles.css}\n[x-cloak]{display:none!important}\n@media(min-width:640px){main{max-width:calc(100vw - 320px)!important}}</style></head><body class="bg-slate-50 p-4 font-sans dark:bg-slate-950"><main class="mx-auto max-w-7xl">${pageHtml}</main></body></html>` });
                    }
                    return route.fulfill({ contentType: 'application/pdf', headers: { 'content-disposition': 'attachment; filename="terminal-report.pdf"' }, body: '%PDF-1.7\nBrowser fixture' });
                });
                const initialize = async () => {
                    await page.goto('http://localhost/project-files-test');
                    await page.addScriptTag({ content: `${module}\ndocument.addEventListener('alpine:init', () => { Alpine.data('projectDocumentDrawer', projectDocumentDrawer); Alpine.data('pdfAnnotationWorkspace', () => ({ loading:false, loadError:'', viewerRefreshRequired:false, init(){ this.$el.dataset.previewUrl=JSON.parse(this.$el.dataset.pdfAnnotationConfig).pdfUrl; } })); });` });
                    await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.min.js') });
                };
                await initialize();
                const topic = page.locator('[data-topic-workspace]');
                const files = page.locator('#project-files-tab');
                const fileBrowser = files.locator('[data-project-document-browser]');
                const filePane = fileBrowser.locator('[data-project-file-surface]');
                const itemDetails = fileBrowser.getByRole('complementary', { name: 'Item details', exact: true });
                const detailsToggle = fileBrowser.getByRole('button', { name: 'Item details', exact: true });
                const showDetails = async () => {
                    if (width < 1280) {
                        await expect(itemDetails).toBeHidden();
                        await detailsToggle.click();
                        await expect(itemDetails).toHaveCSS('position', 'fixed');
                    }
                    await expect(itemDetails).toBeVisible();
                    if (width >= 1280) {
                        const [files, details] = await Promise.all([filePane.boundingBox(), itemDetails.boundingBox()]);
                        assert.ok(details.x >= files.x + files.width - 1);
                    }
                };
                const closeMobileDetails = async () => {
                    if (width < 1280) {
                        await itemDetails.getByRole('button', { name: 'Close item details' }).click();
                        await expect(detailsToggle).toBeFocused();
                        await expect(itemDetails).toBeHidden();
                    }
                };
                const filesTab = page.locator('#project-files-tab-button');
                const chooseView = async (target, name) => {
                    await target.click({ button: 'right' });
                    await expect(page.getByRole('menu', { name: 'File actions', exact: true })).toBeVisible();
                    await page.getByRole('menuitemradio', { name, exact: true }).click();
                };
                const drawerState = () => fileBrowser.evaluate(element => {
                    const state = Alpine.$data(element);
                    return { inline: state.inline, open: state.open, view: state.view, size: state.size, category: state.activeCategory, selected: state.selectedItem };
                });
                const unlocked = async () => {
                    assert.equal(await page.locator('body').evaluate(body => body.classList.contains('overflow-hidden') || body.classList.contains('overflow-y-hidden')), false);
                };
                const wheelScrollsPage = async target => {
                    await page.evaluate(() => {
                        const spacer = document.createElement('div');
                        spacer.dataset.wheelTestSpacer = '';
                        spacer.style.height = '100vh';
                        document.body.append(spacer);
                    });
                    await target.hover();
                    const before = await page.evaluate(() => window.scrollY);
                    await page.mouse.wheel(0, 400);
                    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(before);
                    await page.evaluate(() => {
                        document.querySelector('[data-wheel-test-spacer]').remove();
                        window.scrollTo(0, 0);
                    });
                };
                const screenshot = async name => {
                    await page.evaluate(() => new Promise(requestAnimationFrame));
                    assert.deepEqual(errors, []);
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `overflow at ${width}px (${name})`);
                    if (process.env.PROJECT_FILES_SCREENSHOT_DIRECTORY) {
                        mkdirSync(process.env.PROJECT_FILES_SCREENSHOT_DIRECTORY, { recursive: true });
                        await page.screenshot({ path: resolve(process.env.PROJECT_FILES_SCREENSHOT_DIRECTORY, `project-files-${name}-${width}-${dark ? 'dark' : 'light'}.png`), fullPage: false, animations: 'disabled' });
                    }
                };

                await filesTab.click();
                await expect(filesTab).toHaveAttribute('aria-selected', 'true');
                await expect(files).toBeVisible();
                assert.equal((await drawerState()).inline, true);
                await expect(fileBrowser.locator('[data-final-deliverables]')).toHaveCount(0);
                await expect(fileBrowser.getByLabel('Upload supporting documents')).toBeHidden();
                const newMenu = fileBrowser.getByRole('button', { name: 'New', exact: true });
                await newMenu.click();
                const chooser = page.waitForEvent('filechooser');
                await fileBrowser.getByRole('button', { name: 'File upload', exact: true }).click();
                const fileChooser = await chooser;
                assert.equal(fileChooser.isMultiple(), true);
                await fileChooser.setFiles([]);
                await expect(fileBrowser.getByRole('button', { name: 'File upload', exact: true })).toBeHidden();
                await expect(fileBrowser.locator('[data-project-file-category]:visible')).toHaveCount(2);
                await expect(fileBrowser.locator('[data-project-document-key]:visible')).toHaveCount(0);
                await unlocked();
                await wheelScrollsPage(fileBrowser.locator('[data-project-file-category]').first());
                await screenshot('folders');

                const reportsFolder = fileBrowser.locator('[data-project-file-category="monitoring_reports"]');
                await reportsFolder.click();
                assert.equal((await drawerState()).category, 'all');
                await expect(reportsFolder).toHaveAttribute('aria-pressed', 'true');
                await chooseView(reportsFolder, 'Small icons');
                const smallFolderWidth = await reportsFolder.locator('.workspace-item-graphic').evaluate(element => element.getBoundingClientRect().width);
                await chooseView(reportsFolder, 'Large icons');
                assert.ok(await reportsFolder.locator('.workspace-item-graphic').evaluate(element => element.getBoundingClientRect().width) > smallFolderWidth);
                await chooseView(reportsFolder, 'Details');
                await expect(reportsFolder.locator('..')).toHaveClass('workspace-items-list');
                await expect(reportsFolder).toHaveAttribute('aria-pressed', 'true');
                assert.equal((await drawerState()).category, 'all');
                await chooseView(reportsFolder, 'Medium icons');
                const nameSize = await reportsFolder.locator('.workspace-item-name').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
                assert.ok(nameSize >= 16);
                await showDetails();
                await itemDetails.getByRole('button', { name: 'Open folder', exact: true }).click();
                assert.equal((await drawerState()).category, 'monitoring_reports');
                await expect(fileBrowser.locator('[data-project-file-category]:visible')).toHaveCount(0);
                await expect(fileBrowser.locator('[data-project-document-key]:visible')).toHaveCount(2);

                const poster = fileBrowser.locator(`[data-project-document-key="${fixture.posterKey}"]`);
                const posterSelection = fileBrowser.locator(`[data-project-file-selection="${fixture.posterKey}"]`);
                await poster.click();
                await expect(poster).toHaveAttribute('aria-pressed', 'true');
                await expect(page.locator('[data-project-document-preview-content]')).toHaveCount(0);
                await showDetails();
                await expect(posterSelection.getByRole('button', { name: 'Preview', exact: true })).toBeVisible();
                await closeMobileDetails();
                const thumbnail = poster.locator('img');
                assert.ok(await poster.locator('.workspace-item-name').evaluate(element => parseFloat(getComputedStyle(element).fontSize)) >= 16);
                await thumbnail.evaluate(image => image.decode());
                assert.equal(await thumbnail.evaluate(image => image.naturalWidth), 1024);
                assert.equal(await thumbnail.evaluate(image => image.naturalHeight), 1536);
                await screenshot('reports');
                await poster.dblclick();
                const preview = page.locator('[data-project-document-preview-content]:visible');
                const previewImage = preview.locator('[data-project-document-image-preview]');
                await expect(previewImage).toHaveAttribute('src', fixture.posterView);
                await previewImage.evaluate(image => image.decode());
                await expect(preview.locator('[data-pdf-annotation-config]')).toHaveCount(0);
                await screenshot('poster');
                await preview.getByRole('button', { name: 'Close', exact: true }).click();
                await expect(page.locator('[data-project-document-preview-content]')).toHaveCount(0);
                await unlocked();
                await expect(poster).toBeFocused();
                await wheelScrollsPage(poster);
                await poster.press('Enter');
                await expect(previewImage).toBeVisible();
                await previewImage.evaluate(image => image.dispatchEvent(new Event('error')));
                await expect(preview.getByRole('alert')).toContainText('The image could not be loaded');
                await expect(previewImage).toBeHidden();
                await page.keyboard.press('Escape');
                await expect(page.locator('[data-project-document-preview-content]')).toHaveCount(0);
                await unlocked();
                await showDetails();
                const downloadPromise = page.waitForEvent('download');
                await posterSelection.getByRole('link', { name: 'Download', exact: true }).click();
                const downloadedPoster = await downloadPromise;
                assert.equal(downloadedPoster.suggestedFilename(), 'sample-project-poster.png');
                const chunks = [];
                for await (const chunk of await downloadedPoster.createReadStream()) chunks.push(chunk);
                assert.deepEqual(Buffer.concat(chunks), posterImage);
                await thumbnail.evaluate(image => image.dispatchEvent(new Event('error')));
                await expect(poster.getByText('IMG', { exact: true })).toBeVisible();
                await closeMobileDetails();

                const terminal = fileBrowser.locator('[data-project-document-key^="narrative-report-"]');
                await terminal.click();
                const terminalSelection = fileBrowser.locator(`[data-project-file-selection="${await terminal.getAttribute('data-project-document-key')}"]`);
                await showDetails();
                const terminalPreview = terminalSelection.getByRole('button', { name: 'Preview', exact: true });
                await terminalPreview.click();
                await expect(page.locator('[data-project-document-preview-content]:visible [data-pdf-annotation-config]')).toBeVisible();
                await terminalPreview.press('Escape');
                await expect(page.locator('[data-project-document-preview-content]')).toHaveCount(0);
                const terminalDownload = page.waitForEvent('download');
                await terminalSelection.getByRole('link', { name: 'Download', exact: true }).click();
                assert.equal((await terminalDownload).suggestedFilename(), 'terminal-report.pdf');
                await closeMobileDetails();

                await page.getByRole('button', { name: 'Up to project folders', exact: true }).click();
                assert.equal((await drawerState()).category, 'all');
                const proposalFolder = fileBrowser.locator('[data-project-file-category="proposal_papers"]');
                await proposalFolder.dblclick();
                const proposal = fileBrowser.locator('[data-project-document-key^="proposal-version-file-"]');
                await expect(proposal).toBeVisible();
                await proposal.click();
                await showDetails();
                const proposalSelection = fileBrowser.locator(`[data-project-file-selection="${await proposal.getAttribute('data-project-document-key')}"]`);
                const proposalDownloadUrl = await proposalSelection.getByRole('link', { name: 'Download', exact: true }).getAttribute('href');
                assert.match(proposalDownloadUrl, /\/files\//);
                await proposalSelection.getByRole('button', { name: 'Preview', exact: true }).click();
                const pdfPreview = page.locator('[data-project-document-preview-content]:visible [data-pdf-annotation-config]');
                await expect(pdfPreview).toBeVisible();
                const previewConfiguration = await pdfPreview.evaluate(element => JSON.parse(element.dataset.pdfAnnotationConfig));
                assert.equal(previewConfiguration.canAnnotate, false);
                assert.equal(await pdfPreview.getAttribute('data-preview-url'), previewConfiguration.pdfUrl);
                await page.keyboard.press('Escape');
                await expect(page.locator('[data-project-document-preview-content]')).toHaveCount(0);
                await unlocked();

                await closeMobileDetails();
                await expect(fileBrowser.getByLabel('Upload supporting documents')).toHaveCount(1);
                const selectedBeforeLayout = (await drawerState()).selected;
                await chooseView(proposal, 'Large icons');
                await chooseView(proposal, 'Details');
                await expect(proposal.locator('..')).toHaveClass('workspace-items-list');
                assert.equal((await drawerState()).selected, selectedBeforeLayout);
                assert.equal((await drawerState()).category, 'proposal_papers');

                const recordMenu = page.locator('[data-project-record-menu]');
                await recordMenu.locator('summary').click();
                await page.locator('#proposal-details-tab-button').click();
                await expect(files).toBeHidden();
                await expect(page.locator('#proposal-details-tab')).toBeVisible();
                await unlocked();
                await topic.evaluate(element => element.dispatchEvent(new CustomEvent('open-project-documents', { bubbles: true, detail: { category: 'monitoring_reports' } })));
                await expect(filesTab).toHaveAttribute('aria-selected', 'true');
                await expect(files).toBeVisible();
                assert.equal((await drawerState()).category, 'monitoring_reports');
                await expect(poster).toBeVisible();
                await unlocked();
                await expect(page.locator('[data-project-documents-floating-trigger]')).toHaveCount(0);
                await screenshot('shortcut');
                assert.deepEqual(errors, []);

                await initialize();
                await filesTab.click();
                await expect(files.locator('[data-workspace-sizing]')).toHaveAttribute('data-size', 'large');
                assert.equal((await drawerState()).view, 'list');
                await expect(reportsFolder.locator('..')).toHaveClass('workspace-items-list');

                pageHtml = await page.evaluate(source => {
                    const document = new DOMParser().parseFromString(source, 'text/html');
                    const root = document.querySelector('[data-topic-workspace]');
                    const reducedRoot = root.cloneNode(false);
                    reducedRoot.append(root.querySelector('[data-project-workspace-navigation]').cloneNode(true));
                    reducedRoot.append(root.querySelector('#project-files-tab').cloneNode(true));
                    return reducedRoot.outerHTML;
                }, readerHtml);
                await initialize();
                await filesTab.click();
                await expect(files).toBeVisible();
                await expect(fileBrowser.locator('[data-final-deliverables], input[type="file"]')).toHaveCount(0);
                await expect(fileBrowser.locator('[data-project-file-upload]')).toHaveCount(0);
                await expect(fileBrowser.getByRole('button', { name: 'New', exact: true })).toHaveCount(0);
                await expect(fileBrowser.locator('[data-project-file-category]:visible')).toHaveCount(2);
                await expect(files.locator('[data-workspace-sizing]')).toHaveAttribute('data-size', 'medium');
                assert.equal((await drawerState()).view, 'grid');
                await unlocked();
                await screenshot('reader');
                assert.equal(posts, 0);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});
