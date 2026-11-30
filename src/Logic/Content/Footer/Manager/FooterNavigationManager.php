<?php

namespace App\Logic\Content\Footer\Manager;

use App\Logic\Common\ModelCacheInterface;
use App\Logic\Content\Footer\FooterNavigationProcessorInterface;
use App\Logic\Content\Footer\FooterNavigationProviderInterface;
use App\Logic\Content\Footer\Model\FooterNavigation;
use App\Logic\Content\Footer\Model\PageLinkMenu;

/**
 * Footer und Benutzermenü stehen auf jeder öffentlichen Seite und werden deshalb serverseitig
 * gecacht — auch der Zustand „noch nie gespeichert“ (`null`), damit dann nicht jede Anfrage die
 * Datenbank fragt.
 */
readonly class FooterNavigationManager implements FooterNavigationManagerInterface
{
    // Eigener Präfix statt des früheren Schlüssels `footer_navigation`: dort liegen noch Objekte ohne Menü.
    private const string CACHE_KEY_PREFIX = 'page_link_menu.';

    public function __construct(
        private FooterNavigationProviderInterface $provider,
        private FooterNavigationProcessorInterface $processor,
        private ModelCacheInterface $cache,
    ) {
    }

    public function get(PageLinkMenu $menu): ?FooterNavigation
    {
        $cached = $this->cache->load(self::CACHE_KEY_PREFIX.$menu->value);
        if (is_array($cached) && array_key_exists('navigation', $cached)
            && ($cached['navigation'] === null || $cached['navigation'] instanceof FooterNavigation)) {
            return $cached['navigation'];
        }
        $navigation = $this->provider->get($menu);
        $this->cache->store(self::CACHE_KEY_PREFIX.$menu->value, ['navigation' => $navigation]);

        return $navigation;
    }

    public function save(FooterNavigation $navigation): FooterNavigation
    {
        $saved = $this->processor->save($navigation);
        $this->cache->invalidate(self::CACHE_KEY_PREFIX.$navigation->menu->value);

        return $saved;
    }
}
