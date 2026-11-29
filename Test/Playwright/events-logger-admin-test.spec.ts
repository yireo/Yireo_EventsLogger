import {Page} from '@playwright/test';
import {
    test,
    expect,
    adminPath,
    configureStore,
    getEventNames,
    getLogSize,
    loginAsAdmin,
    openPage,
    readLogSince,
    LUMA_THEME,
} from '@yireo-eventslogger/events-logger';

const adminConfig = {'admin/security/use_form_key': 0};

const enabledField = (page: Page) => page.locator('#yireo_events_logger_general_enabled');

async function gotoConfigSection(page: Page) {
    await loginAsAdmin(page);
    await page.goto('/' + adminPath() + '/admin/system_config/edit/section/yireo_events_logger/');
    await expect(enabledField(page)).toBeVisible();
}

async function saveEnabled(page: Page, value: '0' | '1') {
    await gotoConfigSection(page);
    await enabledField(page).selectOption(value);
    await expect(async function () {
        await page.locator('#save').click();
        await expect(page.getByText('You saved the configuration.')).toBeVisible({timeout: 5000});
    }).toPass();
    await expect(enabledField(page)).toHaveValue(value);
}

test.describe('Events logger (Admin Panel)', function () {
    test.describe.configure({mode: 'serial'});

    test.afterEach(async function ({page}) {
        await configureStore(page, LUMA_THEME, false, adminConfig);
    });

    test('shows the Enabled setting, disabled by default, with a production warning', async function ({page}) {
        await configureStore(page, LUMA_THEME, false, adminConfig);
        await gotoConfigSection(page);

        await expect(page.locator('#yireo_events_logger_general-head')).toContainText('General');
        await expect(enabledField(page)).toHaveValue('0');
        await expect(page.locator('#row_yireo_events_logger_general_enabled')).toContainText('do not leave this enabled in production');
    });

    test('starts and stops logging when the setting is saved', async function ({page}) {
        await configureStore(page, LUMA_THEME, false, adminConfig);

        await saveEnabled(page, '1');
        let offset = getLogSize();
        await openPage(page, '/');
        expect(getEventNames(readLogSince(offset))).toContain('controller_action_predispatch_cms_index_index');

        await saveEnabled(page, '0');
        offset = getLogSize();
        await openPage(page, '/');
        expect(getEventNames(readLogSince(offset))).not.toContain('controller_action_predispatch_cms_index_index');
    });
});
