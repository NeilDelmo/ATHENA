import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';
import { chromium, expect } from '@playwright/test';
import postcss from 'postcss';
import tailwindcss from 'tailwindcss';
import loadConfig from 'tailwindcss/loadConfig.js';

const read = path => readFileSync(resolve(path), 'utf8');
const script = path => read(path).replace(/^import .*;\r?\n/gm, '').replaceAll('export default ', '').replaceAll('export ', '');

test('draft row actions open and close by keyboard on desktop and mobile', async () => {
    if (process.env.ATHENA_CONSISTENCY_FIXTURE_READY !== '1') {
        execFileSync('php', ['vendor/pestphp/pest/bin/pest', '--compact', 'tests/Feature/ProposalDraftWorkflowTest.php', '--filter=draft attachment previews use stored prepared PDFs'], {
            encoding: 'utf8',
            env: { ...process.env, ATHENA_EXPORT_PROPOSAL_CONSISTENCY: '1', ATHENA_TEST_PRESERVE_DATABASE: '1' },
        });
    }
    const fixture = read('storage/framework/testing/proposal-consistency-drafts.html');
    const { css } = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(read('resources/css/app.css'), { from: undefined });
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const width of [248, 390, 720, 960, 1440]) {
            const dark = width === 390 || width === 1440;
            const page = await browser.newPage({ viewport: { width, height: 1000 }, reducedMotion: 'reduce' });
            const draftList = await page.evaluate(source => new DOMParser().parseFromString(source, 'text/html')
                .querySelector('[data-faculty-drafts]').outerHTML, fixture);
            await page.setContent(`<!doctype html><html class="${dark ? 'dark' : ''}"><head><style>${css}</style></head><body class="athena-page-content bg-slate-50 p-4 font-sans dark:bg-slate-950">${draftList}</body></html>`);
            await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.min.js') });
            const draft = page.locator('[data-proposal-draft]').first();
            const list = page.locator('[data-faculty-drafts]');
            const rows = list.locator('[data-proposal-draft]');
            await expect(rows).toHaveCount(3);
            await expect(rows.last().getByText('Project staff', { exact: true })).toBeVisible();
            await expect(rows.last().getByRole('button', { name: /^More actions for/ })).toHaveCount(0);
            const moreActions = draft.getByRole('button', { name: /^More actions for/ });
            const moveToTrash = draft.getByRole('button', { name: 'Move to Trash', exact: true });
            await expect(draft.getByRole('link', { name: 'Resume', exact: true })).toBeVisible();
            await expect(moveToTrash).toBeHidden();
            const summary = draft.locator('[data-draft-readiness]');
            await expect(summary).toBeVisible();
            await expect(summary).toHaveText('Papers 7/7');
            await expect(list.locator('[data-paper-meter]')).toHaveCount(0);
            const tabs = list.getByRole('navigation', { name: 'Draft ownership' });
            await expect(tabs).toBeVisible();
            const selected = tabs.locator('[aria-current="page"]');
            const background = await selected.evaluate(el => getComputedStyle(el).backgroundColor);
            assert.match(background, /^rgb\(/, 'The selected tab has a solid fill');
            assert.notEqual(background, await tabs.evaluate(el => getComputedStyle(el).backgroundColor));
            await expect(selected).toHaveCSS('border-bottom-width', '0px');
            await expect(selected).toHaveCSS('text-decoration-line', 'none');
            await expect(tabs.getByRole('link')).toHaveCount(3);
            const count = await summary.boundingBox();
            const pin = await draft.locator('.draft-pin button').boundingBox();
            assert.ok(count.y + count.height <= pin.y || count.x + count.width <= pin.x, 'Paper count should not overlap Pin');
            const resumeBox = await draft.getByRole('link', { name: 'Resume', exact: true }).boundingBox();
            assert.ok(pin.x + pin.width <= resumeBox.x, 'Pin should not overlap Resume');
            await summary.press('Enter');
            const panel = draft.locator('.draft-paper-panel');
            await expect(panel).toBeVisible();
            const rowBox = await draft.boundingBox();
            const panelBox = await panel.boundingBox();
            assert.ok(panelBox.width > rowBox.width * 0.65, 'Checklist spans the draft row');
            await summary.press('Enter');
            await expect(panel).toBeHidden();
            if (width <= 720) {
                const filters = page.getByRole('button', { name: 'Filter and sort drafts' });
                await filters.press('Enter');
                await expect(page.getByLabel('Sort drafts by')).toBeVisible();
                await filters.press('Enter');
                await expect(page.getByLabel('Sort drafts by')).toBeHidden();
            } else {
                await expect(page.getByLabel('Sort drafts by')).toBeVisible();
                assert.ok(Math.abs(count.y - resumeBox.y) < 3, 'Paper count aligns with Resume');
            }
            const incomplete = rows.nth(1).locator('[data-draft-readiness]');
            await expect(incomplete).toHaveText('Papers 1/7');
            await incomplete.click();
            await expect(rows.nth(1).getByRole('listitem')).toHaveCount(6);
            await incomplete.click();
            if (process.env.PROPOSAL_CONSISTENCY_SCREENSHOT_DIRECTORY) {
                const directory = process.env.PROPOSAL_CONSISTENCY_SCREENSHOT_DIRECTORY;
                mkdirSync(directory, { recursive: true });
                await page.mouse.click(3, 3);
                await list.screenshot({ path: resolve(directory, `draft-list-${width}.png`) });
                await incomplete.click();
                await list.screenshot({ path: resolve(directory, `draft-list-${width}-open.png`) });
                await incomplete.click();
            }
            await moreActions.press('Enter');
            await expect(moreActions).toHaveAttribute('aria-expanded', 'true');
            await expect(moveToTrash).toBeVisible();
            await expect(draft.getByRole('button', { name: 'Archive draft' })).toBeVisible();
            await moveToTrash.focus();
            await page.keyboard.press('Escape');
            await expect(moreActions).toBeFocused();
            await expect(moveToTrash).toBeHidden();
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await page.close();
        }

        const page = await browser.newPage({ reducedMotion: 'reduce' });
        await page.route('**/*', route => route.abort());
        const shell = await page.evaluate(source => {
            const doc = new DOMParser().parseFromString(source, 'text/html');
            doc.querySelectorAll('script, style, link').forEach(el => el.remove());
            return doc.body.outerHTML;
        }, fixture);
        await page.setContent(`<!doctype html><html class="athena-readable"><head><style>${css} [x-cloak] { display: none !important; }</style></head>${shell}</html>`);
        for (const width of [390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 940 });
            await page.locator('html').evaluate((el, dark) => el.classList.toggle('dark', dark), width === 768);
            const list = page.locator('[data-faculty-drafts]');
            await expect(list.getByRole('navigation', { name: 'Draft ownership' })).toBeVisible();
            await expect(page.locator('#app-sidebar')).toHaveCSS('backdrop-filter', 'none');
            await expect(page.locator('#manila-system-time').locator('..')).toHaveCSS('backdrop-filter', 'none');
            await expect(page.locator('[data-app-topbar] > svg')).toBeHidden();
            assert.equal(await page.locator('[data-page-header-container]').evaluate(el => getComputedStyle(el, '::after').display), 'none');
            assert.ok(await list.evaluate(el => el.scrollWidth <= el.clientWidth), `Drafts overflow inside sidebar layout at ${width}px`);
            const clock = page.locator('#manila-system-time');
            if (await clock.isVisible()) {
                const timeBox = await clock.boundingBox();
                const controls = await page.locator('.athena-header-actions').boundingBox();
                assert.ok(timeBox.x + timeBox.width <= controls.x || timeBox.y + timeBox.height <= controls.y, 'Clock and account controls must not overlap');
            }
        }
    } finally {
        await browser.close();
    }
});

