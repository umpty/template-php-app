<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

/**
 * A request as typed values. Nothing else of the program reads what PHP received.
 */
final readonly class Request
{
    /**
     * @param array<non-decimal-int-string, string> $query
     * @param array<non-decimal-int-string, string> $form
     * @param array<array-key, string>               $headers names in lower case
     */
    public function __construct(
        public string $method,
        public string $base,
        public string $path,
        public array $query,
        public array $form,
        public array $headers,
        public string $address,
        public bool $secure,
        public bool $truncated,
        public int $time,
    ) {}

    /**
     * @param array<array-key, mixed> $server
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $form
     */
    public static function fromPhp(array $server, array $query, array $form): self
    {
        $values = self::texts($server);
        $headers = [];
        foreach ($values as $name => $value) {
            $header = strtr(strtolower(substr($name, 5)), '_', '-');
            if (str_starts_with($name, 'HTTP_')) {
                $headers[$header] = $value;
            }
        }
        [$base, $path] = self::address($values['REQUEST_URI'] ?? '/', $values['SCRIPT_NAME'] ?? '/index.php');
        $time = $server['REQUEST_TIME'] ?? null;

        return new self(
            $values['REQUEST_METHOD'] ?? 'GET',
            $base,
            $path,
            self::texts($query),
            self::texts($form),
            $headers,
            $values['REMOTE_ADDR'] ?? '',
            !in_array(strtolower($values['HTTPS'] ?? 'off'), ['', 'off'], true),
            self::isTruncated((int) ($values['CONTENT_LENGTH'] ?? 0)),
            is_int($time) ? $time : time(),
        );
    }

    /**
     * The same request as it reached the proxy in front of this site. Only a proxy at one of the addresses is believed, and only that it received the request over HTTPS.
     *
     * @param string $proxies addresses as the web server gives them, with spaces or commas between them
     */
    public function behind(string $proxies): self
    {
        $proxies = preg_split('/[\s,]+/', $proxies, flags: PREG_SPLIT_NO_EMPTY);
        $believed = !$this->secure && strtolower($this->headers['x-forwarded-proto'] ?? '') === 'https' && in_array($this->address, $proxies === false ? [] : $proxies, true);

        return $believed ? clone($this, ['secure' => true]) : $this;
    }

    /**
     * PHP drops the whole form when it is larger than the server accepts, and only the length still tells.
     */
    private static function isTruncated(int $length): bool
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        return $limit > 0 && $length > $limit;
    }

    /**
     * The address of a page of this installation, without scheme and host.
     */
    public function url(string $path): string
    {
        return $this->base . $path;
    }

    public function host(): string
    {
        $host = $this->headers['host'] ?? '';

        return preg_match('/^[a-z0-9.-]+(:\d+)?$|^\[[0-9a-f:]+\](:\d+)?$/i', $host) === 1 ? $host : 'localhost';
    }

    /**
     * Whether a page of this installation sent the request. A browser that says neither where a request comes from nor
     * which site it was on is refused.
     */
    public function isFromHere(): bool
    {
        $site = $this->headers['sec-fetch-site'] ?? null;
        if ($site !== null) {
            return $site === 'same-origin';
        }
        $origin = $this->headers['origin'] ?? '';

        return $origin === ($this->secure ? 'https://' : 'http://') . $this->host();
    }

    /**
     * Splits an address in the part before this program and the part it handles.
     *
     * @return array{string, string}
     */
    private static function address(string $uri, string $script): array
    {
        $path = rawurldecode(explode('?', $uri, 2)[0]);
        $directory = rtrim(strtr(dirname($script), '\\', '/'), '/');
        foreach ([$directory, preg_replace('~/public$~', '', $directory) ?? ''] as $base) {
            if ($path === $base || str_starts_with($path, $base . '/')) {
                return [$base, '/' . ltrim(substr($path, strlen($base)), '/')];
            }
        }

        return ['', '/' . ltrim($path, '/')];
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<non-decimal-int-string, string>
     */
    private static function texts(array $values): array
    {
        $texts = [];
        foreach ($values as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $texts[$name] = $value;
            }
        }

        return $texts;
    }
}
