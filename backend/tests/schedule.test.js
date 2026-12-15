import test from 'node:test';
import assert from 'node:assert/strict';
import {scheduleWarning} from '../resources/js/schedule.js';

const hours = {4: {1: {is_working:true, start_time:'09:00', end_time:'17:00'}, 7:{is_working:false}}};
test('hours include exact boundaries and check the whole visit', () => {
    const warning = (h,m,d) => scheduleWarning(hours, '4', new Date(2030,4,6,h,m),d);
    assert.equal(warning(9,0,'480'), '');
    assert.match(warning(8,45,30), /09:00–17:00/);
    assert.match(warning(16,45,30), /poza planowanym/);
    assert.match(warning(18,0,45), /poza planowanym/);
});
test('Sunday uses the correct worker and day', () => {
    assert.match(scheduleWarning(hours,4,new Date(2030,4,12,10),30), /dzień wolny/);
});
