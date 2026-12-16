<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Someone saved the staff sheet after the person opened it (StaffSheetService::save()). Left uncaught (an API), Laravel
 * answers it as `409 {"ok": false, "error": "sheet_conflict", "message": ...}`; the admin screen shows the message.
 */
class StaffSheetConflictException extends RuntimeException
{
    public function __construct(public readonly ?string $savedBy = null)
    {
        parent::__construct($savedBy !== null && $savedBy !== ''
            ? __(':name changed this sheet in the meantime. Open it again to see their changes.', ['name' => $savedBy])
            : __('Someone changed this sheet in the meantime. Open it again to see their changes.'));
    }

    public function render(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'sheet_conflict', 'message' => $this->getMessage()], 409);
    }
}
