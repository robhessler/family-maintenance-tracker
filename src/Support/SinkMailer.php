<?php

declare(strict_types=1);

namespace FMT\Support;

/**
 * Writes each message as a .eml file under <storage>/mail-sink instead of sending it.
 * Used in development, tests and restore drills so no real email can leave the install.
 */
final class SinkMailer implements Mailer
{
    /** @var list<array{to: string, subject: string, body: string}> */
    public array $sent = [];

    public function __construct(private readonly ?string $dir)
    {
    }

    public function send(string $to, string $subject, string $textBody): void
    {
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'body' => $textBody];
        if ($this->dir === null) {
            return;
        }
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0700, true);
        }
        $name = Clock::now()->format('Ymd-His-u') . '-' . bin2hex(random_bytes(4)) . '.eml';
        $msg = "To: {$to}\r\nSubject: {$subject}\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$textBody}";
        file_put_contents($this->dir . '/' . $name, $msg, LOCK_EX);
    }
}
