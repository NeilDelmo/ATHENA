import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { chromium, expect } from '@playwright/test';

function workspace(kind = 'finder') {
    const result = spawnSync('php', ['-r', String.raw`
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
        if (($argv[1] ?? 'finder') === 'proposal') {
            echo view('faculty.proposal-drafts.detailed-proposal.partials.literature-workspace')->render();
        } else {
            $researcher = $argv[1] === 'navigation';
            $user = App\Models\User::factory()->make(['id' => 7]);
            $user->setRelation('roles', new Illuminate\Database\Eloquent\Collection([new Spatie\Permission\Models\Role(['name' => $researcher ? 'faculty_researcher' : 'faculty'])]));
            Illuminate\Support\Facades\Auth::setUser($user);
            $drafts = collect([(new App\Models\ProposalDraft)->forceFill(['id' => 42, 'user_id' => 7, 'project_title' => 'Community coastal monitoring'])]);
            if (($argv[1] ?? '') === 'pickers') {
                $drafts->push((new App\Models\ProposalDraft)->forceFill(['id' => 43, 'user_id' => 8, 'project_title' => 'Mobile Nutrition Tracking App for Pregnant and Lactating Mothers in Rural Coastal Communities'])->setRelation('owner', (new App\Models\User)->forceFill(['name' => 'Djanisse Villaflor'])));
                foreach (range(44, 70) as $id) {
                    $drafts->push((new App\Models\ProposalDraft)->forceFill(['id' => $id, 'user_id' => 7, 'project_title' => 'Research proposal '.$id]));
                }
            }
            if ($researcher) {
                session([App\Models\User::ACTIVE_WORKSPACE_SESSION_KEY => 'faculty_researcher']);
                echo Illuminate\Support\Facades\Blade::render('@persist("sidebar")<aside class="fixed left-0 top-0 w-64"><x-faculty-navigation /></aside>@endpersist');
            }
            echo '<header style="height:120px"></header>';
            echo view('faculty.research_support.tools', [
                'proposalDrafts' => $argv[1] === 'empty' ? collect() : $drafts,
                'canUseResearcherTools' => $researcher,
                'journalTopic' => $researcher ? (new App\Models\TopicProposal)->forceFill(['id' => 42, 'title' => 'Coastal monitoring']) : null,
                'journalSubmissions' => collect(),
                'projectAbstract' => '',
                'literatureCollections' => collect(),
                'sharedLiteratureSources' => collect(),
            ])->render();
        }
    `, kind], { encoding: 'utf8', cwd: resolve('.') });
    assert.equal(result.status, 0, (result.stderr || result.stdout).slice(-3000));
    return result.stdout;
}

const manifest = JSON.parse(readFileSync(resolve('public/build/manifest.json'), 'utf8'));
const styles = [manifest['resources/css/app.css'].file, ...manifest['resources/js/app.js'].css]
    .map((file) => readFileSync(resolve('public/build', file), 'utf8')).join('\n');
const app = (readFileSync(resolve('resources/js/app.js'), 'utf8') + '\n' + readFileSync(resolve('resources/js/detailed-proposal-editor.js'), 'utf8').replace(/^ {4}/gm, ''));
const storeStart = app.indexOf("Alpine.store('literatureSearch'");
const navigationStart = app.indexOf("Alpine.store('researchSupport'");
const store = app.slice(navigationStart, app.indexOf('\n});', navigationStart) + '\n});'.length)
    + app.slice(storeStart, app.indexOf('\n});', storeStart) + '\n});'.length);
const helpers = readFileSync(resolve('resources/js/proposal-literature-search.js'), 'utf8').replace(/^export /gm, '');
const results = [
    { title: 'Community monitoring of mangrove restoration', authors: 'Maria Santos', year: 2025, source: 'OpenAlex', venue: 'Coastal Research', doi: '10.1234/mangrove', citation_count: 14, description: 'Community participation improves monitoring of restored mangroves.', access_status: 'metadata_only' },
    { title: 'Participation in coastal conservation', authors: 'Ana Reyes', year: 2024, source: 'Crossref', venue: 'Marine Studies', doi: '10.1234/coastal', citation_count: 8, description: 'A study of community participation in coastal conservation.', access_status: 'metadata_only' },
];

function finderStore(request, kind = 'literature', assistant = null) {
    let state;
    const selectedStoreStart = app.indexOf(`Alpine.store('${kind}Search'`);
    const selectedStore = app.slice(selectedStoreStart, app.indexOf('\n});', selectedStoreStart) + '\n});'.length);
    const navigations = [];
    const dataset = {
        literatureLibrarySaveUrl: '/library',
        literatureAttachUrlTemplate: '/proposals/__proposal__/sources/__source__',
        literatureSynthesisUrl: '/synthesis',
        literatureFullTextPreviewUrl: '/full-text',
        literatureDraftUpdateUrlTemplate: '/proposals/__proposal__/links/__link__/draft',
        detailedProposalUrlTemplate: '/proposals/__proposal__/paper',
    };
    const compactText = app.match(/function compactAssistantText\([\s\S]*?\r?\n\}/)[0];
    runInNewContext(`${compactText}\n${helpers}\n${selectedStore}`, {
        Alpine: { store(name, value) { if (value === undefined) return assistant; state = value; } },
        document: { querySelector: (selector) => selector === '[data-rrl-workspace]' ? { dataset } : { content: 'token' }, body: { dataset: { literatureSearchUrl: '/search', conferenceSearchUrl: '/conference-search' }, classList: { add() {}, remove() {} } } },
        window: { location: { origin: 'https://athena.test', assign: (url) => navigations.push(url) }, setTimeout() {}, setInterval() { return 1; }, clearInterval() {} },
        fetch: request,
        URL,
    });
    state.selectedProposalId = '42';
    return { state, navigations };
}

const searchCases = [['literature', false], ['literature', true], ['conference', false], ['conference', true]];

