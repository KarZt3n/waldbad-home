// Modul „Mitgliederverwaltung“: Dashboard, Mitgliederliste/-stammdaten, Beitragssätze,
// Mitgliedsanträge und Mitgliedernachrichten als Unter-Reiter unter einer gemeinsamen Route
// (`/admin/mitglieder/...`).

import {
    CONTRIBUTION_CATEGORY_LABELS, confirmAction, confirmUnsavedChanges, contributionAge, csrfToken, element, FAMILY_ROLE_LABELS, field,
    fieldRow, formatDateDE, formatEuro, formMessage, MEMBER_FUNCTION_LABELS, PAYER_TYPE_LABELS,
    PAYMENT_DAY_LABELS, PAYMENT_INTERVAL_LABELS, PAYMENT_METHOD_LABELS, PERSON_GROUP_LABELS,
    radioGroup, request, SALUTATION_LABELS, selectField, toast,
} from '../core.js';
import {actionButton, actionMenu, emptyState, searchField, sectionHeading, whileNavigating} from './ui.js';
import {canEditModule, hasModule} from './session.js';
import {ensurePinUnlocked, promptForPin} from './pin.js';
import {adminPath, setAdminPath, workspace} from './shell.js';

/**
 * Löscht ein Mitglied und berücksichtigt dabei einen möglichen PIN-Schutz für „Mitglied löschen“
 * (`members.delete`) — anders als bei `ensurePinUnlocked` bewusst ohne vorherigen, gesonderten
 * Prüf-Aufruf und ohne sitzungsweites Merken: Der erste Versuch läuft ohne PIN; ist die Aktion
 * gerade geschützt, meldet der Server das über `error.code === 'pinrequiredexception'` und genau
 * dann wird der PIN abgefragt — jedes Mal neu, da es sich um eine einzelne, endgültige Aktion
 * handelt. Liefert `true` bei Erfolg (direkt oder nach PIN-Eingabe), `false` bei „Abbrechen“.
 */
// `successor`: beim Löschen eines Zahlers bzw. Hauptmitglieds der Nachfolger aus der Familie
// (`{successorMemberId, keepSuccessorPaymentDetails}`, siehe `openPayerTransferDialog`).
const deleteMemberWithOptionalPin = (id, successor = {}) => deleteWithOptionalPin(`/api/admin/v1/members/${id}`, successor, 'Mitglied löschen');
const deleteHouseholdWithOptionalPin = (id) => deleteWithOptionalPin(`/api/admin/v1/members/${id}/household`, {}, 'Familie löschen');
const deleteWithOptionalPin = async (url, body, title) => {
    try {
        await request(url, {method: 'DELETE', body: JSON.stringify(body)});

        return true;
    } catch (error) {
        if (error.code !== 'pinrequiredexception') throw error;
    }

    return promptForPin(
        title,
        'Für diese Funktion ist zusätzlich ein PIN erforderlich.',
        (pin) => request(url, {method: 'DELETE', body: JSON.stringify({...body, pin})}),
    );
};
// Offene Nachrichten (neu, bzw. aus der Zeit vor dem Wegfall von „In Bearbeitung“ noch in
// Bearbeitung) stehen oben; erledigte wandern wie bei den Mitgliedsanträgen in „Abgeschlossen
// {Jahr}“. Nach jeder Aktion wird über `showMembershipManagement` neu aufgebaut, damit die
// Reiterleiste erhalten bleibt.
const showMemberMessages = async () => {
    const data = await request('/api/admin/v1/member-messages');
    const openMessages = data.items.filter((item) => item.status !== 'resolved');
    const resolvedByYear = new Map();
    data.items.filter((item) => item.status === 'resolved').forEach((item) => {
        const year = new Date(item.updatedAt).getFullYear();
        if (!resolvedByYear.has(year)) resolvedByYear.set(year, []);
        resolvedByYear.get(year).push(item);
    });
    resolvedByYear.forEach((items) => items.sort((left, right) => new Date(right.updatedAt) - new Date(left.updatedAt)));
    const archive = (title, items) => element('details', {className: 'event-helper-archive', children: [
        element('summary', {children: [
            element('strong', {text: title}),
            element('span', {className: 'status-badge', text: String(items.length)}),
        ]}),
        element('div', {className: 'event-helper-archive-list', children: [
            element('div', {className: 'card-list', children: items.map((item) => memberMessageCard(item, showMembershipManagement))}),
        ]}),
    ]});
    const archiveSections = [...resolvedByYear.entries()]
        .sort(([firstYear], [secondYear]) => secondYear - firstYear)
        .map(([year, items]) => archive(`Abgeschlossen ${year}`, items));

    workspace.replaceChildren(
        sectionHeading('Mitgliedernachrichten', 'Über „Meine Mitgliedschaft" gesendete Nachrichten beantworten und abschließen'),
        element('div', {className: 'management-toolbar', children: [element('span', {text: `${openMessages.length} offene Nachrichten`})]}),
        element('div', {className: 'card-list', children: openMessages.length
            ? openMessages.map((item) => memberMessageCard(item, showMembershipManagement))
            : [emptyState('Keine offenen Nachrichten vorhanden.')]}),
        ...(archiveSections.length ? [element('div', {className: 'event-helper-groups membership-archive-groups', children: archiveSections})] : []),
    );
};

const MEMBER_MATCH_STATUS_LABELS = {identical: 'Identisch', changed: 'Neu', kept: 'Bleibt', new: 'Neu'};

const memberMatchValue = (field, value) => {
    if (value === null || value === '') return '–';
    if (field.key === 'salutation') return SALUTATION_LABELS[value] || value;
    if (field.key === 'birthDate') return formatDateDE(value);
    return value;
};

// Alle Tabellen des Abgleichs haben dieselben Spalten in derselben Breite (siehe `.member-match-table`),
// auch für neue Personen ohne bisherigen Wert — so stehen die Werte aller Personen untereinander.
const memberMatchTable = (fields, chosen) => {
    const rows = fields.map((field) => {
        const resultValue = element('span', {className: 'member-match-result-value'});
        const resultCell = element('td', {className: 'member-match-result'});
        const refresh = () => {
            const value = field.status === 'kept' || (field.status === 'changed' && chosen.has(field.key))
                ? field.memberValue
                : field.applicationValue;
            resultValue.textContent = memberMatchValue(field, value);
        };
        if (field.status === 'changed') {
            const option = (label, keepExisting) => {
                const button = element('button', {className: 'member-match-choice', text: label, attributes: {type: 'button', 'aria-pressed': String(chosen.has(field.key) === keepExisting)}});
                button.addEventListener('click', () => {
                    if (keepExisting) chosen.add(field.key); else chosen.delete(field.key);
                    choice.querySelectorAll('button').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
                    refresh();
                });
                return button;
            };
            const choice = element('div', {className: 'member-match-choices', attributes: {role: 'group', 'aria-label': `${field.label}: Wert übernehmen aus`}, children: [
                option('Antrag', false),
                option('Bisher', true),
            ]});
            resultCell.append(choice);
        }
        resultCell.append(resultValue);
        refresh();

        return element('tr', {className: `member-match-${field.status}`, children: [
            element('th', {text: field.label, attributes: {scope: 'row'}}),
            element('td', {text: memberMatchValue(field, field.applicationValue)}),
            element('td', {text: memberMatchValue(field, field.memberValue)}),
            element('td', {children: [element('span', {className: `member-match-status member-match-status-${field.status}`, text: MEMBER_MATCH_STATUS_LABELS[field.status] || field.status})]}),
            resultCell,
        ]});
    });

    return element('table', {className: 'data-table member-match-table', children: [
        element('colgroup', {children: ['field', 'application', 'member', 'status', 'result'].map((name) => element('col', {className: `member-match-col-${name}`}))}),
        element('thead', {children: [element('tr', {children: ['Feld', 'Antrag', 'Bisher', 'Status', 'Ergebnis'].map((label) => element('th', {text: label}))})]}),
        element('tbody', {children: rows}),
    ]});
};

const missingMemberRow = (member, leaveMemberIds) => {
    const option = (label, leave) => {
        const button = element('button', {className: 'member-match-choice', text: label, attributes: {type: 'button', 'aria-pressed': String(!leave)}});
        button.disabled = Boolean(member.removalBlocker) && leave;
        button.addEventListener('click', () => {
            if (leave) leaveMemberIds.add(member.memberId); else leaveMemberIds.delete(member.memberId);
            choice.querySelectorAll('button').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
        });
        return button;
    };
    const choice = element('div', {className: 'member-match-choices', attributes: {role: 'group', 'aria-label': `${member.name}: behalten oder Austritt eintragen`}, children: [
        option('Behalten', false),
        option('Austritt eintragen', true),
    ]});

    return element('li', {children: [
        element('div', {children: [
            element('strong', {text: `${member.memberNumber} ${member.name}`}),
            element('span', {text: ` · ${FAMILY_ROLE_LABELS[member.familyRole] || member.familyRole} · geb. ${new Date(`${member.birthDate}T00:00:00`).toLocaleDateString('de-DE')}`}),
            ...(member.removalBlocker ? [element('small', {className: 'field-hint', text: `Austritt hier nicht möglich: ${member.removalBlocker}`})] : []),
        ]}),
        choice,
    ]});
};

// Hinweis „Bereits Mitglied“: je Person, welche Angaben des Antrags mit dem bestehenden Datensatz
// übereinstimmen und welche neu sind; bei abweichenden Werten wird gewählt, ob der Antrag oder der
// bisherige Wert gilt. Die Spalte „Ergebnis“ zeigt, was die Übernahme speichert.
const openMemberMatchDialog = (application, canMerge) => {
    const match = application.memberMatch;
    const keepExisting = new Map(match.applicants.map((applicant) => [applicant.position, new Set()]));
    const keepExistingBank = new Set();
    const leaveMemberIds = new Set();
    const dialog = element('dialog', {className: 'confirm-dialog member-match-dialog'});
    const close = element('button', {className: 'secondary-button', text: 'Schließen', attributes: {type: 'button'}});
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => dialog.remove());
    const sections = match.applicants.map((applicant) => element('section', {className: 'member-match-person', children: [
        element('h3', {text: applicant.memberId
            ? `${applicant.applicantName} → ${applicant.memberNumber} ${applicant.memberName}`
            : `${applicant.applicantName} – neue Person, wird der Familie hinzugefügt`}),
        memberMatchTable(applicant.fields, keepExisting.get(applicant.position)),
    ]}));
    if (match.bankAccountFields.length) {
        sections.push(element('section', {className: 'member-match-person', children: [
            element('h3', {text: `Bankverbindung (zahlendes Mitglied ${match.bankAccountMemberNumber})`}),
            memberMatchTable(match.bankAccountFields, keepExistingBank),
            element('p', {className: 'field-hint', text: 'Wird eine neue IBAN übernommen, entfällt das bisherige SEPA-Mandat; danach in der Mitgliederverwaltung „Mandat erzeugen“.'}),
        ]}));
    }
    if (match.missingMembers?.length) {
        sections.push(element('section', {className: 'member-match-person', children: [
            element('h3', {text: 'Bisher in der Familie, im Antrag nicht enthalten'}),
            element('ul', {className: 'member-match-missing', children: match.missingMembers.map((member) => missingMemberRow(member, leaveMemberIds))}),
            element('p', {className: 'field-hint', text: '„Austritt eintragen“ setzt das Austrittsdatum auf heute; der Datensatz bleibt erhalten.'}),
        ]}));
    }
    const actions = [close];
    if (canMerge) {
        const merge = element('button', {className: 'button', text: 'Antrag in bestehende Mitgliedschaft migrieren', attributes: {type: 'button'}});
        merge.addEventListener('click', async () => {
            if (!(await confirmAction(
                'In bestehende Mitgliedschaft migrieren',
                `Die Werte der Spalte „Ergebnis“ werden in die Mitgliedschaft ${match.primaryMemberNumber} übernommen, neue Personen der Familie hinzugefügt${leaveMemberIds.size ? `, für ${leaveMemberIds.size} ${leaveMemberIds.size === 1 ? 'Person' : 'Personen'} der Austritt eingetragen` : ''} und die Beiträge neu berechnet. Die antragstellende Person erhält eine Bestätigung per E-Mail. Das kann nicht rückgängig gemacht werden.`,
                'Migrieren',
            ))) return;
            merge.disabled = true;
            try {
                await request(`/api/admin/v1/membership-applications/${application.id}/merge`, {method: 'POST', body: JSON.stringify({keep: {
                    applicants: Object.fromEntries([...keepExisting].map(([position, fields]) => [position, [...fields]])),
                    bank: [...keepExistingBank],
                }, leave: [...leaveMemberIds]})});
                toast(`Der Antrag wurde in ${match.primaryMemberNumber} übernommen.`);
                dialog.close();
                await showMembershipManagement();
            } catch (error) {
                toast(error.message, 'error');
                merge.disabled = false;
            }
        });
        actions.push(merge);
    }
    dialog.append(element('div', {className: 'confirm-dialog-content', children: [
        element('p', {className: 'eyebrow', text: 'Bereits Mitglied'}),
        element('h2', {text: `Bestehende Mitgliedschaft ${match.primaryMemberNumber}`}),
        ...(match.conflictingMemberNumbers.length
            ? [element('p', {className: 'failure-message', text: `Weitere Personen gehören zu anderen Mitgliedschaften (${match.conflictingMemberNumbers.join(', ')}). Eine automatische Übernahme ist nicht möglich.`})]
            : []),
        ...sections,
        element('div', {className: 'confirm-dialog-actions', children: actions}),
    ]}));
    document.body.append(dialog);
    dialog.showModal();
};

const showMembership = async () => {
    const data = await request('/api/admin/v1/membership-applications');

    const renderApplicationCard = (application) => {
        const primary = application.applicants[0];
        const people = application.applicants.map((person) => element('li', {children: [
            element('strong', {text: `${SALUTATION_LABELS[person.salutation] || person.salutation} ${person.firstName} ${person.lastName}`}),
            element('span', {text: ` · ${new Date(`${person.birthDate}T00:00:00`).toLocaleDateString('de-DE')} · ${person.street} ${person.houseNumber}, ${person.postalCode} ${person.city} · `}),
            ...(person.email ? [element('a', {text: `${person.email}`, attributes: {href: `mailto:${person.email} · `}})] : []),
            ...(person.phone ? [element('a', {text: `${person.phone}`, attributes: {href: `tel:${person.phone}`}})] : []),
        ]}));
        // Sobald ein Antrag als Mitglied angelegt oder abgelehnt wurde, sind beide Aktionen
        // (Freigabe/Ablehnung) hinfällig — für abgeschlossene Anträge bleibt `actions` dadurch
        // automatisch leer, ohne das hier gesondert abfragen zu müssen.
        const open = !application.releasedAt && !application.rejectedAt;
        const match = open ? application.memberMatch : null;
        const canRelease = canEditModule('membership_applications') && canEditModule('members') && open;
        const mergeAction = () => actionButton('Antrag in bestehende Mitgliedschaft migrieren', `/api/admin/v1/membership-applications/${application.id}/merge`, showMembershipManagement, 'button', {
            confirm: {
                title: 'In bestehende Mitgliedschaft migrieren',
                description: `Die Angaben aus dem Antrag werden in die Mitgliedschaft ${match.primaryMemberNumber} übernommen, neue Personen der Familie hinzugefügt und die Beiträge neu berechnet. Die antragstellende Person erhält eine Bestätigung per E-Mail. Das kann nicht rückgängig gemacht werden.`,
                label: 'Migrieren',
            },
            success: `Der Antrag wurde in ${match.primaryMemberNumber} übernommen.`,
        });
        const canMerge = canRelease && match && !match.conflictingMemberNumbers.length;
        const actions = [];
        if (canMerge && match.missingMembers?.length) {
            // Für fehlende Haushaltsmitglieder muss im Abgleich entschieden werden: behalten oder Austritt.
            const openMerge = element('button', {className: 'button', text: 'Antrag in bestehende Mitgliedschaft migrieren …', attributes: {type: 'button'}});
            openMerge.addEventListener('click', () => openMemberMatchDialog(application, true));
            actions.push(openMerge);
        } else if (canMerge) {
            actions.push(mergeAction());
        }
        if (canRelease) {
            actions.push(actionButton('Als Mitglied anlegen', `/api/admin/v1/membership-applications/${application.id}/release`, showMembershipManagement, match ? 'secondary-button' : 'button', {
                confirm: {
                    title: 'Mitglied anlegen',
                    description: match
                        ? `Achtung: Personen dieses Antrags sind bereits Mitglied (${match.primaryMemberNumber}). „Als Mitglied anlegen“ legt sie zusätzlich als neue Mitglieder in einem eigenen Haushalt an. Das kann nicht rückgängig gemacht werden.`
                        : 'Für jede Person dieses Antrags wird ein Mitglied in der Mitgliederverwaltung angelegt. Das kann nicht rückgängig gemacht werden.',
                    label: 'Mitglied anlegen',
                },
                success: 'Die Person(en) wurden als Mitglied angelegt.',
            }));
        }
        const matchedPeople = match ? match.applicants.filter((applicant) => applicant.memberId) : [];
        const matchHint = match ? element('button', {
            className: 'member-match-hint',
            text: `Bereits Mitglied: ${matchedPeople.map((applicant) => `${applicant.memberNumber} ${applicant.memberName}`).join(', ')} – Abgleich anzeigen`,
            attributes: {type: 'button'},
        }) : null;
        matchHint?.addEventListener('click', () => openMemberMatchDialog(application, canMerge));
        if (canEditModule('membership_applications') && open) {
            actions.push(actionButton('Ablehnen', `/api/admin/v1/membership-applications/${application.id}/reject`, showMembershipManagement, 'secondary-button', {
                confirm: {
                    title: 'Mitgliedsantrag ablehnen',
                    description: 'Der Antrag wird als abgelehnt markiert und kann danach nicht mehr als Mitglied angelegt werden. Das kann nicht rückgängig gemacht werden.',
                    label: 'Ablehnen',
                },
                success: 'Der Mitgliedsantrag wurde abgelehnt.',
            }));
        }
        return element('article', {className: `management-card membership-admin-card${application.releasedAt ? ' is-released' : ''}${application.rejectedAt ? ' is-rejected' : ''}`, children: [
            element('header', {children: [
                element('div', {children: [
                    element('strong', {text: primary ? `${primary.firstName} ${primary.lastName}` : application.id}),
                    element('small', {text: `${application.membershipType === 'family' ? 'Familie' : 'Einzelperson'} · ${application.applicants.length} ${application.applicants.length === 1 ? 'Person' : 'Personen'}`}),
                ]}),
                element('div', {className: 'membership-admin-card-badges', children: [
                    ...(open ? [element('span', {className: 'status-badge status-pending', text: 'Offen'})] : []),
                    ...(application.releasedAt ? [element('span', {className: 'status-badge status-released', text: application.mergedIntoMemberNumber ? `In ${application.mergedIntoMemberNumber} übernommen` : 'Mitglied angelegt'})] : []),
                    ...(application.rejectedAt ? [element('span', {className: 'status-badge status-rejected', text: 'Abgelehnt'})] : []),
                ]}),
            ]}),
            element('dl', {className: 'membership-meta', children: [
                element('div', {children: [element('dt', {text: 'Eingang'}), element('dd', {text: new Date(application.submittedAt).toLocaleString('de-DE')})]}),
                element('div', {children: [element('dt', {text: 'Kontoinhaber'}), element('dd', {text: application.accountHolder})]}),
                element('div', {children: [element('dt', {text: 'IBAN'}), element('dd', {text: application.iban})]}),
                element('div', {children: [element('dt', {text: 'Vorgang'}), element('dd', {text: application.id})]}),
                ...(application.releasedAt ? [element('div', {children: [element('dt', {text: 'Mitglied angelegt'}), element('dd', {text: new Date(application.releasedAt).toLocaleString('de-DE')})]})] : []),
                ...(application.rejectedAt ? [element('div', {children: [element('dt', {text: 'Abgelehnt am'}), element('dd', {text: new Date(application.rejectedAt).toLocaleString('de-DE')})]})] : []),
            ]}),
            ...(matchHint ? [matchHint] : []),
            element('details', {children: [
                element('summary', {text: 'Personen und Kontaktdaten anzeigen'}),
                element('ol', {className: 'membership-admin-people', children: people}),
            ]}),
            ...(application.acceptedDeclarations?.length ? [element('details', {children: [
                element('summary', {text: 'Bestätigte Erklärungen anzeigen'}),
                element('ul', {className: 'membership-admin-declarations', children: application.acceptedDeclarations.map((text) => element('li', {text}))}),
                element('p', {className: 'field-hint', text: `Fassung ${application.declarationVersion}`}),
            ]})] : []),
            ...(application.rejectionReason ? [element('p', {className: 'failure-message', text: application.rejectionReason})] : []),
            ...(actions.length ? [element('div', {className: 'card-actions', children: actions})] : []),
        ]});
    };

    const activeApplications = data.items.filter((application) => !application.releasedAt && !application.rejectedAt);
    const completedApplications = data.items.filter((application) => application.releasedAt || application.rejectedAt);
    const completedByYear = new Map();
    completedApplications.forEach((application) => {
        const year = new Date(application.releasedAt || application.rejectedAt).getFullYear();
        if (!completedByYear.has(year)) completedByYear.set(year, []);
        completedByYear.get(year).push(application);
    });
    completedByYear.forEach((yearApplications) => yearApplications.sort(
        (left, right) => new Date(right.releasedAt || right.rejectedAt) - new Date(left.releasedAt || left.rejectedAt),
    ));
    const archive = (title, yearApplications) => element('details', {className: 'event-helper-archive', children: [
        element('summary', {children: [
            element('strong', {text: title}),
            element('span', {className: 'status-badge', text: String(yearApplications.length)}),
        ]}),
        element('div', {className: 'event-helper-archive-list', children: [
            element('div', {className: 'card-list', children: yearApplications.map(renderApplicationCard)}),
        ]}),
    ]});
    const archiveSections = [...completedByYear.entries()]
        .sort(([firstYear], [secondYear]) => secondYear - firstYear)
        .map(([year, yearApplications]) => archive(`Abgeschlossen ${year}`, yearApplications));

    workspace.replaceChildren(
        sectionHeading('Mitgliedsanträge', 'Eingegangene Anträge prüfen, als Mitglied anlegen oder ablehnen'),
        element('div', {className: 'management-toolbar', children: [element('span', {text: `${activeApplications.length} offene Anträge`})]}),
        element('div', {className: 'card-list', children: activeApplications.length ? activeApplications.map(renderApplicationCard) : [emptyState('Keine offenen Mitgliedsanträge vorhanden.')]}),
        ...(archiveSections.length ? [element('div', {className: 'event-helper-groups membership-archive-groups', children: archiveSections})] : []),
    );
};

// Reiter „Kündigungen“: über „Meine Mitgliedschaft“ eingegangene Kündigungen. Erst „Bestätigen“
// trägt das Austrittsdatum ein, überträgt ggf. Zahler-Rolle/Hauptnummer und Kontaktdaten und schickt
// die Bestätigung an den Haushalt (siehe `ConfirmMemberCancellationUseCase`).
const CANCELLATION_STATUS = {
    open: ['status-pending', 'Offen'],
    confirmed: ['status-released', 'Bestätigt'],
    rejected: ['status-rejected', 'Verworfen'],
};
const showMemberCancellations = async () => {
    const data = await request('/api/admin/v1/member-cancellations');
    const canEdit = canEditModule('members');

    // Bestätigen/Verwerfen gilt für die ganze Kündigung, also alle offenen Personen eines Akkordeons.
    const groupAction = (label, className, path, cancellations, describe, success) => {
        const button = element('button', {className, text: label, attributes: {type: 'button'}});
        button.addEventListener('click', async () => {
            if (!await confirmAction(`Kündigung ${label.toLowerCase()}`, describe(), label)) return;
            button.disabled = true;
            try {
                const result = await request(`/api/admin/v1/member-cancellations/${path}`, {
                    method: 'POST',
                    body: JSON.stringify({ids: cancellations.map((cancellation) => cancellation.id)}),
                });
                const warning = result.items.find((item) => item.warning)?.warning;
                toast(warning || success, warning ? 'info' : 'success');
                await showMembershipManagement();
            } catch (error) {
                toast(error.message, 'error');
                button.disabled = false;
            }
        });

        return button;
    };
    const groupActions = (cancellations) => {
        const people = cancellations.map((cancellation) => `${cancellation.memberName} (${cancellation.memberNumber}) zum ${formatDateDE(cancellation.exitDate)}`).join(', ');
        const handover = cancellations.flatMap((cancellation) => [
            ...(cancellation.successorName ? [`${cancellation.successorName} übernimmt Zahler-Rolle bzw. Hauptmitgliedschaft von ${cancellation.memberName}.`] : []),
            ...(cancellation.contactRecipientName ? [`${cancellation.contactRecipientName} übernimmt die Kontaktdaten von ${cancellation.memberName}.`] : []),
        ]).join(' ');

        return element('div', {className: 'card-actions', children: [
            groupAction('Bestätigen', 'button', 'confirm', cancellations,
                () => `Austritt für ${people}. ${handover} Die Beiträge der Familie werden neu berechnet und der Haushalt erhält eine Bestätigung per E-Mail.`,
                'Die Kündigung wurde bestätigt.'),
            groupAction('Verwerfen', 'secondary-button', 'reject', cancellations,
                () => `Die Kündigung für ${people} wird als verworfen markiert, z. B. wenn sie zurückgezogen wurde. Die Mitglieder bleiben unverändert, es geht keine E-Mail raus.`,
                'Die Kündigung wurde verworfen.'),
        ]});
    };

    const renderCard = (cancellation) => {
        const [badgeClass, badgeText] = CANCELLATION_STATUS[cancellation.status] || ['', cancellation.status];
        const meta = (label, value) => element('div', {children: [element('dt', {text: label}), element('dd', {text: value})]});

        return element('article', {className: 'management-card membership-admin-card', children: [
            element('header', {children: [
                element('div', {children: [
                    element('strong', {text: cancellation.memberName}),
                    element('small', {text: `${cancellation.memberNumber} · Familie ${cancellation.primaryMemberNumber}`}),
                ]}),
                element('div', {className: 'membership-admin-card-badges', children: [element('span', {className: `status-badge ${badgeClass}`, text: badgeText})]}),
            ]}),
            element('dl', {className: 'membership-meta', children: [
                meta('Austritt zum', formatDateDE(cancellation.exitDate)),
                meta('Eingang', new Date(cancellation.submittedAt).toLocaleString('de-DE')),
                ...(cancellation.successorName ? [meta('Zahler/Hauptmitglied übernimmt', cancellation.successorName)] : []),
                ...(cancellation.contactRecipientName ? [meta('Kontaktdaten übernimmt', cancellation.contactRecipientName)] : []),
                ...(cancellation.decidedAt ? [meta(cancellation.status === 'confirmed' ? 'Bestätigt am' : 'Verworfen am', new Date(cancellation.decidedAt).toLocaleString('de-DE'))] : []),
            ]}),
        ]});
    };

    // Je auslösender Person ein Akkordeon mit allen Mitgliedern, die sie gekündigt hat — auch wenn die
    // Kündigungen nacheinander eingegangen sind. Ohne zugeordnete Person gilt die E-Mail-Adresse.
    const requesterGroups = (items, open) => {
        const groups = new Map();
        items.forEach((cancellation) => {
            const key = cancellation.requestedByMemberNumber || cancellation.requestedByEmail.toLowerCase();
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(cancellation);
        });

        return [...groups.values()].map((group) => {
            const requester = group.find((cancellation) => cancellation.requestedByName) || group[0];
            const title = requester.requestedByName
                ? `${requester.requestedByName} (${requester.requestedByMemberNumber})`
                : requester.requestedByEmail;
            const sorted = [...group].sort((left, right) => left.submittedAt.localeCompare(right.submittedAt));

            return element('details', {className: 'event-helper-archive member-cancellation-group', attributes: open ? {open: 'open'} : {}, children: [
                element('summary', {children: [
                    element('div', {className: 'member-cancellation-group-title', children: [
                        element('strong', {text: title}),
                        element('small', {text: `Gekündigt über ${requester.requestedByEmail} · ${sorted.map((cancellation) => cancellation.memberName).join(', ')}`}),
                    ]}),
                    element('span', {className: `status-badge${open ? ' status-pending' : ''}`, text: `${group.length} ${group.length === 1 ? 'Person' : 'Personen'}`}),
                ]}),
                element('div', {className: 'event-helper-archive-list', children: [
                    element('div', {className: 'card-list', children: sorted.map(renderCard)}),
                    ...(canEdit && open ? [groupActions(sorted)] : []),
                ]}),
            ]});
        });
    };

    const openItems = data.items.filter((cancellation) => cancellation.status === 'open');
    const closedByYear = new Map();
    data.items.filter((cancellation) => cancellation.status !== 'open').forEach((cancellation) => {
        const year = Number(cancellation.exitDate.slice(0, 4));
        if (!closedByYear.has(year)) closedByYear.set(year, []);
        closedByYear.get(year).push(cancellation);
    });
    const archiveSections = [...closedByYear.entries()]
        .sort(([firstYear], [secondYear]) => secondYear - firstYear)
        .map(([year, items]) => element('details', {className: 'event-helper-archive', children: [
            element('summary', {children: [
                element('strong', {text: `Abgeschlossen – Austritt ${year}`}),
                element('span', {className: 'status-badge', text: String(items.length)}),
            ]}),
            element('div', {className: 'event-helper-archive-list', children: requesterGroups(items, false)}),
        ]}));

    workspace.replaceChildren(
        sectionHeading('Kündigungen', 'Über „Meine Mitgliedschaft“ eingegangene Kündigungen prüfen und bestätigen'),
        element('div', {className: 'management-toolbar', children: [element('span', {text: `${openItems.length} offene Kündigungen`})]}),
        element('div', {className: 'event-helper-groups', children: openItems.length ? requesterGroups(openItems, true) : [emptyState('Keine offenen Kündigungen vorhanden.')]}),
        ...(archiveSections.length ? [element('div', {className: 'event-helper-groups membership-archive-groups', children: archiveSections})] : []),
    );
};

