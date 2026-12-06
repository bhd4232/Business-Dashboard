<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Services\WebsiteRequestCsvService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WebsiteRequestCsvController extends Controller
{
    public function export(Request $request, WebsiteRequestCsvService $requests): StreamedResponse
    {
        abort_unless($request->user()?->canPerformModelAbility('viewAny', Lead::class), 403);

        return $requests->export();
    }
}
