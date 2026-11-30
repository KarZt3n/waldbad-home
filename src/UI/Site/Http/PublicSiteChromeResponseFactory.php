<?php

namespace App\UI\Site\Http;

use App\Logic\Content\Footer\Dto\FooterLinkResponse;
use App\Logic\Content\Footer\Model\PageLinkMenu;
use App\Logic\Content\Footer\Query\GetPublicFooterLinksQuery;
use App\Logic\Content\Page\Query\GetNavigationQuery;
use App\Logic\Content\SocialMedia\Dto\SocialMediaLinkResponse;
use App\Logic\Content\SocialMedia\Query\GetPublicSocialMediaLinksQuery;

/**
 * Navigation, Footer und Social-Media-Leiste jeder öffentlichen Seite — gleiche Form für die
 * öffentlichen API-Endpunkte und die direkt ins HTML eingebetteten Daten (siehe `FrontendController`).
 */
readonly class PublicSiteChromeResponseFactory
{
    public function __construct(
        private GetNavigationQuery $navigation,
        private GetPublicFooterLinksQuery $footerLinks,
        private GetPublicSocialMediaLinksQuery $socialMediaLinks,
    ) {
    }

    /** @return list<array{id: string, label: string, slug: string, parentId: string|null}> */
    public function navigation(): array
    {
        return $this->navigation->execute();
    }

    /** @return list<array{label: string, slug: string}> */
    public function footerLinks(): array
    {
        return $this->links($this->footerLinks->execute(PageLinkMenu::Footer) ?? []);
    }

    /**
     * Seiten unter dem Personensymbol; `null`, solange das Menü nie gespeichert wurde (dann steht dort
     * weiter „Meine Mitgliedschaft“, siehe `buildMemberAccessNav`).
     *
     * @return list<array{label: string, slug: string}>|null
     */
    public function memberMenuLinks(): ?array
    {
        $links = $this->footerLinks->execute(PageLinkMenu::MemberMenu);

        return $links === null ? null : $this->links($links);
    }

    /**
     * @param list<FooterLinkResponse> $links
     * @return list<array{label: string, slug: string}>
     */
    private function links(array $links): array
    {
        return array_map(static fn (FooterLinkResponse $link): array => [
            'label' => $link->label,
            'slug' => $link->slug,
        ], $links);
    }

    /** @return list<array{platform: string, label: string, url: string}> */
    public function socialMediaLinks(): array
    {
        return array_map(static fn (SocialMediaLinkResponse $link): array => [
            'platform' => $link->platform,
            'label' => $link->label,
            'url' => $link->url,
        ], $this->socialMediaLinks->execute());
    }
}