const showMembershipDashboard = async () => {
    const stats = await request('/api/admin/v1/membership-dashboard');
    const tile = (label, value) => element('article', {className: 'stat-tile', children: [
        element('strong', {text: String(value)}),
        element('span', {text: label}),
    ]});
    // Trennlinie mit Überschrift zwischen den Kennzahlen-Gruppen. Mitgliedschaften und Beitragssätze
    // zählen nur aktive Mitglieder.
    const section = (title) => element('h3', {className: 'stat-section-heading', text: title});
    const note = (text) => element('p', {className: 'stat-section-note', text});
    const contributionYear = new Date().getFullYear();
    workspace.replaceChildren(
        sectionHeading('Dashboard', 'Kennzahlen der Mitgliederverwaltung auf einen Blick'),
        element('div', {className: 'stat-tile-grid', children: [
            tile('Mitglieder gesamt', stats.totalMembers),
            tile('Offene Mitgliedsanträge', stats.pendingApplications),
            tile('Austritte zum Jahresende', stats.leavingAtYearEnd),
            tile('Austritte aus Vorjahr', stats.leftLastYearEnd),
            tile('Inaktive', stats.inactive),
            tile('Beiträge gesamt pro Jahr', formatEuro(stats.totalContributionCents)),
        ]}),
        section('Beiträge'),
        note(`Mitgliedsbeiträge und Arbeitseinsatz: berechnete Jahresbeträge aller Mitglieder. Einmalgebühren: im Jahr ${contributionYear} berechnete Gebühren (z. B. Beitrittsgebühren).`),
        element('div', {className: 'stat-tile-grid', children: [
            tile('Mitgliedsbeiträge pro Jahr', formatEuro(stats.membershipContributionCents)),
            tile('Arbeitseinsatz pro Jahr', formatEuro(stats.workAssignmentSurchargeCents)),
            tile(`Einmalgebühren ${contributionYear}`, formatEuro(stats.oneTimeChargeCents)),
        ]}),
        section('Mitgliedschaften'),
        element('div', {className: 'stat-tile-grid', children: [
            tile('Zahler', stats.payers),
            tile('Familien', stats.families),
            tile('Einzelmitgliedschaften', stats.individualMemberships),
            tile('21 Jahre und älter', stats.adults),
            tile('Unter 21 Jahre', stats.minors),
        ]}),
        section('Beitragssätze'),
        note(`Zuordnung nach Beitragsalter zum Stichtag 31.12.${contributionYear} — kann daher von den Altersgruppen unter „Mitgliedschaften“ abweichen, die das heutige Alter zählen.`),
        element('div', {className: 'stat-tile-grid', children: stats.contributionRateCounts.length
            ? stats.contributionRateCounts.map((rate) => tile(rate.label, rate.count))
            : [emptyState('Keine Beitragssätze hinterlegt.')]}),
    );
};

// Suchbares Textfeld über ein natives <datalist> statt eines langen <select> mit allen
// Mitgliedern: Der Browser filtert die Vorschlagsliste selbst anhand der Eingabe (Name oder
// Mitgliedsnummer), ein verstecktes Feld hält die tatsächlich gewählte Mitglieds-ID.
const memberSearchField = (label, name, members, currentId, selectedId) => {
    const labelOf = (candidate) => `${candidate.firstName} ${candidate.lastName} (${candidate.memberNumber})`;
    const candidates = members.filter((candidate) => candidate.id !== currentId);
    const idByLabel = new Map(candidates.map((candidate) => [labelOf(candidate), candidate.id]));
    const selected = candidates.find((candidate) => candidate.id === selectedId);

    const listId = `${name}-options`;
    const hidden = element('input', {attributes: {type: 'hidden', name}});
    hidden.value = selectedId || '';
    const search = element('input', {attributes: {
        type: 'text', id: name, list: listId, autocomplete: 'off',
        placeholder: 'Name oder Mitgliedsnummer suchen …',
    }});
    search.value = selected ? labelOf(selected) : '';
    const datalist = element('datalist', {attributes: {id: listId}, children: candidates.map(
        (candidate) => element('option', {attributes: {value: labelOf(candidate)}}),
    )});
    const sync = () => { hidden.value = idByLabel.get(search.value.trim()) || ''; };
    search.addEventListener('input', sync);
    search.addEventListener('change', sync);

    return element('label', {className: 'field', children: [element('span', {text: label}), search, datalist, hidden]});
};

// Alter in vollen Jahren zu einem "YYYY-MM-DD"-Geburtsdatum, bezogen auf heute — gemeinsamer
// Helfer für das Geburtsdatum-Feld im Bearbeitungsformular (`updateBirthDateLabel` unten) und die
// Familienzugehörigkeit/Zahler-Liste.
const ageInYears = (birthDate) => {
    const born = new Date(`${birthDate}T00:00:00`);
    if (Number.isNaN(born.getTime())) return null;
    const today = new Date();
    let age = today.getFullYear() - born.getFullYear();
    const hadBirthdayThisYear = today.getMonth() > born.getMonth()
        || (today.getMonth() === born.getMonth() && today.getDate() >= born.getDate());
    if (!hadBirthdayThisYear) age -= 1;

    return age;
};
const ageLabel = (birthDate) => {
    const age = ageInYears(birthDate);

    return age === null ? '' : `${age} ${age === 1 ? 'Jahr' : 'Jahre'}`;
};
// Echtes Alter plus — nur wenn es davon abweicht — das für den Beitrag maßgebliche Beitragsalter
// (Stichtag 31.12., siehe `contributionAge`), z. B. „20 Jahre, Beitragsalter 2026: 21“.
const ageWithContributionAgeLabel = (birthDate) => {
    const age = ageInYears(birthDate);
    if (age === null) return '';
    const feeAge = contributionAge(birthDate);

    return feeAge === age ? ageLabel(birthDate) : `${ageLabel(birthDate)}, Beitragsalter ${new Date().getFullYear()}: ${feeAge}`;
};
const CONTRIBUTION_AGE_HINT = `Für den Beitrag zählt laut Beitragsordnung das Alter, das im laufenden Jahr erreicht wird (Stichtag 31.12.${new Date().getFullYear()}) – nicht das heutige Alter.`;

const memberOpenButton = (entry, currentId, openOther) => entry.id === currentId
    ? null
    : (() => {
        const button = element('button', {className: 'secondary-button', text: 'Öffnen →', attributes: {type: 'button'}});
        button.addEventListener('click', () => openOther(entry.id));

        return button;
    })();

const memberListItem = (entry, currentId, openOther, extraChildren = [], totalCents = null) => {
    const isCurrent = entry.id === currentId;
    // Bewusst immer denselben Button rendern (nur beim bereits geöffneten Datensatz unsichtbar
    // geschaltet statt weggelassen) — sonst nimmt die Karte per `flex: 1` die dadurch frei
    // werdende Breite ein und die Zeilen enden rechts nicht mehr auf gleicher Höhe.
    const openButton = element('button', {
        className: 'secondary-button',
        text: 'Öffnen →',
        attributes: {type: 'button', ...(isCurrent ? {'aria-hidden': 'true', tabindex: '-1'} : {})},
    });
    if (isCurrent) {
        openButton.disabled = true;
        openButton.style.visibility = 'hidden';
    } else {
        openButton.addEventListener('click', () => openOther(entry.id));
    }

    const exitStatus = memberExitStatus(entry.leftAt);

    return element('li', {children: [
        element('div', {className: `member-list-card${isCurrent ? ' is-current' : ''}${exitStatus ? ` ${exitStatus.className}` : ''}`, children: [
            element('span', {className: 'member-list-card-label', children: [
                element('strong', {text: `${entry.firstName} ${entry.lastName}`}),
                element('small', {className: 'member-list-card-meta', text: `${FAMILY_ROLE_LABELS[entry.familyRole] || entry.familyRole} (${ageWithContributionAgeLabel(entry.birthDate)}) · ${entry.memberNumber}`}),
            ]}),
            ...memberExitBadge(entry.leftAt),
            // Nur bei Zahlern gefüllt (siehe `householdTreeItem`) — deren Gesamtbetrag für den
            // ganzen von ihnen bezahlten Personenkreis. Die Spalte steht leer auch bei allen anderen,
            // damit die Austrittsabzeichen davor in jeder Zeile auf gleicher Höhe stehen.
            element('span', {className: 'member-list-card-total', text: totalCents !== null ? formatEuro(totalCents) : ''}),
        ]}),
        openButton,
        ...extraChildren,
    ]});
};

// Gruppiert die Familienzugehörigkeit nach tatsächlichem Zahler statt als flache Liste: jeder
// Selbstzahler (`payerType === 'self_payer'`) ist eine eigene Wurzel, alle Mitglieder, deren
// Beitrag dieser Zahler trägt (`payerMemberId`), erscheinen darunter eingerückt als seine
// „Kinder“ — so ist auf einen Blick sichtbar, ob ein Haushalt einen oder mehrere Zahler hat (z. B.
// weil ein Familienmitglied Selbstzahler ist, siehe `GetMemberHouseholdQuery`).
const groupHouseholdByPayer = (householdMembers) => {
    const selfPayerIds = new Set(householdMembers.filter((entry) => entry.payerType === 'self_payer').map((entry) => entry.id));
    const groups = [];
    const groupByRootId = new Map();
    householdMembers.forEach((entry) => {
        if (!selfPayerIds.has(entry.id)) return;
        const group = {root: entry, children: []};
        groups.push(group);
        groupByRootId.set(entry.id, group);
    });
    const orphanGroups = [];
    householdMembers.forEach((entry) => {
        if (selfPayerIds.has(entry.id)) return;
        const group = entry.payerMemberId ? groupByRootId.get(entry.payerMemberId) : null;
        if (group) {
            group.children.push(entry);
        } else {
            // Zahler ist nicht Teil dieses Haushalts (oder unvollständige Daten) — eigene Zeile
            // auf oberster Ebene, damit niemand aus der Liste verschwindet.
            orphanGroups.push({root: entry, children: []});
        }
    });

    return [...groups, ...orphanGroups];
};

// Gesamtbetrag des Zahlers: dieselbe Definition wie im „Beiträge gesamt"-Feld der Zahler-Liste
// unten (`payerContent`) — Wurzel plus alle Kinder, je über `contributionPositions` (berücksichtigt
// Austritt/Beitragsbefreiung), damit beide Stellen denselben Betrag zeigen.
const householdPayerTotalCents = (group, year) => [group.root, ...group.children].reduce(
    (sum, entry) => sum + contributionPositions(entry, year).reduce((entrySum, [, cents]) => entrySum + (cents || 0), 0),
    0,
);

const householdTreeItem = (group, currentId, openOther, year) => {
    const childrenList = group.children.length ? [element('ul', {
        className: 'member-household-children',
        children: group.children.map((entry) => memberListItem(entry, currentId, openOther)),
    })] : [];

    return memberListItem(group.root, currentId, openOther, childrenList, householdPayerTotalCents(group, year));
};

// Ist das Austrittsdatum erreicht (heute oder in der Vergangenheit), gilt das Mitglied als
// ausgetreten — unabhängig von „Beitragspflichtig“, das dann seine Bedeutung verliert.
const hasMemberLeft = (leftAt) => !!leftAt && leftAt <= new Date().toISOString().slice(0, 10);

// Austrittsstatus für Familienzugehörigkeit und Dialogkopf: rot, wenn bereits ausgetreten, gelb,
// wenn ein Austrittsdatum in der Zukunft eingetragen ist.
const memberExitStatus = (leftAt) => {
    if (!leftAt) return null;

    return hasMemberLeft(leftAt)
        ? {className: 'is-left', text: `Ausgetreten am ${formatDateDE(leftAt)}`}
        : {className: 'is-leaving', text: `Austritt zum ${formatDateDE(leftAt)}`};
};
const memberExitBadge = (leftAt) => {
    const status = memberExitStatus(leftAt);

    return status ? [element('span', {className: `status-badge member-exit-badge ${status.className}`, text: status.text})] : [];
};

// Grund, warum für ein Mitglied kein Beitrag anfällt (falls zutreffend). Ausgetreten hat
// Vorrang vor Vorstand, da die Vorstandsfunktion nach dem Austritt keine Rolle mehr spielt.
// „Vorstand“ als Hinweis erscheint nur, wenn die Funktion tatsächlich Vorstand ist — wurde bei
// einem „Mitglied“ nur das Häkchen „Beitragspflichtig“ entfernt, steht stattdessen der
// allgemeinere Hinweis „Nicht beitragspflichtig“.
const contributionExemptionReason = (entry) => {
    if (hasMemberLeft(entry.leftAt)) return 'Ausgetreten';
    if (entry.contributionLiable === false) return entry.function === 'board' ? 'Vorstand' : 'Nicht beitragspflichtig';

    return null;
};

// Beitragsjahr, das der Haushalt zeigt: das jüngste berechnete Jahr seiner Mitglieder (nach
// „Beiträge neu berechnen“ für das Folgejahr z. B. 2027), mindestens das laufende Jahr.
const householdContributionYear = (entries) => Math.max(new Date().getFullYear(), ...entries.map((entry) => entry.contributionYear || 0));

// Heute noch Mitglied, aber vor Beginn von `year` ausgetreten (z. B. zum 31.12. des Vorjahres) —
// für `year` fällt kein Beitrag mehr an, gespeichert ist noch der Beitrag des laufenden Jahres.
const leavesBeforeYear = (entry, year) => !!entry.leftAt && !hasMemberLeft(entry.leftAt) && entry.leftAt < `${year}-01-01`;

// Gespeicherter Jahresbeitrag (Kategorie + Arbeitseinsatz-Zuschlag), ohne Befreiungen.
const storedContributionCents = (entry) => (entry.contributionAmountCents || 0) + (entry.workAssignmentSurchargeCents || 0);

// Die einzelnen Beitragssatz-Positionen, aus denen sich der Beitrag eines Mitglieds
// zusammensetzt (laufender Beitrag nach Kategorie + ggf. Arbeitseinsatz-Zuschlag).
// Ausgetretene bzw. Vorstandsmitglieder sind beitragsfrei und werden unabhängig von (ggf.
// noch nicht neu berechneten) gespeicherten Werten sofort mit 0 € und entsprechendem Hinweis
// ausgewiesen. Mit `year` gilt das auch für ein Mitglied, das vor Beginn dieses Beitragsjahres
// austritt (siehe `leavesBeforeYear`).
const contributionPositions = (entry, year = null) => {
    const exemptionReason = contributionExemptionReason(entry)
        ?? (year !== null && leavesBeforeYear(entry, year) ? `Austritt zum ${formatDateDE(entry.leftAt)}` : null);

    return exemptionReason
        ? [[exemptionReason, 0]]
        : [
            ...(entry.contributionCategory
                ? [[CONTRIBUTION_CATEGORY_LABELS[entry.contributionCategory] || entry.contributionCategory, entry.contributionAmountCents]]
                : []),
            ...(entry.workAssignmentSurchargeCents != null ? [['Arbeitseinsatz-Zuschlag', entry.workAssignmentSurchargeCents]] : []),
        ];
};

const formatWorkHours = (minutes) => `${(minutes / 60).toLocaleString('de-DE', {maximumFractionDigits: 2})} Std.`;
// Wie in „Meine Mitgliedschaft“ (`member-self-service.js`): angerechnet werden höchstens die
// benötigten Stunden des Zahler-Strangs, mehr Stunden erhöhen die Gutschrift nicht.
const creditedWorkMinutes = (credit) => Math.min(credit.workedMinutes, credit.liableMemberCount * credit.requiredHoursPerAssignment * 60);

/**
 * Reiter „Arbeitseinsätze“: Gutschrift je Beitragsjahr ganz oben, darunter je Jahr ein Accordion mit
 * den Veranstaltungen bzw. Einsätzen des Zahler-Strangs (Zahler und alle, für die er zahlt), die
 * wiederum aufklappbar ihre Hilfezeiträume zeigen.
 */
const renderMemberWorkAssignments = (years, refund = null) => {
    const currentYear = new Date().getFullYear();
    // Gutschriften lassen sich wie in der SEPA-Übersicht für das laufende und die zwei Vorjahre überweisen.
    const refundButton = (year) => {
        if (!refund || year < currentYear - 2 || year > currentYear) return element('td');
        const button = element('button', {className: 'secondary-button', text: 'Gutschrift…', attributes: {type: 'button'}});
        button.addEventListener('click', () => openWorkAssignmentRefundDialog(refund.payerMemberNumber, year, refund.onExported));

        return element('td', {children: [button]});
    };
    const creditTable = element('div', {className: 'table-scroll-area', children: [element('table', {className: 'data-table', children: [
        element('thead', {children: [element('tr', {children: ['Beitragsjahr', 'Geleistet (Familie)', 'Benötigt', 'Gutschrift', ...(refund ? [''] : [])]
            .map((text) => element('th', {text}))})]}),
        element('tbody', {children: years.map(({year, credit}) => {
            const requiredHours = credit.liableMemberCount * credit.requiredHoursPerAssignment;
            return element('tr', {children: [
                element('td', {children: [element('strong', {text: String(year)})]}),
                element('td', {text: formatWorkHours(credit.workedMinutes)}),
                element('td', {text: credit.liableMemberCount ? `${requiredHours} Std. (${credit.liableMemberCount}× ${credit.requiredHoursPerAssignment} Std.)` : 'Kein Zuschlag'}),
                element('td', {children: [element('strong', {text: credit.liableMemberCount ? formatEuro(credit.creditCents) : '–'})]}),
                ...(refund ? [refundButton(year)] : []),
            ]});
        })}),
    ]})]});

    const participationItem = (participation) => element('details', {className: 'member-work-assignment-event', children: [
        element('summary', {children: [
            element('span', {children: [
                element('strong', {text: participation.eventTitle}),
                element('small', {text: [formatDateDE(participation.eventDate), participation.memberName].filter(Boolean).join(' · ')}),
            ]}),
            element('span', {className: 'status-badge', text: formatWorkHours(participation.minutes)}),
        ]}),
        element('ul', {children: participation.intervals.map((interval) => element('li', {text: `${interval.fromTime} – ${interval.toTime} Uhr`}))}),
    ]});

    const yearSections = years.map(({year, credit, participations}) => element('details', {
        className: 'event-helper-archive member-work-assignment-year',
        attributes: year === currentYear ? {open: 'open'} : {},
        children: [
            element('summary', {children: [
                element('strong', {text: `Beitragsjahr ${year}`}),
                element('span', {className: 'status-badge', text: credit.liableMemberCount
                    ? `${formatWorkHours(creditedWorkMinutes(credit))} angerechnet · ${formatEuro(credit.creditCents)}`
                    : `${formatWorkHours(credit.workedMinutes)} geleistet`}),
            ]}),
            element('div', {className: 'member-work-assignment-events', children: participations.length
                ? participations.map(participationItem)
                : [element('p', {className: 'empty-copy', text: 'In diesem Jahr wurden noch keine Arbeitsstunden erfasst.'})]}),
        ],
    }));

    return [
        element('fieldset', {children: [
            element('legend', {text: 'Gutschrift je Beitragsjahr'}),
            creditTable,
            element('small', {text: 'Wie in „Meine Mitgliedschaft“ zählen die Stunden des ganzen Haushalts (innerhalb der Familie übertragbar); die Gutschrift ist auf den Arbeitseinsatz-Zuschlag des Haushalts begrenzt. Zuschlagspflicht und Betrag richten sich nach dem heutigen Stand, auch für zurückliegende Jahre. Erfasst werden Helferanmeldungen mit Status „Teilgenommen“, die dem Mitglied zugeordnet sind.'}),
        ]}),
        ...yearSections,
    ];
};

const payerListItem = (entry, currentId, openOther, year) => {
    const openButton = memberOpenButton(entry, currentId, openOther);
    const positions = contributionPositions(entry, year);
    const sumCents = positions.reduce((sum, [, cents]) => sum + (cents || 0), 0);
    const leaving = leavesBeforeYear(entry, year);
    const shownYear = leaving ? year : entry.contributionYear;

    return element('li', {className: entry.id === currentId ? 'is-current' : '', children: [
        element('div', {className: 'member-payer-row', children: [
            element('div', {className: 'member-payer-info', children: [
                element('div', {className: 'member-payer-entry-header', children: [
                    element('strong', {text: `${entry.firstName} ${entry.lastName}`}),
                    element('span', {text: ` · ${FAMILY_ROLE_LABELS[entry.familyRole] || entry.familyRole} (${ageWithContributionAgeLabel(entry.birthDate)}) · ${entry.memberNumber}`}),
                ]}),
                element('ul', {className: 'member-payer-positions', children: positions.length
                    ? [
                        ...positions.map(([label, cents]) => element('li', {children: [
                            element('span', {text: shownYear ? `Beitrag ${shownYear}: ${label}` : label}),
                            element('span', {text: ` · ${formatEuro(cents)}`}),
                        ]})),
                        ...(leaving && entry.contributionYear && entry.contributionYear < year ? [element('li', {className: 'field-hint', text:
                            `Beitrag ${entry.contributionYear} bis zum Austritt: ${formatEuro(storedContributionCents(entry))}`})] : []),
                    ]
                    : [element('li', {className: 'empty-copy', text: 'Noch kein Beitrag berechnet.'})]}),
            ]}),
            element('strong', {className: 'member-payer-sum', text: formatEuro(sumCents)}),
        ]}),
        ...(openButton ? [openButton] : []),
    ]});
};

// Für die Zahler-Suche im Dialog wird die vollständige, ungefilterte Mitgliederliste gebraucht
// (unabhängig von einer evtl. aktiven Suche in der Tabelle) — ein Zahler kann für jedes
// Mitglied bezahlen, nicht nur für den eigenen Haushalt. `payerCandidatesCache` hält diese Liste
// (als Promise, damit parallele Öffnungen sich nicht gegenseitig doppelt laden), damit das
// Öffnen eines Datensatzes selbst keinen eigenen "members"-Request mehr braucht: `showMembers`
// befüllt den Cache bereits direkt aus ihrer eigenen (bei leerer Suche ohnehin ungefilterten)
// Listenantwort mit. Erst wenn der Cache noch nie befüllt wurde (z. B. Dialog-Öffnen, bevor der
// Tab „Mitglieder" je geladen wurde), lädt `loadPayerCandidates()` hier selbst nach.
let payerCandidatesCache = null;
const invalidatePayerCandidatesCache = () => { payerCandidatesCache = null; };
const loadPayerCandidates = () => {
    // Bei einem fehlgeschlagenen Request bleibt nichts Kaputtes im Cache stehen — sonst würde
    // ein einmaliger Netzwerkfehler jeden weiteren Dialog-Aufruf bis zum nächsten erfolgreichen
    // Laden der Liste ebenfalls scheitern lassen.
    payerCandidatesCache ??= request('/api/admin/v1/members')
        .then((data) => data.items)
        .catch((error) => { invalidatePayerCandidatesCache(); throw error; });

    return payerCandidatesCache;
};

