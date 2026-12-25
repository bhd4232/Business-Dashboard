<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StorefrontBlogSubscriber;
use App\Support\CsvSafe;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The blog subscribers of the open company as CSV (Site → Website content → Blog subscribers → Download CSV), newest
 * first, without the ones in Trash. Whoever may open the list may download it (`Gate::before`: settings managers).
 */
class StorefrontBlogSubscriberCsvController extends Controller
{
    public const HEADINGS = ['E-mail', 'Language', 'Subscribed at'];

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user() !== null && Gate::forUser($request->user())->allows('viewAny', StorefrontBlogSubscriber::class), 403);

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::HEADINGS);

            StorefrontBlogSubscriber::query()->chunkByIdDesc(500, function (Collection $subscribers) use ($handle): void {
                foreach ($subscribers as $subscriber) {
                    fputcsv($handle, CsvSafe::row([
                        $subscriber->email,
                        $subscriber->locale,
                        $subscriber->created_at?->toDateTimeString(),
                    ]));
                }
            });

            fclose($handle);
        }, 'blog-subscribers.csv', ['Content-Type' => 'text/csv']);
    }
}
