import {test, defineEventsLoggerTests, LUMA_THEME} from '@yireo-eventslogger/events-logger';

/**
 * See events-logger-hyva-test.spec.ts for Hyva
 */
test.describe('Events logger (Luma)', function () {
    defineEventsLoggerTests(LUMA_THEME);
});
