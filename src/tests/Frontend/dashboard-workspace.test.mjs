import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';
import { chromium } from '@playwright/test';
import postcss from 'postcss';
import tailwindcss from 'tailwindcss';
import loadConfig from 'tailwindcss/loadConfig.js';

test('vcrdes uses neutral surfaces and brand accents for key figures and actions in both themes', { timeout: 120000 }, async () => {
    execFileSync('php', ['artisan', 'test', '--compact', 'tests/Feature/VcrdesWorkspaceTest.php'], {
        encoding: 'utf8', maxBuffer: 2 * 1024 * 1024,
        env: { ...process.env, ATHENA_TEST_PRESERVE_DATABASE: '1', ATHENA_EXPORT_DASHBOARD_LAYOUT: '1' },
    });
    const manifest = JSON.parse(readFileSync(resolve('public/build/manifest.json'), 'utf8'));
    const styles = [manifest['resources/css/app.css'].file, ...manifest['resources/js/app.js'].css]
        .map(file => readFileSync(resolve(`public/build/${file}`), 'utf8')).join('\n');
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const fixture of ['vcrdes', 'vcrdes-empty']) {
            const source = readFileSync(resolve(`storage/framework/testing/dashboard-${fixture}.html`), 'utf8');
            for (const width of [320, 390, 768, 1440]) {
                for (const dark of [false, true]) {
                    const page = await browser.newPage({ viewport: { width, height: 1000 } });
                    const errors = [];
                    page.on('pageerror', error => errors.push(error.message));
                    const content = await page.evaluate(source => new DOMParser().parseFromString(source, 'text/html').querySelector('[data-vcrdes-dashboard]').outerHTML, source);
                    await page.setContent(`<html class="${dark ? 'dark' : ''}"><style>${styles}</style><body class="bg-slate-50 font-sans dark:bg-slate-950"><main class="px-4 py-6 sm:px-6 lg:px-8">${content}</main></body></html>`);
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `${fixture}: ${width}px overflow`);
                    const metrics = page.locator('[data-dashboard-metrics] > div');
                    assert.equal(await metrics.count(), 4);
                    assert.equal(await metrics.first().evaluate(element => getComputedStyle(element).backgroundColor), 'rgb(122, 0, 25)');
                    for (const selector of ['#budget', '#attention', '#projects', '#colleges', '#overview .dashboard-metric:not(.dashboard-metric-priority)']) {
                        const background = await page.locator(selector).first().evaluate(element => getComputedStyle(element).backgroundColor);
                        assert.equal(background, dark ? 'rgb(15, 23, 42)' : 'rgb(255, 255, 255)', selector + ' should use a neutral panel surface');
                    }
                    const applyFilters = page.getByRole('button', { name: 'Apply project filters' });
                    assert.equal(await applyFilters.evaluate(element => getComputedStyle(element).backgroundColor), 'rgb(122, 0, 25)');
                    const awaitingLink = page.getByRole('link', { name: 'View projects (Awaiting report / review)' });
                    assert.match(await awaitingLink.getAttribute('href'), /status=awaiting#projects$/);
                    for (const control of await page.locator('#projects input, #projects select').all()) {
                        assert.equal(await control.evaluate(element => getComputedStyle(element).color), dark ? 'rgb(241, 245, 249)' : 'rgb(15, 23, 42)', 'Filter values must remain readable against their own surfaces');
                    }
                    for (const action of await page.locator('a, button').all()) {
                        assert.ok(await action.locator('svg').count() > 0, 'Monitoring actions need icons');
                        const style = await action.evaluate(element => {
                            const css = getComputedStyle(element);
                            return { background: css.backgroundColor, border: parseFloat(css.borderTopWidth), radius: parseFloat(css.borderRadius), decoration: css.textDecorationLine, height: element.getBoundingClientRect().height };
                        });
                        assert.ok(style.border >= 1 || !['rgba(0, 0, 0, 0)', 'transparent'].includes(style.background), 'Actions need visible button surfaces');
                        assert.ok(style.radius >= 4 && style.height >= 44, 'Actions need usable button shapes');
                        assert.equal(style.decoration, 'none');
                    }
                    if (fixture === 'vcrdes') {
                        const summary = page.locator('#projects summary').first();
                        const awaiting = summary.getByText('Awaiting report / review', { exact: true }).filter({ visible: true });
                        const ink = dark ? 'rgb(226, 232, 240)' : 'rgb(51, 65, 85)';
                        assert.equal(await awaiting.evaluate(element => getComputedStyle(element).color), ink);
                        assert.equal(await awaiting.evaluate(element => getComputedStyle(element).backgroundColor), dark ? 'rgb(30, 41, 59)' : 'rgb(248, 250, 252)');
                        assert.equal(await summary.getByText('Details', { exact: true }).evaluate(element => getComputedStyle(element).color), dark ? 'rgb(226, 232, 240)' : 'rgb(122, 0, 25)');
                        await summary.focus();
                        await page.keyboard.press('Enter');
                        assert.equal(await summary.evaluate(element => element.parentElement.open), true);
                        assert.ok(await page.locator('#projects details[open]').count() > 0);
                        assert.equal(await page.locator('#projects details[open] li').first().evaluate(element => getComputedStyle(element).color), ink);
                        await page.keyboard.press('Enter');
                        assert.equal(await summary.evaluate(element => element.parentElement.open), false);
                        if ([390, 1440].includes(width)) await page.screenshot({ path: resolve(`storage/framework/testing/dashboard-vcrdes-${width}-${dark ? 'dark' : 'light'}.png`), fullPage: true });
                    } else {
                        assert.ok(await page.getByRole('heading', { name: 'No issued projects yet' }).isVisible());
                    }
                    assert.deepEqual(errors, []);
                    await page.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
});

test('submission date filter icons stay centered when collapsed and expanded', async () => {
    const source = readFileSync(resolve('resources/views/livewire/research-head-overview.blade.php'), 'utf8');
    const summary = source.match(/<summary class="rh-button-secondary[\s\S]*?<\/summary>/)[0]
        .replace(/{{[\s\S]*?}}/g, 'Filter by submission date');
    const { css } = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(readFileSync(resolve('resources/css/app.css'), 'utf8'), { from: undefined });
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const width of [320, 1440]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 600 } });
                await page.setContent(`<html class="${dark ? 'dark' : ''}"><style>${css}</style><body class="p-4"><details class="group">${summary}<p>Date range fields</p></details></body></html>`);
                const control = page.locator('summary');
                assert.equal(await control.locator('svg').count(), 2);
                for (const open of [false, true]) {
                    if (open) await control.click();
                    const icons = await control.locator('svg').evaluateAll(elements => elements.map(element => {
                        const bounds = element.getBoundingClientRect();
                        return { center: bounds.y + bounds.height / 2, width: bounds.width, height: bounds.height };
                    }));
                    assert.ok(Math.abs(icons[0].center - icons[1].center) <= 1);
                    assert.deepEqual(icons[0], icons[1]);
                    assert.equal(await control.locator('svg:last-child path:last-child').evaluate(element => getComputedStyle(element).display !== 'none'), !open);
                }
                await control.click();
                assert.equal(await page.locator('details').getAttribute('open'), null);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});

