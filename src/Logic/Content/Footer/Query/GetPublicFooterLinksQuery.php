<?php

namespace App\Logic\Content\Footer\Query;

use App\Logic\Content\Footer\Dto\FooterLinkResponse;
use App\Logic\Content\Footer\Manager\FooterNavigationManagerInterface;
use App\Logic\Content\Footer\Model\FooterNavigation;
use App\Logic\Content\Footer\Model\PageLinkMenu;
use App\Logic\Content\Page\Manager\PageManagerInterface;
use App\Logic\Content\Page\Model\Page;

/**
 * Links eines Seitenmenüs der Website: nur veröffentlichte, sichtbare Seiten, beschriftet mit ihrer
 * Navigationsbezeichnung. `null` bei einem nie gespeicherten Menü ohne Vorbelegung (Benutzermenü:
 * dort bleibt dann der feste Link „Meine Mitgliedschaft“).
 */
readonly class GetPublicFooterLinksQuery
{
    public function __construct(
        private FooterNavigationManagerInterface $manager,
        private PageManagerInterface $pageManager,
    ) {
    }

    /** @return list<FooterLinkResponse>|null */
    public function execute(PageLinkMenu $menu): ?array
    {
        $navigation = $this->manager->get($menu);
        if ($navigation === null && $menu->defaultPageSlugs() === null) {
            return null;
        }
        $pages = array_values(array_filter($this->pageManager->publishedPages(), static fn (Page $page): bool => $page->visible));
        $navigation ??= FooterNavigation::defaults($menu, $pages);

        return array_map(
            static fn (Page $page): FooterLinkResponse => new FooterLinkResponse($page->navigationLabel, $page->slug),
            $navigation->pagesIn($pages),
        );
    }
}
