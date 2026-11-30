// „Meine Mitgliedschaft“: eigenständige Ansicht unter `/meine-mitgliedschaft`. Ohne `?token=` das
// Anfrageformular (`renderMemberAccessRequestForm`), mit Token (Link aus der Zugangsmail) die
// Passwortabfrage (`renderMemberSelfServicePasswordGate`) vor den Mitgliedsdaten
// (`renderMemberSelfServiceData`). Das Anfrageformular gibt es zusätzlich als Seitenerweiterung
// (`member_self_service`, siehe `renderMemberSelfServiceExtension`) für eine im CMS gestaltete Seite.

import {
    app, contributionAge, element, field, fieldRow, FAMILY_ROLE_LABELS, formatDateDE, formatEuro, formMessage, MEMBER_FUNCTION_LABELS,
    PAYMENT_INTERVAL_LABELS, PAYMENT_METHOD_LABELS, request, SALUTATION_LABELS, toast,
} from '../core.js';
import {buildMemberAccessNav, buildSiteFooter, buildSiteHeader, buildSocialMediaBar, MEMBER_ACCESS_PATH, memberAccessHref} from './site-chrome.js';

// E-Mail-Einwilligung vorerst nicht anzeigen (Umschalter im Bearbeiten-Dialog und Zeile in den
// Kontaktdaten). Code, API und Bestätigungsseite bleiben erhalten — zum Einblenden auf `true` setzen.
const SHOW_EMAIL_CONSENT = false;
// „Rolle in der Familie“ in den Stammdaten vorerst nicht anzeigen — zum Einblenden auf `true` setzen.
const SHOW_FAMILY_ROLE = false;

const memberDataRow = (label, value) => element('div', {className: 'member-data-row', children: [
    element('span', {className: 'member-data-label', text: label}),
    element('span', {className: 'member-data-value', text: value === null || value === undefined || value === '' ? '–' : value}),
]});
/**
 * Beitrag + Arbeitseinsatz-Zuschlag eines einzelnen Mitglieds, aus den von der API gelieferten,
 * bereits in der DB hinterlegten Werten (keine Neuberechnung) — für die Haushaltssumme (siehe
 * `renderMemberSelfServiceTotal`) und die Kurzanzeige im Akkordeon-Kopf (siehe
 * `renderMemberSelfServiceData`).
 */
const memberTotalCents = (member) => (member.contributionAmountCents || 0) + (member.workAssignmentSurchargeCents || 0);
/**
 * Summe aus Beitrag + Arbeitseinsatz-Zuschlag über alle beitragspflichtigen Haushaltsmitglieder,
 * gruppiert nach Zahlungsintervall (i. d. R. nur eines, aber theoretisch könnten Haushaltsmitglieder
 * unterschiedliche Intervalle haben). `validFrom` (ISO-Datum oder null, siehe
 * `MemberAccessSessionResponse::$contributionRatesValidFrom`) verweist auf die zugrunde liegende
 * Beitragsordnung.
 */
/**
 * Fasst beitragspflichtige Haushaltsmitglieder nach Beitragssatz-Label + Betrag + Zahlungsintervall
 * zusammen, z. B. "2x Familie: Elternteil" oder "3x Arbeitseinsatz-Zuschlag" — für die
 * Kurzübersicht in `renderMemberSelfServiceTotal`.
 */
const groupMembersByAmount = (members, labelFn, amountFn) => {
    const groups = new Map();
    members.forEach((member) => {
        const label = labelFn(member);
        const cents = amountFn(member);
        if (!label || !cents) return;
        const key = `${label}|${cents}|${member.paymentInterval}`;
        const group = groups.get(key) || {label, cents, interval: member.paymentInterval, count: 0};
        group.count += 1;
        groups.set(key, group);
    });

    return [...groups.values()];
};
const formatDecimalHours = (totalMinutes) => {
    return (totalMinutes / 60).toLocaleString('de-DE', {
        maximumFractionDigits: 1,
    });
};
/**
 * Arbeitseinsatz-Gutschrift der ganzen Familie (siehe `WorkAssignmentCreditCalculator`, geleistete
 * Stunden über alle Haushaltsmitglieder aufsummiert — innerhalb der Familie übertragbar). Bewusst
 * getrennt vom „Gesamtbeitrag" oben dargestellt: die Gutschrift wird dort **nicht** abgezogen,
 * sondern ist eine gesonderte Rückzahlung.
 */
