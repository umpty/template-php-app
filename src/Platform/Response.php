<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

final readonly class Response
{
    /**
     * @param array<non-decimal-int-string, string> $headers
     */
    public function __construct(
        public int $status,
        public array $headers = [],
        public string $body = '',
    ) {}

    public static function redirect(string $url): self
    {
        return new self(303, ['Location' => $url]);
    }

    /**
     * @param non-decimal-int-string $name
     */
    public function with(string $name, string $value): self
    {
        return new self($this->status, [...$this->headers, $name => $value], $this->body);
    }

    /**
     * The same response with the headers that every page of the program carries. A page with a script adds it to the policy by nonce.
     */
    public function secured(bool $overHttps): self
    {
        $headers = [
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), geolocation=(), microphone=(), payment=(), usb=()',
            'Referrer-Policy' => 'same-origin',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($overHttps) {
            $headers['Strict-Transport-Security'] = 'max-age=63072000';
        }

        return new self($this->status, [...$headers, ...$this->headers], $this->body);
    }
}
