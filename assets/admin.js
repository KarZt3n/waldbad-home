// Entrypoint für das Redaktions-Backend (siehe `templates/site/admin.html.twig`,
// `importmap.php`). Übernimmt nur den Login-/Sitzungsaufbau — der eigentliche Rahmen (Menü,
// Routing, Sitzungs-Timer) lebt in `admin/shell.js`, die Bereiche selbst in den übrigen
// `admin/*.js`-Modulen.

import './styles/app.css';
// Nach app.css: Stile, die nur die Redaktion braucht (öffentliche Seiten laden sie nicht).
import './styles/admin.css';
import {app, renderError, request} from './core.js';
import {renderLogin} from './admin/auth.js';
import {mountAdminShell} from './admin/shell.js';

const renderAdmin = async () => {
    let session;
    try {
        session = await request('/api/auth/v1/me');
    } catch {
        // Das Access-Token lebt nur 15 Minuten; wird die Redaktion nach einer längeren Pause, aber
        // innerhalb der Refresh-Frist neu geladen, wird die Sitzung über das Refresh-Token
        // fortgesetzt, dessen Antwort dieselbe Form wie `/me` hat.
        try {
            session = await request('/api/auth/v1/refresh', {method: 'POST'});
        } catch {
            renderLogin();
            return;
        }
    }

    await mountAdminShell(session);
};

if (app?.dataset.app === 'admin') renderAdmin().catch((error) => renderError(error.message));