const renderWorkAssignmentCredit = (credit) => {
    // Über den ganzen Haushalt benötigte Gesamtstunden (je zuschlagspflichtigem Mitglied die
    // konfigurierten Stunden je Arbeitseinsatz, siehe `WorkAssignmentCreditConfig`) — Zielwert für
    // die „geleistet / benötigt“-Anzeige unten.
    const totalRequiredHours = credit.liableMemberCount * credit.requiredHoursPerAssignment;
    // Wie bei der Gutschrift selbst (`WorkAssignmentCreditCalculator::creditCents`, gedeckelt auf
    // `totalSurchargeCents`) werden auch die angezeigten Stunden auf das Maximum gedeckelt — mehr
    // geleistete Stunden bringen keine höhere Anzeige/Rückzahlung.
    const cappedWorkedMinutes = Math.min(credit.workedMinutes, totalRequiredHours * 60);

    return element('div', {className: 'member-self-service-work-assignment', children: [
    element('h4', {text: 'Geleistete Arbeitsstunden'}),
    memberDataRow('Zeitraum', `${formatDateDE(credit.periodFrom)} – ${formatDateDE(credit.periodTo)}`),
    memberDataRow('Arbeitseinsätze der Familie', `${credit.liableMemberCount}x mit je ${credit.requiredHoursPerAssignment} Stunden (${formatEuro(credit.creditPerHourCents)} pro Stunde)`),
    memberDataRow('Benötigte Stunden gesamt', `${totalRequiredHours} Stunden`),
    memberDataRow('Geleistete Stunden der ganzen Familie', `${formatDecimalHours(cappedWorkedMinutes)} von ${totalRequiredHours} Stunden`),
    element('div', {className: 'member-payer-total', children: [
        element('span', {text: 'Gutschrift (gesonderte Rückzahlung)'}),
        element('span', {text: formatEuro(credit.creditCents)}),
    ]}),
    ]});
};
const renderMemberSelfServiceTotal = (members, validFrom, workAssignmentCredit) => {
    const liableMembers = members.filter((member) => member.contributionLiable);
    const totalsByInterval = new Map();
    liableMembers.forEach((member) => {
        totalsByInterval.set(member.paymentInterval, (totalsByInterval.get(member.paymentInterval) || 0) + memberTotalCents(member));
    });

    const breakdownGroups = [
        ...groupMembersByAmount(liableMembers, (member) => member.contributionCategoryLabel, (member) => member.contributionAmountCents),
        ...groupMembersByAmount(liableMembers, () => 'Arbeitseinsatz-Zuschlag', (member) => member.workAssignmentSurchargeCents),
    ];

    return element('article', {className: 'management-card member-self-service-total', children: [
        element('h3', {text: 'Gesamtbeitrag'}),
        liableMembers.length
            ? [
                ...breakdownGroups.map((group) => memberDataRow(
                    `${group.count}x ${group.label}`,
                    `${formatEuro(group.cents * group.count)} (${PAYMENT_INTERVAL_LABELS[group.interval] || group.interval})`,
                )),
                ...[...totalsByInterval].map(([interval, cents]) => element('div', {className: 'member-payer-total', children: [
                    element('span', {text: 'Gesamtbeitrag'}),
                    element('span', {text: `${formatEuro(cents)} (${PAYMENT_INTERVAL_LABELS[interval] || interval})`}),
                ]})),
            ]
            : element('p', {className: 'empty-copy', text: 'Kein beitragspflichtiges Mitglied in diesem Haushalt.'}),
        ...(liableMembers.length ? [element('p', {className: 'field-hint', text: `ⓘ Laut Beitragsordnung zählt für den Beitrag das Alter, das im laufenden Jahr erreicht wird (Stichtag 31.12.${new Date().getFullYear()}) – nicht das heutige Alter. Wer im Laufe des Jahres noch Geburtstag hat, wird für den Beitrag also schon ab Jahresbeginn ein Jahr älter gerechnet.`})] : []),
        ...(validFrom ? [element('p', {className: 'field-hint', text: `Beitragsordnung / Beitragssätze – gültig ab ${formatDateDE(validFrom)}`})] : []),
        ...(workAssignmentCredit && workAssignmentCredit.liableMemberCount > 0 ? [renderWorkAssignmentCredit(workAssignmentCredit)] : []),
    ].flat()});
};
/**
 * Aktuell bewusst ohne Aufrufstelle: Backend + Overlay stehen fertig für später, aber es gibt
 * (auf Nutzer-Wunsch) noch keinen „Bearbeiten"-Button in `renderMemberSelfServiceData`, der hierhin
 * verzweigt — die Funktion also vorerst nicht entfernen, nur nicht verdrahten.
 *
 * Overlay, um Vor-/Nachname, Anschrift und Kontaktdaten eines Haushaltsmitglieds selbst zu pflegen
 * (siehe `UpdateMemberSelfServiceContactUseCase`) sowie die E-Mail-Einwilligung direkt zu setzen
 * (siehe `SetMemberEmailConsentSelfServiceUseCase`) — anders als bei der Redaktion (Doppel-Opt-in
 * per Mail) braucht es hier keine zusätzliche Bestätigung, da der Zugriff über Token+Passwort schon
 * beweist, dass die Person die E-Mail-Adresse kontrolliert. Beim Abbestellen geht trotzdem eine
 * „Schade..."-Mail mit Rückgängig-Link raus (siehe Backend), falls es ein Versehen war.
 *
 * `onSaved(session)` wird sowohl nach dem Speichern der Kontaktdaten (Dialog schließt danach) als
 * auch nach jedem Umschalten der E-Mail-Einwilligung (Dialog bleibt offen, nur Status/Button-Text
 * werden aktualisiert) aufgerufen, damit die dahinterliegende Ansicht immer den aktuellen Stand
 * zeigt.
 */
