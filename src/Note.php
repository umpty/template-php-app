<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp;

final readonly class Note
{
    public function __construct(public string $text, public int $createdAt) {}
}
