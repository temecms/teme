/**
 * Tests for pluginCardEntries, run by tests/Feature/Editor/PluginCardEntriesTest.php:
 *   node --import ./tests/Fixtures/editor-hooks.mjs resources/js/components/editor/insert-entries.test.mjs
 */
import { pluginCardEntries } from './insert-entries.ts';

let failed = 0;

function check(name, ok) {
    if (ok) {
        console.log(`ok - ${name}`);
    } else {
        failed += 1;
        console.error(`not ok - ${name}`);
    }
}

const base = {
    key: 'cardbox:note',
    code: 'cardbox',
    plugin: 'Card Box',
    label: 'Note',
    icon: 'note',
    keywords: [],
    places: ['articles'],
    fields: [],
};

const [withText, without] = pluginCardEntries([
    { ...base, description: 'A boxed note.' },
    { ...base, key: 'cardbox:blank', description: '' },
]);

check(
    'a card with a description shows it, then the plugin',
    withText.description === 'A boxed note. · from Card Box',
);
check(
    'a card without a description shows "From <plugin>"',
    without.description === 'From Card Box',
);

if (failed === 0) {
    console.log('All insert-entries tests passed.');
}

process.exit(failed === 0 ? 0 : 1);