const openMemberSelfServiceEditDialog = (token, password, member, householdSize, onSaved) => {
    const dialog = element('dialog', {className: 'confirm-dialog member-self-service-edit-dialog'});
    const message = formMessage();

    const firstName = field('Vorname', `edit-first-name-${member.id}`, member.firstName);
    const lastName = field('Nachname', `edit-last-name-${member.id}`, member.lastName);
    const street = field('Straße', `edit-street-${member.id}`, member.street);
    const postalCode = field('PLZ', `edit-postal-code-${member.id}`, member.postalCode);
    const city = field('Ort', `edit-city-${member.id}`, member.city);
    const phone = field('Telefon (optional)', `edit-phone-${member.id}`, member.phone || '', 'tel');
    const email = field('E-Mail (optional)', `edit-email-${member.id}`, member.email || '', 'email');
    [firstName, lastName, street, postalCode, city].forEach((wrapper) => { wrapper.querySelector('input').required = true; });

    const applyToHousehold = element('input', {attributes: {type: 'checkbox'}});
    const applyToHouseholdField = householdSize > 1
        ? element('label', {className: 'check-field', children: [applyToHousehold, element('span', {text: 'Für die ganze Familie übernehmen'})]})
        : null;

    // E-Mail-Einwilligung: eigener, sofort wirkender Umschalter statt Teil des obigen Formulars —
    // an/abmelden ist ein eigenständiger Vorgang, kein Formularfeld, das erst mit „Speichern“ greift
    // (Button daher `type="button"`, auch wenn er innerhalb des <form> steht).
    let emailConsentGranted = member.emailConsent;
    const emailConsentStatus = element('p', {className: 'field-hint'});
    const emailConsentToggle = element('button', {className: 'secondary-button', attributes: {type: 'button'}});
    const updateEmailConsentDisplay = () => {
        emailConsentStatus.textContent = `E-Mail-Einwilligung erteilt: ${emailConsentGranted ? 'Ja' : 'Nein'}`;
        emailConsentToggle.textContent = emailConsentGranted ? 'Abmelden' : 'Anmelden';
    };
    updateEmailConsentDisplay();
    emailConsentToggle.addEventListener('click', async () => {
        emailConsentToggle.disabled = true;
        try {
            const granted = !emailConsentGranted;
            const session = await request('/api/public/v1/member-access/email-consent', {method: 'POST', body: JSON.stringify({
                token, password, memberId: member.id, granted,
            })});
            emailConsentGranted = granted;
            updateEmailConsentDisplay();
            toast(granted
                ? 'Die E-Mail-Einwilligung wurde erteilt.'
                : 'Die E-Mail-Einwilligung wurde widerrufen. Falls das ein Versehen war, kannst du es über den Link in der Mail dazu rückgängig machen.');
            onSaved(session);
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            emailConsentToggle.disabled = false;
        }
    });
    const emailConsentSection = element('div', {className: 'member-self-service-consent-section', children: [
        element('h3', {text: 'E-Mail-Einwilligung'}),
        emailConsentStatus,
        emailConsentToggle,
    ]});

    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const save = element('button', {className: 'button', text: 'Speichern', attributes: {type: 'submit'}});
    const form = element('form', {className: 'member-self-service-edit-form', children: [
        element('h2', {text: 'Angaben bearbeiten'}),
        fieldRow([firstName, lastName]),
        street,
        fieldRow([postalCode, city]),
        ...(applyToHouseholdField ? [applyToHouseholdField] : []),
        phone,
        email,
        ...(SHOW_EMAIL_CONSENT ? [emailConsentSection] : []),
        message,
        element('div', {className: 'confirm-dialog-actions member-self-service-edit-actions', children: [cancel, save]}),
    ]});
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => dialog.remove());
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        save.disabled = true;
        try {
            const session = await request('/api/public/v1/member-access/member-updates', {method: 'POST', body: JSON.stringify({
                token, password, memberId: member.id,
                firstName: firstName.querySelector('input').value,
                lastName: lastName.querySelector('input').value,
                street: street.querySelector('input').value,
                postalCode: postalCode.querySelector('input').value,
                city: city.querySelector('input').value,
                phone: phone.querySelector('input').value,
                email: email.querySelector('input').value,
                applyAddressToHousehold: applyToHousehold.checked,
            })});
            toast('Deine Angaben wurden gespeichert.');
            dialog.close();
            onSaved(session);
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
        } finally {
            save.disabled = false;
        }
    });

    dialog.append(element('div', {className: 'confirm-dialog-content', children: [form]}));
    document.body.append(dialog);
    dialog.showModal();
};
/**
 * Übergabe-Regeln beim Kündigen — Gegenstück zu `CancellationHandover` (PHP), das sie beim Absenden
 * verbindlich prüft. Verbleibend ist, wer weder gekündigt wird noch austritt noch schon gekündigt hat.
 */
