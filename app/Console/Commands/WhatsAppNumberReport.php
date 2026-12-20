<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\ConversationChannel;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Read-only count of the distinct customer WhatsApp numbers behind the conversations of one company's
 * WhatsApp channels (owner request 2026-12-20). It prints counts only: never a number, a name or a message.
 * Nothing is written.
 *
 * A conversation's number is its `contact_phone`, else its `external_contact_id` (the archive keeps the chat's
 * JID there when the phone is unknown). Normalising: spaces, dashes, dots, brackets and a leading "+" are
 * removed, an "@c.us" / "@s.whatsapp.net" suffix is dropped, and a Bangladeshi 01XXXXXXXXX is counted as
 * 8801XXXXXXXXX. A value left as 8 to 15 digits is dialable; "@lid" IDs and anything else are not.
 */
class WhatsAppNumberReport extends Command
{
    protected $signature = 'crm:whatsapp-number-report
        {--company= : Company ID: every WhatsApp channel of that company}
        {--channel=* : Channel ID(s) to count instead (a channel in Trash can be named too)}';

    protected $description = 'Count distinct customer WhatsApp numbers per channel (counts only, read-only)';

    public const KIND_DIALABLE = 'dialable';

    public const KIND_LID = 'lid';

    public const KIND_OTHER = 'other';

    public const KIND_EMPTY = 'empty';

    public function handle(): int
    {
        $channels = $this->channels();

        if ($channels->isEmpty()) {
            $this->error('No WhatsApp channel found. Pass --company=<id> or --channel=<id>.');

            return self::FAILURE;
        }

        /** @var array<int, array{records: int, numbers: array<string, int>, lid: int, other: int, empty: int}> $stats */
        $stats = [];

        foreach ($channels as $channel) {
            $stats[$channel->getKey()] = ['records' => 0, 'numbers' => [], 'lid' => 0, 'other' => 0, 'empty' => 0];
        }

        Conversation::withoutGlobalScopes()
            ->whereIn('channel_id', $channels->modelKeys())
            ->toBase()
            ->select(['id', 'channel_id', 'contact_phone', 'external_contact_id'])
            ->lazyById(2000, 'id')
            ->each(function (object $row) use (&$stats): void {
                $entry = &$stats[(int) $row->channel_id];
                $entry['records']++;

                $raw = filled($row->contact_phone) ? $row->contact_phone : $row->external_contact_id;
                [$kind, $number] = self::classify($raw);

                if ($kind === self::KIND_DIALABLE) {
                    $entry['numbers'][$number] = ($entry['numbers'][$number] ?? 0) + 1;
                } else {
                    $entry[$kind]++;
                }
            });

        $this->line('Read-only report. Counts only; no number, name or message is shown.');
        $this->newLine();

        $rows = [];
        $all = [];
        $seenIn = [];

        foreach ($channels as $channel) {
            $entry = $stats[$channel->getKey()];
            $dialableRecords = array_sum($entry['numbers']);
            $unique = count($entry['numbers']);

            foreach (array_keys($entry['numbers']) as $number) {
                $all[$number] = true;
                $seenIn[$number] = ($seenIn[$number] ?? 0) + 1;
            }

            $rows[] = [
                $channel->getKey(),
                $channel->display_name ?: $channel->provider,
                ($channel->connection_type ?: '-').($channel->trashed() ? ' (in Trash)' : ''),
                $entry['records'],
                $dialableRecords,
                $unique,
                $dialableRecords - $unique,
                count(array_filter($entry['numbers'], fn (int $times): bool => $times > 1)),
                $entry['lid'],
                $entry['other'],
                $entry['empty'],
            ];
        }

        $totals = ['', 'All channels', '', 0, 0, count($all), '', '', 0, 0, 0];

        foreach ($rows as $row) {
            foreach ([3, 4, 8, 9, 10] as $column) {
                $totals[$column] += $row[$column];
            }
        }

        $this->table(
            ['ID', 'Channel', 'Type', 'Records', 'Dialable records', 'Unique numbers', 'Duplicate records', 'Numbers repeated', '@lid IDs', 'Other non-dialable', 'Null / empty'],
            [...$rows, $totals],
        );

        $this->newLine();
        $this->line('Records checked overall: '.$totals[3].' (dialable '.$totals[4].' + @lid '.$totals[8].' + other '.$totals[9].' + empty '.$totals[10].')');
        $this->line('Unique dialable numbers overall: '.count($all));
        $this->line('Numbers present in more than one of these channels: '.count(array_filter($seenIn, fn (int $channels): bool => $channels > 1)));

        return self::SUCCESS;
    }

    /**
     * @return array{0: string, 1: ?string} [kind, normalised number (dialable only)]
     */
    public static function classify(?string $raw): array
    {
        $value = trim((string) $raw);

        if ($value === '') {
            return [self::KIND_EMPTY, null];
        }

        if (str_ends_with(strtolower($value), '@lid')) {
            return [self::KIND_LID, null];
        }

        $value = preg_replace('/@(c\.us|s\.whatsapp\.net)$/i', '', $value);
        $value = preg_replace('/[\s\-().]+/u', '', (string) $value);
        $value = ltrim((string) $value, '+');

        if ($value === '') {
            return [self::KIND_EMPTY, null];
        }

        if (! preg_match('/^\d{8,15}$/', $value)) {
            return [self::KIND_OTHER, null];
        }

        if (preg_match('/^01\d{9}$/', $value)) {
            $value = '88'.$value;
        }

        return [self::KIND_DIALABLE, $value];
    }

    /** @return Collection<int, ConversationChannel> */
    protected function channels()
    {
        $ids = array_filter(array_map('intval', (array) $this->option('channel')));

        $query = ConversationChannel::withoutGlobalScopes()->orderBy('id');

        if ($ids !== []) {
            return $query->withTrashed()->whereIn('id', $ids)->get();
        }

        if (! filled($this->option('company'))) {
            return $query->whereRaw('1 = 0')->get();
        }

        return $query->withoutTrashed()
            ->where('company_id', (int) $this->option('company'))
            ->where('provider', 'whatsapp')
            ->get();
    }
}
