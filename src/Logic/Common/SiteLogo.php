<?php

namespace App\Logic\Common;

/**
 * Einzige Stelle für das mitgelieferte Vereinslogo. Kopfzeile (sofern unter „Seiten“ → „Logo“ kein
 * eigenes gewählt ist, siehe `SiteBranding`) und E-Mails (`FilesystemEmailLogoProvider`) verwenden
 * diesen Pfad relativ zum Web-Root `public/`. Favicons liegen verkleinert unter `public/icons/`.
 */
final class SiteLogo
{
    public const string DEFAULT_URL = '/downloads/waldbad-logo-webp.webp';
    public const string MAIL = '/downloads/waldbad-logo-mail.png';
}
