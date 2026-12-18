import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdir, readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from '@playwright/test';
import postcss from 'postcss';
import tailwindcss from 'tailwindcss';
import loadConfig from 'tailwindcss/loadConfig.js';

const root = fileURLToPath(new URL('../../', import.meta.url));
const tailwindConfig = loadConfig(fileURLToPath(new URL('../../tailwind.config.js', import.meta.url)));
const source = await readFile(new URL('../../resources/css/app.css', import.meta.url), 'utf8')
    + '\n' + await readFile(new URL('../../resources/css/secretary-workspace.css', import.meta.url), 'utf8');
const { css } = await postcss([tailwindcss(tailwindConfig)]).process(source, { from: undefined });

const headings = [['simple', `<x-page-header title="Research Calls" subtitle="Manage published schedules and review upcoming submission deadlines.">
            <x-slot:actions>
                <button class="bg-red-600 px-5 py-2.5 text-white">Create new call</button>
                <button class="border border-gray-200 px-5 py-2.5">Announcement studio</button>
            </x-slot:actions>
           </x-page-header>`], ['project', `<x-page-header class="project-page-header" title="Predictive Maintenance Dashboard for University Laboratory Equipment" subtitle="Proposal #27 · Project researcher · Research Lifecycle Demonstration Cohort">
            <x-slot:actions>
                <a href="#journal-finder" class="inline-flex min-h-11 rounded-xl border border-red-700 bg-white px-4 py-2.5 text-base font-semibold text-red-800">Find journals</a>
            </x-slot:actions>
           </x-page-header>`]];

for (const [workspace, view] of [
    ['research-head', 'research_head/dashboard'],
    ['research-office', 'research_coordinator/dashboard'],
    ['faculty', 'faculty/dashboard'],
    ['faculty-researcher', 'research/dashboard'],
]) {
    const viewSource = await readFile(new URL(`../../resources/views/${view}.blade.php`, import.meta.url), 'utf8');
    const heading = viewSource.match(/<x-slot name="header">([\s\S]*?)\r?\n    <\/x-slot>/)?.[1];
    assert.ok(heading, `${workspace} must define its page header`);
    headings.push([workspace, heading]);
}

function renderView(template) {
    return execFileSync('php', ['-r', String.raw`
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $user = new App\Models\User(["name" => "Header Tester", "college" => "Test College"]);
        Illuminate\Support\Facades\Auth::setUser($user);
        view()->share("errors", new Illuminate\Support\ViewErrorBag);
        echo Illuminate\Support\Facades\Blade::render(file_get_contents("php://stdin"), ["coordinator" => $user]);
    `], { cwd: root, input: template, encoding: 'utf8' });
}

function renderHeader(heading) {
    return renderView(`<x-page-header container>${heading}</x-page-header>`);
}

