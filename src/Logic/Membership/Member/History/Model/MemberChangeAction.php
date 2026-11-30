<?php

namespace App\Logic\Membership\Member\History\Model;

/**
 * Die Funktion, die eine Änderung ausgelöst hat. Folgeänderungen (z. B. die Neuberechnung der ganzen
 * Familie beim Zahlerwechsel) tragen die auslösende Funktion.
 */
enum MemberChangeAction: string
{
    case CreateMember = 'create_member';
    case UpdateMember = 'update_member';
    case DeleteMember = 'delete_member';
    case DeleteHousehold = 'delete_household';
    case TransferPayer = 'transfer_payer';
    case CreateMandate = 'create_mandate';
    case AddRemark = 'add_remark';
    case RecalculateContribution = 'recalculate_contribution';
    case RecalculateAllContributions = 'recalculate_all_contributions';
    case ImportMembers = 'import_members';
    case ExportDirectDebit = 'export_direct_debit';
    case ExportAllDirectDebits = 'export_all_direct_debits';
    case ResetDirectDebitExports = 'reset_direct_debit_exports';
    case ConfirmCancellation = 'confirm_cancellation';
    case ReleaseApplication = 'release_application';
    case MergeApplication = 'merge_application';
    case SelfServiceUpdateContact = 'self_service_update_contact';
    case SelfServiceEmailConsent = 'self_service_email_consent';
    case ConfirmEmailConsent = 'confirm_email_consent';
    case SageGsImport = 'sage_gs_import';
    case SageGsMandateBackfill = 'sage_gs_mandate_backfill';
    case ExemptBoardFamilies = 'exempt_board_families';
}
