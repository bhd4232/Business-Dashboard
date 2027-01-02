<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Who may go to Trash (owner decision 2026-11-06, docs/delete-and-trash-plan.md T7b-2):
 * a user with any record cannot be moved to Trash, a warning says so, and the
 * account is deactivated instead. A user with no records can go, except yourself
 * and the last active Super Admin.
 *
 * "A record" is any row that names the user in one of RECORD_COLUMNS (who created,
 * approved, assigned, recorded… it). The audit log, company membership, push
 * devices and app-update deliveries are not records in this sense: the audit log
 * keeps showing the name of a user in Trash, and the rest belongs to the account.
 * `UserTrashServiceTest` fails when a new column that points at `users` is in
 * neither this list nor NOT_RECORDS.
 */
class UserTrashService
{
    /** Tables and columns that name the user who did something; rows here make the user "have records". */
    public const RECORD_COLUMNS = [
        // Who published an Android app build (owner request 2026-11-16): a person who did is a record, like an approver.
        'android_releases' => ['published_by'],
        'agreement_templates' => ['created_by', 'published_by'],
        'ai_instruction_versions' => ['created_by', 'published_by'],
        'attention_items' => ['first_response_by', 'resolved_by'],
        'bank_statement_imports' => ['imported_by'],
        'bank_statement_lines' => ['matched_by'],
        'broadcasts' => ['created_by'],
        'capital_returns' => ['created_by', 'voided_by'],
        'chase_marks' => ['contacted_by'],
        'chat_label_contacts' => ['created_by'],
        'chat_order_links' => ['created_by'],
        'company_api_keys' => ['created_by'],
        // Who accepted the ban risk when turning on replies for a QR-linked number.
        'conversation_channels' => ['web_send_accepted_by'],
        'conversation_messages' => ['sent_by'],
        'conversation_mode_events' => ['user_id'],
        'conversations' => ['mode_changed_by', 'assigned_to'],
        'courier_status_logs' => ['created_by'],
        'customer_blacklists' => ['created_by'],
        'customer_risk_reviews' => ['reviewed_by', 'requested_by'],
        'delivery_challans' => ['created_by'],
        'email_ai_runs' => ['user_id'],
        'email_imports' => ['user_id'],
        'email_messages' => ['user_id'],
        'email_rules' => ['assign_to'],
        'email_threads' => ['snoozed_by', 'assigned_to'],
        'exchange_rates' => ['created_by'],
        'expense_scans' => ['published_by', 'user_id'],
        'feed_comments' => ['hidden_by'],
        'feed_posts' => ['created_by'],
        'fraud_checks' => ['checked_by'],
        'fund_transfers' => ['approved_by', 'requested_by'],
        'ai_content_drafts' => ['approved_by', 'user_id'],
        'generated_images' => ['reviewed_by', 'user_id'],
        'generated_videos' => ['reviewed_by', 'user_id'],
        // Who made an iPhone web app build live (owner 2026-12-16), like android_releases.
        'ims_web_releases' => ['published_by'],
        'investment_documents' => ['uploaded_by'],
        'investments' => ['confirmed_by', 'received_by'],
        'investor_bank_accounts' => ['approved_by'],
        'investor_cycle_elections' => ['recorded_by'],
        'investor_drafts' => ['created_by'],
        'investor_group_members' => ['confirmed_by', 'received_by'],
        'investor_groups' => ['created_by'],
        'investor_invites' => ['invited_by'],
        'investor_portal_accounts' => ['invited_by'],
        'investor_requests' => ['decided_by'],
        'investors' => ['kyc_reviewed_by'],
        'lc_file_attachments' => ['uploaded_by'],
        // Who contacted an unfinished form or a lead, and who keeps a staff sheet or wrote a stock-desk entry (website-admin move, step 1b).
        'form_leads' => ['contacted_by'],
        'lead_activities' => ['user_id'],
        'leads' => ['created_by', 'assigned_to', 'last_contacted_by'],
        'media' => ['uploaded_by'],
        'meta_ad_campaigns' => ['created_by_user_id'],
        'meta_audiences' => ['created_by_user_id'],
        'order_extra_shipments' => ['recorded_by'],
        'order_payments' => ['received_by'],
        'order_samples' => ['recorded_by'],
        'order_status_transitions' => ['changed_by'],
        // Who said an order is not a duplicate (owner request 2026-12-25).
        'orders' => ['duplicate_checked_by'],
        'purchase_attachments' => ['uploaded_by'],
        'purchase_status_transitions' => ['changed_by'],
        'shared_documents' => ['uploaded_by'],
        'supplier_import_tokens' => ['user_id'],
        'supplier_imports' => ['user_id'],
        'payout_batches' => ['cancelled_by', 'completed_by', 'approved_by', 'created_by'],
        'profit_proposals' => ['decided_by'],
        'project_reports' => ['created_by', 'published_by'],
        'project_settlements' => ['settled_by'],
        'project_updates' => ['created_by'],
        'quotations' => ['created_by'],
        'reseller_balance_vouchers' => ['created_by'],
        'reseller_deposit_entries' => ['created_by'],
        'reseller_payout_requests' => ['processed_by'],
        'reseller_team_applications' => ['decided_by'],
        'staff_sheets' => ['owner_id', 'created_by', 'updated_by'],
        'stock_movements' => ['created_by'],
        'support_messages' => ['user_id'],
        'vouchers' => ['deleted_by', 'approved_by', 'verified_by', 'submitted_by'],
    ];

