<?php

namespace Tests\Support;

/**
 * A pretend IMAP server for tests: a PHP stream wrapper that answers LOGIN / LIST / EXAMINE / UID SEARCH / UID FETCH / LOGOUT from
 * an array, so ImapConnection can be driven without a network. Register once with {@see self::open()}.
 */
class FakeImapServer
{
    /** @var array<string, array<int, string>> folder => [uid => raw message] */
    public static array $folders = [];

    /** @var array<int, string> folder names that carry the \Sent flag */
    public static array $sentFolders = [];

    public static string $password = 'secret';

    /** @var array<int, string> every command the client sent (the password blanked), to check nothing but reads happened */
    public static array $log = [];

    private string $out = '';

    private string $selected = '';

    public $context;

    public static function open(array $folders, string $password = 'secret', array $sentFolders = []): \App\Services\Email\Inbox\Imap\ImapConnection
    {
        if (! in_array('fakeimap', stream_get_wrappers(), true)) {
            stream_wrapper_register('fakeimap', self::class);
        }

        self::$folders = $folders;
        self::$password = $password;
        self::$sentFolders = $sentFolders;
        self::$log = [];

        return new \App\Services\Email\Inbox\Imap\ImapConnection(fopen('fakeimap://server', 'r+'));
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        $this->out = "* OK fake IMAP ready\r\n";

        return true;
    }

    public function stream_write(string $data): int
    {
        $line = rtrim($data, "\r\n");
        [$tag, $command] = explode(' ', $line, 2) + [1 => ''];
        self::$log[] = preg_replace('/^(LOGIN "[^"]*") .*$/', '$1 "***"', $command);

        if (str_starts_with($command, 'LOGIN ')) {
            $this->out .= str_contains($command, '"'.self::$password.'"') ? "$tag OK logged in\r\n" : "$tag NO [AUTHENTICATIONFAILED] bad user or password\r\n";
        } elseif (str_starts_with($command, 'LIST')) {
            foreach (array_keys(self::$folders) as $name) {
                $flags = in_array($name, self::$sentFolders, true) ? '\\HasNoChildren \\Sent' : '\\HasNoChildren';
                $this->out .= "* LIST ($flags) \".\" \"$name\"\r\n";
            }

            $this->out .= "$tag OK done\r\n";
        } elseif (preg_match('/^EXAMINE "(.*)"$/', $command, $m)) {
            if (! isset(self::$folders[$m[1]])) {
                $this->out .= "$tag NO no such folder\r\n";
            } else {
                $this->selected = $m[1];
                $this->out .= '* '.count(self::$folders[$m[1]])." EXISTS\r\n$tag OK [READ-ONLY] done\r\n";
            }
        } elseif ($command === 'UID SEARCH ALL') {
            $this->out .= '* SEARCH '.implode(' ', array_keys(self::$folders[$this->selected] ?? []))."\r\n$tag OK done\r\n";
        } elseif (preg_match('/^UID FETCH (\d+) \(BODY\.PEEK\[\]\)$/', $command, $m)) {
            $raw = self::$folders[$this->selected][(int) $m[1]] ?? null;
            $this->out .= $raw === null
                ? "$tag OK done\r\n"
                : '* 1 FETCH (UID '.$m[1].' BODY[] {'.strlen($raw)."}\r\n".$raw.")\r\n$tag OK done\r\n";
        } elseif ($command === 'LOGOUT') {
            $this->out .= "* BYE\r\n$tag OK bye\r\n";
        } else {
            $this->out .= "$tag BAD unknown command\r\n";
        }

        return strlen($data);
    }

    public function stream_read(int $count): string|false
    {
        $chunk = substr($this->out, 0, $count);
        $this->out = (string) substr($this->out, strlen($chunk));

        return $chunk;
    }

    /** Never at the end: PHP stops reading for good once a stream has said so, and the next answer is still to come. */
    public function stream_eof(): bool
    {
        return false;
    }

    public function stream_stat(): array|false
    {
        return [];
    }

    public function stream_set_option(int $option, int $arg1, ?int $arg2): bool
    {
        return false;
    }

    public function stream_close(): void {}
}