// Änderungshistorie eines Mitglieds (Reiter „Historie“). Die Feldnamen entsprechen den Eigenschaften
// des `Member`-Models, die Werte kommen als gespeicherter Text (siehe `MemberChangeDetector`).
const MEMBER_CHANGE_KIND_LABELS = {created: 'Angelegt', updated: 'Geändert', deleted: 'Gelöscht', restored: 'Aus Export wiederhergestellt'};
const MEMBER_CHANGE_ACTOR_FALLBACKS = {user: 'Unbekannter Benutzer', member: 'Mitglied', system: 'System'};
// Die auslösende Funktion (siehe `MemberChangeAction`); Folgeänderungen tragen die auslösende Funktion.
const MEMBER_CHANGE_ACTION_LABELS = {
    create_member: 'Mitglied anlegen',
    update_member: 'Mitglied bearbeiten',
    delete_member: 'Mitglied löschen',
    delete_household: 'Familie löschen',
    transfer_payer: 'Zahler übertragen',
    create_mandate: 'Mandat erzeugen',
    add_remark: 'Bemerkung hinzufügen',
    recalculate_contribution: 'Beitrag neu berechnen',
    recalculate_all_contributions: 'Beiträge für alle Mitglieder neu berechnen',
    import_members: 'Mitglieder importieren',
    export_direct_debit: 'SEPA-Lastschrift exportieren',
    export_all_direct_debits: 'SEPA-Sammelexport',
    reset_direct_debit_exports: 'SEPA-Exporte zurücksetzen (Testsystem)',
    confirm_cancellation: 'Kündigung bestätigen',
    release_application: 'Mitgliedsantrag annehmen',
    merge_application: 'Mitgliedsantrag zusammenführen',
    self_service_update_contact: 'Meine Mitgliedschaft: Daten bearbeiten',
    self_service_email_consent: 'Meine Mitgliedschaft: E-Mail-Einwilligung',
    confirm_email_consent: 'E-Mail-Einwilligung bestätigen (Link)',
    sage_gs_import: 'Sage-GS-Import',
    sage_gs_mandate_backfill: 'Sage-GS-Mandate ergänzen',
    exempt_board_families: 'Vorstandsfamilien beitragsfrei stellen',
};
const labelFrom = (labels) => (value) => labels[value] || value;
const formatBoolean = (value) => (value === 'true' ? 'Ja' : 'Nein');
const formatCents = (value) => formatEuro(Number(value));
const MEMBER_HISTORY_FIELDS = {
    memberNumber: ['Mitgliedsnummer'],
    primaryMemberNumber: ['Hauptnummer'],
    salutation: ['Anrede', labelFrom(SALUTATION_LABELS)],
    firstName: ['Vorname'],
    lastName: ['Nachname'],
    birthDate: ['Geburtsdatum', formatDateDE],
    familyRole: ['Familienrolle', labelFrom(FAMILY_ROLE_LABELS)],
    street: ['Straße'],
    postalCode: ['PLZ'],
    city: ['Ort'],
    email: ['E-Mail'],
    phone: ['Telefon'],
    emailConsent: ['E-Mail-Einwilligung', formatBoolean],
    function: ['Funktion', labelFrom(MEMBER_FUNCTION_LABELS)],
    joinedAt: ['Eintrittsdatum', formatDateDE],
    leftAt: ['Austrittsdatum', formatDateDE],
    contributionLiable: ['Beitragspflichtig', formatBoolean],
    payerType: ['Zahler', labelFrom(PAYER_TYPE_LABELS)],
    payerMemberId: ['Zahlendes Mitglied'],
    paymentMethod: ['Zahlart', labelFrom(PAYMENT_METHOD_LABELS)],
    paymentInterval: ['Zahlintervall', labelFrom(PAYMENT_INTERVAL_LABELS)],
    paymentDay: ['Zahlung am', labelFrom(PAYMENT_DAY_LABELS)],
    nextBookingMonth: ['Nächste Buchung (Monat)'],
    nextBookingYear: ['Nächste Buchung (Jahr)'],
    accountHolder: ['Kontoinhaber'],
    iban: ['IBAN'],
    bankName: ['Bank'],
    mandateReference: ['Mandatsreferenz'],
    mandateValidFrom: ['Mandat gültig von', formatDateDE],
    mandateValidUntil: ['Mandat gültig bis', formatDateDE],
    contributionYear: ['Beitragsjahr'],
    contributionCategory: ['Beitragskategorie', labelFrom(CONTRIBUTION_CATEGORY_LABELS)],
    contributionAmountCents: ['Beitrag pro Jahr', formatCents],
    workAssignmentSurchargeCents: ['Arbeitseinsatz-Zuschlag', formatCents],
    oneTimeCharges: ['Einmalige Gebühr'],
};
const memberHistoryValue = (field, value) => {
    if (value === null || value === undefined || value === '') return '–';
    const format = MEMBER_HISTORY_FIELDS[field]?.[1];

    return format ? format(value) : value;
};
const memberHistoryHeading = (entry) => [
    element('strong', {text: new Date(entry.occurredAt).toLocaleString('de-DE')}),
    element('span', {text: ` · ${[
        MEMBER_CHANGE_KIND_LABELS[entry.kind] || entry.kind,
        entry.action ? MEMBER_CHANGE_ACTION_LABELS[entry.action] || entry.action : null,
        entry.actorDisplayName || MEMBER_CHANGE_ACTOR_FALLBACKS[entry.actorType] || entry.actorType,
    ].filter(Boolean).join(' · ')}`}),
    ...(entry.changes.length ? [element('span', {className: 'member-history-count', text: entry.changes.length === 1 ? '1 Feld' : `${entry.changes.length} Felder`})] : []),
];
// Einträge mit geänderten Feldern sind zugeklappte Akkordeons; „Angelegt“/„Gelöscht“ ohne Felder
// haben nichts aufzuklappen und bleiben eine einfache Zeile.
const memberHistoryEntry = (entry) => element('li', {children: entry.changes.length
    ? [element('details', {className: 'member-history-entry', children: [
        element('summary', {children: memberHistoryHeading(entry)}),
        element('ul', {className: 'member-history-changes', children: entry.changes.map((change) => element('li', {children: [
            element('span', {className: 'member-history-field', text: MEMBER_HISTORY_FIELDS[change.field]?.[0] || change.field}),
            element('span', {className: 'member-history-old', text: memberHistoryValue(change.field, change.oldValue)}),
            element('span', {className: 'member-history-arrow', text: '→', attributes: {'aria-label': 'geändert zu'}}),
            element('span', {className: 'member-history-new', text: memberHistoryValue(change.field, change.newValue)}),
        ]}))}),
    ]})]
    : [element('div', {className: 'member-history-heading', children: memberHistoryHeading(entry)})]});
const renderMemberHistory = (entries) => {
    if (!entries.length) return [element('p', {className: 'empty-copy', text: 'Noch keine Änderungen protokolliert.'})];
    const list = element('ul', {className: 'member-remarks member-history', children: entries.map(memberHistoryEntry)});
    const accordions = [...list.querySelectorAll('details')];
    if (!accordions.length) return [list];

    const toggleAll = element('button', {className: 'text-button', attributes: {type: 'button'}});
    // Der Button zeigt immer die nächste Aktion: Erst wenn alle offen sind, „Alle zuklappen“ — auch
    // wenn einzelne Einträge von Hand auf- oder zugeklappt wurden.
    const allOpen = () => accordions.every((details) => details.open);
    const updateToggle = () => {
        toggleAll.textContent = allOpen() ? 'Alle zuklappen' : 'Alle aufklappen';
        toggleAll.setAttribute('aria-expanded', String(allOpen()));
    };
    toggleAll.addEventListener('click', () => {
        const open = !allOpen();
        accordions.forEach((details) => { details.open = open; });
        updateToggle();
    });
    accordions.forEach((details) => details.addEventListener('toggle', updateToggle));
    updateToggle();

    return [element('div', {className: 'member-history-toolbar', children: [toggleAll]}), list];
};

const PAYER_TRANSFER_FIELDS = [
    ['accountHolder', 'Kontoinhaber'],
    ['iban', 'IBAN'],
    ['bankName', 'Bank'],
    ['mandateReference', 'Mandatsreferenz'],
    ['mandateValidFrom', 'Mandat gültig von', formatDateDE],
    ['mandateValidUntil', 'Mandat gültig bis', formatDateDE],
    ['paymentMethod', 'Zahlart', (value) => PAYMENT_METHOD_LABELS[value] || value],
    ['paymentInterval', 'Zahlintervall', (value) => PAYMENT_INTERVAL_LABELS[value] || value],
    ['paymentDay', 'Zahlung am', (value) => PAYMENT_DAY_LABELS[value] || value],
    ['nextBooking', 'Nächste Buchung'],
];
const payerTransferValue = (member, [key, , format]) => {
    if (key === 'nextBooking') {
        return member.nextBookingMonth && member.nextBookingYear ? `${String(member.nextBookingMonth).padStart(2, '0')}/${member.nextBookingYear}` : '–';
    }
    const value = member[key];
    if (value === null || value === undefined || value === '') return '–';

    return format ? format(value) : value;
};

// Ob beim Löschen ein Nachfolger nötig ist: jemand zahlt über dieses Mitglied, oder es ist
// Hauptmitglied einer Familie mit weiteren Personen (siehe `DeleteMemberUseCase`).
const payerTransferRequired = (member, household) => {
    const others = household.householdMembers.filter((other) => other.id !== member.id);
    const isHead = member.memberNumber === member.primaryMemberNumber;

    return others.some((other) => other.payerMemberId === member.id) || (isHead && others.length > 0);
};

const hasContactInfo = (person) => Boolean(person.email || person.phone);

// Nach dem Löschen wäre niemand aus der Familie mehr per E-Mail oder Telefon erreichbar.
const contactTransferNeeded = (member, others) => hasContactInfo(member) && others.length > 0 && !others.some(hasContactInfo);

const contactSummary = (person) => [person.email, person.phone].filter(Boolean).join(' · ');

// Fragt beim Löschen, wer aus der Familie E-Mail und Telefon übernimmt (siehe `contactTransferNeeded`).
// Liefert die ID des Empfängers, '' für „nicht übertragen“ oder null bei Abbruch.
const openContactTransferDialog = (member, others) => new Promise((resolve) => {
    const candidates = [...others].sort((left, right) =>
        Number(hasMemberLeft(left.leftAt)) - Number(hasMemberLeft(right.leftAt)) || left.birthDate.localeCompare(right.birthDate));
    let choice = candidates[0].id;
    let result = null;
    const dialog = element('dialog', {className: 'confirm-dialog member-match-dialog'});
    dialog.addEventListener('close', () => {
        resolve(result);
        dialog.remove();
    });
    const option = (value, label, detail) => {
        const radio = element('input', {attributes: {type: 'radio', name: `contact-recipient-${member.id}`, value}});
        radio.checked = value === choice;
        radio.addEventListener('change', () => { choice = value; });

        return element('li', {children: [element('label', {className: 'check-field', children: [
            radio,
            element('span', {children: [element('strong', {text: label}), ...(detail ? [element('span', {text: ` · ${detail}`})] : [])]}),
        ]})]});
    };
    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    cancel.addEventListener('click', () => dialog.close());
    const submit = element('button', {className: 'button danger-button', text: 'Weiter', attributes: {type: 'button'}});
    submit.addEventListener('click', () => {
        result = choice;
        dialog.close();
    });
    dialog.append(element('div', {className: 'confirm-dialog-content', children: [
        element('p', {className: 'eyebrow', text: 'Mitglied löschen'}),
        element('h2', {text: 'Kontaktdaten übertragen?'}),
        element('p', {text: `Nach dem Löschen von ${member.firstName} ${member.lastName} hat niemand in der Familie mehr eine E-Mail-Adresse oder Telefonnummer. Wer soll die Kontaktdaten (${contactSummary(member)}) übernehmen?`}),
        element('ul', {className: 'member-match-missing', children: [
            ...candidates.map((candidate) => option(
                candidate.id,
                `${candidate.memberNumber} ${candidate.firstName} ${candidate.lastName}`,
                `${FAMILY_ROLE_LABELS[candidate.familyRole] || candidate.familyRole} · ${ageLabel(candidate.birthDate)}${hasMemberLeft(candidate.leftAt) ? ' · ausgetreten' : ''}`,
            )),
            option('', 'Nicht übertragen', 'die Familie ist danach nicht mehr erreichbar'),
        ]}),
        element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
    ]}));
    document.body.append(dialog);
    dialog.showModal();
});

// Zahler (und ggf. Hauptmitglied) auf ein anderes, noch aktives Mitglied der Familie übertragen —
// beim Löschen (`mode: 'delete'`) oder als eigene Aktion (`mode: 'transfer'`). Ähnlich dem Abgleich
// beim Mitgliedsantrag zeigt eine Tabelle, welche Zahlungsdaten der Nachfolger danach hat; zahlt er
// bereits selbst, kann er seine eigenen behalten. Liefert true, wenn übertragen (und ggf. gelöscht)
// wurde.
const openPayerTransferDialog = (member, household, mode) => new Promise((resolve) => {
    const deleting = mode === 'delete';
    const isPayer = member.payerType === 'self_payer';
    const isHead = member.memberNumber === member.primaryMemberNumber;
    const others = household.householdMembers.filter((other) => other.id !== member.id);
    const dependents = others.filter((other) => other.payerMemberId === member.id);
    const candidates = others
        .filter((other) => !hasMemberLeft(other.leftAt))
        .sort((left, right) => left.birthDate.localeCompare(right.birthDate));
    const memberLabel = (person) => `${person.firstName} ${person.lastName} (${person.memberNumber})`;

    const dialog = element('dialog', {className: 'confirm-dialog member-match-dialog'});
    let done = false;
    dialog.addEventListener('close', () => {
        resolve(done);
        dialog.remove();
    });
    const cancel = element('button', {className: 'secondary-button', text: candidates.length ? 'Abbrechen' : 'Schließen', attributes: {type: 'button'}});
    cancel.addEventListener('click', () => dialog.close());

    const intro = [
        ...(isPayer ? [element('p', {text: dependents.length
            ? `${memberLabel(member)} zahlt den Beitrag für ${dependents.map((other) => `${other.firstName} ${other.lastName}`).join(', ')}. Wähle, wer aus der Familie künftig zahlt — Bankverbindung, SEPA-Mandat und Lastschrift-Historie gehen auf diese Person über.`
            : `Wähle, wer aus der Familie künftig zahlt — Bankverbindung, SEPA-Mandat und Lastschrift-Historie von ${memberLabel(member)} gehen auf diese Person über.`})] : []),
        ...(isHead && others.length ? [element('p', {text: `${memberLabel(member)} ist Hauptmitglied der Familie ${member.primaryMemberNumber}.`})] : []),
    ];

    if (!candidates.length) {
        dialog.append(element('div', {className: 'confirm-dialog-content', children: [
            element('p', {className: 'eyebrow', text: deleting ? 'Mitglied löschen' : 'Zahler übertragen'}),
            element('h2', {text: 'Kein Nachfolger in der Familie'}),
            ...intro,
            element('p', {className: 'failure-message', text: 'Es gibt kein aktives Familienmitglied, das übernehmen könnte. Bitte zuerst bei den betroffenen Mitgliedern Zahler bzw. Hauptnummer von Hand ändern.'}),
            element('div', {className: 'confirm-dialog-actions', children: [cancel]}),
        ]}));
        document.body.append(dialog);
        dialog.showModal();
        return;
    }

    let successor = candidates.find((candidate) => !hasMemberLeft(candidate.leftAt) && ageInYears(candidate.birthDate) >= 18) || candidates[0];
    let keepOwn = false;
    const transferHead = element('input', {attributes: {type: 'checkbox'}});
    transferHead.checked = true;

    const candidateList = element('ul', {className: 'member-match-missing', children: candidates.map((candidate) => {
        const radio = element('input', {attributes: {type: 'radio', name: `payer-successor-${member.id}`, value: candidate.id}});
        radio.checked = candidate.id === successor.id;
        radio.addEventListener('change', () => {
            successor = candidate;
            keepOwn = false;
            refresh();
        });
        const payment = candidate.payerType === 'self_payer'
            ? 'zahlt selbst'
            : `zahlt über ${candidate.payerMemberId === member.id ? memberLabel(member) : (candidate.payerDisplayName || 'ein anderes Mitglied')}`;

        return element('li', {children: [element('label', {className: 'check-field', children: [
            radio,
            element('span', {children: [
                element('strong', {text: `${candidate.memberNumber} ${candidate.firstName} ${candidate.lastName}`}),
                element('span', {text: ` · ${FAMILY_ROLE_LABELS[candidate.familyRole] || candidate.familyRole} · ${ageLabel(candidate.birthDate)} · ${payment}`}),
            ]}),
        ]})]});
    })});

    const paymentSection = element('section', {className: 'member-match-person'});
    const headSection = element('section', {className: 'member-match-person'});
    // Beim Hauptmitglied gehen E-Mail und Telefon immer an den Nachfolger; sonst nur auf Wunsch, wenn
    // die übrige Familie ohne Kontaktdaten dastünde.
    const contactAutomatic = deleting && isHead && others.length > 0 && hasContactInfo(member);
    const contactOptional = deleting && !contactAutomatic && contactTransferNeeded(member, others);
    const transferContact = element('input', {attributes: {type: 'checkbox'}});
    transferContact.checked = true;
    const contactSection = element('section', {className: 'member-match-person'});
    const refresh = () => {
        if (isPayer) {
            const successorPaysHimself = successor.payerType === 'self_payer';
            if (!successorPaysHimself) keepOwn = false;
            const choice = (label, value) => {
                const button = element('button', {className: 'member-match-choice', text: label, attributes: {type: 'button', 'aria-pressed': String(keepOwn === value)}});
                button.addEventListener('click', () => {
                    keepOwn = value;
                    refresh();
                });

                return button;
            };
            const result = keepOwn ? successor : member;
            paymentSection.replaceChildren(
                element('h3', {text: `Zahlungsdaten von ${successor.firstName} ${successor.lastName} danach`}),
                ...(successorPaysHimself ? [element('div', {className: 'member-match-choices', attributes: {role: 'group', 'aria-label': 'Zahlungsdaten'}, children: [
                    choice(`Von ${member.firstName} ${member.lastName} übernehmen`, false),
                    choice('Eigene beibehalten', true),
                ]})] : []),
                element('table', {className: 'data-table member-match-table', children: [
                    element('thead', {children: [element('tr', {children: ['Feld', `Bisher ${member.firstName}`, `Bisher ${successor.firstName}`, 'Ergebnis'].map((label) => element('th', {text: label}))})]}),
                    element('tbody', {children: PAYER_TRANSFER_FIELDS.map((field) => element('tr', {children: [
                        element('th', {text: field[1], attributes: {scope: 'row'}}),
                        element('td', {text: payerTransferValue(member, field)}),
                        element('td', {text: successorPaysHimself ? payerTransferValue(successor, field) : '– (zahlt nicht selbst)'}),
                        element('td', {className: 'member-match-result', text: payerTransferValue(result, field)}),
                    ]}))}),
                ]}),
                element('p', {className: 'field-hint', text: keepOwn
                    ? 'Die Lastschrift-Historie geht trotzdem mit über, damit eine doppelte Abbuchung im selben Beitragsjahr erkannt wird.'
                    : 'Das SEPA-Mandat bleibt gültig, da es am Konto und Kontoinhaber hängt — der Kontoinhaber bleibt daher unverändert.'}),
            );
        }
        if (contactAutomatic || contactOptional) {
            const text = `E-Mail und Telefon von ${member.firstName} ${member.lastName} (${contactSummary(member)}) gehen auf ${successor.firstName} ${successor.lastName} über — nur in Felder, die dort noch leer sind.`;
            contactSection.replaceChildren(
                element('h3', {text: 'Kontaktdaten'}),
                contactAutomatic
                    ? element('p', {text})
                    : element('label', {className: 'check-field', children: [transferContact, element('span', {text: `Sonst ist niemand in der Familie mehr erreichbar. ${text}`})]}),
            );
        }
        if (isHead && others.length) {
            headSection.replaceChildren(
                element('h3', {text: 'Hauptmitglied'}),
                deleting
                    ? element('p', {text: `${successor.firstName} ${successor.lastName} wird neues Hauptmitglied; alle Familienmitglieder erhalten die Hauptnummer ${successor.memberNumber}.`})
                    : element('label', {className: 'check-field', children: [
                        transferHead,
                        element('span', {text: `${successor.firstName} ${successor.lastName} wird auch Hauptmitglied (Hauptnummer der Familie wird ${successor.memberNumber})`}),
                    ]}),
            );
        }
    };
    refresh();

    const submit = element('button', {
        className: deleting ? 'button danger-button' : 'button',
        text: deleting ? 'Übertragen und löschen' : 'Zahler übertragen',
        attributes: {type: 'button'},
    });
    submit.addEventListener('click', async () => {
        const confirmed = await confirmAction(
            deleting ? 'Mitglied löschen' : 'Zahler übertragen',
            deleting
                ? `„${member.firstName} ${member.lastName}“ (${member.memberNumber}) wird endgültig gelöscht, ${successor.firstName} ${successor.lastName} übernimmt. Die Beiträge der Familie werden neu berechnet. Das kann nicht rückgängig gemacht werden.`
                : `${successor.firstName} ${successor.lastName} übernimmt von ${member.firstName} ${member.lastName}. Die Beiträge der Familie werden neu berechnet.`,
            deleting ? 'Löschen' : 'Übertragen',
        );
        if (!confirmed) return;
        submit.disabled = true;
        try {
            if (deleting) {
                const contactRecipient = contactAutomatic || (contactOptional && transferContact.checked) ? {contactRecipientMemberId: successor.id} : {};
                if (!(await deleteMemberWithOptionalPin(member.id, {successorMemberId: successor.id, keepSuccessorPaymentDetails: keepOwn, ...contactRecipient}))) {
                    submit.disabled = false;
                    return;
                }
                toast(`Das Mitglied wurde gelöscht, ${successor.firstName} ${successor.lastName} hat übernommen.`);
            } else {
                await request(`/api/admin/v1/members/${member.id}/payer-transfer`, {method: 'POST', body: JSON.stringify({
                    successorMemberId: successor.id,
                    keepSuccessorPaymentDetails: keepOwn,
                    transferPrimaryMembership: isHead && transferHead.checked,
                })});
                toast(`${successor.firstName} ${successor.lastName} ist jetzt Zahler.`);
            }
            done = true;
            dialog.close();
        } catch (error) {
            toast(error.message, 'error');
            submit.disabled = false;
        }
    });

    dialog.append(element('div', {className: 'confirm-dialog-content', children: [
        element('p', {className: 'eyebrow', text: deleting ? 'Mitglied löschen' : 'Zahler übertragen'}),
        element('h2', {text: deleting ? `${member.firstName} ${member.lastName} löschen — wer übernimmt?` : 'Wer übernimmt?'}),
        ...intro,
        element('section', {className: 'member-match-person', children: [element('h3', {text: 'Nachfolger aus der Familie'}), candidateList]}),
        ...(isPayer ? [paymentSection] : []),
        ...(isHead && others.length ? [headSection] : []),
        ...(contactAutomatic || contactOptional ? [contactSection] : []),
        element('p', {className: 'field-hint', text: 'Ausgetretene Familienmitglieder können nicht übernehmen. Danach werden die Beiträge der ganzen Familie neu berechnet.'}),
        element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
    ]}));
    document.body.append(dialog);
    dialog.showModal();
});

// Platzhalter in Größe des Mitglieder-Dialogs, der sofort aufgeht, solange die Daten noch laden.
// Schließt der Nutzer ihn vorher, wird der eigentliche Dialog nicht mehr geöffnet. Spinner und
// Hinweis erscheinen erst nach einer kurzen Verzögerung, damit schnelle Ladevorgänge nicht flackern.
const MEMBER_LOADING_HINT_DELAY_MS = 500;
const openMemberLoadingDialog = () => {
    const dialog = element('dialog', {className: 'activity-dialog member-dialog', attributes: {'aria-busy': 'true'}});
    const close = element('button', {className: 'event-help-close', text: '×', attributes: {type: 'button', 'aria-label': 'Dialog schließen'}});
    const status = element('div', {className: 'member-dialog-loading', attributes: {role: 'status', 'aria-live': 'polite'}});
    const hintTimer = window.setTimeout(() => {
        status.replaceChildren(
            element('span', {className: 'navigation-loader-spinner', attributes: {'aria-hidden': 'true'}}),
            element('span', {text: 'Mitgliedsdaten werden geladen …'}),
        );
    }, MEMBER_LOADING_HINT_DELAY_MS);
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        window.clearTimeout(hintTimer);
        dialog.remove();
    });
    dialog.append(close, status);
    document.body.append(dialog);
    dialog.showModal();

    return dialog;
};

// Der eigentliche Dialog öffnet sich vor dem Schließen des Platzhalters, damit dazwischen kein
// leerer Hintergrund aufblitzt; bei Fehlern verschwindet der Platzhalter ebenfalls.
const withMemberLoadingDialog = async (load) => {
    const loading = openMemberLoadingDialog();
    try {
        await load(loading);
    } finally {
        loading.close();
    }
};

// Die Mitgliedertabelle kennt nur die Listenangaben; vollständige Daten und Familie kommen beim
// Öffnen in einer gemeinsamen Anfrage nach (auf Prod kostet jede Anfrage einen eigenen PHP-Prozess).
const openMemberById = (id, onSaved) => withMemberLoadingDialog(async (loading) => {
    // await new Promise((resolve) => { window.setTimeout(resolve, 2000); }); // TODO entfernen: simulierte Ladezeit
    const {member, household} = await request(`/api/admin/v1/members/${id}/details`);
    if (!loading.open) return;
    await openMemberDialog(member, onSaved, household, loading);
});

