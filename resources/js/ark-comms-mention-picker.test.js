import test from 'node:test';
import assert from 'node:assert/strict';
import { arkCommsMentionPicker } from './ark-comms-mention-picker.js';

test('filters eligible staff by @query and excludes already selected', () => {
    const picker = arkCommsMentionPicker('/mentionable');
    picker.staff = [
        { id: 1, name: 'Ada Advisor', reason: 'Conversation owner' },
        { id: 2, name: 'Tech Tom', reason: 'Assigned technician' },
        { id: 3, name: 'Mgr Pat', reason: null },
    ];
    picker.selected = [{ id: 2, name: 'Tech Tom', reason: 'Assigned technician' }];
    picker.query = 'ad';

    assert.deepEqual(picker.filtered.map((person) => person.id), [1]);
});

test('choose inserts @Name and tracks stable user id', () => {
    const picker = arkCommsMentionPicker('/mentionable');
    picker.body = 'Please check @';
    picker.mentionStart = 13;
    picker.$refs = { body: { focus() {}, setSelectionRange() {}, selectionStart: 14 } };
    picker.$nextTick = (fn) => fn();

    picker.choose({ id: 5, name: 'Demo Technician', reason: 'Assigned technician' });

    assert.match(picker.body, /@Demo Technician /);
    assert.deepEqual(picker.selected.map((person) => person.id), [5]);
    assert.equal(picker.open, false);
});

test('remove clears a selected mention chip', () => {
    const picker = arkCommsMentionPicker('/mentionable');
    picker.selected = [
        { id: 1, name: 'Ada' },
        { id: 2, name: 'Tom' },
    ];
    picker.remove(1);
    assert.deepEqual(picker.selected.map((person) => person.id), [2]);
});
