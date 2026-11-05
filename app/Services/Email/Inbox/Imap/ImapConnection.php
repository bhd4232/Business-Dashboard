<?php

namespace App\Services\Email\Inbox\Imap;

/**
 * A small read-only IMAP client written on plain sockets, so the server needs no PHP imap extension (owner request
 * 2026-11-05: pull the Hostinger mailboxes into the ERP). It can only log in, list folders, list a folder's message
 * numbers and read one message (BODY.PEEK, so the mail server's own "read" marks never change). It never stores,
 * deletes, moves or flags anything on the mail server.
 *
 * The transport is any stream; {@see self::open()} makes the real TLS one, tests hand in an in-memory fake.
 */
class ImapConnection
{
    private int $tag = 0;

    /** @param  resource  $stream */
    public function __construct(private $stream, private int $maxBytes = 25 * 1024 * 1024)
    {
        $greeting = $this->line();

        if (! str_starts_with($greeting, '* OK') && ! str_starts_with($greeting, '* PREAUTH')) {
            throw new ImapException(__('The mail server did not greet us as an IMAP server.'));
        }
    }

    public static function open(string $host, int $port = 993, int $timeout = 30): self
    {
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $stream = @stream_socket_client('ssl://'.$host.':'.$port, $code, $message, $timeout, STREAM_CLIENT_CONNECT, $context);

        if ($stream === false) {
            throw new ImapException(__('Could not connect to :host on port :port. Check the server name and port.', ['host' => $host, 'port' => $port]));
        }

        stream_set_timeout($stream, $timeout);

        return new self($stream);
    }

    public function login(string $user, string $password): void
    {
        try {
            $this->command('LOGIN '.$this->quote($user).' '.$this->quote($password));
        } catch (ImapException) {
            // Never repeat what the server said: it may echo the user name.
            throw new ImapException(__('The mail server refused the email address or password.'));
        }
    }

    /**
     * @return array<int, array{name: string, flags: array<int, string>}>
     */
    public function folders(): array
    {
        $folders = [];

        foreach ($this->command('LIST "" "*"')['untagged'] as $line) {
            if (preg_match('/^\* LIST \(([^)]*)\) (?:"(?:[^"\\\\]|\\\\.)*"|NIL) (.+)$/', $line, $m)) {
                $flags = array_map('strtolower', preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY) ?: []);

                if (! in_array('\\noselect', $flags, true)) {
                    $folders[] = ['name' => $this->unquote(trim($m[2])), 'flags' => $flags];
                }
            }
        }

        return $folders;
    }

    /** Opens the folder read-only and returns its message count. */
    public function examine(string $folder): int
    {
        $count = 0;

        foreach ($this->command('EXAMINE '.$this->quote($folder))['untagged'] as $line) {
            if (preg_match('/^\* (\d+) EXISTS/i', $line, $m)) {
                $count = (int) $m[1];
            }
        }

        return $count;
    }

    /** @return array<int, int> the folder's message ids (UIDs), lowest first */
    public function uids(): array
    {
        $uids = [];

        foreach ($this->command('UID SEARCH ALL')['untagged'] as $line) {
            if (preg_match('/^\* SEARCH ?(.*)$/', $line, $m)) {
                $uids = array_map('intval', preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY) ?: []);
            }
        }

        sort($uids);

        return $uids;
    }

    /** The whole raw message, or null when it is larger than the limit or the server no longer has it. */
    public function message(int $uid): ?string
    {
        $tag = $this->send('UID FETCH '.$uid.' (BODY.PEEK[])');
        $raw = null;

        while (true) {
            $line = $this->line();

            if (preg_match('/^'.$tag.' (OK|NO|BAD)\b(.*)$/i', $line, $m)) {
                if (strtoupper($m[1]) !== 'OK') {
                    throw new ImapException(__('The mail server could not give message :id.', ['id' => $uid]));
                }

                return $raw;
            }

            if (preg_match('/\{(\d+)\}$/', $line, $m)) {
                $size = (int) $m[1];

                if ($size > $this->maxBytes) {
                    $this->skip($size);
                } else {
                    $raw = $this->read($size);
                }
            }
        }
    }

    public function logout(): void
    {
        try {
            $this->send('LOGOUT');
        } catch (\Throwable) {
            // Closing anyway.
        }

        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    // --- The wire ---------------------------------------------------------------------------------------

    /** @return array{untagged: array<int, string>, status: string} */
    private function command(string $command): array
    {
        $tag = $this->send($command);
        $untagged = [];

        while (true) {
            $line = $this->line();

            if (preg_match('/^'.$tag.' (OK|NO|BAD)\b(.*)$/i', $line, $m)) {
                if (strtoupper($m[1]) !== 'OK') {
                    throw new ImapException(trim($m[2]) !== '' ? trim($m[2]) : __('The mail server refused the request.'));
                }

                return ['untagged' => $untagged, 'status' => 'OK'];
            }

            $untagged[] = $line;
        }
    }

    private function send(string $command): string
    {
        $tag = 'Z'.(++$this->tag);

        if (@fwrite($this->stream, $tag.' '.$command."\r\n") === false) {
            throw new ImapException(__('The connection to the mail server broke.'));
        }

        return $tag;
    }

    private function line(): string
    {
        $line = @fgets($this->stream);

        if ($line === false) {
            throw new ImapException(__('The connection to the mail server broke.'));
        }

        return rtrim($line, "\r\n");
    }

    private function read(int $bytes): string
    {
        $data = '';

        while (strlen($data) < $bytes) {
            $chunk = @fread($this->stream, min(65536, $bytes - strlen($data)));

            if ($chunk === false || $chunk === '') {
                throw new ImapException(__('The connection to the mail server broke.'));
            }

            $data .= $chunk;
        }

        return $data;
    }

    private function skip(int $bytes): void
    {
        while ($bytes > 0) {
            $chunk = @fread($this->stream, min(65536, $bytes));

            if ($chunk === false || $chunk === '') {
                throw new ImapException(__('The connection to the mail server broke.'));
            }

            $bytes -= strlen($chunk);
        }
    }

    private function quote(string $value): string
    {
        if (preg_match('/[\r\n\x00]/', $value)) {
            throw new ImapException(__('The mail server refused the email address or password.'));
        }

        return '"'.addcslashes($value, '"\\').'"';
    }

    private function unquote(string $value): string
    {
        if (str_starts_with($value, '"') && str_ends_with($value, '"')) {
            return stripcslashes(substr($value, 1, -1));
        }

        return $value;
    }
}
