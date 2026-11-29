<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use Stringable;

final class MetaParameterSanitizer
{
    public static function clean(mixed $value): string
    {
        $text = is_scalar($value) || $value instanceof Stringable ? (string) $value : '';
        $text = str_replace(["\r", "\n", "\t"], ' ', $text);
        $text = trim(preg_replace('/ +/', ' ', $text));

        return $text === '' ? 'N/A' : $text;
    }
}