test('required attachment actions align across different paper labels and screen widths', async () => {
    const fixture = read('storage/framework/testing/proposal-consistency-draft.html');
    const { css } = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(read('resources/css/app.css'), { from: undefined });
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const width of [390, 768, 1024, 1440]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 1000 } });
                const rows = await page.evaluate(source => [...new DOMParser().parseFromString(source, 'text/html')
                    .querySelectorAll('[data-editable-proposal-papers] article[data-proposal-paper]')].map(row => row.outerHTML).join(''), fixture);
                await page.setContent(`<html class="${dark ? 'dark' : ''}"><head><style>${css}</style></head><body class="font-sans"><main class="mx-auto max-w-7xl p-4"><section>${rows}</section></main></body></html>`);
                const actions = [];
                for (const paper of await page.locator('article[data-proposal-paper]').all()) {
                    const preview = await paper.locator('[data-proposal-paper-preview-trigger]').boundingBox();
                    const editor = await paper.locator('a[aria-label]').last().boundingBox();
                    assert.ok(Math.abs(preview.width - editor.width) <= 1, `Preview and Open widths should match at ${width}px`);
                    actions.push(preview);
                }
                assert.equal(actions.length, 6);
                assert.ok(Math.max(...actions.map(box => box.width)) - Math.min(...actions.map(box => box.width)) <= 1, `All paper actions should share a width at ${width}px`);
                if (width >= 1024) assert.ok(Math.max(...actions.map(box => box.x)) - Math.min(...actions.map(box => box.x)) <= 1, 'Desktop action columns should line up');
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});

