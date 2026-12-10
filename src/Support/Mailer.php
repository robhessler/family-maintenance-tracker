<?php

declare(strict_types=1);

namespace FMT\Support;

/** Outgoing mail. Stage 1 ships the sink transport only; SMTP + outbox arrive in Stage 5. */
interface Mailer
{
    public function send(string $to, string $subject, string $textBody): void;
}
