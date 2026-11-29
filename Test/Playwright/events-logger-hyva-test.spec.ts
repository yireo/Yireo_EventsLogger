import {test, defineEventsLoggerTests, HYVA_THEME} from '@yireo-eventslogger/events-logger';

/**
 * See events-logger-test.spec.ts for Luma
 */
test.describe('Events logger (Hyva)', function () {
    defineEventsLoggerTests(HYVA_THEME);
});