const cancellationHandover = (members, selectedIds) => {
    const selected = members.filter((member) => selectedIds.includes(member.id));
    const candidates = members.filter((member) => !selectedIds.includes(member.id) && !member.leftAt && !member.pendingCancellationExitDate);
    const hasContact = (member) => Boolean(member.email || member.phone);
    const requiresSuccessor = selected.some((member) => (member.payerId === member.id && candidates.some((other) => other.payerId === member.id))
        || (member.memberNumber === member.primaryMemberNumber && candidates.some((other) => other.primaryMemberNumber === member.memberNumber)));
    const requiresContactRecipient = selected.some(hasContact) && candidates.length > 0 && !candidates.some(hasContact);

    return {candidates, requiresSuccessor, requiresContactRecipient};
};

/**
 * „Mitgliedschaft beenden“: Auswahl per Checkbox, wer gekündigt wird — einzelne Personen oder über
 * „Alle“ die gesamte Mitgliedschaft. Die Kündigung geht an die Mitgliederverwaltung und wird erst mit
 * deren Bestätigung wirksam (siehe `SubmitMemberCancellationUseCase`). Austritt ist immer zum 31.12.,
 * bei Eingang nach dem 30.09. erst zum Ende des Folgejahres — das Datum liefert der Server
 * (`session.cancellationExitDate`). Bleiben danach Personen übrig, für die eine gekündigte Person zahlt
 * bzw. deren Hauptmitglied sie ist, oder hätte niemand mehr Kontaktdaten, wird wie beim Löschen im
 * Backend nach Nachfolger und Kontakt-Empfänger gefragt.
 */
