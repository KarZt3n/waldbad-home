// Unterreiter „Footer“ und „Benutzermenü“ unter „Seiten“: welche Seiten in welcher Reihenfolge im
// Footer bzw. im Menü unter dem Personensymbol aller öffentlichen Seiten stehen. Im Footer ist
// „Redaktion“ keine CMS-Seite und steht immer fest am Ende. Änderungen sind ohne Freigabe sofort
// online (siehe `PageAuthorizationService::assertCanEditFooterNavigation`).

import {element, formMessage, request, toast} from '../core.js';
import {sectionHeading} from './ui.js';
import {canEditFooterNavigation} from './session.js';
import {openPagePickerDialog} from './page-picker.js';

const MENUS = {
    footer: {
        endpoint: '/api/admin/v1/footer-navigation',
        name: 'Footer',
        inName: 'im Footer',
        toName: 'zum Footer',
        heading: ['Footer', 'Seiten im Footer aller Seiten und ihre Reihenfolge'],
        hints: ['Angezeigt wird die Navigationsbezeichnung der Seite. Eine Seite kann zugleich in der Hauptnavigation stehen.'],
        fixedEntry: {label: 'Redaktion', hint: 'Steht immer fest am Ende.'},
        saved: 'Der Footer wurde gespeichert und ist sofort online.',
    },
    member: {
        endpoint: '/api/admin/v1/member-menu-navigation',
        name: 'Benutzermenü',
        inName: 'im Benutzermenü',
        toName: 'zum Benutzermenü',
        heading: ['Benutzermenü', 'Seiten im Menü unter dem Personensymbol oben rechts und ihre Reihenfolge'],
        hints: [
            'Angezeigt wird die Navigationsbezeichnung der Seite. Eine Seite kann zugleich in der Hauptnavigation stehen.',
            'Ist die Liste gespeichert und leer, wird das Personensymbol ausgeblendet.',
        ],
        unconfigured: 'Noch nie gespeichert: Im Menü steht bisher fest „Meine Mitgliedschaft“ (bzw. die Seite mit der Erweiterung „Meine Mitgliedschaft“).',
        fixedEntry: null,
        saved: 'Das Benutzermenü wurde gespeichert und ist sofort online.',
    },
};

const renderFooterNavigation = async (mount, menuKey = 'footer') => {
    const menu = MENUS[menuKey];
    const [data, pageData] = await Promise.all([
        request(menu.endpoint),
        request('/api/admin/v1/pages'),
    ]);
    const editable = canEditFooterNavigation();
    let pages = [...data.pages];

    const list = element('div', {className: 'social-media-links footer-navigation-pages'});
    const addButton = element('button', {className: 'secondary-button', text: '＋ Seite hinzufügen', attributes: {type: 'button'}});
    const addRow = element('div', {className: 'social-media-add', children: [addButton]});
    const message = formMessage();

    const renderPages = () => {
        list.replaceChildren(...pages.map((page, index) => {
            const move = (offset, text, label) => {
                const button = element('button', {className: 'tree-icon-button', text, attributes: {type: 'button', 'aria-label': label}});
                button.disabled = !editable || !pages[index + offset];
                button.addEventListener('click', () => {
                    [pages[index], pages[index + offset]] = [pages[index + offset], pages[index]];
                    renderPages();
                });

                return button;
            };
            const remove = element('button', {className: 'tree-icon-button danger', text: '×', attributes: {type: 'button', 'aria-label': `${page.label} aus dem ${menu.name} entfernen`}});
            remove.disabled = !editable;
            remove.addEventListener('click', () => {
                pages = pages.filter((entry) => entry !== page);
                renderPages();
            });

            return element('div', {className: 'social-media-link-row footer-navigation-row', children: [
                element('div', {className: 'footer-navigation-page', children: [
                    element('strong', {text: page.label}),
                    element('small', {text: `/seite/${page.slug}`}),
                    ...(page.online ? [] : [element('small', {className: 'footer-navigation-offline', text: `Nicht veröffentlicht oder ausgeblendet – erscheint erst danach ${menu.inName}.`})]),
                ]}),
                element('div', {className: 'social-media-link-actions', children: [
                    move(-1, '↑', `${page.label} nach oben`),
                    move(1, '↓', `${page.label} nach unten`),
                    remove,
                ]}),
            ]});
        }));
        if (!pages.length) list.append(element('p', {className: 'empty-copy', text: `Noch keine Seite ${menu.inName}.`}));
        if (menu.fixedEntry) list.append(element('div', {className: 'social-media-link-row footer-navigation-row footer-navigation-fixed', children: [
            element('div', {className: 'footer-navigation-page', children: [
                element('strong', {text: menu.fixedEntry.label}),
                element('small', {text: menu.fixedEntry.hint}),
            ]}),
        ]}));
        addRow.hidden = !editable || pages.length >= data.available.length;
    };
    addButton.addEventListener('click', async () => {
        const result = await openPagePickerDialog({
            pages: pageData.items,
            title: `Seite ${menu.toName} hinzufügen`,
            hint: `Bereits ${menu.inName} stehende Seiten sind ausgegraut.`,
            disabledIds: pages.map((page) => page.id),
        });
        const page = result?.page && data.available.find((candidate) => candidate.id === result.page.id);
        if (!page) return;
        pages.push(page);
        renderPages();
    });
    renderPages();

    const actions = [];
    if (editable) {
        const save = element('button', {className: 'button', text: 'Speichern', attributes: {type: 'button'}});
        save.addEventListener('click', async () => {
            save.disabled = true;
            message.textContent = '';
            try {
                await request(menu.endpoint, {method: 'PUT', body: JSON.stringify({pageIds: pages.map((page) => page.id)})});
                toast(menu.saved);
                await mount();
            } catch (error) {
                message.textContent = error.message;
                toast(error.message, 'error');
                save.disabled = false;
            }
        });
        actions.push(save);
    }

    return [
        sectionHeading(...menu.heading),
        element('article', {className: 'management-card social-media-editor', children: [
            ...(editable ? [] : [element('p', {className: 'field-hint', text: `Ändern dürfen nur Redakteure mit Veröffentlichungsrecht für alle Seiten, da der ${menu.name} ohne Freigabe sofort online ist.`})]),
            ...menu.hints.map((hint) => element('p', {className: 'field-hint', text: hint})),
            ...(menu.unconfigured && !data.configured ? [element('p', {className: 'field-hint', text: menu.unconfigured})] : []),
            list,
            addRow,
            ...(actions.length ? [element('div', {className: 'confirm-dialog-actions', children: actions})] : []),
            message,
        ]}),
    ];
};

export {renderFooterNavigation};
