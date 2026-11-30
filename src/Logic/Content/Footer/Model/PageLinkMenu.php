<?php

namespace App\Logic\Content\Footer\Model;

/**
 * Redaktionell gepflegte Seitenmenüs der Website (siehe `FooterNavigation`). Der Wert ist zugleich die
 * Kennung der gespeicherten Zeile; `default` ist der Footer aus der Zeit, als es nur ihn gab.
 */
enum PageLinkMenu: string
{
    case Footer = 'default';
    case MemberMenu = 'member_menu';

    public function label(): string
    {
        return match ($this) {
            self::Footer => 'Footer',
            self::MemberMenu => 'Benutzermenü',
        };
    }

    /**
     * Vorbelegung, solange das Menü noch nie gespeichert wurde; `null` = keine Vorbelegung aus Seiten
     * (das Benutzermenü zeigt dann weiter den festen Link „Meine Mitgliedschaft“).
     *
     * @return list<string>|null
     */
    public function defaultPageSlugs(): ?array
    {
        return match ($this) {
            self::Footer => ['impressum', 'kontakt', 'gaestebuch', 'unterstuetzer'],
            self::MemberMenu => null,
        };
    }
}
