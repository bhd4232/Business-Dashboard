<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Api\MobileApp\Concerns\OpensTradeCompany;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\TradePortalHome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The app's Manager portal (docs/mobile-app/MANAGER-PORTAL-PLAN.md): the web
 * Trade Portal (/trade) in the app. Every endpoint checks the same "trade.*"
 * permission as its web page (OpensTradeCompany) and calls the same services.
 *
 * M1: Home, from TradePortalHome, as app/Filament/Trade/Pages/Home.php.
 */
class OfficeTradeController extends Controller
{
    use OpensTradeCompany;

    /**
     * GET office/trade/home?company=<id>: the greeting, the quick jobs the
     * person may do and the five cards of the web Trade Home. A card that
     * could not be built is null (the web shows its "could not be loaded"
     * line); "money" is there only with "trade.cashbook", as on the web.
     */
    public function home(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.access', function (Company $company, User $user): JsonResponse {
            $home = app(TradePortalHome::class);
            $hour = now()->hour;
            $can = [
                'sales' => $user->hasPermission('trade.sales'),
                'dues' => $user->hasPermission('trade.dues'),
                'stock' => $user->hasPermission('trade.stock'),
                'purchases' => $user->hasPermission('trade.purchases'),
                'lc' => $user->hasPermission('trade.lc'),
                'cashbook' => $user->hasPermission('trade.cashbook'),
            ];

            $sales = $home->todaySales();
            $dues = $home->dues();
            $lowStock = $home->lowStock();
            $lcs = $home->openLcs();
            $money = $can['cashbook'] ? $home->money() : null;

            return response()->json([
                'ok' => true,
                'company_id' => (int) $company->getKey(),
                'company_name' => (string) $company->name,
                'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
                'companies' => $this->tradeCompanyList($user),
                'greeting' => __($hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening')),
                'name' => (string) $user->name,
                'can' => $can,
                // The web Home's quick buttons (Home::quickActions()), each only with its page's permission.
                'quick' => array_values(array_filter([
                    $can['sales'] ? 'new_challan' : null,
                    $can['dues'] ? 'receive_money' : null,
                    $can['purchases'] ? 'goods_in' : null,
                    $can['stock'] ? 'new_item' : null,
                ])),
                'sales' => $sales === null ? null : [
                    'total' => $this->decimal($sales['total'] ?? 0),
                    'count' => (int) ($sales['count'] ?? 0),
                ],
                'dues' => $dues === null ? null : [
                    'total' => $this->decimal($dues['total']),
                    'count' => (int) $dues['count'],
                    'customers' => array_map(fn (array $row): array => [
                        'name' => $row['name'],
                        'due' => $this->decimal($row['due']),
                    ], $dues['customers']),
                ],
                'low_stock' => $lowStock === null ? null : [
                    'count' => (int) $lowStock['count'],
                    'products' => array_map(fn (array $row): array => [
                        'name' => $row['name'],
                        'stock' => $this->decimal($row['stock']),
                        'reorder' => $this->decimal($row['reorder']),
                    ], $lowStock['products']),
                ],
                'open_lcs' => $lcs,
                'money_shown' => $can['cashbook'],
                'money' => $money === null ? null : [
                    'cash' => $this->decimal($money['cash']),
                    'bank' => $this->decimal($money['bank']),
                    // The web card's big figure (cash + bank), added up here so the app adds nothing.
                    'total' => $this->decimal($money['cash'] + $money['bank']),
                    'accounts' => (int) $money['accounts'],
                ],
            ]);
        });
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