for (const kind of ['literature', 'conference']) {
    test(`${kind} analysis opens the assistant without replacing an unfinished chat`, async () => {
        const source = app.match(/    async sendPrompt\([\s\S]*?\n    \},/)[0];
        const assistant = {
            ...new Function(`return ({${source}});`)(),
            draft: 'My unfinished question', isLoading: false,
            ensureConversationContext: async () => true,
            proposalChangesBusy: () => false,
            openDrawer() { this.drawerOpen = true; },
            setError(title) { this.errorTitle = title; },
            send: () => assert.fail('The unfinished question must not be sent'),
        };
        const { state } = finderStore(() => assert.fail('No search is needed'), kind, assistant);
        state.results = results;
        await state.askAthena();
        assert.equal(assistant.drawerOpen, true);
        assert.equal(assistant.draft, 'My unfinished question');
        assert.equal(assistant.errorTitle, 'Finish your current message');
    });
}

for (const [kind, failed] of searchCases) {
    test(`clearing ${kind} search discards a pending ${failed ? 'failure' : 'result'}`, async () => {
        let finishSearch;
        let failSearch;
        const { state } = finderStore(() => new Promise((resolve, reject) => { finishSearch = resolve; failSearch = reject; }), kind);
        state.query = 'coastal monitoring';
        const pending = state.search();
        state.clear();
        if (failed) failSearch(new Error('Old search failed'));
        else finishSearch(new Response(JSON.stringify({ results, provider_notice: 'Old provider notice' })));
        await pending;

        assert.equal(state.query, '');
        assert.equal(state.hasSearched, false);
        assert.equal(state.results.length, 0);
        assert.equal(state.selectedIndex ?? null, null);
        assert.equal(state.error, '');
        assert.equal(state.providerNotice || '', '');
        assert.equal(state.isLoading, false);
        assert.equal(state.loadingTimer, null);
    });
}

for (const [kind, failed] of searchCases) {
    test(`a cleared ${kind} search cannot interrupt its replacement with an old ${failed ? 'failure' : 'result'}`, async () => {
        const requests = [];
        const { state } = finderStore(() => new Promise((resolve, reject) => requests.push({ resolve, reject })), kind);
        state.query = 'coastal monitoring';
        const first = state.search();
        state.clear();
        assert.equal(state.isLoading, false, 'Clear must let the user search again immediately');
        state.query = 'learning outcomes';
        const second = state.search();
        assert.equal(requests.length, 2);

        if (failed) {
            requests[1].resolve(new Response(JSON.stringify({ results: [{ title: 'Learning outcomes study' }] })));
            await second;
            requests[0].resolve(new Response(JSON.stringify({ message: 'Old search failed', failed_sources: ['Old provider'] }), { status: 503 }));
            await first;
        } else {
            requests[0].resolve(new Response(JSON.stringify({ results, provider_notice: 'Old provider notice' })));
            await first;
            assert.equal(state.isLoading, true);
            assert.notEqual(state.loadingTimer, null);
            assert.equal(state.results.length, 0);
            requests[1].resolve(new Response(JSON.stringify({ results: [{ title: 'Learning outcomes study' }] })));
            await second;
        }

        assert.equal(state.query, 'learning outcomes');
        assert.equal(state.results[0].title, 'Learning outcomes study');
        assert.equal(state.error, '');
        assert.equal(state.providerNotice || '', '');
        assert.equal(state.failedSources.length, 0);
        assert.equal(state.isLoading, false);
    });
}

test('switching literature results keeps the latest paper preview when an older extraction arrives last', async () => {
    const requests = [];
    const { state } = finderStore(() => new Promise((resolve) => requests.push({ resolve })));
    state.results = results.map((source, index) => ({ ...source, full_text_token: `paper-${index}` }));
    state.selectedIndex = 0;
    const first = state.loadFullText();
    state.selectResult(1);
    const second = state.loadFullText();
    requests[1].resolve(new Response(JSON.stringify({ preview_text: 'Second paper text', source_url: 'https://example.org/second', content_type: 'text/html', notice: 'Second paper coverage' })));
    await second;
    requests[0].resolve(new Response(JSON.stringify({ preview_text: 'First paper text', source_url: 'https://example.org/first', content_type: 'application/pdf', notice: 'First paper coverage' })));
    await first;

    assert.equal(state.fullTextPreview, 'Second paper text');
    assert.equal(state.fullTextSourceUrl, 'https://example.org/second');
    assert.equal(state.fullTextContentType, 'text/html');
    assert.equal(state.fullTextNotice, 'Second paper coverage');
    assert.equal(state.fullTextResultKey, state.resultKey(state.results[1]));
});

test('an old full-text failure cannot interrupt the next paper extraction', async () => {
    const requests = [];
    const { state } = finderStore(() => new Promise((resolve, reject) => requests.push({ resolve, reject })));
    state.results = results.map((source, index) => ({ ...source, full_text_token: `paper-${index}` }));
    state.selectedIndex = 0;
    const first = state.loadFullText();
    state.selectResult(1);
    const second = state.loadFullText();
    requests[0].reject(new Error('First extraction failed'));
    await first;

    assert.equal(state.fullTextError, '');
    assert.equal(state.isLoadingFullText, true);
    requests[1].resolve(new Response(JSON.stringify({ preview_text: 'Second paper text' })));
    await second;
    assert.equal(state.fullTextPreview, 'Second paper text');
    assert.equal(state.isLoadingFullText, false);
});

test('resetting literature search discards an extraction already in progress', async () => {
    let finishExtraction;
    const { state } = finderStore(() => new Promise((resolve) => { finishExtraction = resolve; }));
    state.results = [{ ...results[0], full_text_token: 'paper-0' }];
    state.selectedIndex = 0;
    const pending = state.loadFullText();
    state.resetFullTextPreview();
    finishExtraction(new Response(JSON.stringify({ preview_text: 'Discarded paper text' })));
    await pending;

    assert.equal(state.fullTextPreview, '');
    assert.equal(state.fullTextResultKey, '');
    assert.equal(state.isLoadingFullText, false);
});

