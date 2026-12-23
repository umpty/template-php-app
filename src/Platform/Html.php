<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use InvalidArgumentException;

/**
 * Markup that is safe by construction. A string that goes in is text; only this class writes a tag.
 */
final readonly class Html
{
    private const array WITHOUT_CONTENT = ['br', 'hr', 'img', 'input', 'link', 'meta', 'path'];
    private const array ADDRESSES = ['action', 'formaction', 'href', 'src'];

    private function __construct(private string $markup) {}

    /**
     * An element. An attribute that is `true` has no value, one that is `false` or null is left out.
     *
     * @param array<non-decimal-int-string, bool|int|string|null> $attributes
     */
    public static function tag(string $name, array $attributes = [], self|string ...$children): self
    {
        if (preg_match('/^[a-z][a-z0-9]*$/', $name) !== 1 || ($name === 'script' && $children !== []) || $name === 'style') {
            throw new InvalidArgumentException("Not an element that can be written: {$name}");
        }
        $markup = "<{$name}";
        foreach ($attributes as $attribute => $value) {
            if ($value === null || $value === false) {
                continue;
            }
            $markup .= ' ' . self::attribute($attribute, $value);
        }

        return new self($markup . '>' . (in_array($name, self::WITHOUT_CONTENT, true) ? '' : self::group(...$children)->markup . "</{$name}>"));
    }

    /**
     * Several pieces after each other.
     */
    public static function group(self|string ...$children): self
    {
        $markup = '';
        foreach ($children as $child) {
            $markup .= $child instanceof self ? $child->markup : self::escape($child);
        }

        return new self($markup);
    }

    public function document(): string
    {
        return "<!doctype html>\n" . $this->markup . "\n";
    }

    private static function attribute(string $name, int|string|true $value): string
    {
        if (preg_match('/^[a-z][a-z-]*$/', $name) !== 1 || str_starts_with($name, 'on') || in_array($name, ['style', 'srcdoc'], true)) {
            throw new InvalidArgumentException("Not an attribute that can be written: {$name}");
        }
        if ($value === true) {
            return $name;
        }
        if (in_array($name, self::ADDRESSES, true) && preg_match('~^(https?://|/(?![/\\\\])|[?#])~i', (string) $value) !== 1) {
            throw new InvalidArgumentException("Not an address that can be linked: {$value}");
        }

        return $name . '="' . self::escape((string) $value) . '"';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
