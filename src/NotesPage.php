<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp;

use Umpty\TemplatePhpApp\Platform\Html;
use Umpty\TemplatePhpApp\Platform\Request;
use Umpty\TemplatePhpApp\Platform\Response;

final readonly class NotesPage
{
    public function __construct(private Request $request, private string $title, private string $version) {}

    /**
     * @param list<Note> $notes
     */
    public function show(array $notes, string $text = '', ?string $problem = null): Response
    {
        $entries = array_map(static fn(Note $note): Html => Html::tag('li', [], Html::tag('p', [], $note->text), Html::tag('time', [], gmdate('Y-m-d H:i', $note->createdAt))), $notes);

        return $this->page($problem === null ? 200 : 422, Html::group(
            Html::tag('h1', [], $this->title),
            Html::tag(
                'form',
                ['method' => 'post', 'action' => $this->request->url('/')],
                Html::tag('label', ['for' => 'text'], 'Note'),
                Html::tag('input', [
                    'id' => 'text',
                    'name' => 'text',
                    'value' => $text,
                    'maxlength' => Notes::LONGEST,
                    'required' => true,
                    'autocomplete' => 'off',
                    'autofocus' => $problem !== null,
                    'aria-invalid' => $problem === null ? null : 'true',
                    'aria-describedby' => $problem === null ? null : 'problem',
                ]),
                $problem === null ? '' : Html::tag('p', ['id' => 'problem', 'class' => 'problem'], $problem),
                Html::tag('button', [], 'Save'),
            ),
            $entries === [] ? Html::tag('p', ['class' => 'muted'], 'Notes appear here') : Html::tag('ol', [], ...$entries),
        ));
    }

    public function notFound(): Response
    {
        return $this->page(404, Html::group(
            Html::tag('h1', [], 'Not found'),
            Html::tag('p', [], Html::tag('a', ['href' => $this->request->url('/')], 'To the start')),
        ));
    }

    private function page(int $status, Html $content): Response
    {
        return new Response($status, ['Content-Type' => 'text/html; charset=utf-8'], Html::tag(
            'html',
            ['lang' => 'en'],
            Html::tag(
                'head',
                [],
                Html::tag('meta', ['charset' => 'utf-8']),
                Html::tag('meta', ['name' => 'viewport', 'content' => 'width=device-width, initial-scale=1']),
                Html::tag('meta', ['name' => 'color-scheme', 'content' => 'light dark']),
                Html::tag('title', [], $this->title),
                Html::tag('link', ['rel' => 'stylesheet', 'href' => $this->request->url('/app.css?v=' . rawurlencode($this->version))]),
            ),
            Html::tag('body', [], Html::tag('main', [], $content), Html::tag('footer', ['class' => 'muted'], $this->version)),
        )->document())->secured($this->request->secure);
    }
}