test('workspace choices and research call controls keep neutral surfaces and distinct primary actions', async () => {
    const selector = renderView(`<x-workspace-selector :user="$coordinator" action="/workspace"
        :workspaces="['research_head' => [], 'faculty' => []]" current-workspace="research_head" />`);
    const form = renderView(`@include('research_calls.partials.form', [
        'researchCall' => null, 'institutionalBudgetCeiling' => App\\Models\\ResearchCall::MAXIMUM_BUDGET,
    ])`);
    const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    try {
        for (const width of [390, 1440]) {
            for (const dark of [false, true]) {
                const page = await browser.newPage({ viewport: { width, height: 960 } });
                await page.setContent(`<html class="${dark ? 'dark' : ''}"><style>${css}</style>
                    <body>${selector}<div data-app-shell style="max-width:1024px">${form}</div></body></html>`);
                const current = page.locator('[data-current-workspace="true"]');
                const readImage = page.locator('[data-research-call-extract]');
                const background = locator => locator.evaluate(element => getComputedStyle(element).backgroundColor);
                assert.equal(await background(current), dark ? 'rgb(30, 41, 59)' : 'rgb(248, 250, 252)');
                assert.equal(await background(current.locator('button')), 'rgb(185, 28, 28)');
                assert.equal(await background(page.locator('section').filter({ has: page.locator('input[name="opens_at"]') })),
                    dark ? 'rgb(30, 41, 59)' : 'rgb(249, 250, 251)');
                assert.equal(await background(readImage), dark ? 'rgb(51, 65, 85)' : 'rgb(226, 232, 240)');
                assert.equal(await readImage.evaluate(element => getComputedStyle(element).opacity), '1');
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                if (process.env.ATHENA_HEADER_SCREENSHOTS) {
                    const directory = process.env.ATHENA_HEADER_SCREENSHOTS;
                    await mkdir(directory, { recursive: true });
                    for (const [name, locator] of [['selector', page.locator('[data-workspace-options]')], ['call', page.locator('[data-research-call-form]')]]) {
                        await locator.screenshot({ path: `${directory}/${name}-${width}-${dark ? 'dark' : 'light'}.png` });
                    }
                }
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});

test('page headers keep neutral backgrounds and accessible actions in both themes at desktop and mobile sizes', async () => {
    const browser = await chromium.launch({
        headless: true,
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE,
    });

    try {
        for (const [workspace, heading] of headings) {
            const hero = workspace !== 'simple';
            const html = renderHeader(heading);
            const previousHtml = hero ? renderHeader(heading.replaceAll('variant="hero"', 'variant="banner"')) : html;

            for (const width of [1440, 640, 390]) {
                for (const dark of [false, true]) {
                    const page = await browser.newPage({ viewport: { width, height: 600 } });
                    await page.setContent(`<html class="${dark ? 'dark' : ''}"><head><style>${css}</style></head>
                        <body data-app-shell><div style="margin-left:${width < 640 ? 76 : 280}px">${previousHtml}</div></body></html>`);
                    const previousStyle = await page.locator('[data-page-header-container]').evaluate((header) => ({
                        height: header.getBoundingClientRect().height,
                        buttonColor: header.querySelector('button, a') ? getComputedStyle(header.querySelector('button, a')).backgroundColor : null,
                    }));
                    await page.setContent(`<html class="${dark ? 'dark' : ''}"><head><style>${css}</style></head>
                        <body data-app-shell><div style="margin-left:${width < 640 ? 76 : 280}px">${html}</div></body></html>`);

                    const result = await page.locator('[data-page-header-container]').evaluate((header) => {
                        const bounds = header.getBoundingClientRect();
                        const before = getComputedStyle(header, '::before');
                        const after = getComputedStyle(header, '::after');
                        const controls = [...header.querySelectorAll('h1, h2, p, button, a')];
                        const actions = [...header.querySelectorAll('button, a')];
                        const text = [...header.querySelectorAll('h1, h2, p')];

                        return {
                            width: bounds.width,
                            height: bounds.height,
                            headingBorderWidths: [...header.querySelectorAll('[data-workspace-header-banner]')]
                                .map(element => getComputedStyle(element).borderLeftWidth),
                            transparentTextContainers: text.every((element) => {
                                for (let parent = element; parent && parent !== header; parent = parent.parentElement) {
                                    if (getComputedStyle(parent).backgroundColor !== 'rgba(0, 0, 0, 0)') return false;
                                }
                                return true;
                            }),
                            backgrounds: [getComputedStyle(header), before, after].map(style => style.backgroundImage),
                            zIndex: getComputedStyle(header.firstElementChild).zIndex,
                            background: getComputedStyle(header).backgroundColor,
                            headingColor: getComputedStyle(header.querySelector('h1, h2')).color,
                            buttonColor: actions.length ? getComputedStyle(actions[0]).backgroundColor : null,
                            noOverflow: controls.every((element) => {
                                const rect = element.getBoundingClientRect();
                                return rect.left >= bounds.left && rect.right <= bounds.right
                                    && rect.top >= bounds.top && rect.bottom <= bounds.bottom;
                            }),
                            buttonsReachable: actions.every((button) => {
                                const rect = button.getBoundingClientRect();
                                return button.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2));
                            }),
                        };
                    });

                    assert.deepEqual(result.backgrounds, ['none', 'none', 'none'], 'Headers must not add a gradient or color wash');
                    assert.equal(result.buttonColor, previousStyle.buttonColor, 'Actions must keep their original colors');
                    assert.equal(result.zIndex, '1');
                    assert.equal(result.background, dark ? 'rgb(15, 23, 42)' : 'rgb(255, 255, 255)');
                    assert.equal(result.headingColor, dark ? 'rgb(255, 255, 255)' : 'rgb(2, 6, 23)');
                    assert.equal(result.height, previousStyle.height, `${workspace} header height must stay unchanged`);
                    assert.ok(result.transparentTextContainers, `${workspace} text containers must inherit the header surface`);
                    assert.ok(result.noOverflow, `Titles, subtitles, and actions must fit inside the header (workspace=${workspace}, width=${width}, dark=${dark})`);
                    assert.ok(result.buttonsReachable, 'Header actions must be clickable');
                    assert.ok(result.headingBorderWidths.every(width => width === '0px'), 'Workspace headings must not have a decorative vertical bar');

                    if (workspace === 'simple') await page.locator('button').first().click();

                    if (process.env.ATHENA_HEADER_SCREENSHOTS && width !== 640) {
                        await mkdir(process.env.ATHENA_HEADER_SCREENSHOTS, { recursive: true });
                        await page.locator('[data-page-header-container]').screenshot({
                            path: `${process.env.ATHENA_HEADER_SCREENSHOTS}/${workspace}-${width}-${dark ? 'dark' : 'light'}.png`,
                        });
                    }

                    await page.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
});