const openMemberCancellationDialog = (token, password, session, preselectedIds, onSaved) => {
    const dialog = element('dialog', {className: 'confirm-dialog'});
    const message = formMessage();
    const eligible = [...session.members]
        .filter((member) => !member.leftAt && !member.pendingCancellationExitDate)
        .sort((a, b) => a.birthDate.localeCompare(b.birthDate));
    const fullName = (member) => `${member.firstName} ${member.lastName}`;

    const memberBoxes = eligible.map((member) => element('input', {attributes: {
        type: 'checkbox', value: member.id, ...(preselectedIds.includes(member.id) ? {checked: 'checked'} : {}),
    }}));
    const allBox = element('input', {attributes: {type: 'checkbox'}});
    const selection = element('fieldset', {className: 'member-cancellation-selection', children: [
        element('legend', {text: 'Wer soll gekündigt werden?'}),
        ...(eligible.length > 1 ? [element('label', {className: 'check-field member-cancellation-all', children: [allBox, element('span', {text: 'Alle – gesamte Mitgliedschaft beenden'})]})] : []),
        ...eligible.map((member, index) => element('label', {className: 'check-field', children: [
            memberBoxes[index],
            element('span', {text: `${fullName(member)} (${member.memberNumber})`}),
        ]})),
    ]});

    const handoverArea = element('div', {className: 'member-cancellation-handover'});
    const candidateSelect = (label, name, candidates, previous) => element('label', {className: 'field', children: [
        element('span', {text: label}),
        element('select', {attributes: {name, required: 'required'}, children: [
            element('option', {text: 'Bitte wählen …', attributes: {value: ''}}),
            ...candidates.map((other) => element('option', {text: fullName(other), attributes: {value: other.id, ...(other.id === previous ? {selected: 'selected'} : {})}})),
        ]}),
    ]});
    // Wer zahlt, sieht unter „Meine Mitgliedschaft“ alle, für die er zahlt (siehe `MemberPayerGroupResolver`).
    const successorHint = (name) => `Nach unserer Bestätigung zahlt ${name} für die verbleibenden Personen und sieht sie dann hier alle.`;
    const selectedIds = () => memberBoxes.filter((box) => box.checked).map((box) => box.value);
    const update = () => {
        const ids = selectedIds();
        allBox.checked = ids.length === eligible.length;
        allBox.indeterminate = ids.length > 0 && ids.length < eligible.length;
        const previousSuccessor = handoverArea.querySelector('[name="successorMemberId"]')?.value || '';
        const previousContact = handoverArea.querySelector('[name="contactRecipientMemberId"]')?.value || '';
        const {candidates, requiresSuccessor, requiresContactRecipient} = cancellationHandover(session.members, ids);
        const children = [];
        if (requiresSuccessor) {
            const field = candidateSelect('Wer zahlt künftig die Beiträge bzw. wird Hauptmitglied?', 'successorMemberId', candidates, previousSuccessor);
            const note = element('span', {});
            const select = field.querySelector('select');
            const refreshNote = () => {
                const chosen = candidates.find((other) => other.id === select.value);
                note.textContent = successorHint(chosen ? fullName(chosen) : 'die gewählte Person');
            };
            select.addEventListener('change', refreshNote);
            refreshNote();
            children.push(field, element('p', {className: 'field-hint member-access-support', children: [
                element('span', {className: 'member-access-support-icon', text: 'ⓘ', attributes: {'aria-hidden': 'true'}}),
                note,
            ]}));
        }
        if (requiresContactRecipient) {
            children.push(
                candidateSelect('Wer übernimmt die Kontaktdaten (E-Mail, Telefon)?', 'contactRecipientMemberId', candidates, previousContact),
                element('p', {className: 'field-hint', text: 'Sonst wäre in der Familie niemand mehr per E-Mail oder Telefon erreichbar.'}),
            );
        }
        handoverArea.replaceChildren(...children);
        submit.disabled = ids.length === 0;
        submit.textContent = ids.length > 1 ? `Kündigung für ${ids.length} Personen absenden` : 'Kündigung absenden';
    };
    allBox.addEventListener('change', () => {
        memberBoxes.forEach((box) => { box.checked = allBox.checked; });
        update();
    });
    memberBoxes.forEach((box) => box.addEventListener('change', update));

    const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
    const submit = element('button', {className: 'button', text: 'Kündigung absenden', attributes: {type: 'submit'}});
    const form = element('form', {className: 'confirm-dialog-content', children: [
        element('p', {className: 'eyebrow', text: 'Mitgliedschaft beenden'}),
        element('p', {text: `Die Mitgliedschaft endet zum ${formatDateDE(session.cancellationExitDate)}.`}),
        element('p', {text: `Ein Austritt ist immer zum 31.12. möglich und muss laut Vereinssatzung bis zum 30.09. eingehen – danach gilt er zum Ende des folgenden Jahres.`}),
        selection,
        handoverArea,
        element('p', {text: 'Die Kündigung wird von uns geprüft und bestätigt; die Bestätigung erhältst du per E-Mail.'}),
        message,
        element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
    ]});
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => dialog.remove());
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const ids = selectedIds();
        if (!ids.length) return;
        const data = new FormData(form);
        submit.disabled = true;
        try {
            const updated = await request('/api/public/v1/member-access/cancellations', {method: 'POST', body: JSON.stringify({
                token, password, memberIds: ids,
                successorMemberId: data.get('successorMemberId') || '',
                contactRecipientMemberId: data.get('contactRecipientMemberId') || '',
            })});
            toast('Deine Kündigung ist eingegangen.');
            dialog.close();
            onSaved(updated);
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
            submit.disabled = false;
        }
    });
    update();
    dialog.append(form);
    document.body.append(dialog);
    dialog.showModal();
};
/**
 * Nur lesende Ansicht der eigenen Mitgliedsdaten (Stammdaten/Kontaktdaten/Vereinsdaten/
 * Beitragsdaten, siehe `MemberSelfServiceResponse`) für jede über den Token erreichbare Person
 * (i. d. R. der ganze Haushalt, siehe `RequestMemberAccessUseCase`) als aufklappbares Akkordeon
 * (nur bei genau einer Person direkt geöffnet) — Kopfzeile links Mitgliedsnummer/Name, rechts die
 * Gesamtkosten dieses Mitglieds —, sowie ein Formular, um dem Verein eine Nachricht zu schicken
 * (siehe `SendMemberMessageUseCase`). Jede Karte hat zusätzlich einen „Bearbeiten"-Button (siehe
 * `openMemberSelfServiceEditDialog`).
 */