test('RRL preparation saves and links once, then requires reviewed confirmation before inserting prose and its reference', async () => {
    const calls = [];
    const source = { ...results[0], description: 'Community participation supported monitoring across the coastal communities described in this study. Methods and limitations still require checking the full paper.' };
    const linked = { id: 12, literature_source_id: 8, ...source };
    const paragraph = 'The abstract describes community participation in coastal monitoring, providing a starting point for this study. The full paper must be reviewed to assess its methods and limitations.';
    const { state, navigations } = finderStore(async (url, options) => {
        const body = JSON.parse(options.body);
        calls.push({ url, body });
        const payload = url === '/library' ? { source: { id: 8, ...source } }
            : url === '/synthesis' ? { synthesis: paragraph, basis: 'full_text' }
                : { source: { ...linked, ...(body.rrl_note ? { rrl_note: body.rrl_note, rrl_draft_status: body.rrl_draft_status, rrl_evidence_basis: body.rrl_evidence_basis } : {}) } };
        return new Response(JSON.stringify(payload), { status: 200 });
    });
    await state.prepareSynthesis(source);
    assert.deepEqual(calls.map((call) => call.url), ['/library', '/proposals/42/sources/8', '/synthesis', '/proposals/42/links/12/draft']);
    assert.equal(state.sharedSources.length, 1);
    assert.equal(state.synthesisReviewOpen, true);
    assert.equal(state.synthesisSource.rrl_draft_status, 'draft');
    assert.deepEqual(calls[2].body, { proposal_draft_id: 42, source_link_id: 12, evidence_basis: 'full_text' });
    assert.deepEqual(navigations, []);
    state.synthesisDraft = `${paragraph} Reviewed wording.`;
    await state.confirmSynthesis();
    assert.equal(calls.at(-1).body.rrl_draft_status, 'confirmed');
    assert.equal(calls.at(-1).body.rrl_note, state.synthesisDraft);
    const destination = new URL(navigations[0]);
    assert.equal(destination.searchParams.get('literature_source'), '12');
    assert.equal(destination.searchParams.get('apply_to'), 'both');
    assert.equal(destination.hash, '#related-literature');
});

test('paper retrieval failure blocks abstract requests and never confirms a draft', async () => {
    const calls = [];
    const source = { id: 8, ...results[0], description: 'Indexed abstract about community monitoring and participants, with enough detail for explicitly preliminary research notes.' };
    const linked = { ...source, id: 12, literature_source_id: 8 };
    const { state, navigations } = finderStore(async (url, options) => {
        const body = JSON.parse(options.body);
        calls.push({ url, body });
        if (url === '/synthesis' && body.evidence_basis === 'full_text') return new Response(JSON.stringify({ message: 'Attach a complete readable PDF in Sources.' }), { status: 422 });
        return new Response(JSON.stringify(url === '/synthesis'
            ? { synthesis: 'An explicitly abstract-based preliminary paragraph for review before it is inserted in the paper.', basis: 'abstract' }
            : { source: { ...linked, ...body } }), { status: 200 });
    });
    await state.prepareSynthesis(source, true);
    assert.match(state.synthesisError, /Attach a complete readable PDF/);
    assert.equal(state.synthesisDraft, '');
    assert.deepEqual(navigations, []);
    assert.equal(calls.some((call) => call.body.rrl_draft_status), false);
    await state.generateSynthesis('abstract');
    assert.equal(state.synthesisBasis, 'full_text');
    assert.equal(calls.filter((call) => call.url === '/synthesis').length, 1);
    assert.equal(calls.some((call) => call.body.rrl_draft_status), false);
    assert.deepEqual(navigations, []);
});

test('a saved abstract paragraph remains intact but cannot be confirmed or relabelled as paper text', async () => {
    const calls = [];
    const legacy = { id: 12, literature_source_id: 8, ...results[0], rrl_note: 'This previously saved abstract paragraph must remain available for review without being presented as a paper-based draft.', rrl_evidence_basis: 'abstract' };
    const { state, navigations } = finderStore(async (url, options) => {
        calls.push({ url, body: JSON.parse(options.body) });
        return new Response(JSON.stringify({ source: legacy }), { status: 200 });
    });
    await state.prepareSynthesis({ ...legacy, id: 8 }, true);
    assert.equal(state.synthesisDraft, legacy.rrl_note);
    assert.equal(state.synthesisBasis, 'abstract');
    await state.confirmSynthesis();
    assert.equal(calls.some(call => call.body.rrl_draft_status), false);
    assert.deepEqual(navigations, []);
    assert.match(state.synthesisError, /complete source paper/);
});

test('reviewed paper insertion confirms the scoped source and always attaches a safe managed citation', async () => {
    const match = app.match(/    async insertSourceWorkspacePaperDraft\(draft\) \{([\s\S]*?)\n    \},/);
    assert.ok(match);
    const methods = new Function('config', `return ({${match[0]}});`)({ literatureDraftUpdateUrlTemplate: '/links/__proposal_literature_source__/draft' });
    const calls = [];
    const state = { ...methods, literatureSources: [{ id: 12 }], relatedLiterature: '<p>Existing review.</p>',
        plainText: (value) => String(value).replace(/<[^>]*>/g, ''),
        escapeLiteratureHtml: (value) => value.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;'),
        sourceWorkspaceRequest: async (url, options) => { const body = JSON.parse(options.body); calls.push({ url, body }); return { source: { id: 12, ...body } }; },
        upsertLiteratureSource() {}, recordLiteratureCitation: () => 1,
        synchronizeLiteratureCitations() { this.synchronized = true; }, notifyLiteratureFieldChanged() {},
        markProposalPreviewStale() {}, triggerDetailedProposalAutoSave() { this.saved = true; },
    };
    const draft = { source_link_id: 12, basis: 'full_text', paragraph: 'Reviewed paper finding [1] with <img src=x onerror=alert(1)> shown literally.' };
    assert.equal(await state.insertSourceWorkspacePaperDraft(draft), true);
    assert.equal(calls[0].url, '/links/12/draft');
    assert.equal(calls[0].body.rrl_draft_status, 'confirmed');
    assert.match(state.relatedLiterature, /&lt;img/);
    assert.match(state.relatedLiterature, /data-proposal-citation="12"/);
    assert.equal(state.synchronized, true);
    assert.equal(state.saved, true);
});

test('adding a shared source to a proposal links it without generating or confirming RRL prose', async () => {
    const calls = [];
    const { state, navigations } = finderStore(async (url, options) => {
        calls.push({ url, body: JSON.parse(options.body) });
        return new Response(JSON.stringify({ source: { id: 12, literature_source_id: 8, ...results[0] } }), { status: 201 });
    });
    await state.useLibrarySource({ id: 8, ...results[0] }, 'reference');
    assert.deepEqual(calls, [{ url: '/proposals/42/sources/8', body: {} }]);
    assert.equal(state.synthesisReviewOpen, false);
    assert.equal(state.synthesisDraft, '');
    assert.equal(new URL(navigations[0]).searchParams.get('apply_to'), 'reference');
});

