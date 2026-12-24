// Plain ESM, as a built plugin script is: a screen of the plugin's own, in Teme's place.
import { createElement as h } from 'react';
import { PageHeader, usePluginPage } from '@teme/kit';

export default function Board({ screen }) {
    const { props } = usePluginPage();

    return h('div', { 'data-test': 'decorator-board' }, h(PageHeader, { title: 'Story board' }), h('p', null, 'Drawn by the plugin: ' + props.page + ', ' + screen));
}