const renderMemberSelfServiceData = (token, password, initialSession) => {
    const root = element('div', {className: 'member-self-service'});

    const build = (session) => {
        const cancelMembershipButton = (member) => {
            const button = element('button', {className: 'text-button member-self-service-cancel', text: 'Mitgliedschaft beenden', attributes: {type: 'button'}});
            button.addEventListener('click', () => openMemberCancellationDialog(token, password, session, [member.id], build));

            return element('div', {className: 'member-self-service-card-actions', children: [button]});
        };
        // Ältestes Haushaltsmitglied zuerst (Nutzer-Vorgabe) — bestimmt sowohl die Akkordeon- als
        // auch die Pulldown-Reihenfolge; `birthDate` ist ein ISO-Datum ("YYYY-MM-DD"), daher reicht
        // ein aufsteigender String-Vergleich.
        const sortedMembers = [...session.members].sort((a, b) => a.birthDate.localeCompare(b.birthDate));

        const memberCards = sortedMembers.map((member, index) => {
            // Angezeigt werden nur aktive Mitglieder; ein Austrittsdatum liegt daher immer in der Zukunft.
            // Hervorhebung wie in der Familienzugehörigkeit im Backend (gelb, Badge rechts vor dem Beitrag).
            const card = element('details', {className: `member-self-service-card${member.leftAt ? ' is-leaving' : ''}`, children: [
            element('summary', {children: [
                element('span', {className: 'member-self-service-summary-identity', children: [
                    element('span', {className: 'member-self-service-summary-number', text: member.memberNumber}),
                    element('span', {className: 'member-self-service-summary-name', text: `${member.firstName} ${member.lastName}`}),
                ]}),
                element('span', {className: 'member-self-service-summary-end', children: [
                    ...(member.leftAt ? [element('span', {className: 'status-badge member-exit-badge is-leaving', text: `Austritt zum ${formatDateDE(member.leftAt)}`})] : []),
                    ...(member.pendingCancellationExitDate ? [element('span', {className: 'status-badge status-pending', text: `Kündigung zum ${formatDateDE(member.pendingCancellationExitDate)} eingegangen`})] : []),
                    element('span', {className: 'member-self-service-summary-total', text: member.contributionLiable
                        ? `${formatEuro(memberTotalCents(member))} (${PAYMENT_INTERVAL_LABELS[member.paymentInterval] || member.paymentInterval})`
                        : 'Beitragsfrei'}),
                ]}),
            ]}),
            element('div', {className: 'member-self-service-card-body', children: [
                ...(!member.leftAt && !member.pendingCancellationExitDate ? [cancelMembershipButton(member)] : []),
                element('h4', {text: 'Stammdaten'}),
                memberDataRow('Mitgliedsnummer', member.memberNumber),
                memberDataRow('Anrede', SALUTATION_LABELS[member.salutation] || member.salutation),
                memberDataRow('Geburtsdatum', formatDateDE(member.birthDate)),
                ...(SHOW_FAMILY_ROLE ? [memberDataRow('Rolle in der Familie', FAMILY_ROLE_LABELS[member.familyRole] || member.familyRole)] : []),
                element('h4', {text: 'Kontaktdaten'}),
                memberDataRow('Adresse', `${member.street}, ${member.postalCode} ${member.city}`),
                memberDataRow('Telefon', member.phone),
                memberDataRow('E-Mail', member.email),
                ...(SHOW_EMAIL_CONSENT ? [memberDataRow('E-Mail-Einwilligung', member.emailConsent ? 'Ja' : 'Nein')] : []),
                element('h4', {text: 'Vereinsdaten'}),
                memberDataRow('Funktion', MEMBER_FUNCTION_LABELS[member.function] || member.function),
                memberDataRow('Status', member.active ? 'Aktives Mitglied' : 'Nicht mehr aktiv'),
                memberDataRow('Mitglied seit', formatDateDE(member.joinedAt)),
                ...(member.leftAt ? [memberDataRow('Austrittsdatum', formatDateDE(member.leftAt))] : []),
                ...(member.pendingCancellationExitDate ? [memberDataRow('Kündigung', `zum ${formatDateDE(member.pendingCancellationExitDate)} eingegangen, wird noch bestätigt`)] : []),
                element('h4', {text: 'Beitragsdaten'}),
                memberDataRow('Beitragspflichtig', member.contributionLiable ? 'Ja' : 'Nein (z. B. Vorstand)'),
                ...(member.contributionLiable ? [
                    memberDataRow(`Alter für den Beitrag ${new Date().getFullYear()}`, `${contributionAge(member.birthDate)} ${contributionAge(member.birthDate) === 1 ? 'Jahr' : 'Jahre'}`),
                    ...(member.contributionCategoryLabel ? [memberDataRow('Beitragssatz', member.contributionCategoryLabel)] : []),
                    memberDataRow('Beitrag', `${formatEuro(member.contributionAmountCents)} (${PAYMENT_INTERVAL_LABELS[member.paymentInterval] || member.paymentInterval})`),
                    ...(member.workAssignmentSurchargeCents ? [memberDataRow('Arbeitseinsatz-Zuschlag', `${formatEuro(member.workAssignmentSurchargeCents)} (${PAYMENT_INTERVAL_LABELS[member.paymentInterval] || member.paymentInterval})`)] : []),
                    member.payerName
                        ? memberDataRow('Zahlung', `über ${member.payerName}`)
                        : memberDataRow('Zahlweise', PAYMENT_METHOD_LABELS[member.paymentMethod] || member.paymentMethod),
                ] : []),
            ]}),
        ]});
        // Das erste (= älteste) Akkordeon ist aufgeklappt, alle anderen zugeklappt.
        if (index === 0) card.open = true;

        return card;
    });

    const memberSelect = element('select', {attributes: {name: 'memberId', id: 'member-message-member'}});
    sortedMembers.forEach((member) => memberSelect.append(element('option', {
        text: `${member.firstName} ${member.lastName} (${member.memberNumber})`,
        attributes: {value: member.id},
    })));
    const memberField = sortedMembers.length > 1
        ? element('label', {className: 'field', children: [element('span', {text: 'Für welche Person?'}), memberSelect]})
        : element('input', {attributes: {type: 'hidden', name: 'memberId', value: sortedMembers[0].id}});

    const message = formMessage();
    const messageForm = element('form', {className: 'public-form', children: [
        element('h2', {text: 'Nachricht senden'}),
        element('p', {text: 'Hat sich etwas geändert (z. B. Adresse, Telefonnummer) oder stimmt etwas nicht mehr? Schreib uns kurz.'}),
        memberField,
        field('Nachricht', 'message', '', 'textarea'),
        message,
        element('button', {className: 'button', text: 'Nachricht senden', attributes: {type: 'submit'}}),
    ]});
    messageForm.querySelector('[name="message"]').required = true;
    messageForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = new FormData(messageForm);
        const button = messageForm.querySelector('button');
        button.disabled = true;
        try {
            const result = await request('/api/public/v1/member-access/messages', {method: 'POST', body: JSON.stringify({
                token, password, memberId: data.get('memberId'), message: data.get('message'),
            })});
            messageForm.reset();
            message.textContent = result.message;
            message.classList.add('success');
            toast(result.message);
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
        } finally {
            button.disabled = false;
        }
    });

        root.replaceChildren(
            element('div', {className: 'member-self-service-header', children: [
                element('p', {className: 'field-hint', text: `Angemeldet mit ${session.email}`}),
                ...(session.members.some((member) => !member.leftAt && !member.pendingCancellationExitDate) ? [(() => {
                    const button = element('button', {className: 'text-button member-self-service-cancel', text: 'Mitgliedschaft beenden', attributes: {type: 'button'}});
                    button.addEventListener('click', () => openMemberCancellationDialog(token, password, session, [], build));

                    return button;
                })()] : []),
            ]}),
            renderMemberSelfServiceTotal(session.members, session.contributionRatesValidFrom, session.workAssignmentCredit),
            ...memberCards,
            messageForm,
        );
    };

    build(initialSession);

    return root;
};
/**
 * Fragt vor dem Anzeigen der Mitgliedsdaten das aus der Mail bekannte Passwort ab (zweiter Faktor
 * neben dem Token aus der URL, siehe `MemberAccessToken`) — es gibt keine serverseitige Sitzung,
 * daher wird das Passwort clientseitig gehalten und bei der Nachricht (`renderMemberSelfServiceData`)
 * erneut mitgeschickt statt nur einmalig geprüft. Passt Token oder Passwort nicht (z. B. auch
 * abgelaufen), erscheint dieselbe Fehlermeldung samt Link, um einen neuen Zugang anzufordern —
 * ohne erkennbaren Unterschied, welcher der beiden Faktoren nicht gepasst hat.
 */
