<?php

namespace App\UI\Membership\MemberAccess\Http;

use App\Logic\Content\Extension\Model\PageExtension;
use App\Logic\Content\Page\Query\FindPublishedExtensionPageSlugQuery;
use App\Logic\Membership\MemberAccess\MemberAccessLinkBuilderInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Links in Mails zeigen auf die veröffentlichte Seite mit der Erweiterung „Meine Mitgliedschaft“ unter
 * ihrem aktuellen Slug; ohne solche Seite auf die feste Route `/meine-mitgliedschaft`. Ältere Mails mit
 * der festen Route leitet `FrontendController::memberAccess` weiter.
 */
readonly class RoutingMemberAccessLinkBuilder implements MemberAccessLinkBuilderInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private FindPublishedExtensionPageSlugQuery $extensionPage,
    ) {
    }

    public function buildEntry(): string
    {
        $slug = $this->extensionPage->execute(PageExtension::MemberSelfService);
        [$route, $parameters] = match ($slug) {
            null => ['public_member_access', []],
            'startseite' => ['public_home', []],
            default => ['public_page', ['slug' => $slug]],
        };

        return $this->urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
