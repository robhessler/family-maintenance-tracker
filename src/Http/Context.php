<?php

declare(strict_types=1);

namespace FMT\Http;

/** Per-request state handed to controllers. */
final class Context
{
    /** @param array<string, mixed>|null $session live session joined with its user */
    public function __construct(
        public readonly Request $request,
        public ?array $session,
        public readonly string $csrfToken,
    ) {
    }

    /** Common template data. @return array<string, mixed> */
    public function viewData(array $extra = []): array
    {
        $msg = $this->request->query['msg'] ?? null;
        return $extra + [
            'csrf' => $this->csrfToken,
            'me' => $this->session,
            'flash' => is_string($msg) && preg_match('/^[a-z_.]{1,60}$/', $msg) ? $msg : null,
        ];
    }
}