test('proposal lists and required papers share readable file icons while retaining review and editing actions', async () => {
    if (process.env.ATHENA_CONSISTENCY_FIXTURE_READY !== '1') {
        for (const [file, filter] of [
            ['FacultyWorkspaceNavigationTest.php', 'faculty workspace separates submissions'],
            ['ResearchHeadProposalSubmissionTest.php', 'research heads can view every initial'],
            ['ProposalDraftWorkflowTest.php', 'draft attachment previews use stored prepared PDFs'],
        ]) {
            execFileSync('php', ['vendor/pestphp/pest/bin/pest', '--compact', `tests/Feature/${file}`, `--filter=${filter}`], {
                encoding: 'utf8', maxBuffer: 2 * 1024 * 1024,
                env: { ...process.env, ATHENA_EXPORT_PROPOSAL_CONSISTENCY: '1', ATHENA_TEST_PRESERVE_DATABASE: '1' },
            });
        }
    }
    const fixtures = {};
    for (const name of ['submissions', 'review', 'drafts', 'draft']) {
        const path = resolve(`storage/framework/testing/proposal-consistency-${name}.html`);
        assert.ok(existsSync(path), `Export the ${name} proposal fixture before running this browser test.`);
        fixtures[name] = readFileSync(path, 'utf8');
    }
    const styles = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(read('resources/css/app.css') + '\n' + read('resources/css/project-workspace.css'), { from: undefined });
    const previewRuntime = ['proposal-preview-workspace', 'proposal-paper-workspace', 'proposal-assessment-preview']
        .map(module => script(`resources/js/${module}.js`)).join('\n');
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });

    try {
        for (const width of [390, 1440]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 1000 }, reducedMotion: 'reduce' });
                const errors = [];
                const previewRequests = [];
                let mutations = 0;
                let pageHtml;
                page.on('pageerror', error => errors.push(error.message));
                page.on('console', message => {
                    if (message.type() === 'warning' && message.text().startsWith('Alpine Expression Error')) errors.push(message.text());
                });
                await page.route('**/*', route => {
                    const request = route.request();
                    if (request.method() !== 'GET') {
                        mutations++;
                        return route.abort();
                    }
                    if (request.url().endsWith('/proposal-consistency-test')) {
                        return route.fulfill({ contentType: 'text/html; charset=utf-8', body: `<html class="${dark ? 'dark' : ''}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${styles.css}\n${read('resources/css/proposal-paper-workspace.css')}\n[x-cloak]{display:none!important}\n@media(min-width:640px){main{max-width:calc(100vw - 320px)!important}}</style></head><body class="font-sans bg-slate-50 dark:bg-slate-950"><main class="mx-auto max-w-7xl px-4 py-6"><div class="athena-page-content w-full">${pageHtml}</div></main></body></html>` });
                    }
                    if (request.url().endsWith('/review') && request.headers().accept?.includes('application/json')) {
                    return route.fulfill({ json: { status: 'ready', can_guide: true, ready_to_prepare: true, ready_to_submit: true, blockers: [] } });
                }
                if (request.resourceType() === 'fetch') {
                        previewRequests.push(request.url());
                        return route.fulfill({ contentType: 'text/html', body: '<html><body><article class="paper-preview-fixture" style="width:612px;min-height:792px">Prepared proposal paper</article></body></html>' });
                    }
                    return route.abort();
                });
                const initialize = async (name, selector, reduceDraft = false) => {
                    pageHtml = await page.evaluate(({ source, selector, reduceDraft }) => {
                        const document = new DOMParser().parseFromString(source, 'text/html');
                        const root = document.querySelector(selector);
                        if (!reduceDraft) return root.outerHTML;
                        const reduced = root.cloneNode(false);
                        reduced.append(document.querySelector('[data-proposal-readiness-continue]').cloneNode(true));
                        reduced.append(root.querySelector('[role="tablist"]').cloneNode(true));
                        for (const panel of root.querySelectorAll(':scope > section[role="tabpanel"]')) {
                            if (panel.id === 'required-pdf-attachments-tab') reduced.append(panel.cloneNode(true));
                            else {
                                const emptyPanel = panel.cloneNode(false);
                                const heading = panel.querySelector('h2,h3');
                                if (heading) emptyPanel.append(heading.cloneNode(true));
                                reduced.append(emptyPanel);
                            }
                        }
                        return reduced.outerHTML;
                    }, { source: fixtures[name], selector, reduceDraft });
                    await page.goto('http://localhost/proposal-consistency-test');
                    await page.addScriptTag({ content: `${previewRuntime}\ndocument.addEventListener('alpine:init', () => Alpine.data('proposalAssessmentPreview', proposalAssessmentPreview)); window.proposalReviewEvents = 0; window.addEventListener('open-modal', event => { if (event.detail === 'proposal-review') window.proposalReviewEvents++; });` });
                    await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.min.js') });
                };
                const readable = async (locator, minimum = 14) => {
                    const font = await locator.evaluate(element => ({ size: parseFloat(getComputedStyle(element).fontSize), family: getComputedStyle(element).fontFamily }));
                    assert.ok(font.size >= minimum, `${await locator.textContent()} should be at least ${minimum}px, got ${font.size}px`);
                    assert.match(font.family, /Plus Jakarta Sans/);
                };
                const sharedIcon = async row => {
                    const icon = row.locator('[data-document-file-icon]');
                    await expect(icon).toHaveCount(1);
                    await expect(icon).toHaveAttribute('aria-hidden', 'true');
                    await expect(icon).toBeVisible();
                    assert.equal(await icon.locator('svg').getAttribute('viewBox'), '0 0 56 64');
                    assert.match(await icon.locator('path').first().getAttribute('d'), /h27l13 13/);
                };
                const screenshot = async name => {
                    await page.locator('main').evaluate(async element => {
                        await new Promise(requestAnimationFrame);
                        await Promise.all(element.getAnimations({ subtree: true }).map(animation => animation.finished.catch(() => {})));
                    });
                    assert.deepEqual(errors, []);
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `overflow in ${name} at ${width}px`);
                    if (process.env.PROPOSAL_CONSISTENCY_SCREENSHOT_DIRECTORY) {
                        mkdirSync(process.env.PROPOSAL_CONSISTENCY_SCREENSHOT_DIRECTORY, { recursive: true });
                        await page.screenshot({ path: resolve(process.env.PROPOSAL_CONSISTENCY_SCREENSHOT_DIRECTORY, `proposal-${name}-${width}-${dark ? 'dark' : 'light'}.png`), fullPage: false });
                    }
                };

                await initialize('submissions', '.athena-page-content > div');
                const submissions = page.locator('[data-submitted-proposal]');
                await expect(submissions).toHaveCount(12);
                const submission = submissions.first();
                await sharedIcon(submission);
                await readable(submission.locator('h3'), 16);
                await readable(submission.locator('h3 + span'));
                await readable(submission.locator('p').last());
                await readable(submission.getByRole('link', { name: 'View proposal', exact: true }), 16);
                const revise = page.locator('[data-revision-action-required]');
                await expect(revise).toBeVisible();
                await readable(revise, 16);
                assert.match(await revise.getAttribute('href'), /\/revision/);
                await expect(page.getByRole('navigation', { name: 'Proposal categories' })).toBeVisible();
                await screenshot('submissions');

                await initialize('review', '[data-proposal-submissions]');
                await expect(page.locator('[data-proposal-queue-layout]')).toHaveAttribute('data-proposal-queue-layout', 'rows');
                const queueRow = page.locator('[data-proposal-id]').first();
                await sharedIcon(queueRow);
                await readable(queueRow.locator('h4'), 16);
                await readable(queueRow.locator('[data-proposal-status-label]'));
                await readable(queueRow.locator('time'));
                const reviewLink = queueRow.getByRole('link', { name: /^Review:/ });
                await expect(reviewLink).toBeVisible();
                await readable(reviewLink, 16);
                assert.match(await reviewLink.getAttribute('href'), /\/topics\/\d+/);
                const workflow = page.locator('[data-submission-workflow-toggle]');
                await workflow.click();
                await expect(workflow).toHaveAttribute('aria-expanded', 'true');
                await workflow.click();
                await expect(workflow).toHaveAttribute('aria-expanded', 'false');
                const history = page.locator('[data-submission-history]');
                await history.locator(':scope > summary').click();
                await expect(page.locator('[data-submission-history-layout]')).toBeVisible();
                await expect(page.locator('[data-submission-id]')).toHaveCount(2);
                await sharedIcon(page.locator('[data-submission-id]').first());
                await expect(page.getByRole('link', { name: /^View history for/ }).first()).toBeVisible();
                await screenshot('review');

                await initialize('drafts', '.athena-page-content > div');
                const draft = page.locator('[data-proposal-draft]').first();
                await sharedIcon(draft);
                await readable(draft.locator('h3'), 16);
                await readable(draft.locator('[data-draft-readiness]'));
                const resume = draft.getByRole('link', { name: 'Resume', exact: true });
                await expect(resume).toBeVisible();
                await readable(resume, 16);
                assert.match(await resume.getAttribute('href'), /\/proposal-drafts\/\d+/);
                await expect(draft.getByRole('button', { name: /^More actions for/ })).toBeVisible();
                await screenshot('drafts');

                await initialize('draft', '[data-workspace-palette]', true);
                const attachmentTab = page.locator('#required-pdf-attachments-tab-button');
                await readable(attachmentTab, 16);
                await attachmentTab.click();
                await expect(attachmentTab).toHaveAttribute('aria-selected', 'true');
                const requiredPapers = page.locator('[data-editable-proposal-papers]');
                const papers = requiredPapers.locator('article[data-proposal-paper]');
                await expect(papers).toHaveCount(6);
                const automatic = page.locator('[data-automatic-assessment-forms]');
                await expect(automatic.locator('[data-document-file-icon]')).toHaveCount(1);
                for (let index = 0; index < 6; index++) {
                    const paper = papers.nth(index);
                    await sharedIcon(paper);
                    await expect(paper.locator('[data-document-file-icon]').getByText('PDF', { exact: true })).toBeVisible();
                    await readable(paper.locator('h4'), 16);
                    await readable(paper.locator('h4 + span'));
                    await expect(paper.locator('a[aria-label]').last()).toBeVisible();
                }
                const previews = requiredPapers.locator('[data-proposal-paper-preview-trigger]');
                await expect(previews).toHaveCount(6);
                await screenshot('papers');

                const openPreview = async (trigger, panelId) => {
                    const requestsBefore = previewRequests.length;
                    await trigger.click();
                    const panel = page.locator(`#${panelId}`);
                    await expect(panel).toHaveAttribute('role', 'dialog');
                    await expect(panel).toBeVisible();
                    for (const surface of [panel, panel.locator('header')]) {
                        assert.notEqual(await surface.evaluate(element => getComputedStyle(element).backgroundColor), 'rgba(0, 0, 0, 0)', 'The preview panel and toolbar need opaque themed surfaces.');
                    }
                    await expect(panel.locator('h3')).toHaveText((await trigger.getAttribute('aria-label')).replace(/^Preview /, ''));
                    await readable(panel.locator('h3'), 16);
                    await readable(panel.locator('header p'));
                    for (const control of await panel.locator('button:visible, a:visible').all()) {
                        await readable(control, 16);
                        assert.ok((await control.boundingBox()).height >= 44, 'Preview controls need a 44px touch target.');
                    }
                    await readable(panel.locator('output[aria-live="polite"]'));
                    await expect(panel.locator('iframe').contentFrame().locator('.paper-preview-fixture')).toBeVisible();
                    assert.equal(previewRequests.length, requestsBefore + 1);
                    assert.equal(await page.locator('body').evaluate(body => body.style.overflow), 'hidden');
                    const close = panel.getByRole('button', { name: 'Close preview', exact: true });
                    await expect(close).toBeFocused();
                    if (panelId === 'draft-paper-preview-panel' && requestsBefore === 0) await screenshot('paper-preview');
                    await close.press('Shift+Tab');
                    await expect(panel.getByRole('button', { name: 'Fit width', exact: true })).toBeFocused();
                    await page.keyboard.press('Escape');
                    await expect(panel).toBeHidden();
                    await expect(trigger).toBeFocused();
                    assert.equal(await page.locator('body').evaluate(body => body.style.overflow), '');
                    return previewRequests.at(-1);
                };
                for (let index = 0; index < 6; index++) {
                    const trigger = previews.nth(index);
                    await readable(trigger, 16);
                    assert.match(await openPreview(trigger, 'draft-paper-preview-panel'), /\/submission-files\/(detailed-proposal|work-plan|expense-breakdown|line-item-budget|curriculum-vitae|gad-checklist)$/);
                }
                const assessmentPreviews = automatic.locator('[data-assessment-preview-trigger]');
                await expect(assessmentPreviews).toHaveCount(1);
                assert.match(await openPreview(assessmentPreviews, 'assessment-form-preview-panel'), /\/initial-screening-form\/preview$/);
                await page.addScriptTag({ content: `${script('resources/js/proposal-submission-readiness.js')}\ninitProposalSubmissionReadiness();` });
                const readinessRequest = page.waitForResponse(response => response.url().endsWith('/review') && response.ok(), { timeout: 5000 });
                await page.getByRole('button', { name: 'Review & turn in', exact: true }).click();
                await readinessRequest;
                await expect.poll(() => page.evaluate(() => window.proposalReviewEvents)).toBe(1);
                await page.locator('#proposal-collaborators-tab-button').click();
                await expect(page.locator('#proposal-collaborators-tab')).toBeVisible();
                await attachmentTab.click();
                await expect(papers).toHaveCount(6);
                assert.equal(mutations, 0);
                await screenshot('papers-after-preview');
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});