test('a failed proposal link keeps its shared source and does not generate a draft or navigate', async () => {
    const { state, navigations } = finderStore(async (url) => new Response(JSON.stringify(url === '/library'
        ? { source: { id: 8, ...results[0] } } : { message: 'Forbidden' }), { status: url === '/library' ? 201 : 403 }));
    await state.prepareSynthesis(results[0]);
    assert.equal(state.sharedSources[0].id, 8);
    assert.equal(state.saveError, 'You no longer have permission to edit that proposal.');
    assert.equal(state.synthesisReviewOpen, false);
    assert.deepEqual(navigations, []);
    assert.equal(state.savingResultKeys.length, 0);
});

test('external source entry saves to the shared library without silently linking the previously selected proposal', async () => {
    const calls = [];
    const { state, navigations } = finderStore(async (url, options) => {
        calls.push({ url, body: JSON.parse(options.body) });
        return new Response(JSON.stringify({ source: { id: 8, ...results[0], reference: 'Unnumbered IEEE reference' } }), { status: 201 });
    });
    state.externalSource.title = results[0].title;
    state.externalSource.doi = results[0].doi;
    await state.saveExternalSource();
    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/library');
    assert.equal(state.externalReference, 'Unnumbered IEEE reference');
    assert.equal(state.saveNotice.includes('Choose Add to proposal'), true);
    assert.deepEqual(navigations, []);
});

test('research support keeps tabs, sidebar, history and each tool’s working position together', async () => {
    const html = workspace('navigation');
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 650 } });
        page.setDefaultTimeout(5000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.setContent(html);
        const sidebar = page.locator('[data-research-help-menu]');
        const link = name => sidebar.getByRole('link', { name, exact: true });
        const url = new URL(await link('Saved literature').getAttribute('href'));
        url.searchParams.set('topic', '42');
        await page.locator('[data-rrl-workspace]').evaluate((element, records) => {
            const collections = [{ id: 3, name: 'Environment' }];
            element.dataset.libraryCollections = JSON.stringify(collections);
            element.dataset.librarySources = JSON.stringify(Array.from({ length: 15 }, (_, id) => ({
                ...records[id % 2], id: id + 1, collections,
            })));
        }, results);
        const content = await page.locator('body').innerHTML();
        const dashboard = await page.locator('[x-persist="sidebar"]').evaluate(element => element.outerHTML);
        const dashboardUrl = new URL(await page.getByRole('link', { name: 'Faculty Researcher Dashboard' }).getAttribute('href'));
        const assets = new Set(Object.values(manifest).map(entry => entry.file));
        await page.route('**/*', route => {
            const path = new URL(route.request().url()).pathname;
            if (assets.has(path.slice(1))) return route.fulfill({ contentType: 'text/javascript', body: readFileSync(resolve('public/build', path.slice(1))) });
            if (path === '/search') return route.fulfill({ json: { results } });
            if (![url.pathname, dashboardUrl.pathname].includes(path)) return route.fulfill({ status: 404 });
            return route.fulfill({
                contentType: 'text/html',
                body: `<html><head><meta name="csrf-token" content="test"><style>${styles}</style>
                    <script data-navigate-once>window.livewireScriptConfig={csrf:'test',uri:'/livewire/update',progressBar:''};</script>
                    <script type="module" src="/${manifest['resources/js/app.js'].file}"></script></head>
                    <body data-literature-search-url="/search"><main style="margin-left:280px">${path === url.pathname ? content : dashboard}</main></body></html>`,
            });
        });
        await page.goto(url.href);

        const selected = async (id, name, search = '?topic=42') => {
            await expect(page.getByRole('tab', { selected: true })).toHaveAttribute('aria-controls', id);
            await expect(page.getByRole('tabpanel')).toHaveAttribute('id', id);
            await expect(sidebar.locator('[aria-current="page"]')).toHaveAttribute('aria-label', name);
            assert.equal(new URL(page.url()).hash, '#' + id);
            assert.equal(new URL(page.url()).search, search);
        };
        const checkScroll = top => expect.poll(() => page.evaluate(() => window.scrollY)).toBe(top);
        const saved = page.getByRole('tab', { name: 'Saved literature 15' });
        const filter = page.getByRole('searchbox', { name: 'Search the shared literature library' });
        const collection = page.locator('#library-literature-collection');
        await selected('shared-literature-library', 'Saved literature');
        await filter.fill('monitoring');
        await collection.click();
        await page.getByRole('option', { name: 'Environment', exact: true }).click();
        await expect(page.locator('#shared-literature-library article')).toHaveCount(8);
        await page.evaluate(() => window.scrollTo(0, 800));
        await checkScroll(800);
        await page.getByRole('tab', { name: 'Turnitin' }).click();
        await selected('turnitin', 'Turnitin');
        await checkScroll(0);
        await page.goBack();
        await selected('shared-literature-library', 'Saved literature');
        await checkScroll(800);
        await page.goForward();
        await selected('turnitin', 'Turnitin');
        await link('Literature search').click();
        await selected('rrl-finder', 'Literature search');
        const query = page.getByLabel('Search literature', { exact: true });
        await query.fill('Coastal conservation');
        await page.locator('button[aria-controls="literature-search-filters"]').click();
        await page.getByLabel('From year').fill('2020');
        await page.getByRole('button', { name: 'Search', exact: true }).click();
        const second = page.locator('[data-rrl-results-table] button').nth(1);
        await second.click();
        await page.evaluate(() => window.scrollTo(0, 225));
        await checkScroll(225);
        await saved.click();
        await selected('shared-literature-library', 'Saved literature');
        await checkScroll(800);
        await expect(filter).toHaveValue('monitoring');
        await expect(collection).toContainText('Environment');
        await link('Turnitin').click();
        await selected('turnitin', 'Turnitin');
        await page.goBack();
        await selected('shared-literature-library', 'Saved literature');
        await checkScroll(800);
        await page.goBack();
        await selected('rrl-finder', 'Literature search');
        await checkScroll(225);
        await expect(query).toHaveValue('Coastal conservation');
        await expect(page.getByLabel('From year')).toHaveValue('2020');
        await expect(second).toHaveAttribute('aria-pressed', 'true');
        await page.goForward();
        await selected('shared-literature-library', 'Saved literature');
        await saved.press('ArrowRight');
        await selected('rrl-finder', 'Literature search');
        await expect(page.getByRole('tab', { name: 'Literature search' })).toBeFocused();
        await link('Journal Finder').click();
        await selected('journal-finder', 'Journal Finder');
        const manuscript = page.locator('#journal-search-query');
        await expect(manuscript).toHaveValue('Coastal monitoring');
        await manuscript.fill('Coastal conservation study');
        await page.getByRole('link', { name: 'Submission tracker' }).click();
        await expect(page.locator('#journal-submissions')).toBeInViewport();
        await link('Saved literature').click();
        await selected('shared-literature-library', 'Saved literature');
        await page.getByRole('tab', { name: 'Journal Finder' }).click();
        await selected('journal-finder', 'Journal Finder');
        await expect(manuscript).toHaveValue('Coastal conservation study');
        await page.getByRole('link', { name: 'Faculty Researcher Dashboard' }).click();
        await expect(page.getByRole('tablist')).toHaveCount(0);
        await expect(sidebar.locator('[aria-current="page"]')).toHaveCount(0);
        await link('Saved literature').click();
        await selected('shared-literature-library', 'Saved literature', '');
        await expect(filter).toHaveValue('monitoring');
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});

