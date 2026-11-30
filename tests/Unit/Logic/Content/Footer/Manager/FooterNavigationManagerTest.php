<?php

namespace App\Tests\Unit\Logic\Content\Footer\Manager;

use App\Logic\Content\Footer\FooterNavigationProcessorInterface;
use App\Logic\Content\Footer\FooterNavigationProviderInterface;
use App\Logic\Content\Footer\Manager\FooterNavigationManager;
use App\Logic\Content\Footer\Model\FooterNavigation;
use App\Logic\Content\Footer\Model\PageLinkMenu;
use App\Tests\Support\InMemoryModelCache;
use PHPUnit\Framework\TestCase;

final class FooterNavigationManagerTest extends TestCase
{
    public function testCachesAlsoTheNeverSavedStateAndInvalidatesOnSave(): void
    {
        $provider = $this->createMock(FooterNavigationProviderInterface::class);
        $provider->expects(self::exactly(2))->method('get')->willReturnOnConsecutiveCalls(null, new FooterNavigation(PageLinkMenu::Footer, ['p-a']));
        $processor = $this->createStub(FooterNavigationProcessorInterface::class);
        $processor->method('save')->willReturnArgument(0);
        $manager = new FooterNavigationManager($provider, $processor, new InMemoryModelCache());

        $before = [$manager->get(PageLinkMenu::Footer), $manager->get(PageLinkMenu::Footer)];
        self::assertSame([null, null], $before);

        $manager->save(new FooterNavigation(PageLinkMenu::Footer, ['p-a']));
        $after = [$manager->get(PageLinkMenu::Footer), $manager->get(PageLinkMenu::Footer)];
        self::assertSame([['p-a'], ['p-a']], array_map(static fn (?FooterNavigation $navigation): ?array => $navigation?->pageIds, $after));
    }

    public function testMenusAreCachedSeparately(): void
    {
        $provider = $this->createStub(FooterNavigationProviderInterface::class);
        $provider->method('get')->willReturnCallback(static fn (PageLinkMenu $menu): FooterNavigation => new FooterNavigation($menu, [$menu->value]));
        $manager = new FooterNavigationManager($provider, $this->createStub(FooterNavigationProcessorInterface::class), new InMemoryModelCache());

        $pageIds = static fn (PageLinkMenu $menu): ?array => $manager->get($menu)?->pageIds;
        self::assertSame([['default'], ['member_menu'], ['default']], [
            $pageIds(PageLinkMenu::Footer),
            $pageIds(PageLinkMenu::MemberMenu),
            $pageIds(PageLinkMenu::Footer),
        ]);
    }
}
