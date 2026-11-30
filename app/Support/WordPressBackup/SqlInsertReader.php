<?php

namespace App\Support\WordPressBackup;

use Generator;
use RuntimeException;

/**
 * Reads the rows of chosen tables out of a MySQL dump (.sql or .sql.gz)
 * without loading the file into memory and without a database: it walks the
 * `INSERT INTO ... VALUES (...),(...);` statements, understands quoted
 * strings (backslash escapes and doubled quotes), NULL and bare numbers, and
 * skips every other statement and table. Only INSERT statements are read.
 *
 * Used to read a WordPress backup (see WooBackupCatalog) when the old site is
 * no longer online. Rows come out as plain string lists; NULL is null.
 */
final class SqlInsertReader
{
    private const ESCAPES = [
        '0' => "\0",
        'n' => "\n",
        'r' => "\r",
        't' => "\t",
        'b' => "\x08",
        'Z' => "\x1a",
    ];

    // State of the statement being read; survives from one line to the next.
    private ?string $table = null;

    /** @var list<string>|null */
    private ?array $columns = null;

    private bool $inRow = false;

    private bool $inString = false;

    private bool $quoted = false;

    private string $field = '';

    private string $raw = '';

    /** @var list<?string> */
    private array $row = [];

    /**
     * @param  list<string>  $tables  exact table names to read
     * @return Generator<int, array{table: string, columns: list<string>|null, row: list<?string>}>
     */
    public static function rows(string $path, array $tables): Generator
    {
        $reader = new self;

        yield from $reader->read($path, $tables);
    }

    /**
     * @param  list<string>  $tables
     * @return Generator<int, array{table: string, columns: list<string>|null, row: list<?string>}>
     */
    private function read(string $path, array $tables): Generator
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("The database dump [{$path}] cannot be read.");
        }

        $gzip = str_ends_with(strtolower($path), '.gz');
        $handle = $gzip ? gzopen($path, 'rb') : fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("The database dump [{$path}] cannot be opened.");
        }

        try {
            while (($line = $gzip ? gzgets($handle) : fgets($handle)) !== false) {
                foreach ($this->consume($line, $tables) as $item) {
                    yield $item;
                }
            }
        } finally {
            $gzip ? gzclose($handle) : fclose($handle);
        }
    }

    /**
     * @param  list<string>  $tables
     * @return list<array{table: string, columns: list<string>|null, row: list<?string>}>
     */
    private function consume(string $line, array $tables): array
    {
        $out = [];

        while ($line !== '') {
            if ($this->table === null) {
                // A new statement is only recognised at the start of what is left of the line.
                if (preg_match('/^\s*INSERT\s+(?:IGNORE\s+)?INTO\s+[`"]?([A-Za-z0-9_$]+)[`"]?\s*(?:\(([^)]*)\))?\s*VALUES\s*/i', $line, $match) !== 1
                    || ! in_array($match[1], $tables, true)) {
                    return $out;
                }

                $this->table = $match[1];
                $this->columns = isset($match[2]) && trim($match[2]) !== ''
                    ? array_map(fn (string $column): string => trim($column, " `\"\t"), explode(',', $match[2]))
                    : null;
                $this->resetField();
                $this->inRow = false;
                $line = substr($line, strlen($match[0]));
            }

            $line = $this->scan($line, $out);
        }

        return $out;
    }

    /**
     * Reads tuples from the line until it ends or the statement does. Returns
     * what is left of the line after a statement's closing semicolon.
     *
     * @param  list<array{table: string, columns: list<string>|null, row: list<?string>}>  $out
     */
    private function scan(string $line, array &$out): string
    {
        $length = strlen($line);
        $i = 0;

        while ($i < $length) {
            if ($this->inString) {
                $run = strcspn($line, "\\'", $i);

                if ($run > 0) {
                    $this->field .= substr($line, $i, $run);
                    $i += $run;
                }

                if ($i >= $length) {
                    break;
                }

                if ($line[$i] === '\\') {
                    $next = $line[$i + 1] ?? null;

                    if ($next === null) {
                        break;
                    }

                    $this->field .= match (true) {
                        isset(self::ESCAPES[$next]) => self::ESCAPES[$next],
                        $next === '%' || $next === '_' => '\\'.$next,
                        default => $next,
                    };
                    $i += 2;

                    continue;
                }

                if (($line[$i + 1] ?? '') === "'") {
                    $this->field .= "'";
                    $i += 2;

                    continue;
                }

                $this->inString = false;
                $this->quoted = true;
                $i++;

                continue;
            }

            $run = strcspn($line, "'(),;", $i);

            if ($run > 0) {
                $this->raw .= substr($line, $i, $run);
                $i += $run;
            }

            if ($i >= $length) {
                break;
            }

            $char = $line[$i];
            $i++;

            if ($char === "'") {
                // A prefix such as _binary or _utf8mb4 is not part of the value.
                $this->raw = '';
                $this->field = '';
                $this->inString = true;

                continue;
            }

            if ($char === '(' && ! $this->inRow) {
                $this->inRow = true;
                $this->row = [];
                $this->resetField();

                continue;
            }

            if (! $this->inRow) {
                if ($char === ';') {
                    $this->table = null;
                    $this->columns = null;

                    return substr($line, $i);
                }

                continue;
            }

            if ($char === ',') {
                $this->row[] = $this->finishField();

                continue;
            }

            if ($char === ')') {
                $this->row[] = $this->finishField();
                $out[] = ['table' => (string) $this->table, 'columns' => $this->columns, 'row' => $this->row];
                $this->inRow = false;
                $this->row = [];

                continue;
            }

            // A "(" or ";" inside a tuple outside a string (a function call): keep it as part of the token.
            $this->raw .= $char;
        }

        return '';
    }

    private function finishField(): ?string
    {
        if ($this->quoted) {
            $value = $this->field;
        } else {
            $token = trim($this->raw);
            $value = strcasecmp($token, 'NULL') === 0 ? null : $token;
        }

        $this->resetField();

        return $value;
    }

    private function resetField(): void
    {
        $this->field = '';
        $this->raw = '';
        $this->quoted = false;
    }
}
