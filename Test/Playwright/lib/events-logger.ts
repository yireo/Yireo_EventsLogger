import {test, expect, Page} from '@playwright/test';
import {spawnSync} from 'child_process';
import {existsSync, readFileSync, statSync} from 'fs';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';

export const LUMA_THEME = 'Magento/luma';

export const CONFIG_PATH = 'yireo_events_logger/general/enabled';

export const LOG_LINE = /^\[[^\]]+\] events\.DEBUG: [\x20-\x7E]+$/;

const env = (name: string): string => (process.env[name] ?? '').trim();

const magentoRoot = (): string => env('MAGENTO_ROOT') || '/tmp/magento';

const logFile = (): string => magentoRoot() + '/var/log/events.log';

export const adminPath = (): string =>
    (env('ADMIN_PATH') || env('MAGENTO_BACKEND_FRONTNAME')).replace(/^\/+|\/+$/g, '') || 'admin';

const adminUsername = (): string => env('ADMIN_USERNAME') || env('ADMIN_USER') || env('MAGENTO_ADMIN_USER');

const adminPassword = (): string => env('ADMIN_PASSWORD') || env('MAGENTO_ADMIN_PASSWORD');

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint falls back to Magento/luma whenever `theme` is missing, so the theme is passed with every call
 */
export async function configureStore(page: Page, theme: string, enabled: boolean, config: Record<string, any> = {}) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + env('TEST_TOKEN'), {
        form: {config: JSON.stringify({theme, config: {...config, [CONFIG_PATH]: enabled ? 1 : 0}})},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    const errors: string[] = [...(data.error ? [String(data.error)] : []), ...(data.result?.theme?.errors ?? [])];
    test.skip(errors.some(error => error.includes(`Theme "${theme}" not found`)), `Theme "${theme}" is not installed`);
    expect(errors, 'Configure errors').toEqual([]);
}

/**
 * Read the log file: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume)
 */
function readLog(): string {
    const phpContainer = env('PHP_CONTAINER');
    if (!phpContainer) {
        return existsSync(logFile()) ? readFileSync(logFile(), 'latin1') : '';
    }

    const result = spawnSync('docker', ['exec', '-u', 'root', phpContainer, 'sh', '-c', 'cat "$1" 2>/dev/null || true', 'sh', logFile()], {
        encoding: 'latin1',
        maxBuffer: 1024 * 1024 * 1024,
    });
    if (result.error) {
        throw result.error;
    }

    return result.stdout ?? '';
}

export function getLogSize(): number {
    if (!env('PHP_CONTAINER')) {
        return existsSync(logFile()) ? statSync(logFile()).size : 0;
    }

    return Buffer.byteLength(readLog(), 'latin1');
}

export function readLogSince(offset: number): string[] {
    return Buffer.from(readLog(), 'latin1')
        .subarray(offset)
        .toString('latin1')
        .split('\n')
        .filter(line => line !== '');
}

export function getEventNames(lines: string[]): string[] {
    return lines.map(line => line.match(/ events\.DEBUG: (\S+)/)?.[1] ?? '').filter(name => name !== '');
}

/**
 * Relative path with a unique query string, so that the full page cache does not serve the page
 */
export function uniquePath(path: string): string {
    return path + (path.includes('?') ? '&' : '?') + 'events_logger=' + Date.now();
}

export async function openPage(page: Page, path: string) {
    const response = await page.goto(uniquePath(path));
    expect(response, `Response of ${path}`).not.toBeNull();
    expect(response!.status()).toBe(200);
}

/**
 * Log in to the Magento Admin Panel via its login form
 */
export async function loginAsAdmin(page: Page) {
    await page.goto('/' + adminPath() + '/');

    const usernameField = page.locator('#username');
    if (await usernameField.count() === 0) {
        return;
    }

    await usernameField.fill(adminUsername());
    await page.locator('#login').fill(adminPassword());
    await page.locator('.action-login').click();
    await expect(page.locator('#username'), 'Admin login failed').toHaveCount(0);
}

/**
 * Scenarios shared by the Luma and Hyva spec files
 *
 * The configuration and the log file are global, so the tests run serially and logging is disabled afterwards
 */
export function defineEventsLoggerTests(theme: string) {
    test.describe.configure({mode: 'serial'});

    test.afterEach(async function ({page}) {
        await configureStore(page, theme, false);
    });

    test('logs the events of the homepage when enabled', async function ({page}) {
        await configureStore(page, theme, true);
        const offset = getLogSize();

        await openPage(page, '/');
        await expect(page.locator('header').first()).toBeVisible();

        const eventNames = getEventNames(readLogSince(offset));
        expect(eventNames).toEqual(expect.arrayContaining([
            'controller_action_predispatch',
            'controller_action_predispatch_cms_index_index',
            'layout_load_before',
            'controller_front_send_response_before',
        ]));
    });

    test('logs the route specific events of the customer login page when enabled', async function ({page}) {
        await configureStore(page, theme, true);
        const offset = getLogSize();

        await openPage(page, '/customer/account/login/');
        await expect(page.locator('#email')).toBeVisible();

        expect(getEventNames(readLogSince(offset))).toContain('controller_action_predispatch_customer_account_login');
    });

    test('logs the events of AJAX requests made by the browser when enabled', async function ({page}) {
        await configureStore(page, theme, true);
        await openPage(page, '/');
        if (theme === HYVA_THEME) {
            await page.locator('#menu-search-icon').click();
        }
        const offset = getLogSize();

        await expect(async function () {
            const suggest = page.waitForResponse(response => response.url().includes('/search/ajax/suggest'), {timeout: 3000});
            await page.locator('#search').fill('');
            await page.locator('#search').pressSequentially('shirt');
            expect((await suggest).ok()).toBeTruthy();
        }, 'The search form requests suggestions').toPass();

        expect(getEventNames(readLogSince(offset))).toContain('controller_action_predispatch_search_ajax_suggest');
    });

    test('does not log any events when disabled', async function ({page}) {
        await configureStore(page, theme, false);
        const offset = getLogSize();

        await openPage(page, '/');
        await openPage(page, '/customer/account/login/');
        await expect(page.locator('#email')).toBeVisible();

        expect(readLogSince(offset)).toEqual([]);
    });

    test('writes one printable event name per log line', async function ({page}) {
        await configureStore(page, theme, true);
        const offset = getLogSize();

        await openPage(page, '/');

        const lines = readLogSince(offset);
        expect(lines.length).toBeGreaterThan(0);
        for (const line of lines) {
            expect(line).toMatch(LOG_LINE);
        }
    });
}