const openMemberDialog = async (member, onSaved, loadedHousehold = undefined, loading = null) => {
    // Die Haushaltsdaten sind serverseitig bereits auf die Hauptnummer dieses einen Mitglieds
    // beschränkt (`GetMemberHouseholdQuery`), laden also ohnehin nur die eigene Familie.
    let [household, payerCandidates] = await Promise.all([
        loadedHousehold !== undefined ? loadedHousehold
            : (member ? request(`/api/admin/v1/members/${member.id}/household`) : Promise.resolve(null)),
        loadPayerCandidates(),
    ]);
    if (loading && !loading.open) return;
    const dialog = element('dialog', {className: 'activity-dialog member-dialog'});
    const suffix = member?.id || 'new';
    const openOther = async (id) => {
        if (!(await confirmLeave())) return;
        dialog.close();
        await openMemberById(id, onSaved);
    };

    const salutation = selectField('Anrede', `member-salutation-${suffix}`, Object.entries(SALUTATION_LABELS), member?.salutation || 'mr');
    const lastName = field('Name', `member-last-name-${suffix}`, member?.lastName || '');
    const firstName = field('Vorname', `member-first-name-${suffix}`, member?.firstName || '');
    const birthDate = field('Geburtsdatum', `member-birth-date-${suffix}`, member?.birthDate || '', 'date');
    const birthDateLabel = birthDate.querySelector('span');
    const birthDateInput = birthDate.querySelector('input');
    const updateBirthDateLabel = () => {
        const age = birthDateInput.value ? ageInYears(birthDateInput.value) : null;
        birthDateLabel.textContent = age === null ? 'Geburtsdatum' : `Geburtsdatum (${ageLabel(birthDateInput.value)} · Beitragsalter ${new Date().getFullYear()}: ${contributionAge(birthDateInput.value)})`;
    };
    birthDateInput.addEventListener('input', updateBirthDateLabel);
    updateBirthDateLabel();
    const street = field('Straße', `member-street-${suffix}`, member?.street || '');
    const postalCode = field('PLZ', `member-postal-code-${suffix}`, member?.postalCode || '');
    const city = field('Ort', `member-city-${suffix}`, member?.city || '');
    const email = field('E-Mail', `member-email-${suffix}`, member?.email || '', 'email');
    const phone = field('Telefon', `member-phone-${suffix}`, member?.phone || '');

    const memberNumberField = member
        ? (() => {
            const readonlyField = field('Mitgliedsnummer', `member-number-${suffix}`, member.memberNumber);
            readonlyField.querySelector('input').readOnly = true;

            return readonlyField;
        })()
        : element('p', {className: 'empty-copy', text: 'Die Mitgliedsnummer wird automatisch vergeben.'});
    const primaryMemberNumber = field('Hauptnummer', `member-primary-number-${suffix}`, member?.primaryMemberNumber || '');
    const familyRole = selectField('Familienzugehörigkeit', `member-family-role-${suffix}`, Object.entries(FAMILY_ROLE_LABELS), member?.familyRole || 'none');

    const joinedAt = field('Eintrittsdatum', `member-joined-at-${suffix}`, member?.joinedAt || new Date().toISOString().slice(0, 10), 'date');
    const leftAt = field('Austrittsdatum (optional)', `member-left-at-${suffix}`, member?.leftAt || '', 'date');
    // Kündigungen gelten üblicherweise zum Jahresende — ein Klick setzt den 31.12. des laufenden Jahres.
    const leftAtInput = leftAt.querySelector('input');
    const leftAtYearEnd = element('button', {
        className: 'secondary-button member-left-at-year-end',
        text: 'Austritt',
        attributes: {type: 'button', title: 'Austritt zum Jahresende eintragen'},
    });
    leftAtYearEnd.addEventListener('click', () => {
        leftAtInput.value = `${new Date().getFullYear()}-12-31`;
        leftAtInput.dispatchEvent(new Event('input', {bubbles: true}));
        leftAtInput.dispatchEvent(new Event('change', {bubbles: true}));
    });
    const leftAtControl = element('span', {className: 'member-left-at-control'});
    leftAtInput.before(leftAtControl);
    leftAtControl.append(leftAtInput, leftAtYearEnd);
    const memberFunction = selectField('Funktion', `member-function-${suffix}`, Object.entries(MEMBER_FUNCTION_LABELS), member?.function || 'member');

    const accountHolder = field('Kontoinhaber', `member-account-holder-${suffix}`, member?.accountHolder || '');
    const iban = field('IBAN', `member-iban-${suffix}`, member?.iban || '');
    const bankName = field('Bank (optional)', `member-bank-name-${suffix}`, member?.bankName || '');
    const mandateReference = field('Mandatsreferenz', `member-mandate-reference-${suffix}`, member?.mandateReference || '');
    const mandateValidFrom = field('Mandat gültig von', `member-mandate-valid-from-${suffix}`, member?.mandateValidFrom || '', 'date');
    const mandateValidUntil = field('Mandat gültig bis', `member-mandate-valid-until-${suffix}`, member?.mandateValidUntil || '', 'date');
    // Neue SEPA-Selbstzahler bekommen das Mandat schon bei der Anlage; der Button ist für Mitglieder,
    // die erst später auf SEPA umgestellt werden (Referenz „WV-<Mitgliedsnummer>-00001“, Datum =
    // Eintrittsdatum, siehe `Member::withFirstMandate()`).
    const createMandateButton = member && canEditModule('members')
        ? element('button', {className: 'secondary-button', text: 'Mandat erzeugen', attributes: {type: 'button'}})
        : null;

    const paymentMethod = selectField('Zahlart', `member-payment-method-${suffix}`, Object.entries(PAYMENT_METHOD_LABELS), member?.paymentMethod || 'sepa_direct_debit');
    const paymentMethodSelect = paymentMethod.querySelector('select');
    const paymentInterval = selectField('Zahlintervall', `member-payment-interval-${suffix}`, Object.entries(PAYMENT_INTERVAL_LABELS).filter(([value]) => value !== 'once'), member?.paymentInterval || 'yearly');
    const paymentDay = radioGroup(`member-payment-day-${suffix}`, 'Zahlung am', Object.entries(PAYMENT_DAY_LABELS), member?.paymentDay || 'first');
    const payerType = selectField('Zahler', `member-payer-type-${suffix}`, Object.entries(PAYER_TYPE_LABELS), member?.payerType || 'self_payer');
    const payerMember = memberSearchField('Zahlendes Mitglied', `member-payer-id-${suffix}`, payerCandidates, member?.id, member?.payerMemberId || '');
    const payerMemberSelect = payerMember.querySelector('input[type="hidden"]');
    const togglePayerMember = () => { payerMember.hidden = payerTypeSelect.value !== 'other_member'; };
    const payerTypeSelect = payerType.querySelector('select');
    payerTypeSelect.addEventListener('change', togglePayerMember);
    togglePayerMember();

    // Leere Option nur für Mitglieder mit abweichendem Zahler — die haben keine eigene Buchung.
    const nextBookingMonth = selectField('Nächste Buchung (Monat)', `member-next-booking-month-${suffix}`, [['', '–'], ...Array.from({length: 12}, (_, index) => [String(index + 1), String(index + 1).padStart(2, '0')])], member ? String(member.nextBookingMonth ?? '') : '3');
    const nextBookingYear = field('Nächste Buchung (Jahr)', `member-next-booking-year-${suffix}`, member ? String(member.nextBookingYear ?? '') : String(new Date().getFullYear() + 1), 'number');
    const nextBookingMonthSelect = nextBookingMonth.querySelector('select');
    const nextBookingYearInput = nextBookingYear.querySelector('input');

    // Vorstandsmitglieder sind laut Satzung beitragsfrei: Ist das Mitglied nicht
    // beitragspflichtig, werden Konto-, Bank- und Zahlungsdaten gesperrt (bleiben aber
    // gespeichert) und der Beitrag wird bei der nächsten Berechnung mit 0 € geführt. Ist das
    // Austrittsdatum bereits erreicht, ist „Beitragspflichtig“ ohnehin bedeutungslos — die
    // Checkbox wird dann gesperrt (Wert bleibt erhalten) und dieselben Felder gesperrt.
    const contributionLiable = element('input', {attributes: {type: 'checkbox'}});
    contributionLiable.checked = member ? member.contributionLiable !== false : true;
    // Zahlungsdaten hängen nur an „Beitragspflichtig“; Kontodaten zusätzlich daran, dass
    // überhaupt SEPA-Lastschrift als Zahlart gewählt ist — nur dafür existiert ein Mandat.
    // Zahlt ein anderes Mitglied, gibt es weder eine eigene Zahlart noch eine eigene nächste
    // Buchung oder Kontodaten: Zahlart „Keine Angabe“, übrige Felder geleert, alles gesperrt
    // (serverseitig ebenso, siehe `MemberModelFactory`). Zahlintervall und „Zahlung am“ richten
    // sich dann nach dem Zahler und werden nur gesperrt.
    const paymentRestrictedFields = [payerType];
    const bookingFields = [nextBookingMonth, nextBookingYear];
    const accountRestrictedFields = [accountHolder, iban, bankName, mandateReference, mandateValidFrom, mandateValidUntil];
    const applyContributionLiableState = (payerTypeChanged = false) => {
        const left = hasMemberLeft(leftAt.querySelector('input').value);
        contributionLiable.disabled = left;
        const liable = contributionLiable.checked && !left;
        const paidByOtherMember = payerTypeSelect.value === 'other_member';
        if (paidByOtherMember) {
            paymentMethodSelect.value = 'not_specified';
            [...bookingFields, ...accountRestrictedFields].forEach((wrapper) => {
                const control = wrapper.querySelector('input, select');
                if (control) control.value = '';
            });
        } else {
            if (paymentMethodSelect.value === 'not_specified' && payerTypeChanged) paymentMethodSelect.value = 'sepa_direct_debit';
            if (!nextBookingMonthSelect.value) nextBookingMonthSelect.value = '3';
            if (!nextBookingYearInput.value) nextBookingYearInput.value = String(new Date().getFullYear() + 1);
        }
        paymentRestrictedFields.forEach((wrapper) => {
            const control = wrapper.querySelector('input, select');
            if (control) control.disabled = !liable;
        });
        paymentMethodSelect.disabled = !liable || paidByOtherMember;
        paymentInterval.querySelector('select').disabled = !liable || paidByOtherMember;
        bookingFields.forEach((wrapper) => {
            const control = wrapper.querySelector('input, select');
            if (control) control.disabled = !liable || paidByOtherMember;
        });
        accountRestrictedFields.forEach((wrapper) => {
            const control = wrapper.querySelector('input, select');
            if (control) control.disabled = !liable || paidByOtherMember || paymentMethodSelect.value !== 'sepa_direct_debit';
        });
        paymentDay.querySelectorAll('input').forEach((input) => { input.disabled = !liable || paidByOtherMember; });
        const payerSearchInput = payerMember.querySelector('input[type="text"]');
        if (payerSearchInput) payerSearchInput.disabled = !liable;
        if (createMandateButton) {
            createMandateButton.hidden = paidByOtherMember
                || paymentMethodSelect.value !== 'sepa_direct_debit'
                || mandateReference.querySelector('input').value.trim() !== '';
        }
    };
    contributionLiable.addEventListener('change', () => applyContributionLiableState());
    leftAt.querySelector('input').addEventListener('input', () => applyContributionLiableState());
    paymentMethodSelect.addEventListener('change', () => applyContributionLiableState());
    payerTypeSelect.addEventListener('change', () => applyContributionLiableState(true));
    mandateReference.querySelector('input').addEventListener('input', () => applyContributionLiableState());
    applyContributionLiableState();
    if (createMandateButton) {
        createMandateButton.addEventListener('click', async () => {
            // Der Server erzeugt das Mandat aus dem gespeicherten Datensatz — eine gerade
            // eingetragene IBAN, Zahlart oder ein Zahlerwechsel müssen daher vorher gespeichert sein.
            if (!reportFormValidity()) return;
            createMandateButton.disabled = true;
            try {
                if (JSON.stringify(buildPayload()) !== JSON.stringify(savedState)) {
                    member = await persistMember();
                    markSaved();
                    if (member.contributionWarning) toast(member.contributionWarning, 'info');
                    await onSaved();
                }
                // Speichert serverseitig direkt am Mitglied; Formularfelder und Version werden
                // nachgezogen, damit ein späteres „Speichern“ das Mandat nicht wieder leert.
                const updated = await request(`/api/admin/v1/members/${member.id}/mandate`, {method: 'POST'});
                member = {...member, version: updated.version, mandateReference: updated.mandateReference, mandateValidFrom: updated.mandateValidFrom};
                mandateReference.querySelector('input').value = updated.mandateReference || '';
                mandateValidFrom.querySelector('input').value = updated.mandateValidFrom || '';
                applyContributionLiableState();
                savedState = {...savedState, mandateReference: updated.mandateReference || null, mandateValidFrom: updated.mandateValidFrom || null};
                toast('Das SEPA-Mandat wurde erzeugt.');
            } catch (error) {
                message.textContent = error.message;
                toast(error.message, 'error');
            } finally {
                createMandateButton.disabled = false;
            }
        });
    }

    // Vorstandsmitglieder sind laut Satzung beitragsfrei: Beim Umstellen der Funktion auf
    // „Vorstand“ wird „Beitragspflichtig“ direkt im Formular deaktiviert, beim Umstellen weg
    // von „Vorstand“ wieder aktiviert — maßgeblich (auch ohne JavaScript bzw. bei einem
    // direkten API-Aufruf) ist aber der serverseitige Automatismus in `UpdateMemberUseCase`,
    // der beim Speichern denselben Wechsel erkennt, den Haken entsprechend setzt und danach den
    // Beitrag für das Mitglied und seinen ganzen Haushalt automatisch neu berechnet.
    const memberFunctionSelect = memberFunction.querySelector('select');
    memberFunctionSelect.addEventListener('change', () => {
        contributionLiable.checked = memberFunctionSelect.value !== 'board';
        applyContributionLiableState();
    });

    const message = formMessage();
    const submit = element('button', {className: 'button', text: member ? 'Änderungen speichern' : 'Mitglied anlegen', attributes: {type: 'submit'}});
    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const close = element('button', {className: 'event-help-close', text: '×', attributes: {type: 'button', 'aria-label': 'Dialog schließen'}});
    const deleteButton = member && canEditModule('members')
        ? element('button', {className: 'secondary-button danger-button', text: 'Mitglied löschen', attributes: {type: 'button'}})
        : null;
    if (deleteButton) {
        deleteButton.addEventListener('click', async () => {
            // Zahler bzw. Hauptmitglied: erst einen Nachfolger wählen, der übernimmt — Löschen
            // und Übertragung erfolgen dann gemeinsam (siehe `openPayerTransferDialog`).
            try {
                household = await request(`/api/admin/v1/members/${member.id}/household`);
            } catch (error) {
                toast(error.message, 'error');
                return;
            }
            if (payerTransferRequired(member, household)) {
                if (await openPayerTransferDialog(member, household, 'delete')) {
                    dialog.close();
                    await onSaved();
                }
                return;
            }
            const others = household.householdMembers.filter((other) => other.id !== member.id);
            let contactRecipientMemberId = '';
            if (contactTransferNeeded(member, others)) {
                contactRecipientMemberId = await openContactTransferDialog(member, others);
                if (contactRecipientMemberId === null) return;
            }
            const recipient = others.find((other) => other.id === contactRecipientMemberId);
            const confirmed = await confirmAction(
                'Mitglied löschen',
                `„${member.firstName} ${member.lastName}“ (${member.memberNumber}) wird gelöscht und erscheint danach nirgends mehr in der Mitgliederverwaltung.${recipient ? ` E-Mail und Telefon übernimmt ${recipient.firstName} ${recipient.lastName}.` : ''}`,
                'Löschen',
            );
            if (!confirmed) return;
            deleteButton.disabled = true;
            try {
                if (!(await deleteMemberWithOptionalPin(member.id, recipient ? {contactRecipientMemberId: recipient.id} : {}))) {
                    deleteButton.disabled = false;
                    return;
                }
                toast('Das Mitglied wurde gelöscht.');
                dialog.close();
                await onSaved();
            } catch (error) {
                toast(error.message, 'error');
                deleteButton.disabled = false;
            }
        });
    }

    // Nur beim Zahler und nur, wenn außer ihm noch jemand zur Familie gehört; sonst reicht „Mitglied löschen“.
    const deleteHouseholdButton = member && canEditModule('members') && member.payerType === 'self_payer' && household.householdMembers.length > 1
        ? element('button', {className: 'secondary-button danger-button', text: 'Familie löschen', attributes: {type: 'button'}})
        : null;
    if (deleteHouseholdButton) {
        deleteHouseholdButton.addEventListener('click', async () => {
            let currentHousehold;
            try {
                currentHousehold = await request(`/api/admin/v1/members/${member.id}/household`);
            } catch (error) {
                toast(error.message, 'error');
                return;
            }
            const names = currentHousehold.householdMembers
                .map((entry) => `${entry.firstName} ${entry.lastName} (${entry.memberNumber})`)
                .join(', ');
            const confirmed = await confirmAction(
                'Familie löschen',
                `Alle ${currentHousehold.householdMembers.length} Mitglieder der Familie ${member.primaryMemberNumber} werden gelöscht: ${names}. Sie erscheinen danach nirgends mehr in der Mitgliederverwaltung.`,
                'Familie löschen',
            );
            if (!confirmed) return;
            deleteHouseholdButton.disabled = true;
            try {
                if (!(await deleteHouseholdWithOptionalPin(member.id))) {
                    deleteHouseholdButton.disabled = false;
                    return;
                }
                toast(`Die Familie wurde gelöscht (${currentHousehold.householdMembers.length} Mitglieder).`);
                dialog.close();
                await onSaved();
            } catch (error) {
                toast(error.message, 'error');
                deleteHouseholdButton.disabled = false;
            }
        });
    }

    // In eine eigene Funktion ausgelagert, damit „Beitrag neu berechnen“ nur diesen Ausschnitt
    // austauschen kann, statt den ganzen Dialog zu schließen (siehe Klick-Handler unten).
    const contributionInfoContent = (currentMember) => {
        const year = householdContributionYear([currentMember, ...(household?.householdMembers || [])]);
        const leaving = leavesBeforeYear(currentMember, year);
        const exemptionReason = contributionExemptionReason(currentMember) ?? (leaving ? `Austritt zum ${formatDateDE(currentMember.leftAt)}` : null);
        const shownYear = leaving ? year : currentMember.contributionYear;

        return [
            element('p', {children: [
                ...(shownYear ? [element('span', {text: `Beitrag ${shownYear}: `})] : []),
                element('strong', {text: exemptionReason
                    ?? (currentMember.contributionCategory ? CONTRIBUTION_CATEGORY_LABELS[currentMember.contributionCategory] || currentMember.contributionCategory : 'Noch nicht berechnet')}),
                element('span', {text: ` · ${formatEuro(exemptionReason ? 0 : currentMember.contributionAmountCents)} pro Jahr`}),
            ]}),
            ...(leaving && currentMember.contributionYear && currentMember.contributionYear < year ? [element('p', {className: 'field-hint', text:
                `Bis zum Austritt gilt der Beitrag ${currentMember.contributionYear}: ${CONTRIBUTION_CATEGORY_LABELS[currentMember.contributionCategory] || currentMember.contributionCategory || 'ohne Kategorie'} · ${formatEuro(storedContributionCents(currentMember))} inkl. Arbeitseinsatz-Zuschlag.`})] : []),
            ...(!exemptionReason && currentMember.workAssignmentSurchargeCents != null ? [element('p', {children: [
                element('strong', {text: 'Arbeitseinsatz-Zuschlag'}),
                element('span', {text: ` · zzgl. ${formatEuro(currentMember.workAssignmentSurchargeCents)} pro Jahr (bei Ableistung der Gemeinschaftsstunden erstattungsfähig)`}),
            ]})] : []),
            element('p', {className: 'field-hint', text: 'Erhaltene Beitragssätze (einmalige Gebühren):'}),
            element('ul', {className: 'member-remarks', children: currentMember.oneTimeCharges.length
                ? currentMember.oneTimeCharges.map((charge) => element('li', {children: [
                    element('strong', {text: charge.label}),
                    element('span', {text: ` · ${formatEuro(charge.amountCents)} · ${new Date(charge.chargedAt).toLocaleDateString('de-DE')}`}),
                ]}))
                : [element('li', {className: 'empty-copy', text: 'Keine einmaligen Gebühren berechnet.'})]}),
        ];
    };
    const contributionInfo = member ? element('div', {children: contributionInfoContent(member)}) : null;
    const contributionSection = member ? element('fieldset', {children: [
        element('legend', {text: 'Beitrag'}),
        contributionInfo,
    ]}) : null;
    const recalculate = member ? element('button', {className: 'secondary-button', text: 'Beitrag neu berechnen', attributes: {type: 'button'}}) : null;
    if (recalculate) {
        recalculate.addEventListener('click', async () => {
            // Erst die aktuell im Formular eingetragenen Werte speichern (z. B. eine gerade erst
            // umgestellte Funktion), sonst würde die Berechnung mit dem zuletzt gespeicherten
            // Stand aus der Datenbank rechnen statt mit den noch ungespeicherten Änderungen.
            // `reportValidity()` entspricht derselben Pflichtfeld-Prüfung wie beim „Speichern“.
            if (!reportFormValidity()) return;
            recalculate.disabled = true;
            try {
                member = await persistMember();
                member = await request(`/api/admin/v1/members/${member.id}/recalculate-contribution`, {method: 'POST'});
                // Bewusst kein dialog.close(): nur die Beitragsdaten des gerade geöffneten
                // Mitglieds werden hier neu geladen und ausgetauscht — der Dialog bleibt offen.
                household = await request(`/api/admin/v1/members/${member.id}/household`);
                contributionInfo.replaceChildren(...contributionInfoContent(member));
                if (payerBody) payerBody.replaceChildren(...payerContent(household, member));
                // Speichern bzw. die Neuberechnung können „Beitragspflichtig“ serverseitig
                // verändert haben (z. B. wenn jetzt ein Vorstandsmitglied im Haushalt ist) —
                // Haken und davon abhängige gesperrte Felder im offenen Formular nachziehen.
                contributionLiable.checked = member.contributionLiable !== false;
                applyContributionLiableState();
                markSaved();
                toast('Die Änderungen wurden gespeichert und der Beitrag für die ganze Familie neu berechnet.');
                await onSaved();
            } catch (error) {
                message.textContent = error.message;
                toast(error.message, 'error');
            } finally {
                recalculate.disabled = false;
            }
        });
        contributionSection.append(
            recalculate,
            element('small', {text: 'Speichert zuerst alle Änderungen auf diesem Formular und berechnet danach den Beitrag für die gesamte Familie (alle Mitglieder mit derselben Hauptnummer) neu.'}),
        );
    }

    const remarksContent = (currentMember) => currentMember.remarks.length
        ? currentMember.remarks.map((remark) => element('li', {children: [
            element('strong', {text: new Date(remark.createdAt).toLocaleString('de-DE')}),
            remark.authorDisplayName ? element('span', {text: ` · ${remark.authorDisplayName}`}) : null,
            element('p', {text: remark.text}),
        ].filter(Boolean)}))
        : [element('li', {className: 'empty-copy', text: 'Noch keine Bemerkungen.'})];
    const remarksList = member ? element('ul', {className: 'member-remarks', children: remarksContent(member)}) : null;
    const newRemark = member ? field('Neue Bemerkung', `member-remark-${suffix}`, '', 'textarea') : null;
    const newRemarkInput = newRemark?.querySelector('textarea') ?? null;
    const addRemarkButton = member ? element('button', {className: 'secondary-button', text: 'Bemerkung hinzufügen', attributes: {type: 'button'}}) : null;
    // Speichert die Bemerkung und erhöht dabei die Version des Mitglieds — die wird übernommen,
    // damit ein späteres „Änderungen speichern“ nicht an der Versionsprüfung scheitert. Der Dialog
    // bleibt offen, damit noch nicht gespeicherte Formularänderungen nicht verloren gehen.
    const saveRemark = async () => {
        const text = newRemarkInput?.value.trim() ?? '';
        if (!text) return;
        const updated = await request(`/api/admin/v1/members/${member.id}/remarks`, {method: 'POST', body: JSON.stringify({text})});
        member = {...member, version: updated.version, remarks: updated.remarks};
        remarksList.replaceChildren(...remarksContent(member));
        newRemarkInput.value = '';
    };
    if (addRemarkButton) {
        addRemarkButton.addEventListener('click', async () => {
            if (!newRemarkInput.value.trim()) return;
            addRemarkButton.disabled = true;
            try {
                await saveRemark();
                toast('Die Bemerkung wurde hinzugefügt.');
                await onSaved();
            } catch (error) {
                toast(error.message, 'error');
            } finally {
                addRemarkButton.disabled = false;
            }
        });
    }

    // Ausgelagert, damit „Änderungen speichern“ die Liste bei geöffnetem Dialog austauschen kann.
    const householdListContent = (currentHousehold, currentMember) => currentHousehold.householdMembers.length
        ? groupHouseholdByPayer(currentHousehold.householdMembers).map((group) => householdTreeItem(group, currentMember.id, openOther, householdContributionYear(currentHousehold.householdMembers)))
        : [element('li', {className: 'empty-copy', text: 'Keine weiteren Familienmitglieder.'})];
    const householdList = member ? element('ul', {className: 'member-household-list', children: householdListContent(household, member)}) : null;
    const householdSection = member ? element('fieldset', {children: [
        element('legend', {text: 'Familienzugehörigkeit'}),
        householdList,
    ]}) : null;

    // Zahler immer zuoberst, danach nach Alter (älteste zuerst — dieselbe Reihenfolge wie sonst im
    // Haushalt üblich, siehe `childOrdinal`), statt in der vom Server gelieferten, unbestimmten
    // Reihenfolge.
    const sortedPayerEntries = (currentHousehold) => [...currentHousehold.payerEntries].sort((a, b) => {
        if (a.id === currentHousehold.payer.id) return -1;
        if (b.id === currentHousehold.payer.id) return 1;

        return a.birthDate.localeCompare(b.birthDate);
    });

    // Ebenfalls ausgelagert, damit „Beitrag neu berechnen“ diesen Ausschnitt austauschen kann,
    // ohne den Dialog zu schließen (siehe Klick-Handler oben bei `recalculate`).
    const directDebitButton = (currentMember) => {
        if (!canEditModule('members')) return [];
        const button = element('button', {className: 'secondary-button', text: 'SEPA-Lastschrift…', attributes: {type: 'button'}});
        // Der Export kann die „Nächste Buchung“ des Zahlers vorrücken — ist das der geöffnete
        // Datensatz, werden Feld und Version nachgezogen, damit ein späteres Speichern den neuen
        // Stand nicht mit dem alten Formularwert überschreibt.
        button.addEventListener('click', () => openDirectDebitDialog(currentMember.id, async () => {
            const fresh = await request(`/api/admin/v1/members/${member.id}`);
            member = {...member, version: fresh.version, nextBookingMonth: fresh.nextBookingMonth, nextBookingYear: fresh.nextBookingYear};
            nextBookingMonthSelect.value = fresh.nextBookingMonth == null ? '' : String(fresh.nextBookingMonth);
            nextBookingYearInput.value = fresh.nextBookingYear == null ? '' : String(fresh.nextBookingYear);
            savedState = {...savedState, nextBookingMonth: fresh.nextBookingMonth ?? null, nextBookingYear: fresh.nextBookingYear ?? null};
        }));

        return [button];
    };
    // „Zahler übertragen…“ ohne Löschen, z. B. wenn der Zahler ausgetreten ist und die Familie
    // bleibt. Nur für Selbstzahler bzw. Hauptmitglieder mit weiteren Familienmitgliedern.
    const payerTransferButton = (currentHousehold, currentMember) => {
        const isHead = currentMember.memberNumber === currentMember.primaryMemberNumber;
        const hasOthers = currentHousehold.householdMembers.some((other) => other.id !== currentMember.id);
        if (!canEditModule('members') || !hasOthers || (currentMember.payerType !== 'self_payer' && !isHead)) return [];
        const button = element('button', {className: 'secondary-button', text: 'Zahler übertragen…', attributes: {type: 'button'}});
        button.addEventListener('click', async () => {
            if (!(await confirmLeave())) return;
            if (!(await openPayerTransferDialog(currentMember, currentHousehold, 'transfer'))) return;
            dialog.close();
            await onSaved();
            await openMemberById(currentMember.id, onSaved);
        });

        return [button];
    };
    const payerContent = (currentHousehold, currentMember) => [
        element('div', {className: 'member-payer-heading', children: [
            element('p', {className: 'field-hint', text: currentHousehold.payer.id === currentMember.id
                ? 'Dieses Mitglied zahlt selbst, zusammen für:'
                : `Der Beitrag wird gezahlt von ${currentHousehold.payer.firstName} ${currentHousehold.payer.lastName} (${currentHousehold.payer.memberNumber}), zusammen für:`}),
            element('div', {className: 'member-payer-actions', children: [
                ...payerTransferButton(currentHousehold, currentMember),
                ...directDebitButton(currentMember),
            ]}),
        ]}),
        element('ul', {className: 'member-payer-list', children: sortedPayerEntries(currentHousehold).map((entry) => payerListItem(entry, currentMember.id, openOther, householdContributionYear(currentHousehold.payerEntries)))}),
        element('div', {className: 'member-payer-total', children: [
            element('span', {text: `Gesamtbeitrag ${householdContributionYear(currentHousehold.payerEntries)}`}),
            // Aus denselben Positionen wie die Liste darüber berechnet (statt aus dem vom
            // Server gelieferten Rohwert), damit ein gerade erst gesetztes „Beitragspflichtig“-
            // Häkchen die Summe sofort auf 0 € zieht, statt erst nach „Beitrag neu berechnen“.
            element('span', {text: formatEuro(currentHousehold.payerEntries.reduce(
                (sum, entry) => sum + contributionPositions(entry, householdContributionYear(currentHousehold.payerEntries)).reduce((entrySum, [, cents]) => entrySum + (cents || 0), 0),
                0,
            ))}),
        ]}),
        element('p', {className: 'field-hint', text: `ⓘ ${CONTRIBUTION_AGE_HINT}`}),
    ];
    const payerBody = member ? element('div', {children: payerContent(household, member)}) : null;
    const payerSection = member ? element('fieldset', {children: [
        element('legend', {text: 'Gesamtberechnung für den Zahler'}),
        payerBody,
    ]}) : null;

    // Ausgelagert, damit der Klick auf „E-Mail-Einwilligung senden“ nur diesen Status-Text
    // austauschen kann, ohne den Dialog zu schließen (siehe `recalculate` oben für dasselbe Muster).
    const emailConsentStatusContent = (currentMember) => `E-Mail-Einwilligung erteilt: ${currentMember.emailConsent ? 'Ja' : 'Nein'}`;
    const emailConsentStatus = member ? element('p', {className: 'field-hint', text: emailConsentStatusContent(member)}) : null;
    const sendEmailConsentRequest = member ? element('button', {className: 'secondary-button', text: 'E-Mail-Einwilligung senden', attributes: {type: 'button'}}) : null;
    const sendEmailConsentRequestHint = member ? element('small', {text: 'Verschickt einen Bestätigungslink an die hinterlegte E-Mail-Adresse (Doppel-Opt-in) — die Einwilligung gilt erst als erteilt, sobald das Mitglied den Link anklickt.'}) : null;
    if (sendEmailConsentRequestHint) sendEmailConsentRequestHint.hidden = member.emailConsent;
    if (sendEmailConsentRequest) {
        sendEmailConsentRequest.hidden = member.emailConsent;
        sendEmailConsentRequest.disabled = !member.email;
        sendEmailConsentRequest.addEventListener('click', async () => {
            sendEmailConsentRequest.disabled = true;
            try {
                member = await request(`/api/admin/v1/members/${member.id}/email-consent-requests`, {method: 'POST'});
                emailConsentStatus.textContent = emailConsentStatusContent(member);
                toast('Der Bestätigungslink wurde per E-Mail verschickt.');
            } catch (error) {
                toast(error.message, 'error');
            } finally {
                sendEmailConsentRequest.disabled = false;
            }
        });
    }

    const workAssignmentSection = member
        ? element('div', {className: 'member-work-assignments', children: [element('p', {className: 'empty-copy', text: 'Arbeitseinsätze werden geladen …'})]})
        : null;
    let workAssignmentsRequested = false;
    const loadWorkAssignments = async () => {
        if (!workAssignmentSection || workAssignmentsRequested) return;
        workAssignmentsRequested = true;
        try {
            const data = await request(`/api/admin/v1/members/${member.id}/work-assignments`);
            workAssignmentSection.replaceChildren(...renderMemberWorkAssignments(data.years, canEditModule('members')
                ? {payerMemberNumber: member.memberNumber, onExported: async () => {}}
                : null));
        } catch (error) {
            workAssignmentsRequested = false;
            workAssignmentSection.replaceChildren(element('p', {className: 'empty-copy', text: error.message}));
        }
    };

    // Wird bei jedem Öffnen des Reiters neu geladen: Speichern, Neuberechnung oder Zahlerwechsel bei
    // geöffnetem Dialog erzeugen neue Einträge.
    const historySection = member
        ? element('div', {className: 'member-history-panel', children: [element('p', {className: 'empty-copy', text: 'Historie wird geladen …'})]})
        : null;
    const loadHistory = async () => {
        if (!historySection) return;
        try {
            const data = await request(`/api/admin/v1/members/${member.id}/history`);
            historySection.replaceChildren(...renderMemberHistory(data.entries));
        } catch (error) {
            historySection.replaceChildren(element('p', {className: 'empty-copy', text: error.message}));
        }
    };

    const tabs = [
        ['stammdaten', 'Stammdaten', [
            element('fieldset', {children: [
                element('legend', {text: 'Persönliche Daten'}),
                fieldRow([memberNumberField, primaryMemberNumber]),
                fieldRow([salutation]),
                fieldRow([firstName, lastName]),
                fieldRow([birthDate, familyRole]),
                element('small', {text: 'Familienangehörige erhalten hier die Mitgliedsnummer des Hauptmitglieds.'}),
            ]}),
            ...(householdSection ? [householdSection] : []),
        ]],
        ['kontakt', 'Kontaktdaten', [
            element('fieldset', {children: [element('legend', {text: 'Adresse'}), street, fieldRow([postalCode, city])]}),
            element('fieldset', {children: [
                element('legend', {text: 'Kontakt'}),
                email, phone,
                ...(emailConsentStatus ? [
                    emailConsentStatus,
                    sendEmailConsentRequest,
                    sendEmailConsentRequestHint,
                ] : []),
            ]}),
        ]],
        ['verein', 'Vereinsdaten', [
            element('fieldset', {children: [
                element('legend', {text: 'Vereinsdaten'}),
                memberFunction,
                fieldRow([joinedAt, leftAt]),
            ]}),
        ]],
        ['beitrag', 'Beitragsdaten', [
            element('fieldset', {children: [
                element('legend', {text: 'Beitragspflicht'}),
                element('label', {className: 'check-field', children: [contributionLiable, element('span', {text: 'Beitragspflichtig'})]}),
                element('small', {text: 'Vorstandsmitglieder sind laut Satzung beitragsfrei — und mit ihnen ihre ganze Familie: Sobald „Beitrag neu berechnen“ läuft (hier direkt oder über „Beiträge für alle Mitglieder neu berechnen“), wird dieser Haken bei allen Mitgliedern der Familie automatisch entfernt, sobald mindestens eines von ihnen Vorstand ist. Beim Umstellen der Funktion auf/von „Vorstand“ (Reiter „Vereinsdaten“) passiert dasselbe zusätzlich direkt beim Speichern. Ist der Haken entfernt, werden Konto-, Bank- und Zahlungsdaten gesperrt und der Beitrag mit 0 € und dem Hinweis „Vorstand“ geführt.'}),
            ]}),
            element('fieldset', {children: [
                element('legend', {text: 'Zahlungsdaten'}),
                fieldRow([payerType, payerMember]),
                fieldRow([paymentMethod, paymentInterval]),
                paymentDay,
                nextBookingMonth, nextBookingYear,
            ]}),
            element('fieldset', {children: [
                element('legend', {text: 'Kontodaten'}),
                accountHolder, iban, bankName,
                fieldRow([mandateReference, mandateValidFrom, mandateValidUntil], 3),
                ...(createMandateButton ? [createMandateButton] : []),
                element('small', {text: 'Kontoinhaber, IBAN und Mandatsreferenz sind nur für Selbstzahler mit SEPA-Lastschrift erforderlich und werden nur bei dieser Zahlart bearbeitbar. Bleibt die Mandatsreferenz bei der Anlage leer, wird das Mandat automatisch erzeugt (WV-<Mitgliedsnummer>-00001, gültig ab Eintrittsdatum). Zahlt ein anderes Mitglied, werden Kontodaten und nächste Buchung geleert. „Gültig von/bis“ stammt aus dem Sage-GS-Bestand (MANDATABDATUM/MANDATBISDATUM) und kann hier gepflegt werden.'}),
            ]}),
            ...(contributionSection ? [contributionSection] : []),
            ...(payerSection ? [payerSection] : []),
        ]],
        ...(member ? [['arbeitseinsaetze', 'Arbeitseinsätze', [workAssignmentSection]]] : []),
        ...(member ? [['bemerkungen', 'Bemerkungen', [
            element('fieldset', {children: [element('legend', {text: 'Bemerkungen'}), remarksList, newRemark, addRemarkButton]}),
        ]]] : []),
        ...(member ? [['historie', 'Historie', [historySection]]] : []),
    ];

    let activeTab = tabs[0][0];
    const tabPanels = tabs.map(([key, , children]) => [key, element('div', {className: 'member-dialog-panel', children})]);
    const tabStrip = element('nav', {className: 'member-dialog-tab-strip', attributes: {'aria-label': 'Mitgliedsdaten'}});
    const updatePanels = () => {
        tabPanels.forEach(([key, panel]) => { panel.hidden = key !== activeTab; });
    };
    const activateTab = (key) => {
        activeTab = key;
        updateTabStrip();
        updatePanels();
        const body = dialog.querySelector('.member-dialog-body');
        if (body) body.scrollTop = 0;
        if (key === 'arbeitseinsaetze') loadWorkAssignments();
        if (key === 'historie') loadHistory();
    };
    const updateTabStrip = () => {
        tabStrip.replaceChildren(...tabs.map(([key, label]) => {
            const button = element('button', {className: `sub-tab${key === activeTab ? ' active' : ''}`, text: label, attributes: {type: 'button'}});
            button.addEventListener('click', () => activateTab(key));

            return button;
        }));
    };
    updateTabStrip();
    updatePanels();

    const dialogTitle = element('h2', {text: member ? `${member.firstName} ${member.lastName}` : 'Mitglied anlegen'});
    const dialogTitleRow = element('div', {className: 'member-dialog-title', children: [dialogTitle]});
    // Das Austrittsabzeichen folgt dem Feld „Austrittsdatum“ sofort, nicht erst nach erneutem Öffnen.
    const updateTitleExitBadge = () => {
        if (member) dialogTitleRow.replaceChildren(dialogTitle, ...memberExitBadge(leftAtInput.value || null));
    };
    leftAtInput.addEventListener('input', updateTitleExitBadge);
    leftAtInput.addEventListener('change', updateTitleExitBadge);
    updateTitleExitBadge();

    const form = element('form', {className: 'activity-dialog-content member-dialog-content', children: [
        element('header', {children: [
            element('div', {children: [
                element('p', {className: 'eyebrow', text: member ? 'Mitglied bearbeiten' : 'Neues Mitglied'}),
                dialogTitleRow,
            ]}),
        ]}),
        tabStrip,
        element('div', {className: 'member-dialog-body', children: [
            ...tabPanels.map(([, panel]) => panel),
            message,
            element('div', {className: 'confirm-dialog-actions', children: [
                ...(deleteButton ? [element('div', {className: 'confirm-dialog-danger-actions', children: [...(deleteHouseholdButton ? [deleteHouseholdButton] : []), deleteButton]})] : []),
                cancel,
                submit,
            ]}),
        ]}),
    ]});
    [lastName, firstName, street, postalCode, city].forEach((wrapper) => {
        wrapper.querySelector('input').required = true;
    });
    const closeWithConfirmation = async () => {
        if (await confirmLeave()) dialog.close();
    };
    cancel.addEventListener('click', closeWithConfirmation);
    close.addEventListener('click', closeWithConfirmation);
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        closeWithConfirmation();
    });
    // In eine eigene Funktion ausgelagert, damit „Beitrag neu berechnen“ (siehe oben bei
    // `recalculate`) dieselben, gerade im Formular eingetragenen Werte speichern kann, statt
    // die zuletzt gespeicherten Daten aus der Datenbank neu zu berechnen — sonst müsste man vor
    // „Beitrag neu berechnen“ immer erst manuell „Änderungen speichern“ klicken, z. B. nach
    // einer Umstellung der Funktion auf „Vorstand“.
    const buildPayload = () => ({
        primaryMemberNumber: primaryMemberNumber.querySelector('input').value.trim() || null,
        salutation: salutation.querySelector('select').value,
        lastName: lastName.querySelector('input').value,
        firstName: firstName.querySelector('input').value,
        birthDate: birthDate.querySelector('input').value,
        street: street.querySelector('input').value,
        postalCode: postalCode.querySelector('input').value,
        city: city.querySelector('input').value,
        email: email.querySelector('input').value || null,
        phone: phone.querySelector('input').value || null,
        familyRole: familyRole.querySelector('select').value,
        joinedAt: joinedAt.querySelector('input').value,
        leftAt: leftAt.querySelector('input').value || null,
        function: memberFunction.querySelector('select').value,
        accountHolder: accountHolder.querySelector('input').value || null,
        iban: iban.querySelector('input').value || null,
        bankName: bankName.querySelector('input').value || null,
        mandateReference: mandateReference.querySelector('input').value || null,
        mandateValidFrom: mandateValidFrom.querySelector('input').value || null,
        mandateValidUntil: mandateValidUntil.querySelector('input').value || null,
        paymentMethod: paymentMethod.querySelector('select').value,
        paymentInterval: paymentInterval.querySelector('select').value,
        paymentDay: dialog.querySelector(`input[name="member-payment-day-${suffix}"]:checked`)?.value || 'first',
        payerType: payerTypeSelect.value,
        payerMemberId: payerTypeSelect.value === 'other_member' ? (payerMemberSelect.value || null) : null,
        nextBookingMonth: nextBookingMonthSelect.value ? Number.parseInt(nextBookingMonthSelect.value, 10) : null,
        nextBookingYear: nextBookingYearInput.value ? Number.parseInt(nextBookingYearInput.value, 10) : null,
        contributionLiable: contributionLiable.checked,
    });
    const persistMember = () => member
        ? request(`/api/admin/v1/members/${member.id}`, {
            method: 'PUT',
            body: JSON.stringify({...buildPayload(), memberNumber: member.memberNumber, version: member.version}),
        })
        : request('/api/admin/v1/members', {method: 'POST', body: JSON.stringify(buildPayload())});

    // Änderungserkennung: Vergleich der aktuellen Formularwerte mit dem zuletzt gespeicherten
    // Stand (gleiche Form wie der Speicher-Payload). Eine eingetippte, noch nicht hinzugefügte
    // Bemerkung zählt ebenfalls als Änderung.
    let savedState = null;
    const markSaved = () => { savedState = buildPayload(); };
    const hasUnsavedChanges = () => JSON.stringify(buildPayload()) !== JSON.stringify(savedState)
        || (newRemarkInput?.value.trim() ?? '') !== '';
    // Pflichtfelder können auf einem gerade nicht sichtbaren Reiter liegen; deren Hinweis zeigt
    // der Browser nur an, wenn der Reiter vorher aktiviert wird.
    const reportFormValidity = () => {
        const invalid = form.querySelector(':invalid:not(fieldset)');
        if (!invalid) return true;
        const panelKey = tabPanels.find(([, panel]) => panel.contains(invalid))?.[0];
        if (panelKey && panelKey !== activeTab) activateTab(panelKey);

        return form.reportValidity();
    };
    const saveBeforeLeaving = async () => {
        if (!reportFormValidity()) return false;
        try {
            if (JSON.stringify(buildPayload()) !== JSON.stringify(savedState)) {
                member = await persistMember();
                markSaved();
            }
            if (member) await saveRemark();
            toast(member?.contributionWarning || 'Das Mitglied wurde gespeichert.', member?.contributionWarning ? 'info' : 'success');
            await onSaved();

            return true;
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');

            return false;
        }
    };
    // Vor jedem Verlassen des Datensatzes (Schließen, Escape, Wechsel zu einem anderen Mitglied):
    // bei ungespeicherten Änderungen Rückfrage Verwerfen / Weiter bearbeiten / Speichern.
    const confirmLeave = async () => {
        if (!hasUnsavedChanges()) return true;
        const choice = await confirmUnsavedChanges(
            'Änderungen speichern?',
            `Die Änderungen an ${member ? `„${member.firstName} ${member.lastName}“ (${member.memberNumber})` : 'dem neuen Mitglied'} wurden noch nicht gespeichert.`,
        );
        if (choice === 'discard') return true;
        if (choice === 'save') return saveBeforeLeaving();

        return false;
    };
    // Neuladen oder Schließen des Browser-Tabs lässt sich nur mit der browsereigenen Rückfrage
    // abfangen, ein eigenes Overlay ist dort nicht möglich.
    const warnBeforeUnload = (event) => {
        if (!hasUnsavedChanges()) return;
        event.preventDefault();
        event.returnValue = '';
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        submit.disabled = true;
        try {
            const wasNew = !member;
            member = await persistMember();
            message.textContent = '';
            if (wasNew) {
                // Ein neu angelegtes Mitglied direkt als bearbeitbaren Datensatz weiter anzeigen
                // (mit Familie, Beitrag usw.) — dafür wird der Dialog einmal neu aufgebaut.
                markSaved();
                toast('Das Mitglied wurde angelegt.');
                dialog.close();
                await withMemberLoadingDialog(async (loading) => {
                    await onSaved();
                    if (loading.open) await openMemberDialog(member, onSaved, undefined, loading);
                });
                return;
            }
            // Dialog bleibt offen: nur die serverseitig abgeleiteten Teile (Familie, Beitrag,
            // Beitragspflicht) werden neu geladen — analog zu „Beitrag neu berechnen“.
            household = await request(`/api/admin/v1/members/${member.id}/household`);
            householdList.replaceChildren(...householdListContent(household, member));
            contributionInfo.replaceChildren(...contributionInfoContent(member));
            if (payerBody) payerBody.replaceChildren(...payerContent(household, member));
            contributionLiable.checked = member.contributionLiable !== false;
            applyContributionLiableState();
            familyRole.querySelector('select').value = member.familyRole;
            markSaved();
            if (member.contributionWarning) {
                message.textContent = member.contributionWarning;
                toast(member.contributionWarning, 'info');
            } else {
                toast('Das Mitglied wurde gespeichert, die Beiträge der Familie wurden neu berechnet.');
            }
            await onSaved();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
        } finally {
            submit.disabled = false;
        }
    });
    dialog.addEventListener('close', () => {
        window.removeEventListener('beforeunload', warnBeforeUnload);
        dialog.remove();
    });
    dialog.append(close, form);
    // Erst nach dem Einhängen ins Dialog-Element vergleichbar (`buildPayload()` liest „Zahlung am“
    // über `dialog.querySelector`); die Vorbelegung aus `applyContributionLiableState()` ist
    // dann bereits Teil des gespeicherten Stands.
    markSaved();
    window.addEventListener('beforeunload', warnBeforeUnload);
    document.body.append(dialog);
    dialog.showModal();
};