const MEMBER_ACCESS_SUPPORT_EMAIL = 'it@waldbad-borkheide.de';
const memberAccessSupportNote = () => element('p', {className: 'field-hint member-access-support', children: [
    element('span', {className: 'member-access-support-icon', text: 'ⓘ', attributes: {'aria-hidden': 'true'}}),
    element('span', {children: [
        'Klappt die Anmeldung nicht – etwa weil keine E-Mail ankommt oder deine Daten nicht erkannt werden?',
        element('br'),
        'Dann schreib uns an ',
        element('a', {text: MEMBER_ACCESS_SUPPORT_EMAIL, attributes: {href: `mailto:${MEMBER_ACCESS_SUPPORT_EMAIL}`}}),
    ]}),
]});
const renderMemberSelfServicePasswordGate = (token) => {
    const container = element('div');
    const message = formMessage();
    const passwordField = field('Passwort', 'password', '', 'password');
    const form = element('form', {className: 'public-form', children: [
        element('h2', {text: 'Meine Mitgliedschaft'}),
        element('p', {text: 'Gib das Passwort aus der E-Mail ein, um deine Daten zu sehen.'}),
        passwordField,
        message,
        element('button', {className: 'button', text: 'Bestätigen', attributes: {type: 'submit'}}),
        element('a', {className: 'button', text: 'Neuen Zugang anfordern', attributes: {href: memberAccessHref()}}),
        memberAccessSupportNote(),
    ]});
    passwordField.querySelector('input').required = true;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const password = new FormData(form).get('password');
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            const session = await request('/api/public/v1/member-access/sessions', {method: 'POST', body: JSON.stringify({token, password})});
            container.replaceChildren(renderMemberSelfServiceData(token, password, session));
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
            button.disabled = false;
        }
    });

    container.append(form);

    return container;
};
/**
 * Formular, um über die E-Mail-Adresse + das Geburtsdatum einer Person aus dem Haushalt einen 30 Minuten gültigen
 * Zugangslink anzufordern (siehe `RequestMemberAccessUseCase`) — bewusst immer dieselbe
 * Erfolgsmeldung, unabhängig davon, ob die Kombination zu einem Mitglied gehört. Das Geburtsdatum
 * ist zusätzlich zur E-Mail-Adresse nötig, da diese meist für den ganzen Haushalt gleich ist.
 */
