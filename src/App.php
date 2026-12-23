<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp;

use Umpty\TemplatePhpApp\Platform\Request;
use Umpty\TemplatePhpApp\Platform\Response;
use Umpty\TemplatePhpApp\Platform\Runtime;

/**
 * Decides which request does what.
 */
final readonly class App
{
    private Notes $notes;
    private NotesPage $page;

    public function __construct(Runtime $runtime, private Request $request)
    {
        $this->notes = new Notes($runtime->database);
        $this->page = new NotesPage($request, Config::from($runtime->settings)->title, $runtime->version);
    }

    public function respond(): Response
    {
        return match ([$this->request->method, $this->request->path]) {
            ['GET', '/'], ['HEAD', '/'] => $this->page->show($this->notes->latest()),
            ['POST', '/'] => $this->add(),
            default => $this->page->notFound(),
        };
    }

    private function add(): Response
    {
        $text = $this->request->form['text'] ?? '';
        $problem = Notes::problem($text);
        if ($problem !== null) {
            return $this->page->show($this->notes->latest(), $text, $problem);
        }
        $this->notes->add($text, $this->request->time);

        return Response::redirect($this->request->url('/'));
    }
}