// Importiert wird eine CSV-/JSON-/XML-Datei direkt oder ein ZIP-Archiv aus „Mitglieder
// exportieren“; das Format ergibt sich aus der Dateiendung bzw. dem Namen des einzigen
// ZIP-Eintrags (siehe `MemberExportZipArchive`).
//
// Ein Passwort ist nur bei einem verschlüsselten ZIP nötig — es ist der PIN, mit dem das Archiv
// exportiert wurde. Der Import versucht es deshalb zunächst ohne und fragt erst nach, wenn der
// Server mit error.code === 'pinrequiredexception' antwortet (analog deleteMemberWithOptionalPin).
// Liefert null bei "Abbrechen" im PIN-Dialog.
const importMembersWithOptionalPin = async (file) => {
    const buildFormData = (pin) => {
        const formData = new FormData();
        formData.append('file', file);
        if (pin) formData.append('pin', pin);

        return formData;
    };
    try {
        return await request('/api/admin/v1/members/import', {method: 'POST', body: buildFormData()});
    } catch (error) {
        if (error.code !== 'pinrequiredexception') throw error;
    }
    let result = null;
    const unlocked = await promptForPin(
        'Mitglieder importieren',
        'Das ZIP-Archiv ist verschlüsselt. Bitte den PIN eingeben, mit dem es exportiert wurde.',
        async (pin) => { result = await request('/api/admin/v1/members/import', {method: 'POST', body: buildFormData(pin)}); },
    );

    return unlocked ? result : null;
};

const openMemberImportDialog = (onImported) => {
    const dialog = element('dialog', {className: 'activity-dialog'});
    const fileInput = element('input', {attributes: {type: 'file', accept: '.zip,.json,.csv,.xml'}});
    const fileField = element('label', {className: 'field', children: [element('span', {text: 'Datei'}), fileInput]});
    const hint = element('small', {text: 'Eine JSON-, CSV- oder XML-Datei oder ein mit "Mitglieder exportieren" erzeugtes ZIP-Archiv. Ein Passwort wird nur bei einem verschlüsselten ZIP abgefragt. Ein Export aus „Mitglieder exportieren“ wird 1:1 wiederhergestellt (gleiche IDs, Bemerkungen, Gebühren, gelöschte Mitglieder) – Mitglieder, die nicht in der Datei stehen, bleiben unverändert.'});
    const message = formMessage();
    const submit = element('button', {className: 'button', text: 'Importieren', attributes: {type: 'submit'}});
    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const close = element('button', {className: 'event-help-close', text: '×', attributes: {type: 'button', 'aria-label': 'Dialog schließen'}});
    const form = element('form', {className: 'activity-dialog-content', children: [
        element('header', {children: [
            element('div', {children: [
                element('p', {className: 'eyebrow', text: 'Mitglieder'}),
                element('h2', {text: 'Mitglieder importieren'}),
            ]}),
        ]}),
        fileField, hint,
        message,
        element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
    ]});
    cancel.addEventListener('click', () => dialog.close());
    close.addEventListener('click', () => dialog.close());
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const file = fileInput.files[0];
        if (!file) {
            message.textContent = 'Bitte zuerst eine Datei auswählen.';
            return;
        }
        submit.disabled = true;
        try {
            const result = await importMembersWithOptionalPin(file);
            if (!result) { submit.disabled = false; return; }
            // Vollständiger Export: alles oder nichts — bei Fehlern wurde nichts geschrieben.
            if (result.restored && result.errors.length) {
                message.textContent = `Nichts wiederhergestellt – bitte die Datei prüfen: ${result.errors.map((error) => `Zeile ${error.row}: ${error.message}`).join(' · ')}`;
                toast('Die Wiederherstellung wurde abgebrochen, es wurde nichts geändert.', 'error');
                submit.disabled = false;
                return;
            }
            if (result.restored) {
                toast(`Wiederhergestellt: ${result.created} Mitglied(er) neu angelegt, ${result.updated} überschrieben.`, 'success');
                dialog.close();
                await onImported();
                return;
            }
            const errorSuffix = result.errors.length ? `, ${result.errors.length} Zeile(n) mit Fehlern` : '';
            toast(`${result.created} Mitglied(er) angelegt, ${result.updated} aktualisiert${errorSuffix}.`, result.errors.length ? 'info' : 'success');
            dialog.close();
            await onImported();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
            submit.disabled = false;
        }
    });
    dialog.addEventListener('close', () => dialog.remove());
    dialog.append(close, form);
    document.body.append(dialog);
    dialog.showModal();
};

// Entspricht PHP's `DateTimeImmutable::format('dmY_His')` (siehe
// `AdminMemberController::export`), damit Backend-`Content-Disposition` und der hier per
// `download`-Attribut erzwungene Dateiname übereinstimmen.
const exportTimestamp = () => {
    const now = new Date();
    const pad = (value) => String(value).padStart(2, '0');

    return `${pad(now.getDate())}${pad(now.getMonth() + 1)}${now.getFullYear()}_${pad(now.getHours())}${pad(now.getMinutes())}${pad(now.getSeconds())}`;
};

// Bewusst per fetch() statt des gemeinsamen request()-Helpers: Bei Erfolg ist die Antwort ein
// ZIP-Binärstrom (kein JSON), den request() nicht durchreicht (siehe dort - es liefert bei
// nicht-JSON-Antworten immer null). CSRF-Header und Fehler-code-Extraktion (für die PIN-Abfrage
// unten) werden deshalb hier dieselbe Bedeutung wie in request() nachgebildet.
const postMemberExport = async (body) => {
    const response = await fetch('/api/admin/v1/members/export', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            ...(csrfToken ? {'X-CSRF-Token': csrfToken} : {}),
        },
        body: JSON.stringify(body),
    });
    if (response.ok) return response.blob();
    const contentType = response.headers.get('content-type') || '';
    const data = contentType.includes('application/json') ? await response.json() : null;
    const error = new Error(data?.error?.message || data?.detail || data?.message || 'Der Export ist fehlgeschlagen.');
    error.code = data?.error?.code || null;
    throw error;
};

