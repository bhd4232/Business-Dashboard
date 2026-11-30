<?php

namespace App\Services\NoorImport;

use App\Services\WebsiteWebhookDispatcher;

/**
 * Stands in for the website webhook while an import runs: bringing in hundreds of rows must not make the connected
 * website refresh once per row (and a dry run must tell nobody anything).
 */
final class NullWebsiteWebhookDispatcher extends WebsiteWebhookDispatcher
{
    public function dispatch(?int $companyId, string $event, array $data, int $delaySeconds = 0): void {}

    /** The inherited method also marks "the website was just told" for a few seconds, which would hide the one real call at the end. */
    public function dispatchStorefrontUpdated(?int $companyId): void {}
}
