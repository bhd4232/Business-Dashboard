<?php

namespace App\Services;

use App\Models\AttentionItem;
use App\Models\Lead;
use App\Models\LeadItem;
use App\Models\Quotation;
use App\Support\CsvSafe;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The CSV of the quotation requests that came from the website (Noor Solar move, step 4d): the old site's quotes
 * export, with the ERP's own facts added (who it is assigned to, when staff first answered, the quotation staff made).
 * A request in Trash is not exported. Every cell goes through CsvSafe, because the name, company and message are typed
 * by strangers and the file is opened in Excel.
 */
class WebsiteRequestCsvService
{
    public const HEADINGS = [
        'Reference',
        'Date',
        'Name',
        'Phone',
        'Email',
        'Company',
        'Items',
        'Quantity',
        'Location',
        'Status',
        'Assigned to',
        'First response',
        'Minutes to first response',
        'Page it was sent from',
        'Campaign source',
        'Campaign medium',
        'Campaign name',
        'Quotation',
        'Quotation status',
        'Quotation total',
        'Message',
    ];

    public function export(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::HEADINGS);

            Lead::query()
                ->where('source', 'website')
                ->with(['items', 'assignedUser', 'quotations'])
                ->chunkByIdDesc(200, function (Collection $leads) use ($handle): void {
                    $responses = AttentionItem::query()
                        ->whereIn('lead_id', $leads->modelKeys())
                        ->get(['lead_id', 'opened_at', 'first_response_at'])
                        ->keyBy('lead_id');

                    foreach ($leads as $lead) {
                        fputcsv($handle, CsvSafe::row($this->row($lead, $responses->get($lead->getKey()))));
                    }
                });

            fclose($handle);
        }, 'website-quotation-requests.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return list<mixed> */
    public function row(Lead $lead, ?AttentionItem $attention): array
    {
        $quotation = $lead->quotations
            ->filter(fn (Quotation $quotation): bool => $quotation->status !== 'draft')
            ->sortByDesc('id')
            ->first();

        $firstResponse = $attention?->first_response_at;

        return [
            $lead->reference,
            $lead->created_at?->toIso8601String(),
            $lead->name,
            $lead->phone,
            $lead->email,
            $lead->company_name,
            $this->items($lead),
            $lead->quantity_note,
            $lead->location,
            Lead::STATUSES[$lead->status] ?? $lead->status,
            $lead->assignedUser?->name,
            $firstResponse?->toIso8601String(),
            $firstResponse !== null && $attention?->opened_at !== null
                ? max(0, (int) $attention->opened_at->diffInMinutes($firstResponse, absolute: true))
                : null,
            $lead->source_page,
            $lead->utm_source,
            $lead->utm_medium,
            $lead->utm_campaign,
            $quotation?->quotation_number,
            $quotation !== null ? (Quotation::STATUSES[$quotation->status] ?? $quotation->status) : null,
            $quotation !== null ? number_format((float) $quotation->total_amount, 2, '.', '') : null,
            $lead->note,
        ];
    }

    /** "Name [model] x quantity (note)" for each line, one after the other. */
    protected function items(Lead $lead): string
    {
        return $lead->items
            ->map(fn (LeadItem $item): string => trim(
                $item->name
                .(filled($item->model) ? ' ['.$item->model.']' : '')
                .(filled($item->quantity) ? ' x '.$item->quantity : '')
                .(filled($item->unit_note) ? ' ('.$item->unit_note.')' : '')
            ))
            ->implode(' | ');
    }
}