test('literature search keeps optional controls quiet and works in both themes on mobile and desktop', async () => {
    const html = workspace();
    assert.equal(/<details|<summary/.test(html), false);
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const width of [320, 390, 1440]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 900 } });
                const errors = [];
                page.on('pageerror', (error) => errors.push(error.message));
                await page.setContent(`<html class="${dark ? 'dark' : ''}"><head><meta name="csrf-token" content="test"><style>${styles}</style></head><body class="bg-slate-50 p-4 dark:bg-slate-950" data-literature-search-url="/literature-search"><main class="mx-auto max-w-6xl">${html}</main></body></html>`);
                await page.addScriptTag({ content: `${helpers}
                    window.fetch = async (url, options) => {
                        window.searchRequest = JSON.parse(options.body);
                        return new Promise((done) => { window.finishSearch = (payload) => done(new Response(JSON.stringify(payload), {status: 200, headers: {'Content-Type': 'application/json'}})); });
                    };
                    document.addEventListener('alpine:init', () => {
                        ${store}
                        Alpine.store('researchAssistant', { isLoading: false });
                    });` });
                await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.js') });
                const filters = page.locator('button[aria-controls="literature-search-filters"]');
                await filters.waitFor();
                await expect(filters).toHaveAttribute('aria-expanded', 'false');
                await expect(page.locator('#literature-search-filters')).toBeHidden();
                await expect(page.locator('#literature-external-source')).toBeHidden();
                assert.equal(await page.getByRole('button', { name: 'Search', exact: true }).isDisabled(), true);
                assert.equal(await page.getByText('Your first action is to search').count(), 0);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
                if (process.env.LITERATURE_SCREENSHOT_DIRECTORY) {
                    await page.screenshot({ path: resolve(process.env.LITERATURE_SCREENSHOT_DIRECTORY, `literature-search-${width}-${dark ? 'dark' : 'light'}.png`), fullPage: true });
                }
                await filters.focus();
                await page.keyboard.press('Enter');
                await expect(filters).toHaveAttribute('aria-expanded', 'true');
                await page.getByLabel('From year', { exact: true }).fill('2020');
                await expect(page.getByRole('checkbox', { name: /open access/i })).toHaveCount(0);
                await page.getByRole('button', { name: 'Open access', exact: true }).click();
                await expect(page.getByRole('button', { name: 'Open access', exact: true })).toHaveAttribute('aria-pressed', 'true');
                await filters.click();
                await expect(page.locator('#literature-search-filters')).toBeHidden();
                await page.getByRole('button', { name: 'Add a source', exact: true }).click();
                await page.locator('#literature-external-source').waitFor({ state: 'visible' });
                assert.equal(await page.locator('#literature-external-source').isVisible(), true);
                await page.getByRole('button', { name: 'Add a source', exact: true }).click();
                await page.getByLabel('Search literature', { exact: true }).fill('Community mangrove restoration');
                await page.getByRole('button', { name: 'Search', exact: true }).click();
                await page.waitForFunction(() => Boolean(window.finishSearch));
                await expect(page.locator('[data-literature-loading]')).toBeVisible();
                assert.equal(await page.locator('[data-literature-loading]').innerText(), 'Searching academic papers…');
                const payload = await page.evaluate(() => window.searchRequest);
                assert.equal(payload.year_from, 2020);
                assert.equal(payload.open_access, true);
                await page.evaluate((records) => window.finishSearch({ results: records }), results);
                await page.locator('[data-rrl-results-workspace]').waitFor({ state: 'visible' });
                const second = page.locator('[data-rrl-results-table] button').nth(1);
                await second.focus();
                await page.keyboard.press('Enter');
                await expect(second).toHaveAttribute('aria-pressed', 'true');
                await expect(page.locator('[data-rrl-paper-details] h4')).toHaveText(results[1].title);
                await expect(page.locator('[data-rrl-paper-details]').getByRole('button', { name: 'Add to proposal', exact: true })).toHaveCount(1);
                await expect(page.locator('[data-rrl-paper-details]').getByRole('button', { name: 'Draft RRL', exact: true })).toHaveCount(1);
                assert.equal(await page.getByRole('button', { name: /Prepare for RRL|Create research notes|Add reference|Use both/ }).count(), 0);
                const collectionsToggle = page.getByRole('button', { name: 'Collections', exact: true });
                await collectionsToggle.hover();
                await expect(collectionsToggle).toHaveCSS('background-color', dark ? 'rgb(51, 65, 85)' : 'rgb(243, 244, 246)');
                await expect(collectionsToggle).toHaveAttribute('aria-expanded', 'false');
                await collectionsToggle.click();
                await expect(page.locator('#literature-save-options')).toBeVisible();
                await expect(collectionsToggle).toHaveAttribute('aria-expanded', 'true');
                await expect(page.locator('#literature-proposal-draft')).toHaveCount(0);
                await collectionsToggle.click();
                await expect(page.locator('#literature-save-options')).toBeHidden();
                await expect(page.locator('#literature-publication-details')).toBeHidden();
                const publication = page.getByRole('button', { name: 'Publication details', exact: true });
                await publication.click();
                await expect(page.locator('#literature-publication-details')).toBeVisible();
                await publication.click();
                await expect(page.locator('#literature-publication-details')).toBeHidden();
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
                if (process.env.LITERATURE_SCREENSHOT_DIRECTORY) {
                    await page.locator('[data-rrl-paper-details]').evaluate((element) => { element.scrollTop = 0; });
                    await page.locator('button[aria-controls="literature-publication-details"]').evaluate((element) => element.blur());
                    await page.screenshot({ path: resolve(process.env.LITERATURE_SCREENSHOT_DIRECTORY, `literature-results-${width}-${dark ? 'dark' : 'light'}.png`), fullPage: true });
                }
                await page.getByLabel('Search literature', { exact: true }).fill('babylon');
                await page.getByRole('button', { name: 'Search', exact: true }).click();
                await expect(page.locator('[data-literature-loading]')).toBeVisible();
                await page.evaluate(() => window.finishSearch({
                    results: [],
                    query_guidance: { is_broad: true, message: '“babylon” is too broad.', suggestion: 'Add a subject, place, or time period.' },
                }));
                const hint = page.getByRole('status').filter({ hasText: '“babylon” is too broad.' });
                await expect(hint).toBeVisible();
                await expect(page.getByText('A more specific research query is needed', { exact: true })).toBeHidden();
                assert.equal(await hint.locator('svg').count(), 0);
                assert.equal(await hint.evaluate((element) => getComputedStyle(element).backgroundColor), 'rgba(0, 0, 0, 0)');
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
                if (process.env.LITERATURE_SCREENSHOT_DIRECTORY) {
                    await hint.screenshot({ path: resolve(process.env.LITERATURE_SCREENSHOT_DIRECTORY, `literature-query-hint-${width}-${dark ? 'dark' : 'light'}.png`) });
                }
                await page.getByLabel('Search literature', { exact: true }).fill('Community mangrove restoration');
                await page.getByRole('button', { name: 'Search', exact: true }).click();
                await page.evaluate(() => window.finishSearch({ results: [] }));
                await expect(hint).toBeHidden();
                await expect(page.getByText('No literature records found', { exact: true })).toBeVisible();
                await page.getByRole('tab', { name: /^Saved literature/ }).click();
                await expect(page.locator('#shared-literature-library')).toBeVisible();
                await expect(page.locator('#literature-find-workspace')).toBeHidden();
                assert.deepEqual(errors, []);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});

