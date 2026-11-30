<?php

namespace App\Logic\Content\Footer\Dto;

readonly class FooterNavigationResponse
{
    /**
     * @param list<FooterPageResponse> $pages     Seiten im Footer, in Anzeigereihenfolge
     * @param list<FooterPageResponse> $available alle Seiten zur Auswahl
     * @param bool $configured ob das Menü schon einmal gespeichert wurde (sonst gilt die Vorbelegung)
     */
    public function __construct(
        public array $pages,
        public array $available,
        public bool $configured,
    ) {
    }
}
