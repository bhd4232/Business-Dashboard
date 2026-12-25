<?php

namespace App\Services;

use App\Filament\Resources\Resellers\ResellerResource;
use App\Filament\Resources\ResellerTeamApplications\ResellerTeamApplicationResource;
use App\Filament\Resources\ResellerTeamCommissions\ResellerTeamCommissionResource;
use App\Models\Company;
use App\Models\Customer;
use Throwable;

/**
 * Tells the staff, in the ERP bell and in their phone apps, when someone applies to become a reseller
 * and when a reseller is approved (owner request 2026-12-17: nothing reached the apps when a reseller
 * applied or was approved). Who hears it is decided by the `notifications.resellers` permission, inside
 * the company the reseller belongs to (BusinessNotificationService::notifyCompany()).
 *
 * Like every other message about a reseller, it never throws: a problem with an alert must not undo the
 * application or the approval that caused it.
 */
class ResellerStaffAlertService
{
    public const PERMISSION = 'notifications.resellers';

    public const KIND_APPLIED = 'reseller.applied';

    public const KIND_APPROVED = 'reseller.approved';

    public const KIND_LEADER_APPLIED = 'reseller.leader_applied';

    public const KIND_TEAM_MISMATCH = 'reseller.team_mismatch';

    public function __construct(
        protected BusinessNotificationService $alerts,
    ) {}

    /** A new application is waiting for approval. */
    public function applied(Customer $reseller): void
    {
        $this->send($reseller, self::KIND_APPLIED, fn (): array => [
            __('New reseller application', [], $this->locale()),
            __(':name (:phone) applied to become a reseller. Open the application to approve or reject it.', [
                'name' => $this->label($reseller),
                'phone' => (string) $reseller->phone,
            ], $this->locale()),
            ResellerResource::getUrl('index', ['activeTab' => 'pending'], panel: 'admin'),
            __('Open applications', [], $this->locale()),
        ]);
    }

    /** A reseller asks to become a team leader. */
    public function leaderApplied(Customer $reseller): void
    {
        $this->send($reseller, self::KIND_LEADER_APPLIED, fn (): array => [
            __('New team leader application', [], $this->locale()),
            __(':name (:phone) applied to become a team leader. Open the application to approve or reject it.', [
                'name' => $this->label($reseller),
                'phone' => (string) $reseller->phone,
            ], $this->locale()),
            ResellerTeamApplicationResource::getUrl('index', panel: 'admin'),
            __('Open applications', [], $this->locale()),
        ]);
    }

    /** An application was approved: the reseller can sign in and sell. */
    public function approved(Customer $reseller): void
    {
        $this->send($reseller, self::KIND_APPROVED, fn (): array => [
            __('Reseller approved', [], $this->locale()),
            __(':name (:phone) is now an approved reseller.', [
                'name' => $this->label($reseller),
                'phone' => (string) $reseller->phone,
            ], $this->locale()),
            ResellerResource::getUrl('view', ['record' => $reseller], panel: 'admin'),
            __('Open reseller', [], $this->locale()),
        ]);
    }

    /** The nightly check found leader shares that do not agree with their orders: only super admins hear it. */
    public function teamMismatch(Company $company, int $count, string $order): void
    {
        try {
            $this->alerts->notifySuperAdmins(
                self::KIND_TEAM_MISMATCH,
                __('Team leader shares do not agree with the orders', [], $this->locale()),
                __(':company: :count differences, the first at order :order. "php artisan reseller:team-reconcile" on the server lists them all.', [
                    'company' => $company->name,
                    'count' => $count,
                    'order' => $order,
                ], $this->locale()),
                ['company_id' => (string) $company->getKey()],
                ResellerTeamCommissionResource::getUrl('index', panel: 'admin'),
                __('Team commissions', [], $this->locale()),
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * The alert is written in the site's own language, not in the language of whoever happened to cause it.
     *
     * @param  \Closure(): array{0: string, 1: string, 2: string, 3: string}  $content  title, body, link, link label
     */
    protected function send(Customer $reseller, string $kind, \Closure $content): void
    {
        try {
            $company = Company::query()->find($reseller->company_id);

            if (! $company) {
                return;
            }

            [$title, $body, $url, $actionLabel] = $content();

            $this->alerts->notifyCompany(
                $company,
                $kind,
                self::PERMISSION,
                $title,
                $body,
                ['reseller_id' => (string) $reseller->getKey()],
                $url,
                $actionLabel,
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    protected function locale(): string
    {
        return (string) config('app.locale', 'en');
    }

    protected function label(Customer $reseller): string
    {
        $business = trim((string) $reseller->business_name);
        $name = trim((string) $reseller->name);

        return $business !== '' && $name !== '' ? $name.' · '.$business : ($name !== '' ? $name : $business);
    }
}