test('saved paper buttons target the selected detailed proposal and require review before RRL insertion', async () => {
    const html = workspace();
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        const page = await browser.newPage();
        page.setDefaultTimeout(5000);
        await page.setContent(html);
        const panel = page.locator('[data-rrl-workspace]');
        const editor = new URL((await panel.getAttribute('data-detailed-proposal-url-template')).replace('__proposal__', '42'));
        const source = { id: 8, ...results[0] };
        const linked = { ...source, id: 12, literature_source_id: 8 };
        const paragraph = 'Community monitoring helps document changes in restored mangroves over time.';
        const attachments = [];
        const drafts = [];
        await page.route('**/*', route => {
            const request = route.request();
            const path = new URL(request.url()).pathname;
            if (path === '/saved') return route.fulfill({
                contentType: 'text/html',
                body: `<meta name="csrf-token" content="test"><style>${styles}</style><main>${html}</main>`,
            });
            if (path === editor.pathname) return route.fulfill({ contentType: 'text/html', body: '<main></main>' });
            if (request.method() === 'POST' && path.endsWith('/42/literature-sources/8')) {
                attachments.push(request.postDataJSON());
                return route.fulfill({ status: 201, json: { source: linked } });
            }
            if (path.endsWith('/literature-synthesis')) return route.fulfill({ json: { synthesis: paragraph, basis: 'full_text' } });
            if (request.method() === 'PUT' && path.endsWith('/42/literature-links/12/draft')) {
                drafts.push(request.postDataJSON());
                return route.fulfill({ json: { source: { ...linked, ...drafts.at(-1) } } });
            }
            return route.fulfill({ status: 404 });
        });

        for (const [button, action, section] of [['Add to proposal', 'reference', '#references'], ['Draft RRL', 'both', '#related-literature']]) {
            await page.goto(editor.origin + '/saved#shared-literature-library');
            await panel.evaluate((element, record) => { element.dataset.librarySources = JSON.stringify([record]); }, source);
            await page.addScriptTag({ content: `${helpers} document.addEventListener('alpine:init', () => { ${store} Alpine.store('researchAssistant', { isLoading: false }); });` });
            await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.js') });
            await page.locator('#library-literature-proposal').click();
            await page.getByRole('option', { name: /Community coastal monitoring/ }).click();
            await page.getByRole('article').getByRole('button', { name: button, exact: true }).click();
            if (action === 'both') {
                const review = page.getByRole('dialog', { name: 'Review your RRL draft' });
                await expect(review).toBeVisible();
                await expect.poll(() => drafts.map(draft => draft.rrl_draft_status)).toEqual(['draft']);
                assert.equal(new URL(page.url()).pathname, '/saved');
                await review.getByRole('button', { name: 'Insert reviewed RRL' }).click();
                assert.equal(drafts.at(-1).rrl_draft_status, 'confirmed');
                assert.equal(drafts.at(-1).rrl_note, paragraph);
            } else {
                assert.deepEqual(drafts, []);
            }
            await page.waitForURL(url => url.pathname === editor.pathname);
            const destination = new URL(page.url());
            assert.equal(destination.searchParams.get('literature_source'), '12');
            assert.equal(destination.searchParams.get('apply_to'), action);
            assert.equal(destination.hash, section);
        }
        assert.deepEqual(attachments, [{}, {}]);
    } finally {
        await browser.close();
    }
});

