<?php

namespace App\Logic\Content\Page\Query;

use App\Logic\Content\Extension\Model\PageExtension;
use App\Logic\Content\Page\Manager\PageManagerInterface;
use App\Logic\Content\Page\Model\ContentBlockType;
use App\Logic\Content\Page\Model\Page;

/**
 * Slug der veröffentlichten, sichtbaren Seite, die die Erweiterung als Block enthält — `null`, wenn es
 * keine gibt. Bei mehreren gewinnt die erste in Navigationsreihenfolge.
 */
readonly class FindPublishedExtensionPageSlugQuery
{
    public function __construct(private PageManagerInterface $manager)
    {
    }

    public function execute(PageExtension $extension): ?string
    {
        $pages = $this->manager->publishedPages();
        usort($pages, static fn (Page $left, Page $right): int => [$left->navigationPosition, $left->slug] <=> [$right->navigationPosition, $right->slug]);
        foreach ($pages as $page) {
            if (!$page->visible) {
                continue;
            }
            foreach ($page->blocks as $block) {
                if ($block->type === ContentBlockType::Extension && $block->extensionKey === $extension->value) {
                    return $page->slug;
                }
            }
        }

        return null;
    }
}