test('rendered dashboards stay readable and expose usable actions in both themes and narrow layouts', async context => {
    if (process.env.ATHENA_DASHBOARD_FIXTURES_READY !== '1') {
        const result = execFileSync('php', ['artisan', 'test', '--compact', 'tests/Feature/DashboardProjectHealthTest.php', 'tests/Feature/DashboardPrioritiesTest.php'], {
            encoding: 'utf8', maxBuffer: 3 * 1024 * 1024,
            env: { ...process.env, ATHENA_TEST_PRESERVE_DATABASE: '1', ATHENA_EXPORT_DASHBOARD_LAYOUT: '1' },
        });
        assert.equal(JSON.parse(result).result, 'passed', 'Dashboard fixtures must come from passing feature tests');
    }
    const { css } = await postcss([tailwindcss(loadConfig(resolve('tailwind.config.js')))])
        .process(readFileSync(resolve('resources/css/app.css'), 'utf8') + '\n' + readFileSync(resolve('resources/css/secretary-workspace.css'), 'utf8'), { from: undefined });
    const posterDirectory = resolve('storage/app/private/research-calls');
    const posterFiles = existsSync(posterDirectory) ? readdirSync(posterDirectory).filter(name => /\.(png|jpe?g)$/i.test(name)) : [];
    const posterFile = posterFiles.find(name => name === 'xfd6SjDKi4kkl3nSFiQaskb3uKmy56yNTnSGoNXK.png') || posterFiles[0];
    const posterResponse = posterFile ? { path: resolve(posterDirectory, posterFile) } : {
        contentType: 'image/svg+xml',
        body: '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="900"><rect width="640" height="900" fill="#7A0019"/><text x="40" y="150" fill="white" font-size="48">CALL FOR PROPOSALS</text><text x="40" y="230" fill="white" font-size="30">Research development call</text><path d="M40 320h560M40 400h500M40 480h520M40 650h560" stroke="white" stroke-width="12"/></svg>',
    };
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const fixture of process.env.ATHENA_DASHBOARD_FIXTURES?.split(',') ?? ['faculty', 'researcher', 'actions', 'unreported', 'empty', 'head', 'office', 'secretary']) {
            const source = readFileSync(resolve(`storage/framework/testing/dashboard-${fixture}.html`), 'utf8');
            for (const width of [320, 390, 768, 1440]) {
                for (const dark of [false, true]) {
                    const page = await browser.newPage({ viewport: { width, height: fixture === 'faculty' && width === 1440 ? 900 : 1000 }, reducedMotion: 'reduce' });
                    const errors = [];
                    page.on('pageerror', error => errors.push(error.message));
                    await page.route('**/*', route => {
                        const pathname = new URL(route.request().url()).pathname;
                        if (pathname === '/images/cteb_building.png') return route.fulfill({ path: resolve('public/images/cteb_building.png') });
                        if (fixture === 'faculty' && /^\/research-calls\/[^/]+\/reference-image$/.test(pathname)) return route.fulfill(posterResponse);
                        return route.abort();
                    });
                    const content = await page.evaluate(html => {
                        const document = new DOMParser().parseFromString(html, 'text/html');
                        const dashboard = document.querySelector('[data-dashboard-layout]') || document.querySelector('[data-research-head-overview]');
                        assertDashboard(dashboard);
                        const header = document.querySelector('[data-workspace-header-banner]');
                        return (header?.outerHTML || '') + dashboard.outerHTML;
                        function assertDashboard(element) {
                            if (!element) throw new Error('Rendered dashboard is missing');
                        }
                    }, source);
                    await page.setContent(`<html class="${dark ? 'dark' : ''}"><head><style>${css}\n[x-cloak]{display:none!important}</style></head><body class="bg-slate-50 font-sans text-slate-900 dark:bg-slate-950 dark:text-slate-100"><main class="mx-auto max-w-7xl space-y-5 p-4 sm:p-6">${content}</main></body></html>`);
                    await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.min.js') });
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `${fixture}: ${width}px ${dark ? 'dark' : 'light'} overflows`);
                    const clipped = await page.locator('[data-project-attention] h3, [data-dashboard-layout] dt').evaluateAll(elements => elements.filter(element => {
                        const style = getComputedStyle(element);
                        return style.display !== 'none' && element.scrollWidth > element.clientWidth + 1;
                    }).map(element => element.textContent.trim()));
                    assert.deepEqual(clipped, [], `${fixture}: titles and metric labels must wrap`);
                    if (fixture === 'actions') {
                        const rows = page.locator('[data-project-attention]:visible');
                        assert.equal(await rows.count(), 4);
                        const toggle = page.locator('button[aria-controls="faculty-project-actions"]');
                        const box = await toggle.boundingBox();
                        assert.ok(box.height >= 44, 'Disclosure control needs a usable touch target');
                        await toggle.focus();
                        await page.keyboard.press('Enter');
                        await page.locator('[data-project-attention]').last().waitFor({ state: 'visible' });
                        assert.equal(await rows.count(), 5);
                        assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
                        await page.getByRole('button', { name: 'Show fewer projects' }).click();
                        await page.locator('[data-project-attention]').last().waitFor({ state: 'hidden' });
                        assert.equal(await rows.count(), 4);
                    }
                    if (fixture === 'researcher') {
                        const link = page.getByRole('link', { name: 'View active (Active projects)' });
                        assert.match(await link.getAttribute('href'), /research\?status=active$/);
                        assert.ok((await link.boundingBox()).height >= 44, 'The metric should have a visible action button');
                    }
                    if (['researcher', 'actions', 'unreported', 'empty'].includes(fixture)) {
                        assert.equal(await page.locator('[data-project-summary] > div').count(), 4);
                        assert.equal(await page.getByRole('heading', { name: 'Project distribution' }).count(), 0);
                        for (const card of await page.locator('[data-project-attention]:visible').all()) {
                            const box = await card.boundingBox();
                            const issues = card.locator('[data-project-issues]');
                            assert.ok(await issues.isVisible(), 'Each project groups its report issues in a distinct surface');
                            const surface = await card.evaluate(element => {
                                const style = getComputedStyle(element);
                                return { border: parseFloat(style.borderLeftWidth), background: style.backgroundColor };
                            });
                            assert.equal(surface.border, 1);
                            assert.notEqual(surface.background, 'rgba(0, 0, 0, 0)');
                            const action = card.locator('[data-project-action]');
                            assert.ok((await action.boundingBox()).height >= 44);
                            for (const issue of await issues.locator('li').all()) {
                                const issueBox = await issue.boundingBox();
                                assert.ok(issueBox.x >= box.x && issueBox.x + issueBox.width <= box.x + box.width, 'Issue rows must fit within their project');
                                const link = issue.getByRole('link');
                                assert.equal(await link.count(), 1);
                                assert.ok((await link.boundingBox()).height >= 44, 'Each issue should have a usable action');
                                assert.equal(await link.evaluate(element => getComputedStyle(element).backgroundColor), dark ? 'rgb(15, 23, 42)' : 'rgb(255, 255, 255)');
                            }
                        }
                        if (width === 1440) {
                            assert.ok((await page.locator('[data-project-summary]').boundingBox()).height <= 180, 'Totals should stay compact');
                            const cards = page.locator('[data-project-attention]:visible');
                            if (await cards.count() >= 2) {
                                const first = await cards.nth(0).boundingBox();
                                const second = await cards.nth(1).boundingBox();
                                assert.equal(first.y, second.y, 'Desktop projects should share a two-column row');
                                assert.ok(second.x > first.x + first.width, 'Projects need a visible gutter');
                            }
                        }
                    }
                    if (fixture === 'faculty') {
                        assert.ok(await page.getByRole('link', { name: 'View submissions (Submitted)' }).getAttribute('href').then(href => href.includes('category=all')));
                        assert.equal(await page.locator('[data-dashboard-assistant-suggestions]').count(), 0, 'Faculty AI checks should live in their revision and draft rows');
                        const drafts = page.locator('#recent-drafts');
                        assert.equal(await drafts.getByRole('heading', { name: 'Drafts', exact: true }).count(), 1);
                        assert.equal(await drafts.locator('[role="progressbar"]').count(), 0, 'Draft readiness should use one short text summary');
                        for (const [selector, label, contextKey, focus] of [
                            ['[data-revision-task]', 'Get revision help', 'topic_id', 'revision_response'],
                            ['[data-dashboard-draft]', 'Improve this draft', 'proposal_draft_id', 'consistency'],
                        ]) {
                            const rows = page.locator(selector);
                            assert.ok(await rows.count() > 0, `${label} fixture needs a visible row`);
                            for (const row of await rows.all()) {
                                const action = row.locator('[data-review-suggestion]');
                                assert.equal(await action.count(), 1, `${label} belongs once in each row`);
                                assert.equal((await action.textContent()).trim(), label);
                                assert.equal(await action.isVisible(), true);
                                assert.equal(await action.getAttribute('data-proposal-help'), '', 'Faculty help opens a choice before any AI request');
                                assert.match(await action.getAttribute('@click'), /openProposalHelp/);
                                const payload = JSON.parse(await action.getAttribute('data-review-suggestion'));
                                const targetId = Number(await row.getAttribute(contextKey === 'topic_id' ? 'data-topic-id' : 'data-draft-id'));
                                assert.deepEqual(payload.context, { [contextKey]: targetId, workflow_scope: 'review' });
                                assert.deepEqual(payload.action, { type: 'review_proposal', review_focus: focus });
                                assert.equal(payload.target_label, (await row.locator('h3, h4').first().textContent()).trim());
                                if (contextKey === 'topic_id') {
                                    const columns = await row.evaluate(element => getComputedStyle(element).gridTemplateColumns);
                                    assert.ok(columns === 'none' || columns.split(' ').length === 1,
                                        'Reviewer comments and actions share one compact column');
                                    const feedback = row.locator('[data-reviewer-feedback]');
                                    assert.ok(await feedback.isVisible(), 'The row shows the recorded feedback beside its proposal context');
                                    assert.ok((await feedback.boundingBox()).y < (await action.boundingBox()).y,
                                        'Recorded feedback appears before the proposal and help actions');
                                    assert.doesNotMatch(await feedback.textContent(), /The Research Office requested changes to this proposal\./,
                                        'Missing recorded feedback directs people to the revision workspace instead of inventing a comment');
                                }
                                if (contextKey === 'proposal_draft_id') {
                                    assert.match(await row.textContent(), /\d+\s+of\s+\d+\s+papers ready/);
                                    assert.doesNotMatch(await row.textContent(), /\d+%\s+ready/);
                                    if (width === 1440) {
                                        const rowBox = await row.boundingBox();
                                        const sectionBox = await drafts.boundingBox();
                                        assert.ok(rowBox.height <= 200 && Math.abs(rowBox.width - sectionBox.width) <= 2, 'Draft rows should be compact and span their section');
                                    }
                                }
                            }
                        }
                        const order = await page.evaluate(() => ['[data-research-call-carousel]', '[aria-labelledby="proposal-overview-heading"]', '[data-revision-worklist]', '#recent-drafts'].map(selector => document.querySelector(selector).getBoundingClientRect().top));
                        assert.ok(order[0] < order[1] && order[1] < order[2] && order[2] < order[3], 'The announcement banner should lead the overview, required actions, and drafts');
                        const surfaces = page.locator('[aria-labelledby="proposal-overview-heading"] dl > div, [data-revision-worklist], #recent-drafts');
                        assert.ok(await surfaces.count() >= 6, 'Palette fixture must include metrics, revisions, and drafts');
                        const invalidSurfaces = await surfaces.evaluateAll(elements => elements.map(element => {
                            const color = getComputedStyle(element).backgroundColor;
                            const allowed = ['rgb(122, 0, 25)', 'rgb(255, 255, 255)', 'rgb(15, 23, 42)'];
                            return { surface: element.querySelector('dt, h3, h4')?.textContent.trim() || element.closest('section')?.getAttribute('aria-labelledby'), color, valid: allowed.includes(color) };
                        }).filter(surface => !surface.valid));
                        assert.deepEqual(invalidSurfaces, [], `Faculty surfaces must be opaque and neutral or burgundy in ${dark ? 'dark' : 'light'} mode`);
                        const banner = page.locator('[data-research-call-carousel]');
                        const bannerBox = await banner.boundingBox();
                        const contentBox = await page.locator('[data-dashboard-layout]').evaluate(element => {
                            const box = element.getBoundingClientRect();
                            const style = getComputedStyle(element);
                            const left = parseFloat(style.paddingLeft);
                            return { x: box.x + left, width: box.width - left - parseFloat(style.paddingRight) };
                        });
                        assert.ok(Math.abs(bannerBox.x - contentBox.x) <= 1 && Math.abs(bannerBox.width - contentBox.width) <= 1, 'The announcement banner should span the dashboard content width');
                        if ([320, 390, 1440].includes(width)) {
                            assert.ok(bannerBox.height <= (width === 1440 ? 260 : 360), 'The promotional banner should stay compact');
                        }
                        if (width === 390 && !dark) context.diagnostic(`Faculty mobile banner height: ${bannerBox.height}px`);
                        const poster = banner.locator('[data-research-call-poster-trigger]').first();
                        await poster.evaluate(image => image.decode());
                        assert.ok((await poster.boundingBox()).height <= (width < 640 ? 112 : 160), 'The poster should fit the compact advertisement');
                        assert.equal(await poster.evaluate(image => getComputedStyle(image).objectFit), 'contain', 'The complete poster must remain uncropped');
                        const grayPosterWells = await poster.evaluate(image => {
                            const wells = [];
                            for (let element = image.parentElement; element && !element.hasAttribute('data-research-call-slide'); element = element.parentElement) {
                                const channels = getComputedStyle(element).backgroundColor.match(/[\d.]+/g).map(Number);
                                const rgb = channels.slice(0, 3);
                                if ((channels[3] ?? 1) > 0 && Math.max(...rgb) < 250 && Math.max(...rgb) - Math.min(...rgb) < 32) wells.push(element.tagName);
                            }
                            return wells;
                        });
                        assert.deepEqual(grayPosterWells, [], 'The poster should sit on the promotional banner without a gray thumbnail well');
                        assert.equal(await banner.getByRole('link', { name: 'Start a proposal' }).isVisible(), true);
                        assert.equal(await banner.getByRole('button', { name: 'View full poster' }).count(), 0);
                        for (const [control, label] of [
                            [banner.getByRole('link', { name: 'View research calls' }), 'View research calls'],
                            [drafts.getByRole('link', { name: 'View all drafts' }), 'View all drafts'],
                        ]) {
                            const style = await control.evaluate(anchor => {
                                const computed = getComputedStyle(anchor);
                                return { decoration: computed.textDecorationLine, border: parseFloat(computed.borderTopWidth), height: anchor.getBoundingClientRect().height };
                            });
                            assert.ok(style.height >= 44, `${label} needs a usable touch target`);
                            assert.equal(style.decoration, 'none');
                            assert.ok(style.border >= 1);
                        }
                        if (width === 1440) {
                            const headerBox = await page.locator('[data-workspace-header-banner]').boundingBox();
                            assert.ok(bannerBox.y >= headerBox.y + headerBox.height && bannerBox.y + bannerBox.height <= 900, 'The first banner must fit below the header in a 900px desktop viewport');
                            const metricsBox = await page.locator('[aria-labelledby="proposal-overview-heading"] dl').boundingBox();
                            assert.ok(metricsBox.y + metricsBox.height <= 900, 'The complete metric row should fit on the first desktop screen');
                            if (!dark) context.diagnostic(`Faculty desktop banner height: ${bannerBox.height}px; metric row: ${metricsBox.y}px–${metricsBox.y + metricsBox.height}px`);
                        }
                        const lowContrast = await page.locator('[data-research-call-carousel] :is(h2, h3, p, a, button):visible:not(.sr-only), [aria-labelledby="proposal-overview-heading"] dt, [aria-labelledby="proposal-overview-heading"] dd:last-child, [data-revision-task] p, [data-revision-task] [data-review-suggestion], #recent-drafts :is(p, span, a, button)').evaluateAll(elements => {
                            const rgba = color => color.match(/[\d.]+/g).map(Number);
                            const blend = (background, [r, g, b, alpha = 1]) => [r, g, b].map((value, index) => value * alpha + background[index] * (1 - alpha));
                            const luminance = rgb => rgb.map(value => value / 255).map(value => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4)
                                .reduce((sum, value, index) => sum + value * [.2126, .7152, .0722][index], 0);
                            return elements.filter(element => element.textContent.trim()).filter(element => {
                                const layers = [];
                                for (let surface = element; surface; surface = surface.parentElement) layers.unshift(rgba(getComputedStyle(surface).backgroundColor));
                                const backgroundColor = layers.reduce(blend, [255, 255, 255]);
                                const ink = luminance(blend(backgroundColor, rgba(getComputedStyle(element).color)));
                                const background = luminance(backgroundColor);
                                return (Math.max(ink, background) + .05) / (Math.min(ink, background) + .05) < 4.5;
                            }).map(element => element.textContent.trim());
                        });
                        assert.deepEqual(lowContrast, [], `Faculty banner, metric, and detail text needs 4.5:1 contrast in ${dark ? 'dark' : 'light'} mode`);
                    }
                    if (fixture === 'secretary') {
                        assert.equal(await page.locator('#assigned-projects').count(), 0);
                        const budgets = page.getByRole('link', { name: 'Open budget monitoring' });
                        assert.match(await budgets.getAttribute('href'), /research-secretary\/budgets$/);
                        assert.equal(await page.locator('[data-research-target-board]').count(), 0);
                    }
                    if (['office', 'secretary'].includes(fixture)) {
                        for (const action of await page.locator('.dashboard-action:visible').all()) {
                            assert.ok((await action.boundingBox()).height >= 44, `${fixture}: actions need usable touch targets`);
                        }
                    }
                    assert.deepEqual(errors, [], `${fixture}: browser errors`);
                    if (width === 390 && dark) {
                        await page.screenshot({ path: resolve(`storage/framework/testing/dashboard-${fixture}-mobile-dark.png`), fullPage: true });
                    }
                    if (width === 1440 && !dark) {
                        await page.screenshot({ path: resolve(`storage/framework/testing/dashboard-${fixture}-desktop.png`), fullPage: true });
                    }
                    if (fixture === 'faculty' && !dark && [390, 1440].includes(width)) {
                        for (const [name, selector] of [['banner', '[data-research-call-carousel]'], ['revisions', '[data-revision-worklist]'], ['drafts', '#recent-drafts']]) {
                            await page.locator(selector).screenshot({ path: resolve(`storage/framework/testing/dashboard-faculty-${name}-${width === 1440 ? 'desktop' : 'mobile'}.png`) });
                        }
                    }
                    await page.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
});
