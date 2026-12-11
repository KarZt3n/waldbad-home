// Anmeldeseite der Redaktion: E-Mail-Adresse → Codeeingabe im selben Tab → Redaktion.

import {app, element, field, request, toast} from '../core.js';

/**
 * Der Token einer laufenden Anfrage (siehe `LoginToken`) bleibt nur in diesem Tab (`sessionStorage`),
 * damit nach einem Neuladen wieder die Codeeingabe erscheint. Der Code selbst wird nicht gespeichert.
 */
const LOGIN_STORAGE_KEY = 'waldbad.adminLogin';
const CODE_LENGTH = 6;

const storedLogin = () => {
    try {
        const stored = JSON.parse(window.sessionStorage.getItem(LOGIN_STORAGE_KEY) ?? 'null');

        return stored && typeof stored.token === 'string' && stored.expiresAt > Date.now() ? stored : null;
    } catch {
        return null;
    }
};
const storeLogin = (value) => {
    try {
        if (value === null) {
            window.sessionStorage.removeItem(LOGIN_STORAGE_KEY);
        } else {
            window.sessionStorage.setItem(LOGIN_STORAGE_KEY, JSON.stringify(value));
        }
    } catch {
        // Ohne sessionStorage (z. B. privater Modus) geht nur der Komfort nach dem Neuladen verloren.
    }
};

const loginCard = (children) => element('form', {
    className: 'login-card',
    children: [
        element('p', {className: 'eyebrow', text: 'Waldbad Borkheide'}),
        element('h1', {text: 'Redaktion'}),
        ...children,
    ],
});
const formMessage = (text) => {
    const message = element('p', {className: 'form-message', attributes: {'aria-live': 'polite'}});
    if (text) message.textContent = text;

    return message;
};
const showForm = (form) => app.replaceChildren(element('main', {className: 'login-shell', children: [form]}));

/**
 * Codeeingabe (siehe `renderMemberAccessCodeForm` in „Meine Mitgliedschaft“):
 * `autocomplete="one-time-code"` lässt iOS/macOS den Code aus Apple Mail vorschlagen, bei sechs
 * Ziffern wird automatisch abgeschickt. Nach der Anmeldung wird die Redaktion direkt aufgebaut.
 */
const renderCodeForm = (token) => {
    const message = formMessage();
    const codeField = field('Code aus der E-Mail', 'code', '', 'text');
    const input = codeField.querySelector('input');
    Object.assign(input, {required: true, autocomplete: 'one-time-code', inputMode: 'numeric', maxLength: 20, pattern: `\\d{${CODE_LENGTH}}`, placeholder: '123456'});
    input.classList.add('access-code-input');
    const submitButton = element('button', {className: 'button', text: 'Anmelden', attributes: {type: 'submit'}});
    const restartButton = element('button', {className: 'text-button', text: 'Neuen Code anfordern', attributes: {type: 'button'}});
    const form = loginCard([
        element('p', {text: 'Falls diese E-Mail-Adresse hinterlegt ist, haben wir dir eben einen sechsstelligen Code geschickt. Gib ihn hier ein – du kannst diese Seite dafür geöffnet lassen.'}),
        codeField,
        message,
        submitButton,
        restartButton,
    ]);

    let submitting = false;
    const submit = async () => {
        if (submitting || !form.reportValidity()) {
            return;
        }
        submitting = true;
        submitButton.disabled = true;
        try {
            const session = await request('/api/auth/v1/login', {method: 'POST', body: JSON.stringify({token, code: input.value})});
            storeLogin(null);
            const {mountAdminShell} = await import('./shell.js');
            await mountAdminShell(session);
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
            input.value = '';
            input.focus();
            submitting = false;
            submitButton.disabled = false;
        }
    };
    input.addEventListener('input', () => {
        const digits = input.value.replace(/\D/g, '').slice(0, CODE_LENGTH);
        if (digits !== input.value) {
            input.value = digits;
        }
        if (digits.length === CODE_LENGTH) {
            submit();
        }
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        submit();
    });
    restartButton.addEventListener('click', () => {
        storeLogin(null);
        renderLogin();
    });
    showForm(form);
    queueMicrotask(() => input.focus());
};

/**
 * Passwortlose Anmeldung: Die Antwort auf die Anfrage ist immer gleich und enthält immer einen
 * Token, unabhängig davon, ob die E-Mail-Adresse zu einem Redaktions-Benutzer gehört (siehe
 * `RequestLoginUseCase`); der Code kommt per Mail.
 */
const renderLogin = (initialMessage) => {
    app.onkeydown = null;
    const pending = initialMessage ? null : storedLogin();
    if (pending) {
        renderCodeForm(pending.token);
        return;
    }

    const message = formMessage(initialMessage);
    const emailField = field('E-Mail-Adresse', 'email', '', 'email');
    const form = loginCard([
        element('p', {text: 'Trage deine E-Mail-Adresse ein. Du erhältst per Mail einen Code, den du gleich hier eingibst. Er ist 10 Minuten gültig.'}),
        emailField,
        message,
        element('button', {className: 'button', text: 'Code anfordern', attributes: {type: 'submit'}}),
    ]);
    const emailInput = emailField.querySelector('input');
    emailInput.required = true;
    emailInput.autocomplete = 'email';
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = new FormData(form);
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            const result = await request('/api/auth/v1/login-requests', {
                method: 'POST',
                body: JSON.stringify({email: data.get('email')}),
            });
            storeLogin({token: result.accessToken, expiresAt: Date.now() + result.validMinutes * 60_000});
            renderCodeForm(result.accessToken);
        } catch (error) {
            message.textContent = error.message;
            toast(error.message, 'error');
            button.disabled = false;
        }
    });
    showForm(form);
};

export {renderLogin};
