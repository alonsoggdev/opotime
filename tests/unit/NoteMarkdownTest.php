<?php

declare(strict_types=1);

use App\Libraries\Notes\NoteMarkdown;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Apuntes ⇄ Markdown para el asistente de IA (MCP).
 *
 * @internal
 */
final class NoteMarkdownTest extends CIUnitTestCase
{
    private NoteMarkdown $md;

    protected function setUp(): void
    {
        parent::setUp();
        $this->md = new NoteMarkdown();
    }

    private function t(string $text, array $marks = []): array
    {
        return $marks === [] ? ['type' => 'text', 'text' => $text] : ['type' => 'text', 'text' => $text, 'marks' => $marks];
    }

    private function p(array ...$content): array
    {
        return $content === [] ? ['type' => 'paragraph'] : ['type' => 'paragraph', 'content' => $content];
    }

    // Documento con todo lo que admite el editor
    private function richDoc(): array
    {
        return ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 1, 'textAlign' => 'center'], 'content' => [$this->t('Tema 1')]],
            $this->p(
                $this->t('La '),
                $this->t('Constitución', [['type' => 'bold']]),
                $this->t(' es '),
                $this->t('roja', [['type' => 'textStyle', 'attrs' => ['color' => '#f00']]]),
                $this->t(' a_b == c *no* '),
                $this->t('clave', [['type' => 'bold'], ['type' => 'italic']]),
                $this->t('BOE', [['type' => 'link', 'attrs' => ['href' => 'https://boe.es/a (1)']]]),
            ),
            $this->p($this->t('1. no es una lista')),
            $this->p(),
            ['type' => 'bulletList', 'content' => [
                ['type' => 'listItem', 'content' => [$this->p($this->t('Uno')), ['type' => 'orderedList', 'attrs' => ['start' => 3], 'content' => [
                    ['type' => 'listItem', 'content' => [$this->p($this->t('tres'))]],
                ]]]],
                ['type' => 'listItem', 'content' => [$this->p($this->t('Dos', [['type' => 'highlight', 'attrs' => ['color' => '#ff0']]]))]],
            ]],
            ['type' => 'taskList', 'content' => [['type' => 'taskItem', 'attrs' => ['checked' => true], 'content' => [$this->p($this->t('hecho'))]]]],
            ['type' => 'blockquote', 'content' => [$this->p($this->t('cita'))]],
            ['type' => 'codeBlock', 'attrs' => ['language' => 'php'], 'content' => [$this->t("echo 1;\necho 2;")]],
            ['type' => 'horizontalRule'],
            ['type' => 'table', 'content' => [
                ['type' => 'tableRow', 'content' => [['type' => 'tableHeader', 'attrs' => ['colwidth' => [120]], 'content' => [$this->p($this->t('Art.'))]]]],
                ['type' => 'tableRow', 'content' => [['type' => 'tableCell', 'content' => [$this->p($this->t('a | b'))]]]],
            ]],
            ['type' => 'toggleHeading', 'attrs' => ['level' => 2, 'open' => false], 'content' => [
                ['type' => 'toggleHeadingSummary', 'content' => [$this->t('Desplegable')]],
                ['type' => 'toggleHeadingContent', 'content' => [$this->p($this->t('dentro')), ['type' => 'image', 'attrs' => ['src' => 'data:image/png;base64,AAAA', 'alt' => 'captura']]]],
            ]],
            ['type' => 'callout', 'attrs' => ['icon' => '⚠️', 'tone' => 'warning'], 'content' => [$this->p($this->t('Ojo'))]],
            ['type' => 'failureCard', 'attrs' => [
                'questionId' => 5, 'statement' => '¿Año?', 'date' => '2026-12-01',
                'options'    => [['text' => '1978', 'correct' => true, 'selected' => false], ['text' => '1980', 'correct' => false, 'selected' => true]],
            ], 'content' => [$this->p($this->t('me lié'))]],
            $this->p($this->t('Línea'), ['type' => 'hardBreak'], $this->t('siguiente'), ['type' => 'mention', 'attrs' => ['id' => '7', 'label' => 'T7']]),
            ['type' => 'algoNuevo', 'content' => [$this->p($this->t('raro'))]],
        ]];
    }

    public function testMarkdownIsReadable(): void
    {
        $md = $this->md->toMarkdown($this->richDoc());

        $this->assertStringContainsString("# Tema 1\n\nLa **Constitución** es roja a_b \\=\\= c \\*no\\* ***clave***[BOE](https://boe.es/a%20%281%29)", $md);
        $this->assertStringContainsString('1\\. no es una lista', $md);
        $this->assertStringContainsString("- Uno\n  3. tres\n- ==Dos==", $md);
        $this->assertStringContainsString('- [x] hecho', $md);
        $this->assertStringContainsString("```php\necho 1;\necho 2;\n```", $md);
        $this->assertStringContainsString("| Art. |\n| --- |\n| a \\| b |", $md);
        $this->assertStringContainsString("<!-- opotime:toggleHeading 1 nivel=2 -->\n## Desplegable\n\ndentro\n\n![captura](opotime:image/2)\n<!-- /opotime:toggleHeading 1 -->", $md);
        $this->assertStringContainsString('> - ❌ b) 1980 ← tu respuesta', $md);
        $this->assertStringContainsString("<!-- opotime:block 5 tipo=algoNuevo -->\nraro\n", $md);
        $this->assertStringNotContainsString('base64', $md);
    }

    public function testUnchangedMarkdownGivesBackTheSameDocument(): void
    {
        $doc = $this->richDoc();

        $this->assertSame($doc, $this->md->fromMarkdown($this->md->toMarkdown($doc), $doc));
    }

    public function testEditingOneBlockKeepsTheRestIntact(): void
    {
        $doc = $this->richDoc();
        $md  = $this->md->toMarkdown($doc);

        $md  = str_replace(['es roja', 'dentro', 'me lié'], ['es roja y verde', 'dentro **editado**', 'confundí los años'], $md);
        $new = $this->md->fromMarkdown($md, $doc);

        foreach ($doc['content'] as $i => $block) {
            if (in_array($i, [1, 10, 12], true)) {
                $this->assertNotSame($block, $new['content'][$i], "bloque {$i}");
            } else {
                $this->assertSame($block, $new['content'][$i], "bloque {$i}");
            }
        }

        // El título desplegable conserva sus atributos y la imagen incrustada
        $toggle = $new['content'][10];
        $this->assertSame(['level' => 2, 'open' => false], $toggle['attrs']);
        $this->assertSame(['type' => 'bold'], $toggle['content'][1]['content'][0]['content'][1]['marks'][0]);
        $this->assertSame('data:image/png;base64,AAAA', $toggle['content'][1]['content'][1]['attrs']['src']);

        // La tarjeta de la pregunta fallada sigue siendo la misma, con la nota nueva
        $this->assertSame(5, $new['content'][12]['attrs']['questionId']);
        $this->assertSame('confundí los años', $new['content'][12]['content'][0]['content'][0]['text']);
    }

    public function testRemovingAMarkerRemovesItsBlock(): void
    {
        $doc = $this->richDoc();
        $md  = (string) preg_replace('/<!-- opotime:callout.*?<!-- \/opotime:callout 3 -->\n\n/s', '', $this->md->toMarkdown($doc));

        $types = array_column($this->md->fromMarkdown($md, $doc)['content'], 'type');
        $this->assertNotContains('callout', $types);
        $this->assertContains('failureCard', $types);
    }

    public function testParsesMarkdownWrittenByAnAssistant(): void
    {
        $doc = $this->md->fromMarkdown(<<<'MD'
            ## Preguntas clave

            Texto con **negrita**, *cursiva*, ~~tachado~~, ==resaltado==, <u>sub</u>, H<sub>2</sub>O, `code` y [enlace](https://a.es/b_c).
            Sigue el párrafo con nombre_de_variable.

            1. uno
            2. dos
               - anidado

            > cita

            | A | B |
            |---|---|
            | 1 | 2 |

            <!-- opotime:callout icono=📌 -->
            Recuadro nuevo
            <!-- /opotime:callout -->

            ![logo](https://x.es/a.png)

            ![incrustada que ya no existe](opotime:image/99)
            MD);

        $this->assertSame(['heading', 'paragraph', 'orderedList', 'blockquote', 'table', 'callout', 'image'], array_column($doc['content'], 'type'));
        $this->assertSame(2, $doc['content'][0]['attrs']['level']);

        $marks = array_map(static fn ($n) => array_column($n['marks'] ?? [], 'type'), $doc['content'][1]['content']);
        $this->assertContains(['bold'], $marks);
        $this->assertContains(['italic'], $marks);
        $this->assertContains(['strike'], $marks);
        $this->assertContains(['highlight'], $marks);
        $this->assertContains(['underline'], $marks);
        $this->assertContains(['subscript'], $marks);
        $this->assertContains(['code'], $marks);
        $this->assertContains(['link'], $marks);
        $this->assertStringEndsWith('Sigue el párrafo con nombre_de_variable.', end($doc['content'][1]['content'])['text']);

        $this->assertSame('bulletList', $doc['content'][2]['content'][1]['content'][1]['type']);
        $this->assertSame('tableHeader', $doc['content'][4]['content'][0]['content'][0]['type']);
        $this->assertSame('📌', $doc['content'][5]['attrs']['icon']);

        // Y lo que sale vuelve a leerse igual
        $md = $this->md->toMarkdown($doc);
        $this->assertSame($md, $this->md->toMarkdown($this->md->fromMarkdown($md)));
    }

    public function testUnsafeLinksAreDropped(): void
    {
        $doc  = $this->md->fromMarkdown('[pulsa](javascript:alert(1)) ![x](data:image/png;base64,AAAA)');
        $text = $doc['content'][0]['content'];

        $this->assertSame('pulsa ', $text[0]['text']);
        $this->assertArrayNotHasKey('marks', $text[0]);
        $this->assertNotContains('image', array_column($text, 'type'));
    }
}