const renderMemberAccessRequestForm = () => {
    const message = formMessage();
    const emailField = field('E-Mail-Adresse', 'email', '', 'email');
    const birthDateField = field('Geburtsdatum', 'birthDate', '', 'date');
    const form = element('form', {className: 'public-form', children: [
        element('h2', {text: 'Zugang anfordern'}),
        element('p', {text: 'Gib die E-Mail-Adresse ein, die bei deiner Mitgliedschaft hinterlegt ist, und das Geburtsdatum einer Person aus deiner Familie – zum Beispiel deines oder das eines Kindes. Du erhältst per Mail einen Link, der 30 Minuten gültig ist.'}),
        emailField,
        birthDateField,
        message,
        element('button', {className: 'button', text: 'Zugangslink anfordern', attributes: {type: 'submit'}}),
        memberAccessSupportNote(),
    ]});
    emailField.querySelector('input').required = true;
    birthDateField.querySelector('input').required = true;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = new FormData(form);
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            const result = await request('/api/public/v1/member-access/tokens', {method: 'POST', body: JSON.stringify({email: data.get('email'), birthDate: data.get('birthDate')})});
            form.reset();
            message.textContent = result.message;
            message.classList.add('success');
            toast(result.message);
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
        } finally {
            button.disabled = false;
        }
    });

    return form;
};
const memberSelfServiceContent = (token) => token ? renderMemberSelfServicePasswordGate(token) : renderMemberAccessRequestForm();
/**
 * Seitenerweiterung „Meine Mitgliedschaft“ auf einer im CMS gestalteten Seite: das Formular „Zugang
 * anfordern“; der Link aus der Zugangsmail führt auf dieselbe Seite mit `?token=` und zeigt dann an
 * dieser Stelle Passwortabfrage und Mitgliedsdaten (siehe `RoutingMemberAccessLinkBuilder`). `token`
 * kommt aus der Adresse der aufgerufenen Seite (siehe `preparePublicPage`). In der
 * Redaktionsvorschau ein Hinweis statt des Formulars.
 */
const renderMemberSelfServiceExtension = ({preview = false, token = null} = {}) => preview
    ? element('p', {className: 'empty-copy', text: 'Hier erscheint im Frontend das Formular „Zugang anfordern“ bzw. mit dem Link aus der Zugangsmail die Passwortabfrage und die Mitgliedsdaten.'})
    : memberSelfServiceContent(token);
/**
 * „Meine Mitgliedschaft“ (siehe `MEMBER_ACCESS_PATH`) als eigenständige Ansicht, solange keine Seite
 * mit der Erweiterung veröffentlicht ist: ohne `?token=` das Anfrageformular, mit Token die
 * Passwortabfrage vor den Mitgliedsdaten.
 */
const renderMemberSelfServicePage = async (navigationTree) => {
    const content = memberSelfServiceContent(new URLSearchParams(window.location.search).get('token'));

    app.replaceChildren(
        buildSiteHeader(navigationTree, MEMBER_ACCESS_PATH, [buildMemberAccessNav()]),
        element('main', {
            className: 'page-shell',
            children: [
                element('section', {
                    className: 'page-hero',
                    children: [
                        element('p', {className: 'eyebrow', text: 'Waldbad · Borkheide'}),
                        element('h1', {text: 'Meine Mitgliedschaft'}),
                    ],
                }),
                element('div', {className: 'content-card', children: [content]}),
                buildSocialMediaBar(),
            ],
        }),
        buildSiteFooter(),
    );
};

export {renderMemberSelfServiceExtension, renderMemberSelfServicePage};