test('saved papers remain readable and show proposal action errors in both themes and narrow layouts', async () => {
    const html = workspace();
    const sources = [
        { id: 8, ...results[0], url: 'https://example.test/papers/mangrove', added_by_name: 'Maria Santos', collections: [{ id: 3, name: 'Environment' }] },
        { id: 9, ...results[1], title: 'Participation in coastal conservation and the impact of community partnerships on long-term coastal monitoring', url: 'https://example.test/papers/coastal', added_by_name: 'Ana Reyes', collections: [] },
    ];
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const width of [320, 390, 1024, 1440]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 900 } });
                const errors = [];
                page.on('pageerror', (error) => errors.push(error.message));
                await page.setContent(`<html class="${dark ? 'dark' : ''}"><head><meta name="csrf-token" content="test"><style>${styles}</style></head><body class="bg-slate-50 p-4 dark:bg-slate-950"><main class="athena-page-content mx-auto max-w-6xl">${html}</main></body></html>`);
                await page.locator('[data-rrl-workspace]').evaluate((element, records) => {
                    element.dataset.librarySources = JSON.stringify(records);
                    element.dataset.libraryCollections = JSON.stringify([{ id: 3, name: 'Environment' }]);
                }, sources);
                await page.addScriptTag({ content: `${helpers}
                    window.fetch = async () => new Response(JSON.stringify({ message: 'Forbidden' }), { status: 403, headers: { 'Content-Type': 'application/json' } });
                    document.addEventListener('alpine:init', () => { ${store} Alpine.store('researchAssistant', { isLoading: false }); });` });
                await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.js') });
                await page.getByRole('tab', { name: /^Saved literature/ }).click();
                const library = page.locator('#shared-literature-library');
                await expect(library.locator('article')).toHaveCount(2);
                const tabs = page.getByRole('tablist');
                await expect(tabs.locator('svg')).toHaveCount(0);
                assert.equal(await tabs.evaluate(element => element.scrollWidth <= element.clientWidth), true, 'All tabs should fit at this width');
                await expect(tabs).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
                await expect(page.getByRole('tab', { selected: true })).toHaveCSS('background-color', dark ? 'rgb(152, 32, 58)' : 'rgb(122, 0, 25)');
                await expect(library.locator('article button:visible')).toHaveCount(4);
                await expect(library.locator('article button:disabled')).toHaveCount(4);
                await expect(library.getByText('Unfiled')).toHaveCount(0);
                await expect(library.getByText('2 papers', { exact: true })).toBeVisible();
                await expect(library.getByRole('heading', { name: sources[1].title })).toBeVisible();
                const primary = library.getByRole('button', { name: 'Add to proposal', exact: true }).first();
                const draft = library.getByRole('button', { name: 'Draft RRL', exact: true }).first();
                await expect(primary).toBeDisabled();
                await expect(draft).toBeDisabled();
                const disabledBackground = dark ? 'rgb(30, 41, 59)' : 'rgb(241, 245, 249)';
                await expect(primary).toHaveCSS('background-color', disabledBackground);
                await expect(draft).toHaveCSS('background-color', disabledBackground);
                const publication = library.getByRole('link', { name: 'Read publication', exact: true }).first();
                await expect(publication).toHaveText('Read publication');
                await expect(publication).toHaveAttribute('href', sources[0].url);
                await expect(publication).toHaveAttribute('target', '_blank');
                await expect(publication.locator('svg')).toHaveCount(1);
                await expect(publication).toHaveCSS('background-color', 'rgb(185, 28, 28)');
                await expect(publication).toHaveCSS('color', 'rgb(255, 255, 255)');
                const addBounds = await primary.boundingBox();
                const draftBounds = await draft.boundingBox();
                const publicationBounds = await publication.boundingBox();
                assert.equal(addBounds.y, draftBounds.y);
                assert.ok(draftBounds.x >= addBounds.x + addBounds.width);
                assert.ok(publicationBounds.y >= addBounds.y + addBounds.height);
                assert.equal(publicationBounds.x, addBounds.x);
                assert.equal(publicationBounds.x + publicationBounds.width, draftBounds.x + draftBounds.width);
                assert.ok(publicationBounds.width >= 44 && publicationBounds.height >= 44, 'The publication action needs a usable touch target');
                if (process.env.LITERATURE_SCREENSHOT_DIRECTORY) {
                    await page.screenshot({ path: resolve(process.env.LITERATURE_SCREENSHOT_DIRECTORY, `saved-papers-${width}-${dark ? 'dark' : 'light'}.png`), fullPage: true });
                }
                await page.getByRole('button', { name: 'Proposal to use shared papers with', exact: true }).click();
                await page.getByRole('option', { name: /Community coastal monitoring/ }).click();
                await page.mouse.move(0, 0);
                await expect(primary).toBeEnabled();
                await expect(draft).toBeEnabled();
                await expect(primary).toHaveCSS('background-color', 'rgb(185, 28, 28)');
                await expect(publication).toHaveCSS('background-color', dark ? 'rgb(15, 23, 42)' : 'rgb(255, 255, 255)');
                await expect(draft).toHaveAccessibleDescription(/Draft RRL also prepares a paragraph for review/);
                await expect(library.locator('article button:visible')).toHaveCount(4);
                await expect(primary).toHaveCSS('color', 'rgb(255, 255, 255)');
                await primary.click();
                await expect(page.getByRole('alert').filter({ hasText: 'You no longer have permission to edit that proposal.' })).toBeVisible();
                await page.getByRole('button', { name: 'Filter shared papers by collection', exact: true }).click();
                await page.getByRole('option', { name: 'Environment', exact: true }).click();
                await expect(library.locator('article')).toHaveCount(1);
                await expect(library.getByText('1 of 2 papers')).toBeVisible();
                await page.getByLabel('Search the shared literature library').fill('no matching paper');
                await expect(library.locator('article')).toHaveCount(0);
                await expect(library.getByText('No shared papers match these filters')).toBeVisible();
                await page.getByLabel('Search the shared literature library').fill('');
                await page.getByRole('button', { name: 'Filter shared papers by collection', exact: true }).click();
                await page.getByRole('option', { name: 'All collections', exact: true }).click();
                await expect(library.locator('article')).toHaveCount(2);
                await expect(library.locator('article').first()).toBeVisible();
                const actions = await library.locator('article button').evaluateAll((buttons) => buttons.map((button) => button.getBoundingClientRect().height));
                assert.ok(actions.every((height) => height >= 44), 'Paper actions need usable touch targets');
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
                if (process.env.LITERATURE_SCREENSHOT_DIRECTORY) {
                    await page.evaluate(() => { Alpine.store('literatureSearch').saveError = ''; });
                    await page.getByLabel('Search the shared literature library').evaluate((element) => element.blur());
                    await page.screenshot({ path: resolve(process.env.LITERATURE_SCREENSHOT_DIRECTORY, `literature-library-${width}-${dark ? 'dark' : 'light'}.png`), fullPage: true });
                }
                assert.deepEqual(errors, []);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});

