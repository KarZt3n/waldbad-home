<?php

namespace App\Logic\Content\Footer;

use App\Logic\Content\Footer\Model\FooterNavigation;
use App\Logic\Content\Footer\Model\PageLinkMenu;

interface FooterNavigationProviderInterface
{
    /** `null`, solange das Menü noch nie gespeichert wurde. */
    public function get(PageLinkMenu $menu): ?FooterNavigation;
}