    /** Columns that point at `users` but are not "records" (see the class comment). */
    public const NOT_RECORDS = [
        // A technical log of AI calls (Reports → AI usage), like the audit log: it keeps showing a name in Trash.
        'ai_usage_logs.user_id',
        'app_update_deliveries.user_id',
        'audit_logs.user_id',
        'company_user.user_id',
        'email_mailbox_user.user_id',
        // IMS app sign-ins (docs/mobile-app/TRD.md): a device token, like push_devices, not something the user did.
        'mobile_app_tokens.user_id',
        'push_devices.user_id',
        // The person Reseller Settings names to pay withdrawals (owner request 2026-11-20): a setting, not something the user did.
        // A user in Trash or without the right is skipped and the voucher goes to the first super admin.
        'storefront_settings.reseller_payout_user_id',
        // The person the investor Google Sheet sync records its work under (owner 2026-12-30): a setting. A user in
        // Trash or switched off is not used; the sync then leaves new bank accounts waiting for approval.
        'investor_sheet_syncs.run_as_user_id',
    ];

    /**
     * The tables (with row counts) that name this user, for the warning.
     *
     * @return array<string, int>
     */
    public function records(User $user): array
    {
        $found = [];

        foreach (self::RECORD_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $count = 0;

            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                try {
                    $count += DB::table($table)->where($column, $user->getKey())->count();
                } catch (QueryException) {
                    // A table that cannot be read is not a reason to block; the foreign key still protects the data.
                }
            }

            if ($count > 0) {
                $found[$table] = $count;
            }
        }

        return $found;
    }

    /** Why this user cannot go to Trash, or null when they can. */
    public function refusal(User $user, ?User $by = null): ?string
    {
        $by ??= auth()->user();

        if ($by instanceof User && $by->is($user)) {
            return __('You cannot move your own account to trash.');
        }

        if ($user->isSuperAdmin() && ! User::query()->where('role', 'super_admin')->where('is_active', true)->whereKeyNot($user->getKey())->exists()) {
            return __('This is the last active Super Admin, so the account cannot be moved to trash.');
        }

        $records = $this->records($user);

        if ($records !== []) {
            $names = collect($records)
                ->map(fn (int $count, string $table): string => Str::headline($table).' ('.$count.')')
                ->take(5)
                ->implode(', ');

            return __('This user has records (:records), so the account cannot be moved to trash. Turn Active off on the user\'s edit page instead.', ['records' => $names]);
        }

        return null;
    }

    /** Move the user to Trash unless refused; returns the reason when refused, null when moved. */
    public function tryMoveToTrash(User $user, ?User $by = null): ?string
    {
        $why = $this->refusal($user, $by);

        if ($why !== null) {
            return $why;
        }

        $user->delete();

        return null;
    }
}
