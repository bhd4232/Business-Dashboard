<?php

namespace App\Ims\Sheets;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads a Google Sheet with a service account (owner decision 2026-12-30:
 * the sheet stays private and is shared only with the service account's
 * e-mail). The key is the JSON file Google gives for the service account;
 * it is kept encrypted in InvestorSheetSync and never logged.
 *
 * Read-only scope: the ERP never writes to the sheet.
 */
class GoogleSheetsClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API = 'https://sheets.googleapis.com/v4/spreadsheets/';

    /** @var array<string, mixed> */
    private array $key;

    public function __construct(string $serviceAccountJson)
    {
        $key = json_decode($serviceAccountJson, true);

        if (! is_array($key) || blank($key['client_email'] ?? null) || blank($key['private_key'] ?? null)) {
            throw new RuntimeException(__('The service account key is not valid. Paste the whole JSON file Google gave for the service account.'));
        }

        $this->key = $key;
    }

    /** @return list<string> the tab names of the spreadsheet, in order */
    public function tabs(string $spreadsheetId): array
    {
        $response = Http::withToken($this->token())->acceptJson()->timeout(30)
            ->get(self::API.rawurlencode($spreadsheetId), ['fields' => 'sheets.properties.title']);

        $this->failUnlessOk($response);

        return collect($response->json('sheets', []))
            ->map(fn (array $sheet): string => (string) ($sheet['properties']['title'] ?? ''))
            ->filter()->values()->all();
    }

    /**
     * Every row of each tab as the sheet shows it (formatted text, so a long
     * NID is not turned into a rounded number).
     *
     * @param  list<string>  $tabs
     * @return array<string, list<list<string>>> rows per tab
     */
    public function rows(string $spreadsheetId, array $tabs): array
    {
        if ($tabs === []) {
            return [];
        }

        $query = implode('&', [
            ...array_map(fn (string $tab): string => 'ranges='.rawurlencode("'".str_replace("'", "''", $tab)."'"), $tabs),
            'valueRenderOption=FORMATTED_VALUE',
            'majorDimension=ROWS',
        ]);

        $response = Http::withToken($this->token())->acceptJson()->timeout(60)
            ->get(self::API.rawurlencode($spreadsheetId).'/values:batchGet?'.$query);

        $this->failUnlessOk($response);

        $result = [];

        foreach ($response->json('valueRanges', []) as $index => $range) {
            $result[$tabs[$index] ?? (string) $index] = array_values(array_map(
                fn ($row): array => array_map(fn ($cell): string => is_scalar($cell) ? (string) $cell : '', (array) $row),
                (array) ($range['values'] ?? []),
            ));
        }

        return $result;
    }

    private function token(): string
    {
        $cacheKey = 'google-sheets-token:'.sha1((string) $this->key['client_email'].'|'.(string) ($this->key['private_key_id'] ?? ''));

        return Cache::remember($cacheKey, now()->addMinutes(50), function (): string {
            $response = Http::asForm()->timeout(30)->post((string) ($this->key['token_uri'] ?? self::TOKEN_URL), [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->assertion(),
            ]);

            $token = $response->json('access_token');

            if (! $response->successful() || ! is_string($token) || $token === '') {
                throw new RuntimeException(__('Google did not accept the service account key. Check that the key is current and the Google Sheets API is turned on for its project.'));
            }

            return $token;
        });
    }

    /** The signed JWT a service account trades for an access token. */
    private function assertion(): string
    {
        $now = time();
        $encode = fn (array $part): string => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');
        $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
            'iss' => $this->key['client_email'],
            'scope' => self::SCOPE,
            'aud' => (string) ($this->key['token_uri'] ?? self::TOKEN_URL),
            'iat' => $now,
            'exp' => $now + 3600,
        ]);

        $privateKey = openssl_pkey_get_private((string) $this->key['private_key']);

        if ($privateKey === false || ! openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException(__('The service account key is not valid. Paste the whole JSON file Google gave for the service account.'));
        }

        return $unsigned.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }

    private function failUnlessOk(\Illuminate\Http\Client\Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        // Google's own words tell the common set-up mistakes apart; they are never the key or a token.
        $detail = (string) $response->json('error.message');
        $status = $response->status();
        $email = ['email' => (string) $this->key['client_email']];

        throw new RuntimeException(match (true) {
            $status === 400 && str_contains($detail, 'not supported for this document') => __('This file is an Excel file, not a Google Sheet. Open it, choose File → Save as Google Sheets, share the new file with :email, and paste its link here.', $email),
            $status === 400 && str_contains($detail, 'Unable to parse range') => __('A tab named under "Tabs to read" was not found in the sheet. Check the tab names.'),
            $status === 403 && (str_contains($detail, 'has not been used') || str_contains($detail, 'is disabled')) => __('The Google Sheets API is not turned on for the project of the service account. Enable it in Google Cloud, wait a few minutes and try again.'),
            $status === 403 => __('The sheet is not shared with the service account. Share it with :email (Viewer is enough).', $email),
            $status === 404 => __('The sheet was not found. Check the sheet link.'),
            default => __('Google Sheets answered with an error (:status). Try again in a few minutes.', ['status' => $status]).($detail !== '' ? ' — '.Str::limit($detail, 200) : ''),
        });
    }
}