const exportMembersZipWithOptionalPin = async (format) => {
    try {
        return await postMemberExport({format});
    } catch (error) {
        if (error.code !== 'pinrequiredexception') throw error;
    }
    let blob = null;
    const unlocked = await promptForPin(
        'Mitglieder exportieren',
        'Für diese Funktion ist zusätzlich ein PIN erforderlich - er wird zugleich als Passwort für das Export-Archiv verwendet.',
        async (pin) => { blob = await postMemberExport({format, pin}); },
    );

    return unlocked ? blob : null;
};

const openMemberExportDialog = () => {
    const dialog = element('dialog', {className: 'activity-dialog'});
    const format = selectField('Dateiformat', 'member-export-format', [['csv', 'CSV'], ['json', 'JSON'], ['xml', 'XML']], 'json');
    const hint = element('small', {text: 'Der Export wird als ZIP-Archiv heruntergeladen, bei aktiviertem PIN-Schutz zusätzlich passwortgeschützt.'});
    const message = formMessage();
    const submit = element('button', {className: 'button', text: 'Exportieren', attributes: {type: 'submit'}});
    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const close = element('button', {className: 'event-help-close', text: '×', attributes: {type: 'button', 'aria-label': 'Dialog schließen'}});
    const form = element('form', {className: 'activity-dialog-content', children: [
        element('header', {children: [
            element('div', {children: [
                element('p', {className: 'eyebrow', text: 'Mitglieder'}),
                element('h2', {text: 'Mitglieder exportieren'}),
            ]}),
        ]}),
        format, hint,
        message,
        element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
    ]});
    cancel.addEventListener('click', () => dialog.close());
    close.addEventListener('click', () => dialog.close());
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        submit.disabled = true;
        const selectedFormat = format.querySelector('select').value;
        try {
            const blob = await exportMembersZipWithOptionalPin(selectedFormat);
            if (!blob) { submit.disabled = false; return; }
            const url = URL.createObjectURL(blob);
            const link = element('a', {attributes: {href: url, download: `mitglieder-${exportTimestamp()}.zip`}});
            document.body.append(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);
            dialog.close();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
            submit.disabled = false;
        }
    });
    dialog.addEventListener('close', () => dialog.remove());
    dialog.append(close, form);
    document.body.append(dialog);
    dialog.showModal();
};

// Zeigt, welche Mitglieder eine Sammel-Neuberechnung übersprungen hat und warum — damit z. B.
// eine fehlende/ungültige IBAN nicht als anonyme Fehlermeldung ohne erkennbaren Bezug zu einem
// Mitglied endet (`RecalculateAllMemberContributionsUseCase` liefert dafür je übersprungenem
// Datensatz die Mitgliedsnummer mit).
const openRecalculationErrorsDialog = (errors) => {
    const dialog = element('dialog', {className: 'activity-dialog'});
    const close = element('button', {className: 'event-help-close', text: '×', attributes: {type: 'button', 'aria-label': 'Dialog schließen'}});
    const closeButton = element('button', {className: 'secondary-button', text: 'Schließen', attributes: {type: 'button'}});
    const content = element('div', {className: 'activity-dialog-content', children: [
        element('header', {children: [
            element('div', {children: [
                element('p', {className: 'eyebrow', text: 'Mitglieder'}),
                element('h2', {text: 'Nicht neu berechnete Mitglieder'}),
            ]}),
        ]}),
        element('p', {className: 'field-hint', text: `${errors.length} Mitglied(er) konnten nicht neu berechnet werden und blieben unverändert:`}),
        element('ul', {className: 'member-remarks', children: errors.map((error) => element('li', {children: [
            element('strong', {text: error.memberNumber}),
            element('p', {text: error.message}),
        ]}))}),
        element('div', {className: 'confirm-dialog-actions', children: [closeButton]}),
    ]});
    closeButton.addEventListener('click', () => dialog.close());
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => dialog.remove());
    dialog.append(close, content);
    document.body.append(dialog);
    dialog.showModal();
};

// Beitragsjahr für die Sammel-Neuberechnung: nur laufendes und folgendes Jahr, wie in
// `RecalculateAllMemberContributionsUseCase`. `error()` liefert die Meldung bei ungültiger Eingabe.
const contributionYearField = (name) => {
    const currentYear = new Date().getFullYear();
    const wrapper = field('Beitragsjahr', name, String(currentYear), 'number');
    const input = wrapper.querySelector('input');
    input.min = String(currentYear);
    input.max = String(currentYear + 1);
    input.step = '1';
    const error = () => {
        const year = Number(input.value.trim());
        return /^\d{4}$/.test(input.value.trim()) && year >= currentYear && year <= currentYear + 1
            ? null
            : `Bitte ${currentYear} oder ${currentYear + 1} als Beitragsjahr angeben.`;
    };

    return {field: wrapper, input, error};
};

// Sammel-Neuberechnung aller Beiträge für ein Beitragsjahr (`YYYY`). Übersprungene Mitglieder
// werden samt Grund angezeigt, statt wie bei `actionButton` ungelesen zu verfallen. Liefert, ob
// der Lauf durchgelaufen ist.
const recalculateAllContributions = async (year) => {
    try {
        const result = await request('/api/admin/v1/members/recalculate-contributions', {method: 'POST', body: JSON.stringify({year})});
        if (result.errors.length) {
            toast(`${result.updated} Mitglied(er) aktualisiert, ${result.errors.length} übersprungen — siehe Liste.`, 'info');
            openRecalculationErrorsDialog(result.errors);
        } else {
            toast(`Die Beiträge wurden für alle ${result.updated} Mitglieder für das Beitragsjahr ${year} neu berechnet.`);
        }

        return true;
    } catch (error) {
        toast(error.message, 'error');

        return false;
    }
};

// SEPA-Lastschrift für den Zahler eines Mitglieds (siehe `PayerDirectDebitPlanner`): Vorschau mit
// Zahlungsdaten, an-/abwählbaren Positionen, Fälligkeitsdatum, Lastschrifttyp und
// Verwendungszweck; der Export liefert die bei der Bank einzureichende XML-Datei (pain.008).
const formatIban = (iban) => iban ? iban.replace(/(.{4})/g, '$1 ').trim() : '–';

// Wie `postMemberExport`: bei Erfolg eine Datei statt JSON, daher fetch() statt request().
const postDirectDebitExport = async (url, body) => {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            ...(csrfToken ? {'X-CSRF-Token': csrfToken} : {}),
        },
        body: JSON.stringify(body),
    });
    if (response.ok) {
        const disposition = response.headers.get('content-disposition') || '';
        const fileName = /filename="([^"]+)"/.exec(disposition)?.[1] || 'sepa-lastschrift.xml';

        return {blob: await response.blob(), fileName};
    }
    const contentType = response.headers.get('content-type') || '';
    const data = contentType.includes('application/json') ? await response.json() : null;
    const error = new Error(data?.error?.message || data?.detail || data?.message || 'Der Export ist fehlgeschlagen.');
    error.code = data?.error?.code || null;
    throw error;
};

// Einzel- (`/members/{id}/direct-debit-export`) und Sammelexport (`/direct-debits/export`) sowie die
// Gutschrift-Überweisung (`/work-assignment-refunds/export`) — alle unter demselben PIN-Schutz.
const exportDirectDebitWithOptionalPin = async (url, body, title = 'SEPA-Lastschrift exportieren') => {
    try {
        return await postDirectDebitExport(url, body);
    } catch (error) {
        if (error.code !== 'pinrequiredexception') throw error;
    }
    let file = null;
    const unlocked = await promptForPin(
        title,
        'Für diese Funktion ist zusätzlich ein PIN erforderlich.',
        async (pin) => { file = await postDirectDebitExport(url, {...body, pin}); },
    );

    return unlocked ? file : null;
};

const downloadFile = ({blob, fileName}) => {
    const url = URL.createObjectURL(blob);
    const link = element('a', {attributes: {href: url, download: fileName}});
    document.body.append(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
};

const directDebitDataRow = (label, value) => element('div', {className: 'member-data-row', children: [
    element('span', {className: 'member-data-label', text: label}),
    element('span', {className: 'member-data-value', text: value || '–'}),
]});

// Beiträge, Arbeitseinsatz-Pauschale und Einmalgebühren werden getrennt exportiert (siehe
// `DirectDebitPositionKind`); jede Art hat eigene Historie, Fälligkeit und Datei.
const DIRECT_DEBIT_KINDS = [
    ['contribution', 'Mitgliedsbeiträge'],
    ['work_assignment_surcharge', 'Arbeitseinsatz-Pauschale'],
    ['one_time_charge', 'Einmalgebühren'],
];
const directDebitKindLabel = (kind) => DIRECT_DEBIT_KINDS.find(([value]) => value === kind)?.[1] || kind;
const directDebitKindHint = (preview) => {
    if (preview.kind === 'work_assignment_surcharge') return `Arbeitseinsatz-Pauschale ${preview.contributionYear}: einmal im Jahr in voller Höhe, „Nächste Buchung“ bleibt unverändert.`;
    if (preview.kind === 'one_time_charge') return 'Einmalgebühren: Exportierte Gebühren gelten danach als eingezogen und werden nicht erneut angeboten. „Nächste Buchung“ bleibt unverändert.';

    return preview.joiningYearDebit
        ? `Beitragsjahr ${preview.contributionYear} (Eintrittsjahr): sofort fällig, „Nächste Buchung“ bleibt unverändert.`
        : `Beitragsjahr ${preview.contributionYear}: Nach dem Export rückt „Nächste Buchung“ um ein Jahr vor.`;
};

// Nur auf dem ddev-Testsystem (`resetAvailable`, siehe `DirectDebitResetAvailability`): setzt einen
// Zahler (`payerId`) oder alle auf „noch kein Export gezogen“ zurück — Historie aller Arten,
// eingezogene Einmalgebühren und „Nächste Buchung“ (siehe `ResetDirectDebitExportsUseCase`).
const resetDirectDebitExports = async (payerId = null) => {
    const confirmed = await confirmAction(
        payerId ? 'SEPA-Exporte dieses Zahlers zurücksetzen?' : 'Alle SEPA-Exporte zurücksetzen?',
        `Nur auf dem Testsystem: Die Lastschrift-Historie ${payerId ? 'dieses Zahlers' : 'aller Zahler'} (Beiträge, Arbeitseinsatz-Pauschale, Einmalgebühren) wird gelöscht, Einmalgebühren gelten wieder als offen und die „Nächste Buchung“ steht wieder auf dem ersten exportierten Beitragsjahr – als wäre noch kein Export gezogen worden. Aus Sage übernommene Einträge bleiben.`,
        'Zurücksetzen',
    );
    if (!confirmed) return false;
    try {
        const result = await request(payerId ? `/api/admin/v1/members/${payerId}/direct-debit-records` : '/api/admin/v1/direct-debit-records', {method: 'DELETE'});
        toast(`${result.removedExports} Export-Einträge entfernt, „Nächste Buchung“ bei ${result.resetPayers} Zahlern zurückgesetzt.`);

        return true;
    } catch (error) {
        toast(error.message, 'error');

        return false;
    }
};

const openDirectDebitDialog = async (memberId, onExported = async () => {}, kind = 'contribution') => {
    let preview;
    try {
        preview = await request(`/api/admin/v1/members/${memberId}/direct-debit-preview?kind=${encodeURIComponent(kind)}`);
    } catch (error) {
        toast(error.message, 'error');
        return;
    }

    const dialog = element('dialog', {className: 'confirm-dialog direct-debit-dialog'});
    const message = formMessage();
    const blocked = preview.blockers.length > 0;
    const checkboxes = preview.positions.map((position) => {
        const checkbox = element('input', {attributes: {type: 'checkbox', value: position.id}});
        checkbox.checked = position.selectedByDefault;

        return {position, checkbox};
    });
    const totalValue = element('span');
    const selectedIds = () => checkboxes.filter(({checkbox}) => checkbox.checked).map(({position}) => position.id);
    const updateTotal = () => {
        const cents = checkboxes.filter(({checkbox}) => checkbox.checked).reduce((sum, {position}) => sum + position.amountCents, 0);
        totalValue.textContent = formatEuro(cents);
    };
    updateTotal();

    const byMember = new Map();
    checkboxes.forEach((entry) => {
        const key = entry.position.memberId;
        if (!byMember.has(key)) byMember.set(key, []);
        byMember.get(key).push(entry);
    });
    const positionList = element('ul', {className: 'direct-debit-positions', children: [...byMember.values()].map((entries) => element('li', {children: [
        element('strong', {text: `${entries[0].position.memberName} · ${entries[0].position.memberNumber}`}),
        ...entries.map(({position, checkbox}) => element('label', {className: 'direct-debit-position', children: [
            checkbox,
            element('span', {text: position.label}),
            element('span', {className: 'direct-debit-position-amount', text: position.annualAmountCents !== null && position.annualAmountCents !== position.amountCents
                ? `${formatEuro(position.amountCents)} (Jahr: ${formatEuro(position.annualAmountCents)})`
                : formatEuro(position.amountCents)}),
        ]})),
    ]}))});

    const collectionDate = field('Fälligkeitsdatum', 'direct-debit-collection-date', preview.defaultCollectionDate, 'date');
    const sequenceType = selectField('Lastschrifttyp', 'direct-debit-sequence-type', preview.sequenceTypes.map((type) => [type.value, type.label]), preview.defaultSequenceType);
    const remittance = field('Verwendungszweck', 'direct-debit-remittance', preview.defaultRemittanceInformation);
    const remittanceInput = remittance.querySelector('input');
    const remittanceCounter = element('small', {className: 'field-hint'});
    const updateRemittanceCounter = () => {
        const length = remittanceInput.value.length;
        remittanceCounter.textContent = length > 140
            ? `${length}/140 Zeichen – zu lang für die Bank, bitte kürzen.`
            : `${length}/140 Zeichen`;
        remittanceCounter.classList.toggle('failure-message', length > 140);
    };
    remittanceInput.addEventListener('input', updateRemittanceCounter);
    checkboxes.forEach(({checkbox}) => checkbox.addEventListener('change', updateTotal));
    updateRemittanceCounter();

    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const submit = element('button', {className: 'button', text: 'XML exportieren', attributes: {type: 'submit'}});
    submit.disabled = blocked;
    const kindStrip = element('nav', {className: 'member-dialog-tab-strip', attributes: {'aria-label': 'Art der Lastschrift'}, children: DIRECT_DEBIT_KINDS.map(([value, label]) => {
        const button = element('button', {className: `sub-tab${value === preview.kind ? ' active' : ''}`, text: label, attributes: {type: 'button'}});
        button.addEventListener('click', () => {
            if (value === preview.kind) return;
            dialog.close();
            openDirectDebitDialog(memberId, onExported, value);
        });

        return button;
    })});
    const form = element('form', {className: 'confirm-dialog-content', children: [
        element('p', {className: 'eyebrow', text: `SEPA-Lastschrift · ${directDebitKindLabel(preview.kind)}`}),
        element('h2', {text: `Lastschrift für ${preview.payerName} (${preview.payerMemberNumber})`}),
        kindStrip,
        element('p', {className: 'field-hint', text: directDebitKindHint(preview)}),
        ...preview.blockers.map((text) => element('p', {className: 'failure-message', text})),
        ...preview.warnings.map((text) => element('p', {className: 'field-hint', text: `⚠ ${text}`})),
        element('div', {className: 'direct-debit-columns', children: [
            element('section', {children: [
                element('h3', {text: 'Zahlungspflichtiger'}),
                directDebitDataRow('Kontoinhaber', preview.debtorName),
                directDebitDataRow('IBAN', formatIban(preview.iban)),
                directDebitDataRow('Bank', preview.bankName),
                directDebitDataRow('Mandatsreferenz', preview.mandateReference),
                directDebitDataRow('Mandat unterschrieben am', formatDateDE(preview.mandateSignedOn)),
                directDebitDataRow('Mandat verfällt ohne Nutzung am', preview.mandateLapsesOn ? formatDateDE(preview.mandateLapsesOn) : 'Noch nicht über diese Verwaltung genutzt'),
                directDebitDataRow('Zahlintervall', PAYMENT_INTERVAL_LABELS[preview.paymentInterval] || preview.paymentInterval),
                directDebitDataRow('Letzte Lastschrift', !preview.lastDebit
                    ? 'Noch keine über diese Verwaltung'
                    : preview.lastDebit.legacyImport
                        ? `Aus Sage übernommen (Beitragsjahr ${preview.lastDebit.contributionYear})`
                        : `${formatDateDE(preview.lastDebit.collectionDate)} · ${preview.lastDebit.sequenceType} · ${formatEuro(preview.lastDebit.amountCents)} (Beitragsjahr ${preview.lastDebit.contributionYear})`),
            ]}),
            element('section', {children: [
                element('h3', {text: 'Zahlungsempfänger'}),
                directDebitDataRow('Name', preview.creditor.name),
                directDebitDataRow('Gläubiger-ID', preview.creditor.creditorId),
                directDebitDataRow('IBAN', formatIban(preview.creditor.iban)),
                directDebitDataRow('BIC', preview.creditor.bic),
            ]}),
        ]}),
        element('h3', {text: 'Positionen'}),
        preview.positions.length ? positionList : element('p', {className: 'empty-copy', text: 'Keine abbuchbaren Positionen.'}),
        element('div', {className: 'member-payer-total', children: [element('span', {text: 'Betrag der Lastschrift'}), totalValue]}),
        fieldRow([collectionDate, sequenceType]),
        remittance,
        remittanceCounter,
        message,
        element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
    ]});
    if (preview.resetAvailable) {
        const reset = element('button', {className: 'secondary-button direct-debit-reset', text: 'Exporte zurücksetzen (Testsystem)', attributes: {type: 'button'}});
        reset.addEventListener('click', async () => {
            reset.disabled = true;
            if (await resetDirectDebitExports(preview.payerId)) {
                dialog.close();
                await onExported();
                await openDirectDebitDialog(memberId, onExported, preview.kind);
                return;
            }
            reset.disabled = false;
        });
        form.querySelector('.confirm-dialog-actions').prepend(reset);
    }
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => dialog.remove());
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        message.textContent = '';
        submit.disabled = true;
        try {
            const file = await exportDirectDebitWithOptionalPin(`/api/admin/v1/members/${memberId}/direct-debit-export`, {
                collectionDate: collectionDate.querySelector('input').value,
                sequenceType: sequenceType.querySelector('select').value,
                remittanceInformation: remittanceInput.value,
                positionIds: selectedIds(),
                kind: preview.kind,
            });
            if (!file) return;
            downloadFile(file);
            toast(`Die SEPA-Lastschriftdatei (${directDebitKindLabel(preview.kind)}) wurde erstellt.`);
            dialog.close();
            await onExported();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
        } finally {
            submit.disabled = blocked;
        }
    });
    dialog.append(form);
    document.body.append(dialog);
    dialog.showModal();
};

// Auf-/zuklappbarer Abschnitt der Übersicht; der Zustand bleibt beim Neuladen (z. B. nach einem
// Export) in `openSections` erhalten.
const sepaAccordion = (openSections, key, title, badge, children) => {
    const details = element('details', {className: 'event-helper-archive direct-debit-accordion', children: [
        element('summary', {children: [element('strong', {text: title}), element('span', {className: 'status-badge', text: badge})]}),
        element('div', {className: 'event-helper-archive-list', children}),
    ]});
    details.open = Boolean(openSections[key]);
    details.addEventListener('toggle', () => { openSections[key] = details.open; });

    return details;
};

// Nicht exportierbare Einträge nach Grund gefiltert (Reiter); ein Eintrag mit mehreren Gründen
// erscheint in jedem passenden Reiter. Der gewählte Reiter bleibt beim Neuladen erhalten (`state`).
const sepaObstacleSection = (entries, categories, state, renderTable) => {
    const panel = element('div');
    const strip = element('nav', {className: 'member-dialog-tab-strip', attributes: {'aria-label': 'Gründe'}});
    const tabs = [
        ['', `Alle (${entries.length})`],
        ...categories.map((category) => [category.kind, `${category.label} (${category.count})`]),
    ];
    if (!tabs.some(([kind]) => kind === state.obstacleKind)) state.obstacleKind = '';
    const render = () => {
        strip.replaceChildren(...tabs.map(([kind, label]) => {
            const button = element('button', {className: `sub-tab${kind === state.obstacleKind ? ' active' : ''}`, text: label, attributes: {type: 'button'}});
            button.addEventListener('click', () => { state.obstacleKind = kind; render(); });

            return button;
        }));
        panel.replaceChildren(renderTable(state.obstacleKind
            ? entries.filter((entry) => entry.obstacles.some((obstacle) => obstacle.kind === state.obstacleKind))
            : entries));
    };
    render();

    return element('div', {children: [strip, panel]});
};

const sepaTable = (headers, rows) => element('div', {className: 'table-scroll-area', children: [element('table', {className: 'data-table', children: [
    element('thead', {children: [element('tr', {children: headers.map((text) => element('th', {text}))})]}),
    element('tbody', {children: rows}),
]})]});

const sumAmounts = (entries) => entries.reduce((total, entry) => total + entry.amountCents, 0);

// Lastschrift-Übersicht aller Zahler (siehe `GetDirectDebitOverviewQuery`): oben die nicht
// exportierbaren mit Grund, darunter die exportierbaren. Ein Klick öffnet die Einzelvorschau
// (`openDirectDebitDialog`); „Alle exportieren“ erzeugt eine gemeinsame XML-Datei für alle
// exportierbaren Zahler mit den Vorgaben ihrer jeweiligen Einzelvorschau. Die Beträge stammen aus
// den gespeicherten Beiträgen; vor dem Einzug für ein neues Beitragsjahr lassen sich diese hier für
// das eingegebene Jahr neu berechnen (Beitragsalter zum Stichtag 31.12.).
const directDebitOverviewPanel = (kind = 'contribution') => {
    const body = element('div', {className: 'direct-debit-overview-body', children: [emptyState('Lastschriften werden geladen …')]});
    const year = contributionYearField(`direct-debit-recalculate-year-${kind}`);
    const recalculate = element('button', {className: 'secondary-button', text: 'Beiträge neu berechnen', attributes: {type: 'button'}});
    const exportAll = element('button', {className: 'button', text: 'Alle exportieren', attributes: {type: 'button'}});
    exportAll.disabled = true;
    const resetAll = element('button', {className: 'secondary-button direct-debit-reset', text: 'Alle Exporte zurücksetzen (Testsystem)', attributes: {type: 'button'}});
    resetAll.hidden = true;
    let overview = null;
    const state = {obstacleKind: ''};
    const openSections = {invalid: false, valid: false, withoutAmount: false, inactive: false};

    const table = (entries, withObstacles, withLeftAt = false) => sepaTable(
        ['Mitgl.-Nr.', 'Hauptnr.', 'Name', 'Vorname', 'IBAN', withLeftAt ? 'Austritt' : 'Betrag', ...(withObstacles ? ['Grund'] : [])],
        entries.map((entry) => {
            const row = element('tr', {className: 'member-row', attributes: {tabindex: '0', role: 'button'}, children: [
                ...[entry.memberNumber, entry.primaryMemberNumber, entry.lastName, entry.firstName, formatIban(entry.iban)]
                    .map((text) => element('td', {text})),
                withLeftAt
                    ? element('td', {text: entry.leftAt ? formatDateDE(entry.leftAt) : '–'})
                    : element('td', {className: 'direct-debit-amount', text: formatEuro(entry.amountCents)}),
                ...(withObstacles ? [element('td', {className: 'direct-debit-obstacles', text: entry.obstacles.map((obstacle) => obstacle.message).join(' ')})] : []),
            ]});
            const open = () => openDirectDebitDialog(entry.payerId, load, kind);
            row.addEventListener('click', open);
            row.addEventListener('keydown', (event) => { if (event.key === 'Enter') open(); });

            return row;
        }),
    );

    async function load() {
        try {
            overview = await request(`/api/admin/v1/direct-debits?kind=${encodeURIComponent(kind)}`);
        } catch (error) {
            body.replaceChildren(emptyState('Die Lastschriften konnten nicht geladen werden.'));
            toast(error.message, 'error');
            return;
        }
        exportAll.disabled = overview.valid.length === 0;
        exportAll.textContent = `Alle exportieren (${overview.valid.length})`;
        resetAll.hidden = !overview.resetAvailable;
        body.replaceChildren(
            sepaAccordion(openSections, 'invalid', 'Nicht exportierbar', String(overview.invalid.length), [
                element('p', {className: 'field-hint', text: 'Diese Zahler sind nicht im Sammelexport enthalten. Zum Prüfen oder Einzelexport einen Datensatz anklicken.'}),
                overview.invalid.length
                    ? sepaObstacleSection(overview.invalid, overview.obstacleCategories, state, (entries) => table(entries, true))
                    : emptyState('Keine – alle Zahler sind exportierbar.'),
            ]),
            sepaAccordion(openSections, 'valid', 'Exportierbar', `${overview.valid.length} · ${formatEuro(sumAmounts(overview.valid))}`, [
                overview.valid.length ? table(overview.valid, false) : emptyState('Keine exportierbaren Lastschriften.'),
            ]),
            ...(overview.withoutAmount.length ? [sepaAccordion(openSections, 'withoutAmount', 'Ohne abzubuchenden Betrag', String(overview.withoutAmount.length), [
                element('p', {className: 'field-hint', text: 'Aktive Mitglieder, bei denen mit den Vorgaben der Einzelvorschau nichts abzubuchen ist (z. B. beitragsfrei); sie sind nicht im Sammelexport enthalten.'}),
                table(overview.withoutAmount, false),
            ])] : []),
            ...(overview.inactive.length ? [sepaAccordion(openSections, 'inactive', 'Inaktive Mitglieder', String(overview.inactive.length), [
                element('p', {className: 'field-hint', text: 'Ausgetreten zum Beginn des Beitragsjahres – es wird nichts mehr abgebucht; nicht im Sammelexport enthalten.'}),
                table(overview.inactive, false, true),
            ])] : []),
        );
    }

    recalculate.addEventListener('click', async () => {
        const yearError = year.error();
        if (yearError) {
            toast(yearError, 'error');
            year.input.focus();
            return;
        }
        const selectedYear = year.input.value.trim();
        const confirmed = await confirmAction(
            `Beiträge für ${selectedYear} neu berechnen?`,
            `Der Beitrag wird für alle Mitglieder anhand der aktuellen Beitragssätze und Altersspannen neu berechnet. Alter und Kategorie gelten zum Stichtag 31.12.${selectedYear}. Das kann nicht rückgängig gemacht werden.`,
            'Neu berechnen',
        );
        if (!confirmed) return;
        recalculate.disabled = true;
        try {
            if (await recalculateAllContributions(selectedYear)) await load();
        } finally {
            recalculate.disabled = false;
        }
    });

    resetAll.addEventListener('click', async () => {
        resetAll.disabled = true;
        try {
            if (await resetDirectDebitExports()) await load();
        } finally {
            resetAll.disabled = false;
        }
    });

    exportAll.addEventListener('click', async () => {
        if (!overview?.valid.length) return;
        const dueDates = new Map();
        overview.valid.forEach((entry) => dueDates.set(entry.collectionDate, (dueDates.get(entry.collectionDate) || 0) + 1));
        const dueSummary = [...dueDates.entries()].sort(([left], [right]) => left.localeCompare(right))
            .map(([date, count]) => `${formatDateDE(date)} (${count})`).join(', ');
        const bookingNote = {
            contribution: 'Der Export wird in der Lastschrift-Historie festgehalten und rückt die „Nächste Buchung“ der Zahler vor.',
            work_assignment_surcharge: 'Der Export wird in der Lastschrift-Historie festgehalten; die Pauschale gilt damit für dieses Jahr als eingezogen.',
            one_time_charge: 'Der Export wird in der Lastschrift-Historie festgehalten; die Gebühren gelten danach als eingezogen.',
        }[kind];
        const confirmed = await confirmAction(
            `${directDebitKindLabel(kind)}: alle Lastschriften exportieren?`,
            `${overview.valid.length} Lastschriften (${directDebitKindLabel(kind)}) über insgesamt ${formatEuro(sumAmounts(overview.valid))} werden in eine XML-Datei exportiert — jeweils mit Positionen, Fälligkeit und Verwendungszweck der Einzelvorschau. Fälligkeiten: ${dueSummary}. ${bookingNote}`,
            'Exportieren',
        );
        if (!confirmed) return;
        exportAll.disabled = true;
        try {
            const file = await exportDirectDebitWithOptionalPin('/api/admin/v1/direct-debits/export', {
                payerIds: overview.valid.map((entry) => entry.payerId),
                kind,
            });
            if (!file) return;
            downloadFile(file);
            toast(`Die SEPA-Sammellastschriftdatei (${directDebitKindLabel(kind)}) wurde erstellt.`);
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            await load();
        }
    });

    return {
        panel: element('div', {className: 'member-dialog-panel', children: [
            // Neu berechnen betrifft Beitrag und Pauschale, nicht die Einmalgebühren.
            element('div', {className: 'direct-debit-overview-controls direct-debit-overview-actions', children: kind === 'one_time_charge' ? [resetAll, exportAll] : [year.field, recalculate, resetAll, exportAll]}),
            body,
        ]}),
        load,
    };
};

