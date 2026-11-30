<?php

namespace App\UI\Membership\Member\History;

use App\Logic\Membership\Member\History\MemberChangeOriginResolverInterface;
use App\Logic\Membership\Member\History\Model\MemberChangeAction;
use App\Logic\Membership\Member\History\Model\MemberChangeActor;
use App\Logic\Membership\Member\History\Model\MemberChangeActorType;
use App\Logic\Membership\Member\History\Model\MemberChangeOrigin;
use App\UI\IdentityAccess\Security\AuthenticatedUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Funktion: aus der Route bzw. dem Konsolenbefehl, der die Änderung auslöst — jeder Eintrittspunkt,
 * der Mitglieder ändert, steht in einer der Tabellen unten; ein neuer gehört hier ergänzt, sonst
 * bleibt die Funktion in der Historie leer.
 *
 * Akteur: Öffentlicher Endpunkt → das Mitglied, auch wenn im selben Browser zusätzlich jemand in der
 * Verwaltung angemeldet ist; sonst der angemeldete Verwaltungsbenutzer; ohne Anfrage die Konsole.
 */
readonly class RoutingMemberChangeOriginResolver implements MemberChangeOriginResolverInterface
{
    private const string PUBLIC_ROUTE_PREFIX = 'api_public_';

    private const array ROUTE_ACTIONS = [
        'api_admin_member_create' => MemberChangeAction::CreateMember,
        'api_admin_member_update' => MemberChangeAction::UpdateMember,
        'api_admin_member_delete' => MemberChangeAction::DeleteMember,
        'api_admin_member_delete_household' => MemberChangeAction::DeleteHousehold,
        'api_admin_member_transfer_payer' => MemberChangeAction::TransferPayer,
        'api_admin_member_create_mandate' => MemberChangeAction::CreateMandate,
        'api_admin_member_add_remark' => MemberChangeAction::AddRemark,
        'api_admin_member_recalculate_contribution' => MemberChangeAction::RecalculateContribution,
        'api_admin_member_recalculate_all_contributions' => MemberChangeAction::RecalculateAllContributions,
        'api_admin_member_import' => MemberChangeAction::ImportMembers,
        'api_admin_member_direct_debit_export' => MemberChangeAction::ExportDirectDebit,
        'api_admin_direct_debit_export_all' => MemberChangeAction::ExportAllDirectDebits,
        'api_admin_member_direct_debit_reset' => MemberChangeAction::ResetDirectDebitExports,
        'api_admin_direct_debit_reset_all' => MemberChangeAction::ResetDirectDebitExports,
        'api_admin_member_cancellations_confirm' => MemberChangeAction::ConfirmCancellation,
        'api_admin_membership_application_release' => MemberChangeAction::ReleaseApplication,
        'api_admin_membership_application_merge' => MemberChangeAction::MergeApplication,
        'api_public_member_access_update_contact' => MemberChangeAction::SelfServiceUpdateContact,
        'api_public_member_access_email_consent' => MemberChangeAction::SelfServiceEmailConsent,
        'api_public_email_consent_confirm' => MemberChangeAction::ConfirmEmailConsent,
    ];

    private const array COMMAND_ACTIONS = [
        'app:membership:recalculate-contributions' => MemberChangeAction::RecalculateAllContributions,
        'app:membership:exempt-board-families' => MemberChangeAction::ExemptBoardFamilies,
        'sage-gs:importer' => MemberChangeAction::SageGsImport,
        'sage-gs:backfill-mandate' => MemberChangeAction::SageGsMandateBackfill,
    ];

    public function __construct(
        private Security $security,
        private RequestStack $requestStack,
        private ConsoleCommandTracker $consoleCommand,
    ) {
    }

    public function current(): MemberChangeOrigin
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null) {
            $command = $this->consoleCommand->commandName();

            return new MemberChangeOrigin(
                new MemberChangeActor(MemberChangeActorType::System, 'Konsole'),
                $command === null ? null : self::COMMAND_ACTIONS[$command] ?? null,
            );
        }
        $route = $request->attributes->get('_route');
        $action = is_string($route) ? self::ROUTE_ACTIONS[$route] ?? null : null;

        return new MemberChangeOrigin($this->actor(is_string($route) ? $route : null), $action);
    }

    private function actor(?string $route): MemberChangeActor
    {
        if ($route !== null && str_starts_with($route, self::PUBLIC_ROUTE_PREFIX)) {
            return new MemberChangeActor(MemberChangeActorType::Member, null);
        }
        $user = $this->security->getUser();

        return $user instanceof AuthenticatedUser
            ? new MemberChangeActor(MemberChangeActorType::User, $user->getDisplayName())
            : new MemberChangeActor(MemberChangeActorType::System, null);
    }
}
