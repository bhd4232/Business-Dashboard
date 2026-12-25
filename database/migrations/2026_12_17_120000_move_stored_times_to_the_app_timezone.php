<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * One timezone for the whole app (owner rule 2026-12-17). Until this release the app ran in UTC: every date and time
 * was written as UTC, and the screens showed UTC in some places and local time in others. From now on the app and the
 * database session both run in config('app.timezone') (Asia/Dhaka by default), so the times already stored are moved
 * once, on MySQL / MariaDB (SQLite has no time zones; a demo database keeps its times as they are):
 *
 * - DATETIME columns hold the text PHP wrote, which was UTC: they move forward by the app timezone's offset.
 * - TIMESTAMP columns are kept in UTC by MySQL itself and shown in the session's zone, so they are right by
 *   themselves now. Only when the database server's own zone was not UTC were they stored that much off; they move by
 *   that difference (nothing on a UTC server, the usual case).
 *
 * All time columns of a table move in one statement, so no "ON UPDATE CURRENT_TIMESTAMP" column changes by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Every company shows the app's one timezone (the per-company setting is no longer used for times).
        DB::table('companies')->update(['timezone' => (string) config('app.timezone')]);

        $this->move(1);
    }

    public function down(): void
    {
        $this->move(-1);
    }

    protected function move(int $direction): void
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $appOffset = (int) round((new DateTimeZone((string) config('app.timezone')))->getOffset(new DateTimeImmutable('now', new DateTimeZone('UTC'))) / 60);
        $serverOffset = $this->serverOffset($connection);
        $moves = ['datetime' => $appOffset * $direction, 'timestamp' => $serverOffset * $direction];

        if ($moves['datetime'] === 0 && $moves['timestamp'] === 0) {
            return;
        }

        $columns = collect($connection->select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('datetime', 'timestamp') AND TABLE_NAME <> 'migrations'
             ORDER BY TABLE_NAME, ORDINAL_POSITION"
        ))->groupBy('t');

        foreach ($columns as $table => $tableColumns) {
            if ($tableColumns->every(fn (object $column): bool => $moves[strtolower($column->d)] === 0)) {
                continue;
            }

            // Every time column is named, also one that does not move (set to itself): a column that is set is never
            // changed by MySQL's "ON UPDATE CURRENT_TIMESTAMP" (checked on MariaDB 10.11, 2026-12-17).
            $sets = $tableColumns->map(function (object $column) use ($moves): string {
                $name = str_replace('`', '', $column->c);
                $minutes = $moves[strtolower($column->d)];

                if ($minutes === 0) {
                    return sprintf('`%1$s` = `%1$s`', $name);
                }

                // An empty or zero date stays as it is.
                return sprintf(
                    '`%1$s` = CASE WHEN `%1$s` IS NULL OR `%1$s` < \'1971-01-02\' THEN `%1$s` ELSE DATE_ADD(`%1$s`, INTERVAL %2$d MINUTE) END',
                    $name,
                    $minutes,
                );
            });

            // Every time column of the table at once, so an ON UPDATE column never moves by itself.
            $updated = $connection->update(sprintf('UPDATE `%s` SET %s', str_replace('`', '', (string) $table), $sets->implode(', ')));
            Log::info('Moved stored times to the app timezone', ['table' => $table, 'rows' => $updated, 'moves' => $moves]);
        }
    }

    /** How far the database server's own zone (what sessions used before this release) is from UTC, in minutes. */
    protected function serverOffset(Connection $connection): int
    {
        $session = (string) $connection->selectOne('SELECT @@session.time_zone AS tz')->tz;
        $connection->statement('SET time_zone = @@global.time_zone');

        try {
            $minutes = (int) $connection->selectOne('SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW()) AS m')->m;
        } finally {
            $connection->statement(sprintf("SET time_zone = '%s'", str_replace("'", '', $session)));
        }

        return (int) (round($minutes / 15) * 15);
    }
};