const formatHours = (minutes) => `${(minutes / 60).toLocaleString('de-DE', {maximumFractionDigits: 2})} Std.`;

// Gutschrift eines Zahler-Strangs im Detail (siehe `GetWorkAssignmentRefundDetailQuery`), aufgebaut
// wie die Lastschrift-Vorschau: Empfänger und Vereinskonto, je Mitglied Zuschlag und Einsätze, dann
// die Berechnung. Ist die Gutschrift überweisbar, lässt sich die Gutschrift hier auch einzeln als
// XML-Datei (pain.001) exportieren — z. B. vom Reiter „Arbeitseinsätze“ eines Mitglieds aus.
const openWorkAssignmentRefundDialog = async (payerMemberNumber, year, onExported = async () => {}) => {
    let detail;
    try {
        detail = await request(`/api/admin/v1/work-assignment-refunds/${encodeURIComponent(payerMemberNumber)}?year=${encodeURIComponent(year)}`);
    } catch (error) {
        toast(error.message, 'error');
        return;
    }
    const {entry} = detail;
    const exportable = entry.payerId !== null && entry.amountCents > 0 && entry.obstacles.length === 0;
    const dialog = element('dialog', {className: 'confirm-dialog direct-debit-dialog'});
    const message = formMessage();
    const close = element('button', {className: exportable ? 'secondary-button' : 'button', text: exportable ? 'Abbrechen' : 'Schließen', attributes: {type: 'button'}});
    const submit = element('button', {className: 'button', text: 'XML exportieren', attributes: {type: 'submit'}});
    const executionDate = field('Ausführungsdatum', 'work-assignment-refund-detail-execution-date', detail.defaultExecutionDate, 'date');

    const memberList = element('ul', {className: 'direct-debit-positions', children: detail.members.map((member) => element('li', {children: [
        element('strong', {text: `${member.name} · ${member.memberNumber}`}),
        element('div', {className: 'direct-debit-position', children: [
            element('span', {text: member.surchargeCents === null ? 'Kein Arbeitseinsatz-Zuschlag' : 'Arbeitseinsatz-Zuschlag'}),
            element('span', {className: 'direct-debit-position-amount', text: member.surchargeCents === null ? '–' : formatEuro(member.surchargeCents)}),
        ]}),
        ...(member.participations.length
            ? member.participations.map((participation) => element('div', {className: 'direct-debit-position', children: [
                element('span', {text: `${participation.eventTitle} (${formatDateDE(participation.eventDate)}${participation.eventTime ? `, ${participation.eventTime}` : ''})`}),
                element('span', {className: 'direct-debit-position-amount', text: formatHours(participation.minutes)}),
            ]}))
            : [element('small', {className: 'field-hint', text: `Keine Einsätze in ${detail.year}.`})]),
    ]}))});

    const form = element('form', {className: 'confirm-dialog-content', children: [
        element('p', {className: 'eyebrow', text: 'SEPA-Gutschrift'}),
        element('h2', {text: `Gutschrift für ${entry.firstName} ${entry.lastName} (${entry.memberNumber})`}),
        element('p', {className: 'field-hint', text: `Beitragsjahr ${detail.year} · Haushalt ${entry.primaryMemberNumber}`}),
        ...entry.obstacles.map((obstacle) => element('p', {className: 'failure-message', text: obstacle.message})),
        element('div', {className: 'direct-debit-columns', children: [
            element('section', {children: [
                element('h3', {text: 'Zahlungsempfänger'}),
                directDebitDataRow('Kontoinhaber', entry.payerId ? entry.recipientName : null),
                directDebitDataRow('IBAN', formatIban(entry.iban)),
                directDebitDataRow('Bank', detail.bankName),
            ]}),
            element('section', {children: [
                element('h3', {text: 'Auftraggeber (Vereinskonto)'}),
                directDebitDataRow('Name', detail.clubAccount.name),
                directDebitDataRow('IBAN', formatIban(detail.clubAccount.iban)),
                directDebitDataRow('BIC', detail.clubAccount.bic),
            ]}),
        ]}),
        element('h3', {text: 'Mitglieder und Einsätze'}),
        memberList,
        element('h3', {text: 'Berechnung'}),
        directDebitDataRow('Geleistete Stunden', formatHours(entry.workedMinutes)),
        directDebitDataRow('Satz je Stunde', `${formatEuro(detail.creditPerHourCents)} (Zuschlag ÷ ${entry.requiredHoursPerAssignment} Std. je Arbeitseinsatz)`),
        directDebitDataRow('Höchstbetrag', `${formatEuro(detail.totalSurchargeCents)} (${entry.liableMemberCount} × Arbeitseinsatz-Zuschlag)`),
        directDebitDataRow('Gutschrift', formatEuro(entry.creditCents)),
        directDebitDataRow('Bereits überwiesen', detail.refunds.length
            ? detail.refunds.map((refund) => `${formatEuro(refund.amountCents)} am ${formatDateDE(refund.exportedAt.slice(0, 10))}`).join(', ')
            : 'Noch nichts'),
        element('div', {className: 'member-payer-total', children: [element('span', {text: 'Betrag der Überweisung'}), element('span', {text: formatEuro(entry.amountCents)})]}),
        ...(exportable ? [fieldRow([executionDate])] : []),
        message,
        element('div', {className: 'confirm-dialog-actions', children: exportable ? [close, submit] : [close]}),
    ]});
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => dialog.remove());
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!exportable) return;
        message.textContent = '';
        submit.disabled = true;
        try {
            const file = await exportDirectDebitWithOptionalPin(`/api/admin/v1/work-assignment-refunds/${encodeURIComponent(entry.payerMemberNumber)}/export`, {
                year: detail.year,
                executionDate: executionDate.querySelector('input').value,
            }, 'SEPA-Gutschrift exportieren');
            if (!file) return;
            downloadFile(file);
            toast('Die SEPA-Überweisungsdatei wurde erstellt.');
            dialog.close();
            await onExported();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
        } finally {
            submit.disabled = false;
        }
    });
    dialog.append(form);
    document.body.append(dialog);
    dialog.showModal();
};

// Gutschrift der geleisteten Arbeitsstunden je Zahler-Strang (siehe `GetWorkAssignmentRefundOverviewQuery`):
// Beitragsjahr wählen, Ausführungsdatum festlegen und alle überweisbaren Gutschriften als eine
// SEPA-Überweisungsdatei (pain.001) exportieren. Bereits überwiesene Beträge zieht der Server ab.
const workAssignmentRefundPanel = () => {
    const body = element('div', {className: 'direct-debit-overview-body', children: [emptyState('Gutschriften werden geladen …')]});
    const yearField = selectField('Beitragsjahr', 'work-assignment-refund-year', [], '');
    const yearSelect = yearField.querySelector('select');
    const executionDateField = field('Ausführungsdatum', 'work-assignment-refund-execution-date', '', 'date');
    const executionDateInput = executionDateField.querySelector('input');
    const exportAll = element('button', {className: 'button', text: 'Alle exportieren', attributes: {type: 'button'}});
    exportAll.disabled = true;
    const resetAll = element('button', {className: 'secondary-button direct-debit-reset', text: 'Alle Exporte zurücksetzen (Testsystem)', attributes: {type: 'button'}});
    resetAll.hidden = true;
    let overview = null;
    const state = {obstacleKind: ''};
    const openSections = {invalid: false, valid: true, withoutAmount: false};

    const table = (entries, withObstacles) => sepaTable(
        ['Mitgl.-Nr.', 'Hauptnr.', 'Name', 'Vorname', 'IBAN', 'Stunden', 'Betrag', ...(withObstacles ? ['Grund'] : [])],
        entries.map((entry) => {
            const row = element('tr', {className: 'member-row', attributes: {tabindex: '0', role: 'button'}, children: [
                ...[entry.memberNumber, entry.primaryMemberNumber, entry.lastName, entry.firstName, formatIban(entry.iban), formatHours(entry.workedMinutes)]
                    .map((text) => element('td', {text})),
                element('td', {className: 'direct-debit-amount', text: formatEuro(entry.amountCents)}),
                ...(withObstacles ? [element('td', {className: 'direct-debit-obstacles', text: entry.obstacles.map((obstacle) => obstacle.message).join(' ')})] : []),
            ]});
            const open = () => openWorkAssignmentRefundDialog(entry.payerMemberNumber, overview.year, load);
            row.addEventListener('click', open);
            row.addEventListener('keydown', (event) => { if (event.key === 'Enter') open(); });

            return row;
        }),
    );

    const load = async () => {
        const year = yearSelect.value;
        try {
            overview = await request(`/api/admin/v1/work-assignment-refunds${year ? `?year=${encodeURIComponent(year)}` : ''}`);
        } catch (error) {
            body.replaceChildren(emptyState('Die Gutschriften konnten nicht geladen werden.'));
            toast(error.message, 'error');
            return;
        }
        yearSelect.replaceChildren(...overview.selectableYears.map((value) => element('option', {text: String(value), attributes: {value: String(value)}})));
        yearSelect.value = String(overview.year);
        if (!executionDateInput.value) executionDateInput.value = overview.defaultExecutionDate;
        exportAll.disabled = overview.valid.length === 0;
        exportAll.textContent = `Alle exportieren (${overview.valid.length})`;
        resetAll.hidden = !overview.resetAvailable;
        body.replaceChildren(
            element('p', {className: 'field-hint', text: 'Gutschrift je Zahler: geleistete Stunden des Zahlers und aller, für die er zahlt, × Satz je Stunde, höchstens deren Arbeitseinsatz-Zuschläge. Ein Selbstzahler im selben Haushalt erhält eine eigene Gutschrift. Bereits überwiesene Beträge des Jahres werden abgezogen.'}),
            sepaAccordion(openSections, 'invalid', 'Nicht überweisbar', String(overview.invalid.length), [
                element('p', {className: 'field-hint', text: 'Diese Gutschriften sind nicht in der Sammelüberweisung enthalten.'}),
                overview.invalid.length
                    ? sepaObstacleSection(overview.invalid, overview.obstacleCategories, state, (entries) => table(entries, true))
                    : emptyState('Keine – alle Gutschriften sind überweisbar.'),
            ]),
            sepaAccordion(openSections, 'valid', 'Überweisbar', `${overview.valid.length} · ${formatEuro(sumAmounts(overview.valid))}`, [
                overview.valid.length ? table(overview.valid, false) : emptyState('Keine überweisbaren Gutschriften.'),
            ]),
            ...(overview.withoutAmount.length ? [sepaAccordion(openSections, 'withoutAmount', 'Nichts zu überweisen', String(overview.withoutAmount.length), [
                element('p', {className: 'field-hint', text: 'Diese Zahler-Stränge haben Stunden geleistet, aber keinen Arbeitseinsatz-Zuschlag, oder ihre Gutschrift wurde bereits vollständig überwiesen.'}),
                table(overview.withoutAmount, false),
            ])] : []),
        );
    };

    yearSelect.addEventListener('change', () => load());
    resetAll.addEventListener('click', async () => {
        resetAll.disabled = true;
        try {
            if (await resetDirectDebitExports()) await load();
        } finally {
            resetAll.disabled = false;
        }
    });

    exportAll.addEventListener('click', async () => {
        if (!overview?.valid.length) return;
        if (!executionDateInput.value) {
            toast('Bitte ein Ausführungsdatum wählen.', 'error');
            return;
        }
        const confirmed = await confirmAction(
            'Alle Gutschriften exportieren?',
            `${overview.valid.length} Überweisungen über insgesamt ${formatEuro(sumAmounts(overview.valid))} für das Beitragsjahr ${overview.year} werden in eine XML-Datei exportiert, Ausführung am ${formatDateDE(executionDateInput.value)}. Der Export wird in der Gutschrift-Historie festgehalten, damit nicht doppelt überwiesen wird.`,
            'Exportieren',
        );
        if (!confirmed) return;
        exportAll.disabled = true;
        try {
            const file = await exportDirectDebitWithOptionalPin('/api/admin/v1/work-assignment-refunds/export', {
                year: overview.year,
                executionDate: executionDateInput.value,
                payerMemberNumbers: overview.valid.map((entry) => entry.payerMemberNumber),
            }, 'SEPA-Gutschrift exportieren');
            if (!file) return;
            downloadFile(file);
            toast('Die SEPA-Überweisungsdatei wurde erstellt.');
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            await load();
        }
    });

    return {
        panel: element('div', {className: 'member-dialog-panel', children: [
            element('div', {className: 'work-assignment-refund-controls', children: [yearField, executionDateField, exportAll]}),
            body,
        ]}),
        load,
    };
};

// SEPA-Overlay mit zwei Hauptreitern: Lastschriften (Unterreiter je Art: Mitgliedsbeiträge,
// Arbeitseinsatz-Pauschale, Einmalgebühren) und Gutschriften (geleistete Arbeitsstunden). Außer den
// Mitgliedsbeiträgen wird jeder Bereich erst beim ersten Öffnen geladen. Das Overlay hat immer volle
// Höhe; Kopf und Reiter bleiben stehen, nur der Inhalt scrollt.
const openDirectDebitOverviewDialog = async () => {
    const dialog = element('dialog', {className: 'activity-dialog direct-debit-overview-dialog'});
    const close = element('button', {className: 'event-help-close', text: '×', attributes: {type: 'button', 'aria-label': 'Dialog schließen'}});
    const closeButton = element('button', {className: 'secondary-button', text: 'Schließen', attributes: {type: 'button'}});
    const scrollArea = element('div', {className: 'direct-debit-overview-scroll'});
    const debitAreas = DIRECT_DEBIT_KINDS.map(([kind, label]) => ({label, ...directDebitOverviewPanel(kind), loaded: kind === 'contribution'}));
    const sections = [
        {label: 'Lastschriften', areas: debitAreas, active: debitAreas[0]},
        {label: 'Gutschriften', areas: [{label: 'Gutschriften (Arbeitsstunden)', ...workAssignmentRefundPanel(), loaded: false}]},
    ];
    sections[1].active = sections[1].areas[0];
    let activeSection = sections[0];
    const strip = element('nav', {className: 'member-dialog-tab-strip', attributes: {'aria-label': 'SEPA-Bereiche'}});
    const subStrip = element('nav', {className: 'member-dialog-tab-strip direct-debit-sub-tab-strip', attributes: {'aria-label': 'Art der Lastschrift'}});
    const tabButton = (label, isActive, onClick) => {
        const button = element('button', {className: `sub-tab${isActive ? ' active' : ''}`, text: label, attributes: {type: 'button', 'aria-pressed': String(isActive)}});
        button.addEventListener('click', onClick);

        return button;
    };
    const render = () => {
        strip.replaceChildren(...sections.map((section) => tabButton(section.label, section === activeSection, () => {
            activeSection = section;
            render();
        })));
        subStrip.hidden = activeSection.areas.length < 2;
        subStrip.replaceChildren(...activeSection.areas.map((area) => tabButton(area.label, area === activeSection.active, () => {
            activeSection.active = area;
            render();
        })));
        sections.forEach((section) => section.areas.forEach((area) => { area.panel.hidden = !(section === activeSection && area === section.active); }));
        scrollArea.scrollTop = 0;
        const area = activeSection.active;
        if (!area.loaded) {
            area.loaded = true;
            area.load();
        }
    };
    scrollArea.replaceChildren(...sections.flatMap((section) => section.areas.map((area) => area.panel)));
    render();

    closeButton.addEventListener('click', () => dialog.close());
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => dialog.remove());
    dialog.append(close, element('div', {className: 'activity-dialog-content direct-debit-overview-content', children: [
        element('div', {className: 'direct-debit-overview-header', children: [
            element('p', {className: 'eyebrow', text: 'SEPA'}),
            element('div', {className: 'direct-debit-overview-heading', children: [element('h2', {text: 'Lastschriften und Gutschriften'}), closeButton]}),
            strip,
            subStrip,
        ]}),
        scrollArea,
    ]}));
    document.body.append(dialog);
    dialog.showModal();
    await debitAreas[0].load();
};

/** SEPA-Gläubigerdaten des Vereins (siehe `DirectDebitCreditor`) — Voraussetzung für jeden Lastschrift-Export. */
const renderDirectDebitCreditorCard = (creditor, onSaved) => {
    const message = formMessage();
    const name = field('Name des Zahlungsempfängers', 'direct-debit-creditor-name', creditor.name || '');
    const creditorId = field('Gläubiger-Identifikationsnummer', 'direct-debit-creditor-id', creditor.creditorId || '');
    const iban = field('IBAN des Vereinskontos', 'direct-debit-creditor-iban', formatIban(creditor.iban) === '–' ? '' : formatIban(creditor.iban));
    const bic = field('BIC (optional)', 'direct-debit-creditor-bic', creditor.bic || '');
    const inputs = [name, creditorId, iban, bic].map((wrapper) => wrapper.querySelector('input'));
    const form = element('form', {className: 'compact-form contribution-rate-settings-card', children: [
        element('h3', {text: 'SEPA-Gläubigerdaten'}),
        element('p', {className: 'field-hint', text: creditor.complete
            ? 'Werden als Zahlungsempfänger in jede SEPA-Lastschriftdatei übernommen.'
            : 'Noch nicht vollständig — ohne Name, Gläubiger-ID und IBAN ist kein Lastschrift-Export möglich.'}),
        fieldRow([name, creditorId]),
        fieldRow([iban, bic]),
        message,
        element('button', {className: 'button', text: 'Speichern', attributes: {type: 'submit'}}),
    ]});
    if (!canEditModule('contribution_rates')) {
        inputs.forEach((input) => { input.disabled = true; });
        form.querySelector('button').hidden = true;
    }
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;
        message.textContent = '';
        try {
            const [nameValue, creditorIdValue, ibanValue, bicValue] = inputs.map((input) => input.value);
            await request('/api/admin/v1/direct-debit-creditor', {
                method: 'PUT',
                body: JSON.stringify({name: nameValue, creditorId: creditorIdValue, iban: ibanValue, bic: bicValue}),
            });
            toast('Gespeichert.');
            await onSaved();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
        } finally {
            button.disabled = false;
        }
    });

    return form;
};

// Fragt vor der Sammel-Neuberechnung das Beitragsjahr ab (Default: laufendes Jahr) — Alter und
// Kategorie (siehe `MemberContributionCalculator`) werden immer zum Stichtag 31.12. dieses Jahres
// ermittelt. Liefert das gewählte Jahr (`YYYY`) oder `null` bei „Abbrechen“.
const openRecalculateAllContributionsDialog = () => new Promise((resolve) => {
    const dialog = element('dialog', {className: 'confirm-dialog'});
    const message = formMessage();
    const {field: yearField, input: yearInput, error: yearError} = contributionYearField('recalculate-contributions-year');
    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const submit = element('button', {className: 'button', text: 'Neu berechnen', attributes: {type: 'submit'}});
    let answered = false;
    const finish = (result) => {
        answered = true;
        resolve(result);
        dialog.close();
    };
    const form = element('form', {className: 'confirm-dialog-content', children: [
        element('p', {className: 'eyebrow', text: 'Mitglieder'}),
        element('h2', {text: 'Beiträge neu berechnen'}),
        element('p', {text: 'Der Beitrag wird für alle Mitglieder anhand der aktuellen Beitragssätze und Altersspannen neu berechnet. Das kann nicht rückgängig gemacht werden.'}),
        yearField,
        element('small', {text: 'Alter und Kategorie werden laut Beitragsordnung zum Stichtag 31.12. dieses Jahres ermittelt: Wer im Beitragsjahr noch Geburtstag hat, zählt bereits ein Jahr älter.'}),
        message,
        element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
    ]});
    cancel.addEventListener('click', () => finish(null));
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        finish(null);
    });
    dialog.addEventListener('close', () => {
        if (!answered) resolve(null);
        dialog.remove();
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const error = yearError();
        if (error) {
            message.textContent = error;
            return;
        }
        finish(yearInput.value.trim());
    });
    dialog.append(form);
    document.body.append(dialog);
    dialog.showModal();
    yearInput.focus();
});

let memberSearchTerm = '';
let memberSortField = 'primaryMemberNumber';
let memberSortDirection = 'asc';
let memberStatusFilter = '';

