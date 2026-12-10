<?php

declare(strict_types=1);

namespace FMT\Support;

use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

/**
 * Sends through an authenticated SMTP account on the household's own domain (PHPMailer).
 * Never falls back to PHP mail(). TLS certificates are verified.
 * Stage 1 sends immediately (invites, resets, security notices); Stage 5 moves reminders onto
 * the durable outbox with retries.
 */
final class SmtpMailer implements Mailer
{
    public function __construct(private readonly Config $config)
    {
    }

    public function send(string $to, string $subject, string $textBody): void
    {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host = (string) $this->config->require('mail.smtp.host');
        $m->Port = (int) $this->config->get('mail.smtp.port', 587);
        $m->SMTPSecure = $this->config->get('mail.smtp.encryption', 'tls') === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $m->SMTPAuth = true;
        $m->Username = (string) $this->config->require('mail.smtp.user');
        $m->Password = (string) $this->config->require('mail.smtp.password');
        $m->CharSet = PHPMailer::CHARSET_UTF8;
        $m->Timeout = 15;
        $m->setFrom((string) $this->config->require('mail.from_address'), (string) $this->config->get('mail.from_name', 'Family Maintenance Tracker'));
        $m->addAddress($to);
        $m->Subject = $subject;
        $m->Body = $textBody;
        $m->isHTML(false);
        try {
            $m->send();
        } catch (\Throwable $e) {
            // The message is logged without the recipient's content; the caller decides what the user sees.
            throw new RuntimeException('Email could not be sent (SMTP).', 0, $e);
        }
    }

    public static function fromConfig(Config $config): Mailer
    {
        return match ($config->get('mail.transport', 'sink')) {
            'smtp' => new self($config),
            default => new SinkMailer(rtrim((string) $config->require('app.storage_path'), '/') . '/mail-sink'),
        };
    }
}
