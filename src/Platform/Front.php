<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use Closure;
use ErrorException;
use PDOException;
use Throwable;

/**
 * Turns one request into one response, whatever happens.
 */
final readonly class Front
{
    private const int SQLITE_FULL = 13;
    private const array TYPES = [
        'css' => 'text/css; charset=utf-8',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'jpg' => 'image/jpeg',
        'js' => 'text/javascript; charset=utf-8',
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
        'txt' => 'text/plain; charset=utf-8',
        'webp' => 'image/webp',
        'woff2' => 'font/woff2',
    ];

    /**
     * @param string $root the directory of the program
     */
    public function __construct(private string $root, private Installation $installation) {}

    /**
     * Warnings and notices are exceptions from here on, so none is ever printed into a page or passed over.
     */
    public static function failOnWarnings(): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, severity: $severity, filename: $file, line: $line);
        });
    }

    /**
     * @param array<array-key, mixed>              $server
     * @param Closure(Runtime, Request): Response $program
     */
    public function respond(array $server, Request $request, Closure $program): Response
    {
        $file = $this->file($request);
        if ($file !== null) {
            return $file;
        }
        if (self::isExposed($server, $this->root)) {
            // Apache does not apply the rules above `public` to an address in it, so the guard is missing there. When the rules of `public` ran, the address above it shows whether the guard works.
            if (str_ends_with($request->base, '/public') && self::isSet($server, 'UMPTY_PUBLIC')) {
                return Response::redirect(substr($request->base, 0, -strlen('public')));
            }

            return $this->status($request, 503, 'Not available', 'The web server gives access to the files of the program. Point it at the directory public, and at nothing above it.');
        }
        try {
            $runtime = $this->installation->open();
            $proxies = $runtime->settings['proxy'] ?? null;
            $request = $request->behind(is_string($proxies) ? $proxies : '');
            if ($request->method === 'POST' && !$request->isFromHere()) {
                return $this->status($request, 403, 'Refused', 'The request did not come from a page of this site.');
            }
            if ($request->truncated) {
                return $this->status($request, 413, 'Too large', 'What was sent is larger than this server accepts.');
            }

            return $program($runtime, $request);
        } catch (Unavailable $error) {
            return $this->unavailable($request, $error->getMessage(), $error->passes);
        } catch (Throwable $error) {
            $report = $error::class . ": {$error->getMessage()} in {$error->getFile()}:{$error->getLine()}";
            if (Release::isChanging($this->root, time())) {
                $this->installation->log->warning("While files were being replaced: {$report}");

                return $this->unavailable($request, 'An update is being put in place.', true);
            }

            $this->installation->log->error($report);
            if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === self::SQLITE_FULL) {
                return $this->status($request, 500, 'Something went wrong', 'The request was not completed: the disk of this site is full. The person who runs it has to free space.');
            }

            return $this->status($request, 500, 'Something went wrong', 'The request was not completed. The person who runs this site can find the reason in log.txt.');
        }
    }

    /**
     * A file of `public`. The program sends it, because not every web server can add a header to a file that it sends itself.
     * Only an address with a version in it may be kept by the browser.
     */
    private function file(Request $request): ?Response
    {
        $type = self::TYPES[pathinfo($request->path, PATHINFO_EXTENSION)] ?? null;
        $path = "{$this->root}/public{$request->path}";
        if ($type === null || !in_array($request->method, ['GET', 'HEAD'], true) || preg_match('~^(/[a-z0-9_-][a-z0-9._-]*)+$~i', $request->path) !== 1 || !is_file($path)) {
            return null;
        }
        $response = new Response(200, ['Content-Type' => $type, 'Cross-Origin-Resource-Policy' => 'same-origin'], (string) file_get_contents($path));

        return isset($request->query['v']) ? $response->with('Cache-Control', 'public, max-age=31536000, immutable') : $response;
    }

    public function send(Request $request, Response $response): void
    {
        http_response_code($response->status);
        header_remove('X-Powered-By');
        foreach ($response->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        if ($request->method !== 'HEAD') {
            file_put_contents('php://output', $response->body);
        }
    }

    /**
     * Whether the web server could hand out what is in `var`: it is below the web root, and the rules in `.htaccess`
     * that keep it out of reach did not run.
     *
     * @param array<array-key, mixed> $server
     */
    private static function isExposed(array $server, string $root): bool
    {
        $served = $server['DOCUMENT_ROOT'] ?? null;
        $served = is_string($served) && $served !== '' ? realpath($served) : false;

        return !self::isSet($server, 'UMPTY_GUARD') && $served !== false && str_starts_with(realpath($root) . '/', rtrim($served, '/') . '/');
    }

    /**
     * Whether a rule in an `.htaccess` set the name. Apache puts `REDIRECT_` before it each time it rewrites the address.
     *
     * @param array<array-key, mixed> $server
     */
    private static function isSet(array $server, string $name): bool
    {
        return array_any(array_keys($server), static fn(int|string $key): bool => preg_match("/^(REDIRECT_)*{$name}$/", (string) $key) === 1);
    }

    /**
     * A page that was asked for loads again by itself. A form that was sent does not: the browser would lose it.
     */
    private function unavailable(Request $request, string $reason, bool $passes): Response
    {
        if (!$passes) {
            return $this->status($request, 503, 'Not available', $reason);
        }
        $response = $this->status($request, 503, 'Back in a moment', $reason)->with('Retry-After', '2');

        return $request->method === 'POST' ? $response : $response->with('Refresh', '2');
    }

    private function status(Request $request, int $status, string $title, string $text): Response
    {
        return new Response($status, ['Content-Type' => 'text/html; charset=utf-8'], Html::tag(
            'html',
            ['lang' => 'en'],
            Html::tag(
                'head',
                [],
                Html::tag('meta', ['charset' => 'utf-8']),
                Html::tag('meta', ['name' => 'viewport', 'content' => 'width=device-width, initial-scale=1']),
                Html::tag('title', [], $title),
                Html::tag('link', ['rel' => 'stylesheet', 'href' => $request->url('/app.css')]),
            ),
            Html::tag('body', [], Html::tag('main', [], Html::tag('h1', [], $title), Html::tag('p', [], $text))),
        )->document())->secured($request->secure);
    }
}