// Laut Beitrags- und Kassenordnung ist eine Kündigung nur fristgemäß zum Jahresende möglich —
// ein gesetztes Austrittsdatum liegt praktisch immer auf den 31.12. des jeweiligen Jahres (siehe
// auch `GetMembershipDashboardQuery::$leavingAtYearEnd`/`$leftLastYearEnd`, dieselbe Definition).
const isLeavingAtYearEnd = (leftAt) => !!leftAt && leftAt === `${new Date().getFullYear()}-12-31`;
const isLeftLastYearEnd = (leftAt) => !!leftAt && leftAt === `${new Date().getFullYear() - 1}-12-31`;
// Läd bewusst nicht (mehr) blockierend: der reale Mitgliederbestand (aktuell ~1000
// Datensätze, Sage-GS-Import) lässt die Abfrage spürbar dauern. Kopf/Suche/Filter werden
// daher sofort gerendert, die Tabelle zeigt währenddessen einen Ladehinweis und wird ersetzt,
// sobald die Antwort da ist. `membersLoadToken` verwirft veraltete Antworten, falls Suche,
// Filter oder Tab in der Zwischenzeit erneut wechseln.
let membersLoadToken = 0;
const showMembers = () => {
    const heading = sectionHeading('Mitglieder', 'Stammdaten aller Vereinsmitglieder verwalten');
    const actions = [];
    if (canEditModule('members')) {
        const create = element('button', {className: 'button', text: '＋ Neues Mitglied', attributes: {type: 'button'}});
        create.addEventListener('click', () => openMemberDialog(null, showMembershipManagement));
        actions.push(create);
    }
    if (canEditModule('members')) {
        const recalculateAll = element('button', {className: 'secondary-button', text: 'Beiträge neu berechnen', attributes: {type: 'button'}});
        recalculateAll.addEventListener('click', async () => {
            const year = await openRecalculateAllContributionsDialog();
            if (!year) return;
            recalculateAll.disabled = true;
            try {
                if (await recalculateAllContributions(year)) await showMembershipManagement();
            } finally {
                recalculateAll.disabled = false;
            }
        });
        actions.push(recalculateAll);
    }
    if (canEditModule('members')) {
        const directDebits = element('button', {className: 'secondary-button', text: 'SEPA-Lastschriften/Gutschriften…', attributes: {type: 'button'}});
        directDebits.addEventListener('click', () => openDirectDebitOverviewDialog());
        actions.push(directDebits);
    }
    if (canEditModule('members')) {
        actions.push(actionMenu('Datenbank', [
            {label: 'Importieren …', run: () => openMemberImportDialog(showMembershipManagement)},
            {label: 'Exportieren …', run: () => openMemberExportDialog()},
        ]));
    }


    const search = searchField('Volltextsuche: Nummer, Name, Straße, PLZ, Ort, E-Mail, Telefon …', memberSearchTerm, async (value) => {
        memberSearchTerm = value;
        await showMembershipManagement();
    });

    const statusFilter = element('select', {attributes: {'aria-label': 'Nach Status filtern'}, children: [
        element('option', {text: 'Alle', attributes: {value: ''}}),
        element('option', {text: 'Aktiv', attributes: {value: 'active'}}),
        element('option', {text: 'Inaktiv', attributes: {value: 'inactive'}}),
        element('option', {text: 'Austritte zum Jahresende', attributes: {value: 'leaving_year_end'}}),
        element('option', {text: 'Austritte aus Vorjahr', attributes: {value: 'left_last_year_end'}}),
    ]});
    statusFilter.value = memberStatusFilter;
    statusFilter.addEventListener('change', async () => {
        memberStatusFilter = statusFilter.value;
        await showMembershipManagement();
    });

    const countLabel = element('span', {text: 'Mitglieder werden geladen …'});
    // `table-scroll-area` (nicht nur `.data-table` selbst) braucht die Overflow-Grenze: die
    // Tabelle steckt in einem Grid mit `1fr`-Spalte (`.admin-layout`), und ohne einen
    // Nachfahren mit `overflow-x`/`max-width` zwischen ihr und dem Grid-Item `.admin-workspace`
    // sprengt ihre (durch `white-space: nowrap` unzerteilbare) Breite die Spurbreite und
    // drückt die Sidebar-Spalte schmaler, statt selbst zu scrollen.
    const tableArea = element('div', {className: 'table-scroll-area', children: [emptyState('Mitglieder werden geladen …')]});

    workspace.replaceChildren(
        element('div', {className: 'management-header', children: [heading, element('div', {className: 'management-actions', children: actions})]}),
        element('div', {className: 'management-toolbar', children: [search, statusFilter, countLabel]}),
        tableArea,
    );

    const loadToken = ++membersLoadToken;
    (async () => {
        let data;
        try {
            const query = memberSearchTerm ? `?search=${encodeURIComponent(memberSearchTerm)}` : '';
            data = await request('/api/admin/v1/members' + query);
        } catch (error) {
            if (loadToken !== membersLoadToken) return;
            countLabel.textContent = '';
            tableArea.replaceChildren(emptyState('Die Mitgliederliste konnte nicht geladen werden.'));
            toast(error.message, 'error');
            return;
        }
        if (loadToken !== membersLoadToken) return;

        // Diese Liste ist — sofern gerade keine Suche aktiv ist — bereits die vollständige,
        // ungefilterte Mitgliederliste: dieselben Daten, die `loadPayerCandidates()` sonst per
        // eigenem Request nachladen würde. Hier direkt als Cache übernehmen, damit das Öffnen
        // eines Datensatzes (`openMemberDialog`) nicht zusätzlich "members" anfragt, sondern nur
        // noch den Haushalt lädt. Bei aktiver Suche bleibt ein zuvor gefüllter Cache unangetastet
        // (kein Überschreiben mit der gefilterten Teilmenge) und wird beim nächsten ungefilterten
        // Laden wieder aufgefrischt.
        if (!memberSearchTerm) payerCandidatesCache = Promise.resolve(data.items);

        const filteredItems = data.items.filter((memberItem) => {
            if (memberStatusFilter === 'active') return memberItem.active;
            if (memberStatusFilter === 'inactive') return !memberItem.active;
            if (memberStatusFilter === 'leaving_year_end') return isLeavingAtYearEnd(memberItem.leftAt);
            if (memberStatusFilter === 'left_last_year_end') return isLeftLastYearEnd(memberItem.leftAt);

            return true;
        });

        const columns = [
            {key: 'memberNumber', label: 'Mitgl.-Nr.'},
            {key: 'primaryMemberNumber', label: 'Hauptnr.'},
            {key: 'lastName', label: 'Name'},
            {key: 'firstName', label: 'Vorname'},
            {key: 'birthDate', label: 'Geburtsdatum'},
            {key: 'street', label: 'Straße'},
            {key: 'city', label: 'Ort'},
        ];
        const compareMemberValues = (left, right) => {
            if (left == null && right == null) return 0;
            if (left == null) return -1;
            if (right == null) return 1;

            return String(left).localeCompare(String(right), 'de', {numeric: true, sensitivity: 'base'});
        };

        const buildTable = () => {
            const sortedItems = [...filteredItems].sort((left, right) => {
                const direction = memberSortDirection === 'desc' ? -1 : 1;

                return compareMemberValues(left[memberSortField], right[memberSortField]) * direction;
            });
            const rows = sortedItems.map((memberItem) => {
                const exitStatus = memberExitStatus(memberItem.leftAt);
                const row = element('tr', {
                    className: exitStatus ? `member-row ${exitStatus.className}` : 'member-row',
                    attributes: {tabindex: '0', role: 'button', ...(exitStatus ? {title: exitStatus.text} : {})},
                    children: [
                        memberItem.memberNumber,
                        memberItem.primaryMemberNumber,
                        memberItem.lastName,
                        memberItem.firstName,
                        new Date(`${memberItem.birthDate}T00:00:00`).toLocaleDateString('de-DE'),
                        memberItem.street,
                        memberItem.city,
                    ].map((text) => element('td', {text})),
                });
                const open = async () => {
                    row.setAttribute('aria-busy', 'true');
                    try {
                        await openMemberById(memberItem.id, showMembershipManagement);
                    } catch (error) {
                        toast(error.message, 'error');
                    } finally {
                        row.removeAttribute('aria-busy');
                    }
                };
                row.addEventListener('click', open);
                row.addEventListener('keydown', (event) => { if (event.key === 'Enter') open(); });

                return row;
            });
            const headerCells = columns.map((column) => {
                const isActive = column.key === memberSortField;
                const arrow = isActive ? (memberSortDirection === 'asc' ? ' ▲' : ' ▼') : '';
                const th = element('th', {
                    className: 'sortable-column',
                    text: `${column.label}${arrow}`,
                    attributes: {
                        tabindex: '0',
                        role: 'button',
                        'aria-sort': isActive ? (memberSortDirection === 'asc' ? 'ascending' : 'descending') : 'none',
                    },
                });
                const toggleSort = () => {
                    if (memberSortField === column.key) {
                        memberSortDirection = memberSortDirection === 'asc' ? 'desc' : 'asc';
                    } else {
                        memberSortField = column.key;
                        memberSortDirection = 'asc';
                    }
                    const newTable = buildTable();
                    table.replaceWith(newTable);
                    table = newTable;
                };
                th.addEventListener('click', toggleSort);
                th.addEventListener('keydown', (event) => {
                    if (event.key !== 'Enter' && event.key !== ' ') return;
                    event.preventDefault();
                    toggleSort();
                });

                return th;
            });

            return element('table', {className: 'data-table', children: [
                element('thead', {children: [element('tr', {children: headerCells})]}),
                element('tbody', {children: rows}),
            ]});
        };
        let table = buildTable();

        countLabel.textContent = memberStatusFilter
            ? `${filteredItems.length} von ${data.total} Mitglieder`
            : `${data.total} Mitglieder`;
        tableArea.replaceChildren(filteredItems.length
            ? table
            : emptyState(data.items.length ? 'Keine Mitglieder für diesen Filter.' : 'Noch keine Mitglieder angelegt.'));
    })();
};

const openContributionRateDialog = (rate, existingRates, onSaved, settings) => {
    const suffix = rate?.id || 'new';
    const dialog = element('dialog', {className: 'activity-dialog'});
    const usedCategories = new Set(existingRates.map((item) => item.category).filter(Boolean));
    const category = !rate ? selectField('Kategorie', `rate-category-${suffix}`, [
        ['', 'Keine (benutzerdefiniert)'],
        ...Object.entries(CONTRIBUTION_CATEGORY_LABELS).filter(([value]) => !usedCategories.has(value)),
    ], '') : null;
    if (category) {
        category.append(element('small', {text: 'Eine der sechs festen Kategorien nur wählen, um sie nach einem Löschen neu anzulegen – sie wird sonst nicht in der automatischen Beitragsermittlung berücksichtigt.'}));
    }
    const label = field('Bezeichnung', `rate-label-${suffix}`, rate?.label || '');
    const amount = field('Betrag (Euro)', `rate-amount-${suffix}`, rate ? (rate.amountCents / 100).toFixed(2) : '0.00', 'number');
    amount.querySelector('input').step = '0.01';
    amount.querySelector('input').min = '0';
    const period = selectField('Zeitraum', `rate-period-${suffix}`, Object.entries(PAYMENT_INTERVAL_LABELS), rate?.period || 'yearly');
    const personGroup = selectField('Personenkreis', `rate-person-group-${suffix}`, [
        ['', 'Keiner (gilt für alle)'],
        ...Object.entries(PERSON_GROUP_LABELS),
    ], rate?.personGroup || '');
    personGroup.append(element('small', {text: 'Bei Zeitraum „Einmalig“ erforderlich – wird dann bei Neuanlage eines passenden Mitglieds automatisch berechnet (Familie nur beim Hauptmitglied).'}));
    const minAge = field('Altersspanne – von (Jahre, optional)', `rate-min-age-${suffix}`, rate?.minAge != null ? String(rate.minAge) : '', 'number');
    const maxAge = field('Altersspanne – bis einschließlich (Jahre, optional)', `rate-max-age-${suffix}`, rate?.maxAge != null ? String(rate.maxAge) : '', 'number');
    minAge.querySelector('input').min = '0';
    maxAge.querySelector('input').min = '0';

    const pending = rate?.pending || null;
    const validFrom = field('Gültig ab', `rate-valid-from-${suffix}`, settings.validFrom || '', 'date');
    validFrom.append(element('small', {className: 'field-hint', text: 'Ein zukünftiges Datum speichert alle Änderungen als Pending. Heute oder früher übernimmt sie sofort.'}));
    if (pending) {
        const plannedFields = [
            [label, 'label', pending.label],
            [amount, 'amountCents', formatEuro(pending.amountCents)],
            [period, 'period', PAYMENT_INTERVAL_LABELS[pending.period]],
            [personGroup, 'personGroup', PERSON_GROUP_LABELS[pending.personGroup] || 'Keiner (gilt für alle)'],
            [minAge, 'minAge', pending.minAge ?? 'Keine Untergrenze'],
            [maxAge, 'maxAge', pending.maxAge ?? 'Keine Obergrenze'],
            [validFrom, 'validFrom', formatDateDE(pending.validFrom)],
        ];
        plannedFields.forEach(([control, key, value]) => {
            if (key !== 'validFrom' && pending[key] === rate[key]) return;
            const hint = element('small', {className: 'field-hint', text: `wird geändert zu: ${value} ab ${formatDateDE(pending.validFrom)}`});
            hint.id = `${control.querySelector('input, select').id}-pending`;
            control.querySelector('input, select').setAttribute('aria-describedby', hint.id);
            control.append(hint);
        });
    }
    const message = formMessage();
    const submit = element('button', {className: 'button', text: rate ? 'Änderungen speichern' : 'Beitragssatz anlegen', attributes: {type: 'submit'}});
    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const close = element('button', {className: 'event-help-close', text: '×', attributes: {type: 'button', 'aria-label': 'Dialog schließen'}});
    const deleteButton = rate ? element('button', {className: 'secondary-button danger-button', text: 'Löschen', attributes: {type: 'button'}}) : null;
    if (deleteButton) {
        deleteButton.addEventListener('click', async () => {
            const warning = rate.category
                ? `„${rate.label}“ wird von der automatischen Beitragsermittlung genutzt und endgültig gelöscht. Bis sie neu angelegt wird, schlägt die Berechnung für betroffene Mitglieder fehl.`
                : `„${rate.label}“ wird endgültig gelöscht.`;
            const confirmed = await confirmAction('Beitragssatz löschen', warning, 'Löschen');
            if (!confirmed) return;
            deleteButton.disabled = true;
            try {
                await request(`/api/admin/v1/contribution-rates/${rate.id}`, {method: 'DELETE'});
                toast('Der Beitragssatz wurde gelöscht.');
                dialog.close();
                await onSaved();
            } catch (error) {
                toast(error.message, 'error');
                deleteButton.disabled = false;
            }
        });
    }
    const form = element('form', {className: 'activity-dialog-content', children: [
        element('header', {children: [
            element('div', {children: [
                element('p', {className: 'eyebrow', text: rate ? 'Beitragssatz bearbeiten' : 'Neuer Beitragssatz'}),
                element('h2', {text: rate ? (CONTRIBUTION_CATEGORY_LABELS[rate.category] || rate.label) : 'Beitragssatz anlegen'}),
                ...(rate && !rate.category ? [element('small', {text: 'Benutzerdefiniert – nicht Teil der automatischen Beitragsermittlung.'})] : []),
            ]}),
        ]}),
        ...(category ? [category] : []),
        label, amount, period, personGroup, minAge, maxAge,
        validFrom,
        message,
        element('div', {className: 'confirm-dialog-actions', children: [...(deleteButton ? [deleteButton] : []), cancel, submit]}),
    ]});
    label.querySelector('input').required = true;
    cancel.addEventListener('click', () => dialog.close());
    close.addEventListener('click', () => dialog.close());
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        submit.disabled = true;
        const minAgeValue = minAge.querySelector('input').value;
        const maxAgeValue = maxAge.querySelector('input').value;
        const payload = {
            ...(category ? {category: category.querySelector('select').value || null} : {}),
            label: label.querySelector('input').value,
            amountCents: Math.round(Number.parseFloat(amount.querySelector('input').value) * 100),
            period: period.querySelector('select').value,
            personGroup: personGroup.querySelector('select').value || null,
            minAge: minAgeValue === '' ? null : Number.parseInt(minAgeValue, 10),
            maxAge: maxAgeValue === '' ? null : Number.parseInt(maxAgeValue, 10),

        };
        const effectiveDate = validFrom.querySelector('input').value;
        const unchanged = rate && ['label', 'amountCents', 'period', 'personGroup', 'minAge', 'maxAge'].every((key) => payload[key] === rate[key]);
        if (rate && effectiveDate && !(unchanged && effectiveDate === (settings.validFrom || ''))) {
            payload.validFrom = effectiveDate;
        } else if (pending) {
            payload.pending = pending;
        }
        try {
            await request(rate ? `/api/admin/v1/contribution-rates/${rate.id}` : '/api/admin/v1/contribution-rates', {
                method: rate ? 'PUT' : 'POST',
                body: JSON.stringify(payload),
            });
            toast(rate ? 'Der Beitragssatz wurde gespeichert.' : 'Der Beitragssatz wurde angelegt.');
            dialog.close();
            await onSaved();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
            submit.disabled = false;
        }
    });
    dialog.addEventListener('close', () => dialog.remove());
    dialog.append(close, form);
    document.body.append(dialog);
    dialog.showModal();
};

/**
 * Das gemeinsame „gültig ab" für alle Beitragssätze (siehe `ContributionRateSettings`) — anders
 * als eine geplante Betragsänderung je Beitragssatz gilt dies für alle gemeinsam. Rückt
 * außerdem automatisch vor, sobald eine geplante Änderung greift (dann nur lesend sichtbar,
 * hier aber weiterhin von Hand überschreibbar).
 */
const renderContributionRateSettingsCard = (settings, onSaved) => {
    const message = formMessage();
    const validFrom = field('Gültig ab (für alle Beitragssätze)', 'contribution-rate-settings-valid-from', settings.validFrom || '', 'date');
    const form = element('form', {className: 'compact-form contribution-rate-settings-card', children: [
        element('h3', {text: 'Beitragsordnung'}),
        element('p', {className: 'field-hint', text: 'Gilt für alle Beitragssätze gemeinsam — wird in „Meine Mitgliedschaft" bei der Gesamtberechnung angezeigt. Rückt automatisch vor, sobald eine geplante Betragsänderung (siehe einzelne Beitragssätze unten) greift.'}),
        validFrom,
        message,
        element('button', {className: 'button', text: 'Speichern', attributes: {type: 'submit'}}),
    ]});
    if (!canEditModule('contribution_rates')) {
        validFrom.querySelector('input').disabled = true;
        form.querySelector('button').hidden = true;
    }
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            await request('/api/admin/v1/contribution-rate-settings', {
                method: 'PUT',
                body: JSON.stringify({validFrom: validFrom.querySelector('input').value || null}),
            });
            toast('Gespeichert.');
            await onSaved();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
        } finally {
            button.disabled = false;
        }
    });

    return form;
};

const showContributionRates = async () => {
    const data = await request('/api/admin/v1/contribution-rates');
    const settings = await request('/api/admin/v1/contribution-rate-settings');
    const creditor = await request('/api/admin/v1/direct-debit-creditor');
    const heading = sectionHeading('Beitragssätze', 'Bezeichnung, Betrag, Zeitraum und Altersspanne je Beitragssatz pflegen');
    if (canEditModule('contribution_rates')) {
        const create = element('button', {className: 'button', text: '＋ Neuer Beitragssatz', attributes: {type: 'button'}});
        create.addEventListener('click', () => openContributionRateDialog(null, data.items, showMembershipManagement, settings));
        heading.append(create);
    }
    const rows = data.items.map((rate) => {
        const ageRange = rate.minAge != null || rate.maxAge != null
            ? `${rate.minAge ?? '0'}–${rate.maxAge ?? '∞'} Jahre`
            : null;
        const isOnce = rate.period === 'once';
        const row = element('button', {
            className: 'activity-list-row',
            attributes: {type: 'button', ...(canEditModule('contribution_rates') ? {} : {disabled: 'disabled'})},
            children: [
                element('span', {className: 'activity-list-copy', children: [
                    element('strong', {text: CONTRIBUTION_CATEGORY_LABELS[rate.category] || rate.label}),
                    element('small', {text: [
                        rate.category ? rate.label : 'Benutzerdefiniert',
                        rate.personGroup ? PERSON_GROUP_LABELS[rate.personGroup] : null,
                        ageRange,
                        rate.pending ? `Änderung ab ${formatDateDE(rate.pending.validFrom)}` : null,
                    ].filter(Boolean).join(' · ')}),
                ]}),
                element('span', {className: 'status-badge', text: `${formatEuro(rate.amountCents)} · ${PAYMENT_INTERVAL_LABELS[rate.period] || rate.period}`}),
                ...(rate.status === 'pending' ? [element('span', {className: 'status-badge status-pending', text: 'Pending'})] : []),
                ...(isOnce ? [] : [element('span', {className: 'status-badge', text: `${formatEuro(rate.annualAmountCents)} / Jahr`})]),
                ...(canEditModule('contribution_rates') ? [element('span', {className: 'activity-list-edit', text: 'Bearbeiten ›'})] : []),
            ],
        });
        if (canEditModule('contribution_rates')) row.addEventListener('click', () => openContributionRateDialog(rate, data.items, showMembershipManagement, settings));

        return row;
    });
    workspace.replaceChildren(
        heading,
        element('div', {className: 'activity-list', children: rows.length ? rows : [emptyState('Keine Beitragssätze vorhanden.')]}),
        renderContributionRateSettingsCard(settings, showContributionRates),
        renderDirectDebitCreditorCard(creditor, showContributionRates),
    );
};

const MEMBER_MESSAGE_STATUS_LABELS = {new: 'Neu', in_progress: 'In Bearbeitung', resolved: 'Erledigt'};

/** Dialog „Mail an das Mitglied“: Empfänger mit der Adresse des Mitglieds bzw. Haushalts vorbelegt, Originalnachricht zitiert. */
const openMemberMessageReplyDialog = (item) => {
    const dialog = element('dialog', {className: 'confirm-dialog member-message-reply-dialog'});
    const message = formMessage();
    const submittedAt = new Date(item.submittedAt).toLocaleDateString('de-DE');
    const recipientField = field('An', 'member-message-recipient', item.memberEmail || '', 'email');
    const subjectField = field('Betreff', 'member-message-subject', `Ihre Nachricht vom ${submittedAt}`);
    const bodyField = field('Text', 'member-message-body', `Hallo ${item.memberName},\n\n\n\n---\nIhre Nachricht vom ${submittedAt}:\n${item.message}`, 'textarea');
    const recipientInput = recipientField.querySelector('input');
    const subjectInput = subjectField.querySelector('input');
    const bodyInput = bodyField.querySelector('textarea');
    [recipientInput, subjectInput, bodyInput].forEach((input) => input.required = true);
    bodyInput.rows = 12;
    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const submit = element('button', {className: 'button button-compact', text: 'Senden', attributes: {type: 'submit'}});
    const form = element('form', {className: 'confirm-dialog-content', children: [
        element('p', {className: 'eyebrow', text: 'Mail an das Mitglied'}),
        element('h2', {text: `${item.memberName} (${item.memberNumber})`}),
        ...(item.memberEmail ? [] : [element('p', {className: 'form-message', text: 'Für dieses Mitglied und seinen Haushalt ist keine E-Mail-Adresse hinterlegt.'})]),
        recipientField,
        subjectField,
        bodyField,
        message,
        element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
    ]});
    cancel.addEventListener('click', () => dialog.close());
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        submit.disabled = true;
        try {
            await request(`/api/admin/v1/member-messages/${item.id}/reply`, {method: 'POST', body: JSON.stringify({
                recipient: recipientInput.value,
                subject: subjectInput.value,
                body: bodyInput.value,
            })});
            toast('Die Mail wurde zum Versand übergeben.');
            dialog.close();
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
            submit.disabled = false;
        }
    });
    dialog.addEventListener('close', () => dialog.remove());
    dialog.append(form);
    document.body.append(dialog);
    dialog.showModal();
    bodyInput.focus();
    bodyInput.setSelectionRange(`Hallo ${item.memberName},\n\n`.length, `Hallo ${item.memberName},\n\n`.length);
};

const memberMessageCard = (item, refresh) => {
    const resolved = item.status === 'resolved';
    const mail = element('button', {className: 'secondary-button', text: 'Mail', attributes: {type: 'button', title: 'Mail an das Mitglied schreiben'}});
    mail.addEventListener('click', () => openMemberMessageReplyDialog(item));

    return element('article', {className: `management-card member-message-card status-${item.status}`, children: [
        element('header', {children: [
            element('strong', {text: `${item.memberName} (${item.memberNumber})`}),
            element('small', {text: `${MEMBER_MESSAGE_STATUS_LABELS[item.status] || item.status} · ${new Date(item.submittedAt).toLocaleString('de-DE')}`
                + (resolved ? ` · erledigt am ${new Date(item.updatedAt).toLocaleDateString('de-DE')}` : '')}),
        ]}),
        element('p', {text: item.message}),
        ...(item.memberEmail ? [element('small', {text: item.memberEmail})] : []),
        ...(canEditModule('member_messages') ? [element('div', {className: 'card-actions', children: [
            mail,
            resolved
                ? actionButton('Wieder öffnen', `/api/admin/v1/member-messages/${item.id}/status/new`, refresh, 'secondary-button', {success: 'Nachricht ist wieder offen.'})
                : actionButton('Erledigt', `/api/admin/v1/member-messages/${item.id}/status/resolved`, refresh, 'button', {success: 'Nachricht wurde als erledigt markiert.'}),
        ]})] : []),
    ]});
};

const membershipTabsBySlug = {
    dashboard: 'dashboard',
    mitglieder: 'members',
    beitragssaetze: 'rates',
    antraege: 'applications',
    nachrichten: 'messages',
    kuendigungen: 'cancellations',
};
const membershipSlugsByTab = Object.fromEntries(Object.entries(membershipTabsBySlug).map(([slug, tab]) => [tab, slug]));
let activeMembershipTab = null;

/**
 * Anzahl offener Mitgliedsanträge, -nachrichten und Kündigungen für die Reiterleiste, damit
 * Unbearbeitetes ohne Umschalten auffällt. Eine Anfrage mit reinen Zählungen; Bereiche ohne
 * Leserecht liefern `null`. Schlägt die Abfrage fehl, bleiben die Reiter ohne Zahl.
 */
const loadOpenMembershipCounts = () => request('/api/admin/v1/membership-open-counts').catch(() => ({}));
// Beim Reiterwechsel ändern sich die Zahlen nicht; neu gezählt wird beim Öffnen der
// Mitgliederverwaltung und nach jeder Aktion, die neu aufbaut (Aufruf ohne `reuseCounts`).
let openCountsRequest = null;

const showMembershipManagement = async (segments = [], {reuseCounts = false} = {}) => {
    if (segments[0] === 'mitglieder' && membershipTabsBySlug[segments[1]]) {
        activeMembershipTab = membershipTabsBySlug[segments[1]];
    }
    const tabs = [
        ...(hasModule('members') ? [['dashboard', 'Dashboard', showMembershipDashboard]] : []),
        ...(hasModule('members') ? [['members', 'Mitglieder', showMembers]] : []),
        ...(hasModule('contribution_rates') ? [['rates', 'Beitragssätze', showContributionRates]] : []),
        ...(hasModule('membership_applications') ? [['applications', 'Mitgliedsanträge', showMembership]] : []),
        ...(hasModule('member_messages') ? [['messages', 'Mitgliedernachrichten', showMemberMessages]] : []),
        ...(hasModule('members') ? [['cancellations', 'Kündigungen', showMemberCancellations]] : []),
    ];
    if (!tabs.some(([key]) => key === activeMembershipTab)) activeMembershipTab = tabs[0]?.[0] || null;
    if (activeMembershipTab) {
        setAdminPath(['mitglieder', membershipSlugsByTab[activeMembershipTab]], true);
    }
    if (!reuseCounts || !openCountsRequest) openCountsRequest = loadOpenMembershipCounts();

    const tabButtons = new Map();
    const tabStrip = element('nav', {className: 'sub-tab-strip', attributes: {'aria-label': 'Mitgliederverwaltung'}, children: tabs.map(([key, label]) => {
        const button = element('a', {
            className: `sub-tab${key === activeMembershipTab ? ' active' : ''}`,
            attributes: {href: adminPath('mitglieder', membershipSlugsByTab[key])},
            children: [element('span', {text: label})],
        });
        button.addEventListener('click', async (event) => {
            event.preventDefault();
            activeMembershipTab = key;
            setAdminPath(['mitglieder', membershipSlugsByTab[key]]);
            await whileNavigating(() => showMembershipManagement([], {reuseCounts: true}));
        });
        tabButtons.set(key, [button, label]);

        return button;
    })});
    // Die Zahlen kommen nach, ohne den Aufbau des Reiterinhalts aufzuhalten.
    openCountsRequest.then((openCounts) => tabButtons.forEach(([button, label], key) => {
        const open = openCounts[key] ?? 0;
        if (!open) return;
        button.setAttribute('aria-label', `${label} (${open} offen)`);
        button.append(element('span', {className: 'status-badge status-pending sub-tab-count', text: String(open), attributes: {'aria-hidden': 'true'}}));
    }));
    const active = tabs.find(([key]) => key === activeMembershipTab);
    if (!active) {
        workspace.replaceChildren(tabStrip, emptyState('Für diesen Zugang ist kein Bereich der Mitgliederverwaltung freigeschaltet.'));
        return;
    }
    // showMembers/showMembershipDashboard/showContributionRates/showMembership schreiben wie
    // jedes andere Modul direkt in `workspace`. Deren Ergebnis wird danach in ein Tab-Panel
    // umgehängt, damit Tab-Leiste und Inhalt gemeinsam sichtbar bleiben.
    await active[2]();
    const panel = element('div', {className: 'sub-tab-panel', children: [...workspace.children]});
    workspace.replaceChildren(tabStrip, panel);
};

export {showMembershipManagement};