test('literature pickers search full titles and owners, support keyboard selection, and stay synchronized', async () => {
    const html = workspace('pickers');
    const title = 'Mobile Nutrition Tracking App for Pregnant and Lactating Mothers in Rural Coastal Communities';
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const width of [320, 390, 1440]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 900 } });
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.setContent(`<html class="${dark ? 'dark' : ''}"><head><style>${styles}</style></head><body class="bg-slate-50 p-4 dark:bg-slate-950"><main class="mx-auto max-w-6xl">${html}</main></body></html>`);
                await page.locator('[data-rrl-workspace]').evaluate(element => {
                    element.dataset.libraryCollections = JSON.stringify([{ id: 3, name: 'Environment' }]);
                });
                await page.addScriptTag({ content: `${helpers} document.addEventListener('alpine:init', () => { ${store} Alpine.store('researchAssistant', { isLoading: false }); });` });
                await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.js') });
                await page.getByRole('tab', { name: /^Saved literature/ }).click();
                const trigger = page.locator('#library-literature-proposal');
                await expect(trigger).toHaveAttribute('aria-haspopup', 'dialog', { timeout: 1000 });
                await trigger.click();
                const menu = page.getByRole('dialog', { name: 'Proposal to use shared papers with', exact: true });
                const search = menu.getByRole('combobox');
                await expect(search).toBeFocused();
                const option = menu.getByRole('option', { name: new RegExp(title) });
                await expect(option).toContainText(title);
                await expect(option).toContainText('Shared by Djanisse Villaflor');
                assert.equal(await menu.getByRole('listbox').evaluate(element => element.scrollHeight > element.clientHeight), true);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                if (process.env.LITERATURE_SCREENSHOT_DIRECTORY) {
                    await page.screenshot({ path: resolve(process.env.LITERATURE_SCREENSHOT_DIRECTORY, `literature-proposal-menu-${width}-${dark ? 'dark' : 'light'}.png`), fullPage: true });
                }
                await search.fill('villaflor');
                await expect(menu.getByRole('option')).toHaveCount(1);
                await search.press('ArrowDown');
                await search.press('Enter');
                await expect(menu).toBeHidden();
                await expect(trigger).toContainText(title);
                await expect(trigger).toBeFocused();
                assert.equal(await page.evaluate(() => Alpine.store('literatureSearch').selectedProposalId), '43');
                await trigger.click();
                await search.fill('no such proposal');
                await expect(menu.getByRole('option')).toHaveCount(0);
                await expect(menu.getByRole('status')).toContainText('No matches');
                await search.press('Enter');
                await expect(menu).toBeVisible();
                await search.press('Escape');
                await expect(menu).toBeHidden();
                await expect(trigger).toBeFocused();
                await page.evaluate(() => { Alpine.store('literatureSearch').selectedProposalId = '42'; });
                await expect(trigger).toContainText('Community coastal monitoring');
                await trigger.click();
                await search.press('Tab');
                await expect(menu).toBeHidden();
                await trigger.click();
                await menu.getByRole('option', { name: 'Choose a proposal', exact: true }).click();
                assert.equal(await page.evaluate(() => Alpine.store('literatureSearch').selectedProposalId), '');

                const collection = page.getByRole('button', { name: 'Filter shared papers by collection', exact: true });
                await collection.click();
                const collections = page.getByRole('dialog', { name: 'Filter shared papers by collection', exact: true });
                await collections.getByRole('combobox').fill('environ');
                await collections.getByRole('option', { name: 'Environment', exact: true }).click();
                assert.equal(await page.evaluate(() => Alpine.store('literatureSearch').libraryCollectionFilter), '3');
                await collection.click();
                await page.getByRole('heading', { name: 'Saved literature' }).click();
                await expect(collections).toBeHidden();
                await page.evaluate(() => {
                    Alpine.store('literatureSearch').collections.push({ id: 9, name: 'Public health' });
                    Alpine.store('literatureSearch').selectedCollectionId = '9';
                });
                await page.getByRole('tab', { name: 'Literature search' }).click();
                await page.evaluate(() => { Alpine.$data(document.querySelector('[data-rrl-workspace]')).saveOptionsOpen = true; });
                await expect(page.locator('#literature-collection')).toContainText('Public health');
                await expect(page.locator('#literature-proposal-draft')).toHaveCount(0);
                assert.deepEqual(errors, []);
                await page.close();
            }
        }
        const page = await browser.newPage();
        await page.setContent(workspace('empty'));
        await page.addScriptTag({ content: `${helpers} document.addEventListener('alpine:init', () => { ${store} });` });
        await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.js') });
        await page.getByRole('tab', { name: /^Saved literature/ }).click();
        await expect(page.locator('#library-literature-proposal')).toBeDisabled();
        await expect(page.locator('#library-literature-proposal')).toContainText('No editable proposal');
    } finally {
        await browser.close();
    }
});

test('the proposal literature search uses an accessible button without triangle disclosures', async () => {
    const html = workspace('proposal');
    assert.equal(/<details|<summary/.test(html), false);
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.setContent('<main></main>');
        const search = await page.evaluate((markup) => new DOMParser().parseFromString(markup, 'text/html').querySelector('section[aria-label="Search literature"]').outerHTML, html);
        await page.setContent(`<style>${styles}</style><main class="p-4" x-data="{ literatureWorkspaceTab: 'search', literatureSearchQuery: '', literatureSearchLoading: false, literatureSearchUseContext: true, literatureSearchFilters: {}, literatureSearchError: '', literatureSearchNotice: '', literatureSearchResults: [], literatureSearchKeywords: [], literatureSearchHistory: [], literatureSearchContextOptions() { return []; } }">${search}</main>`);
        await page.addScriptTag({ path: resolve('node_modules/alpinejs/dist/cdn.js') });
        const settings = page.getByRole('button', { name: 'Search settings', exact: true });
        await settings.waitFor();
        assert.equal(await settings.getAttribute('aria-expanded'), 'false');
        await settings.focus();
        await page.keyboard.press('Space');
        assert.equal(await settings.getAttribute('aria-expanded'), 'true');
        await page.locator('#proposal-literature-settings').waitFor({ state: 'visible' });
        assert.equal(await page.getByText('Include proposal context', { exact: true }).isVisible(), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});
