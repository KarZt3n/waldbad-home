<?php

namespace App\Logic\Content\Footer\Manager;

use App\Logic\Content\Footer\Model\FooterNavigation;
use App\Logic\Content\Footer\Model\PageLinkMenu;

interface FooterNavigationManagerInterface
{
    /** `null`, solange das Menü noch nie gespeichert wurde. */
    public function get(PageLinkMenu $menu): ?FooterNavigation;

    public function save(FooterNavigation $navigation): FooterNavigation;
}
