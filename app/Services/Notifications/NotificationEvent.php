<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use Illuminate\Mail\Mailable;

interface NotificationEvent
{
    public function name(): string;

    public function templateKey(): ?string;

    /** @return list<string> */
    public function parameters(): array;

    public function mail(): Mailable;

    public function idempotencyKey(): ?string;
}
