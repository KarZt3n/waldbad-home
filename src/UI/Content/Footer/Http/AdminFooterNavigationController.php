<?php

namespace App\UI\Content\Footer\Http;

use App\Logic\Content\Footer\Dto\FooterPageResponse;
use App\Logic\Content\Footer\Model\FooterNavigation;
use App\Logic\Content\Footer\Model\PageLinkMenu;
use App\Logic\Content\Footer\Query\GetFooterNavigationQuery;
use App\Logic\Content\Footer\UseCase\UpdateFooterNavigationUseCase;
use App\Logic\IdentityAccess\Authorization\PageAuthorizationService;
use App\UI\IdentityAccess\Security\AuthenticatedUser;
use App\UI\IdentityAccess\Security\Permission;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * „Seiten“ → „Footer“ bzw. „Benutzermenü“: welche Seiten in welcher Reihenfolge im Footer bzw. im
 * Menü unter dem Personensymbol aller Seiten stehen.
 */
class AdminFooterNavigationController extends AbstractController
{
    public function __construct(private readonly PageAuthorizationService $authorization)
    {
    }

    #[Route('/api/admin/v1/footer-navigation', name: 'api_admin_footer_navigation_get', methods: ['GET'])]
    public function get(GetFooterNavigationQuery $query): JsonResponse
    {
        return $this->show(PageLinkMenu::Footer, $query);
    }

    #[Route('/api/admin/v1/footer-navigation', name: 'api_admin_footer_navigation_update', methods: ['PUT'])]
    public function update(Request $request, UpdateFooterNavigationUseCase $useCase, GetFooterNavigationQuery $query, #[CurrentUser] AuthenticatedUser $user): JsonResponse
    {
        return $this->save(PageLinkMenu::Footer, $request, $useCase, $query, $user);
    }

    #[Route('/api/admin/v1/member-menu-navigation', name: 'api_admin_member_menu_navigation_get', methods: ['GET'])]
    public function getMemberMenu(GetFooterNavigationQuery $query): JsonResponse
    {
        return $this->show(PageLinkMenu::MemberMenu, $query);
    }

    #[Route('/api/admin/v1/member-menu-navigation', name: 'api_admin_member_menu_navigation_update', methods: ['PUT'])]
    public function updateMemberMenu(Request $request, UpdateFooterNavigationUseCase $useCase, GetFooterNavigationQuery $query, #[CurrentUser] AuthenticatedUser $user): JsonResponse
    {
        return $this->save(PageLinkMenu::MemberMenu, $request, $useCase, $query, $user);
    }

    private function show(PageLinkMenu $menu, GetFooterNavigationQuery $query): JsonResponse
    {
        $this->denyAccessUnlessGranted(Permission::PagesView->value);

        return $this->navigation($menu, $query);
    }

    private function save(PageLinkMenu $menu, Request $request, UpdateFooterNavigationUseCase $useCase, GetFooterNavigationQuery $query, AuthenticatedUser $user): JsonResponse
    {
        $this->denyAccessUnlessGranted(Permission::PagesView->value);
        $this->authorization->assertCanEditFooterNavigation($user->pageAuthorizationContext());
        $useCase->execute($menu, $this->pageIds($request));

        return $this->navigation($menu, $query);
    }

    /** @return list<string> */
    private function pageIds(Request $request): array
    {
        $rawPageIds = $request->getPayload()->all('pageIds');
        if (!array_is_list($rawPageIds) || count($rawPageIds) > FooterNavigation::MAX_PAGES) {
            throw new BadRequestHttpException(sprintf('„pageIds“ muss eine Liste mit höchstens %d Seiten sein.', FooterNavigation::MAX_PAGES));
        }
        $pageIds = [];
        foreach ($rawPageIds as $rawPageId) {
            if (!is_string($rawPageId) || trim($rawPageId) === '') {
                throw new BadRequestHttpException('Jede Seite im Menü braucht eine gültige Kennung.');
            }
            $pageIds[] = trim($rawPageId);
        }

        return $pageIds;
    }

    private function navigation(PageLinkMenu $menu, GetFooterNavigationQuery $query): JsonResponse
    {
        $response = $query->execute($menu);
        $page = static fn (FooterPageResponse $page): array => [
            'id' => $page->id,
            'label' => $page->label,
            'slug' => $page->slug,
            'online' => $page->online,
        ];

        return new JsonResponse([
            'pages' => array_map($page, $response->pages),
            'available' => array_map($page, $response->available),
            'configured' => $response->configured,
        ]);
    }
}
