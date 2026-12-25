<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Services\PayStationClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class PayStationClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_is_configured_requires_enabled_and_both_credentials(): void
    {
        $this->assertFalse(PayStationClient::isConfigured($this->setting([
            'online_payment_enabled' => false,
            'payment_credentials' => ['paystation_merchant_id' => 'M1', 'paystation_password' => 'secret'],
        ])));

        $this->assertFalse(PayStationClient::isConfigured($this->setting([
            'online_payment_enabled' => true,
            'payment_credentials' => ['paystation_merchant_id' => 'M1'],
        ])));

        $this->assertTrue(PayStationClient::isConfigured($this->setting([
            'online_payment_enabled' => true,
            'payment_credentials' => ['paystation_merchant_id' => 'M1', 'paystation_password' => 'secret'],
        ])));
    }

    public function test_create_payment_grants_a_token_then_sends_the_documented_fields(): void
    {
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['status_code' => '200', 'status' => 'success', 'token' => 'tok-abc']),
            'api.paystation.com.bd/create-payment' => Http::response(['status_code' => 200, 'status' => 'success', 'payment_url' => 'https://pay.paystation.com.bd/checkout/x1']),
        ]);

        $result = (new PayStationClient)->createPayment(
            $this->setting(),
            1000.5,
            'Jane Buyer',
            'jane@example.com',
            '01712345678',
            'Dhaka',
            'https://shop.test/checkout/payment/1/return?expires=1&signature=abc',
            'https://shop.test/checkout',
            'https://shop.test/webhooks/paystation/1',
            merchantReference: '1',
            metadata: ['purpose' => 'checkout_advance'],
        );

        $this->assertSame('https://pay.paystation.com.bd/checkout/x1', $result['payment_url']);
        $this->assertSame('1', $result['invoice_id']);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/grant-token')
            && $request->hasHeader('merchantId', 'test-mid')
            && $request->hasHeader('password', 'test-pass'));

        Http::assertSent(function ($request): bool {
            if (! str_contains($request->url(), '/create-payment')) {
                return false;
            }

            return $request->hasHeader('token', 'tok-abc')
                && $request['invoice_number'] === '1'
                && $request['currency'] === 'BDT'
                && (float) $request['payment_amount'] === 1000.5
                && $request['cust_name'] === 'Jane Buyer'
                && $request['cust_phone'] === '01712345678'
                && $request['cust_email'] === 'jane@example.com'
                && $request['cust_address'] === 'Dhaka'
                && $request['callback_url'] === 'https://shop.test/checkout/payment/1/return?expires=1&signature=abc';
        });
    }

    public function test_create_payment_throws_when_paystation_reports_a_non_success_status(): void
    {
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['token' => 'tok-abc']),
            'api.paystation.com.bd/create-payment' => Http::response(['status_code' => 400, 'status' => 'failed', 'message' => 'Invalid amount']),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid amount');

        (new PayStationClient)->createPayment(
            $this->setting(), 100, 'Jane', null, '017', 'Dhaka', 'https://shop.test/return', 'https://shop.test', 'https://shop.test/webhook', '1',
        );
    }

    /** What PayStation's transaction-status endpoint does: it wants the merchant ID in a `merchantId` header, not a token. */
    protected function transactionStatusEndpoint(?array $found): \Closure
    {
        return function ($request) use ($found) {
            if (! $request->hasHeader('merchantId')) {
                return Http::response(['status_code' => '2001', 'status' => 'failed', 'message' => 'Invalid Merchant ID']);
            }

            return Http::response($found ?? ['status_code' => '1006', 'status' => 'failed', 'message' => 'Transaction not found in system']);
        };
    }

    public function test_verify_payment_without_a_transaction_id_looks_the_payment_up_by_invoice_number_with_the_merchant_id_header(): void
    {
        Http::fake([
            'api.paystation.com.bd/transaction-status' => $this->transactionStatusEndpoint([
                'status_code' => '200',
                'status' => 'success',
                'message' => 'Transaction found',
                'data' => ['invoice_number' => '13-MA9Mrf', 'trx_status' => 'Success', 'trx_id' => '76CKIMOP', 'payment_amount' => '70', 'payment_method' => 'Nagad'],
            ]),
        ]);

        $result = (new PayStationClient)->verifyPayment($this->setting(), '13-MA9Mrf', null);

        $this->assertSame('COMPLETED', $result['status']);
        $this->assertSame('76CKIMOP', $result['transaction_id']);
        $this->assertSame('70', (string) $result['amount']);
        $this->assertSame('Nagad', $result['payment_method']);
        // The owner's real payment (2026-12-10) was never found because this call carried a token, not the merchant ID.
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/transaction-status')
            && $request->hasHeader('merchantId', 'test-mid')
            && ! $request->hasHeader('token')
            && $request->isForm()
            && $request['invoice_number'] === '13-MA9Mrf'
            && ! isset($request['trx_id']));
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/grant-token'));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function transactionStatusSpellings(): array
    {
        return [
            'sample spelling' => ['Success', 'COMPLETED'],
            'live spelling (owner payment 2026-12-11)' => ['SUCCESSFUL', 'COMPLETED'],
            'lower case' => ['successful', 'COMPLETED'],
            'with spaces' => [' Successful ', 'COMPLETED'],
            'failed' => ['Failed', 'FAILED'],
            'pending' => ['Pending', 'PENDING'],
            // "Unsuccessful" must never be read as a paid payment.
            'unsuccessful' => ['Unsuccessful', 'UNSUCCESSFUL'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('transactionStatusSpellings')]
    public function test_paystations_transaction_status_wording_is_read_the_way_the_live_site_spells_it(string $trxStatus, string $expected): void
    {
        Http::fake([
            'api.paystation.com.bd/transaction-status' => $this->transactionStatusEndpoint([
                'status_code' => '200',
                'status' => 'success',
                'message' => 'Transaction found',
                'data' => ['invoice_number' => '13-MA9Mrf', 'trx_status' => $trxStatus, 'trx_id' => '76CKIMOP', 'payment_amount' => '70', 'payment_method' => 'Nagad'],
            ]),
        ]);

        $this->assertSame($expected, (new PayStationClient)->verifyPayment($this->setting(), '13-MA9Mrf', null)['status']);
    }

    public function test_a_payment_paystation_does_not_know_comes_back_without_a_status_and_with_its_message(): void
    {
        Http::fake(['api.paystation.com.bd/transaction-status' => $this->transactionStatusEndpoint(null)]);

        $result = (new PayStationClient)->verifyPayment($this->setting(), 'nobody', null);

        $this->assertSame('', $result['status']);
        $this->assertSame('Transaction not found in system', $result['message']);
    }

    public function test_the_invoice_lookup_is_the_second_try_when_the_transaction_reference_finds_nothing(): void
    {
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['token' => 'tok-abc']),
            'api.paystation.com.bd/retrive-transaction' => Http::response(['status_code' => '1006', 'status' => 'failed', 'message' => 'Transaction not found in system']),
            'api.paystation.com.bd/transaction-status' => $this->transactionStatusEndpoint([
                'status_code' => '200', 'status' => 'success',
                'data' => ['trx_status' => 'Success', 'trx_id' => 'TRX-2', 'payment_amount' => '70'],
            ]),
        ]);

        $result = (new PayStationClient)->verifyPayment($this->setting(), '1', 'TRX-2');

        $this->assertSame('COMPLETED', $result['status']);
        $this->assertSame('TRX-2', $result['transaction_id']);
    }

    public function test_the_invoice_lookup_is_used_when_the_token_lookup_fails_outright(): void
    {
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['message' => 'down'], 500),
            'api.paystation.com.bd/transaction-status' => $this->transactionStatusEndpoint([
                'status_code' => '200', 'status' => 'success',
                'data' => ['trx_status' => 'Success', 'trx_id' => 'TRX-3', 'payment_amount' => '70'],
            ]),
        ]);

        $this->assertSame('COMPLETED', (new PayStationClient)->verifyPayment($this->setting(), '1', 'TRX-3')['status']);
    }

    public function test_a_connection_that_times_out_is_tried_again_and_the_payment_is_still_found(): void
    {
        $calls = 0;
        Http::fake([
            'api.paystation.com.bd/transaction-status' => function () use (&$calls) {
                if (++$calls < 3) {
                    throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Connection timed out after 10013 milliseconds');
                }

                return Http::response(['status_code' => '200', 'status' => 'success', 'data' => ['trx_status' => 'Success', 'trx_id' => 'TRX-4', 'payment_amount' => '70']]);
            },
        ]);

        $result = (new PayStationClient)->verifyPayment($this->setting(), '1', null);

        $this->assertSame('COMPLETED', $result['status']);
        $this->assertSame(3, $calls);
    }

    public function test_a_gateway_that_cannot_be_reached_at_all_is_reported_as_a_readable_error(): void
    {
        Http::fake([
            'api.paystation.com.bd/transaction-status' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Connection timed out'),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PayStation could not be reached: cURL error 28');

        (new PayStationClient)->verifyPayment($this->setting(), '1', null);
    }

    public function test_verify_payment_reports_a_failure_when_nothing_could_be_asked(): void
    {
        Http::fake(['api.paystation.com.bd/transaction-status' => Http::response('boom', 500)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PayStation verification failed (HTTP 500)');

        (new PayStationClient)->verifyPayment($this->setting(), '1', null);
    }

    public function test_verify_payment_sends_invoice_number_and_trx_id_and_normalizes_the_response(): void
    {
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['token' => 'tok-abc']),
            'api.paystation.com.bd/retrive-transaction' => Http::response([
                'status_code' => 200,
                'status' => 'success',
                'invoice_number' => '1',
                'trx_status' => 'Success',
                'trx_id' => 'TRX-1',
                'payment_amount' => '1000.50',
                'payment_method' => 'bkash',
            ]),
        ]);

        $result = (new PayStationClient)->verifyPayment($this->setting(), '1', 'TRX-1');

        $this->assertSame('COMPLETED', $result['status']);
        $this->assertSame('1000.50', $result['amount']);
        $this->assertSame('TRX-1', $result['transaction_id']);
        $this->assertSame('bkash', $result['payment_method']);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/retrive-transaction')
            && $request['invoice_number'] === '1'
            && $request['trx_id'] === 'TRX-1');
    }

    public function test_verify_payment_maps_a_failed_transaction_status(): void
    {
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['token' => 'tok-abc']),
            'api.paystation.com.bd/retrive-transaction' => Http::response([
                'status_code' => 200, 'status' => 'success', 'trx_status' => 'Failed', 'payment_amount' => '1000', 'trx_id' => 'TRX-1',
            ]),
        ]);

        $result = (new PayStationClient)->verifyPayment($this->setting(), '1', 'TRX-1');

        $this->assertSame('FAILED', $result['status']);
    }

    protected function setting(array $overrides = []): StorefrontSetting
    {
        $suffix = (string) Company::query()->count();

        $company = Company::query()->create([
            'name' => 'PayStation Client Co '.$suffix, 'slug' => 'paystation-client-co-'.$suffix,
            'invoice_prefix' => 'PSC'.$suffix, 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);

        return new StorefrontSetting(array_merge([
            'company_id' => $company->getKey(),
            'online_payment_enabled' => true,
            'online_payment_gateway' => 'paystation',
            'payment_credentials' => [
                'paystation_merchant_id' => 'test-mid',
                'paystation_password' => 'test-pass',
            ],
        ], $overrides));
    }
}
