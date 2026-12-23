<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use RuntimeException;

/**
 * The installation cannot serve anyone right now. The message is shown to every visitor, so it holds no paths.
 */
final class Unavailable extends RuntimeException
{
    public function __construct(string $message, public readonly bool $passes = false)
    {
        parent::__construct($message);
    }
}
