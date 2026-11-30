<?php

namespace App\Logic\Content\Footer\Model;

use App\Logic\Common\Exception\BusinessRuleViolationException;
use App\Logic\Content\Page\Model\Page;

/**
 * Seiten eines Seitenmenüs (Footer oder Benutzermenü unter dem Personensymbol, siehe `PageLinkMenu`),
 * in Anzeigereihenfolge. Im Footer ist der Link „Redaktion“ keine CMS-Seite und steht immer fest am
 * Ende (siehe `buildSiteFooter`).
 */
readonly class FooterNavigation
{
    public const int MAX_PAGES = 20;

    /**
     * @param list<string> $pageIds
     */
    public function __construct(public PageLinkMenu $menu, public array $pageIds)
    {
        if (count($pageIds) > self::MAX_PAGES) {
            throw new BusinessRuleViolationException(sprintf('Im %s sind höchstens %d Seiten möglich.', $menu->label(), self::MAX_PAGES));
        }
        if (count(array_unique($pageIds)) !== count($pageIds)) {
            throw new BusinessRuleViolationException(sprintf('Eine Seite ist mehrfach im %s eingetragen.', $menu->label()));
        }
    }

    /**
     * Vorbelegung eines noch nie gespeicherten Menüs (siehe `PageLinkMenu::defaultPageSlugs()`).
     *
     * @param list<Page> $pages
     */
    public static function defaults(PageLinkMenu $menu, array $pages): self
    {
        $pageIds = [];
        foreach ($menu->defaultPageSlugs() ?? [] as $slug) {
            foreach ($pages as $page) {
                if ($page->slug === $slug) {
                    $pageIds[] = $page->id;
                    break;
                }
            }
        }

        return new self($menu, $pageIds);
    }

    /**
     * Ordnet `$pages` in Footer-Reihenfolge; nicht (mehr) vorhandene Seiten entfallen.
     *
     * @param list<Page> $pages
     * @return list<Page>
     */
    public function pagesIn(array $pages): array
    {
        $byId = [];
        foreach ($pages as $page) {
            $byId[$page->id] = $page;
        }
        $ordered = [];
        foreach ($this->pageIds as $pageId) {
            if (isset($byId[$pageId])) {
                $ordered[] = $byId[$pageId];
            }
        }

        return $ordered;
    }
}
