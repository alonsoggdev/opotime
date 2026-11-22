<?php

declare(strict_types=1);

use App\Services\NoteService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class NoteServiceTest extends CIUnitTestCase
{
    private NoteService $notes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->notes = new NoteService();
    }

    private function text(string $text, array $marks = []): array
    {
        return $marks === [] ? ['type' => 'text', 'text' => $text] : ['type' => 'text', 'text' => $text, 'marks' => $marks];
    }

    private function paragraph(string $text = ''): array
    {
        return $text === '' ? ['type' => 'paragraph'] : ['type' => 'paragraph', 'content' => [$this->text($text)]];
    }

    private function card(int $questionId): array
    {
        return [
            'type'    => 'failureCard',
            'attrs'   => ['questionId' => $questionId, 'statement' => "Pregunta {$questionId}"],
            'content' => [['type' => 'paragraph']],
        ];
    }

    private function failuresHeading(): array
    {
        return ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [$this->text('Mis fallos')]];
    }

    public function testNormalizeRejectsWhatIsNotADocument(): void
    {
        $this->assertIsString($this->notes->normalize('hola'));
        $this->assertIsString($this->notes->normalize(['type' => 'paragraph']));
        $this->assertIsString($this->notes->normalize(['type' => 'doc']));
        $this->assertIsString($this->notes->normalize(['type' => 'doc', 'content' => ['texto suelto']]));
    }

    public function testNormalizeKeepsValidDocumentAndFillsEmptyContent(): void
    {
        $doc = ['type' => 'doc', 'content' => [$this->paragraph('Hola')]];
        $this->assertSame($doc, $this->notes->normalize($doc));

        $this->assertSame(NoteService::emptyDoc(), $this->notes->normalize(['type' => 'doc', 'content' => []]));
    }

    public function testNormalizeDropsUnsafeLinks(): void
    {
        $doc = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            $this->text('mala', [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]),
            $this->text('buena', [['type' => 'link', 'attrs' => ['href' => 'https://boe.es']], ['type' => 'bold']]),
            $this->text('datos', [['type' => 'link', 'attrs' => ['href' => 'data:text/html,<script>']]]),
        ]]]];

        $clean = $this->notes->normalize($doc);
        $nodes = $clean['content'][0]['content'];

        $this->assertArrayNotHasKey('marks', $nodes[0]);
        $this->assertSame('link', $nodes[1]['marks'][0]['type']);
        $this->assertArrayNotHasKey('marks', $nodes[2]);
    }

    public function testNormalizeBlocksImagesThatAreNotHttp(): void
    {
        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'image', 'attrs' => ['src' => 'javascript:alert(1)']],
            ['type' => 'image', 'attrs' => ['src' => 'https://example.com/a.png']],
        ]];

        $clean = $this->notes->normalize($doc);

        $this->assertSame('', $clean['content'][0]['attrs']['src']);
        $this->assertSame('https://example.com/a.png', $clean['content'][1]['attrs']['src']);
    }

    public function testNormalizeKeepsSmallPastedImagesButDropsOtherDataUris(): void
    {
        $png = 'data:image/png;base64,iVBORw0KGgo=';
        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'image', 'attrs' => ['src' => $png]],
            ['type' => 'image', 'attrs' => ['src' => 'data:text/html;base64,PHNjcmlwdD4=']],
            ['type' => 'image', 'attrs' => ['src' => 'data:image/svg+xml;base64,PHN2Zz4=']],
            ['type' => 'image', 'attrs' => ['src' => 'data:image/png;base64,' . str_repeat('A', 1_000_001)]],
        ]];

        $clean = $this->notes->normalize($doc);

        $this->assertSame($png, $clean['content'][0]['attrs']['src']);
        $this->assertSame('', $clean['content'][1]['attrs']['src']);
        $this->assertSame('', $clean['content'][2]['attrs']['src']);
        $this->assertSame('', $clean['content'][3]['attrs']['src']);
    }

    public function testNormalizeRejectsTooDeepDocuments(): void
    {
        $node = ['type' => 'paragraph'];
        for ($i = 0; $i < NoteService::MAX_DEPTH + 5; $i++) {
            $node = ['type' => 'blockquote', 'content' => [$node]];
        }

        $this->assertIsString($this->notes->normalize(['type' => 'doc', 'content' => [$node]]));
    }

    public function testPlainTextSeparatesBlocks(): void
    {
        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [$this->text('Título')]],
            $this->paragraph('Primera línea'),
            ['type' => 'bulletList', 'content' => [
                ['type' => 'listItem', 'content' => [$this->paragraph('uno')]],
                ['type' => 'listItem', 'content' => [$this->paragraph('dos')]],
            ]],
        ]];

        $this->assertSame("Título\nPrimera línea\nuno\ndos", $this->notes->plainText($doc));
    }

    public function testPlainTextSeparatesToggleHeadingTitleFromItsChildren(): void
    {
        $doc = ['type' => 'doc', 'content' => [['type' => 'toggleHeading', 'attrs' => ['level' => 2, 'open' => true], 'content' => [
            ['type' => 'toggleHeadingSummary', 'content' => [$this->text('Poderes del Estado')]],
            ['type' => 'toggleHeadingContent', 'content' => [$this->paragraph('Legislativo'), $this->paragraph('Ejecutivo')]],
        ]]]];

        $this->assertSame("Poderes del Estado\nLegislativo\nEjecutivo", $this->notes->plainText($doc));
        $this->assertSame($doc, $this->notes->normalize($doc));
    }

    public function testPlainTextIncludesFailureCardStatement(): void
    {
        $doc = ['type' => 'doc', 'content' => [$this->card(7)]];

        $this->assertStringContainsString('Pregunta 7', $this->notes->plainText($doc));
    }

    public function testWordCountHandlesAccentsAndPunctuation(): void
    {
        $this->assertSame(0, $this->notes->wordCount(''));
        $this->assertSame(6, $this->notes->wordCount('El plazo es de tres, ¿no?'));
        $this->assertSame(3, $this->notes->wordCount('Artículo 14: igualdad'));
    }

    public function testQuestionIdsAreCollectedFromNestedCardsWithoutDuplicates(): void
    {
        $doc = ['type' => 'doc', 'content' => [
            $this->card(3),
            ['type' => 'details', 'content' => [$this->card(5), $this->card(3)]],
            ['type' => 'failureCard', 'attrs' => ['questionId' => 'no-numero']],
        ]];

        $this->assertSame([3, 5], $this->notes->questionIds($doc));
    }

    public function testFailureCardCopiesQuestionAnswerAndCorrectOption(): void
    {
        $question = [
            'id'          => 12,
            'statement'   => '  ¿Plazo del recurso de alzada?  ',
            'explanation' => 'Art. 122 LPAC',
            'options'     => [
                ['id' => 100, 'text' => '1 mes', 'is_correct' => 0],
                ['id' => 101, 'text' => '3 meses', 'is_correct' => 1],
            ],
        ];
        $answer = ['selected_option_ids' => '[100]', 'result' => 'wrong'];

        $card = $this->notes->failureCard($question, $answer, 9, '2026-11-22');

        $this->assertSame('failureCard', $card['type']);
        $this->assertSame(12, $card['attrs']['questionId']);
        $this->assertSame(9, $card['attrs']['testId']);
        $this->assertSame('¿Plazo del recurso de alzada?', $card['attrs']['statement']);
        $this->assertSame('wrong', $card['attrs']['result']);
        $this->assertSame('Art. 122 LPAC', $card['attrs']['explanation']);
        $this->assertSame(
            [['text' => '1 mes', 'correct' => false, 'selected' => true], ['text' => '3 meses', 'correct' => true, 'selected' => false]],
            $card['attrs']['options'],
        );
        $this->assertSame([['type' => 'paragraph']], $card['content']);
    }

    public function testFailureCardWithoutAnswerHasNoSelection(): void
    {
        $question = ['id' => 1, 'statement' => 'P', 'options' => [['id' => 1, 'text' => 'a', 'is_correct' => 1]]];

        $card = $this->notes->failureCard($question, null, null, '2026-11-22');

        $this->assertNull($card['attrs']['result']);
        $this->assertNull($card['attrs']['explanation']);
        $this->assertFalse($card['attrs']['options'][0]['selected']);
    }

    public function testAppendCreatesSectionInEmptyDocument(): void
    {
        $doc = $this->notes->appendFailureCards(NoteService::emptyDoc(), [$this->card(1)]);

        $this->assertSame('heading', $doc['content'][0]['type']);
        $this->assertSame('Mis fallos', $doc['content'][0]['content'][0]['text']);
        $this->assertSame('failureCard', $doc['content'][1]['type']);
        // Queda un párrafo final para seguir escribiendo
        $this->assertSame('paragraph', $doc['content'][2]['type']);
        $this->assertCount(3, $doc['content']);
    }

    public function testAppendKeepsExistingContentAndAddsSectionAtTheEnd(): void
    {
        $doc = ['type' => 'doc', 'content' => [$this->paragraph('Mis apuntes')]];

        $doc = $this->notes->appendFailureCards($doc, [$this->card(1), $this->card(2)]);

        $types = array_column($doc['content'], 'type');
        $this->assertSame(['paragraph', 'heading', 'failureCard', 'failureCard', 'paragraph'], $types);
        $this->assertSame('Mis apuntes', $doc['content'][0]['content'][0]['text']);
    }

    public function testAppendInsertsAtTheEndOfTheExistingSection(): void
    {
        $doc = ['type' => 'doc', 'content' => [
            $this->paragraph('Intro'),
            $this->failuresHeading(),
            $this->card(1),
            $this->paragraph(),
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [$this->text('Otra sección')]],
            $this->paragraph('Texto posterior'),
        ]];

        $doc = $this->notes->appendFailureCards($doc, [$this->card(2)]);

        $this->assertSame(
            ['paragraph', 'heading', 'failureCard', 'failureCard', 'paragraph', 'heading', 'paragraph'],
            array_column($doc['content'], 'type'),
        );
        $this->assertSame([1, 2], $this->notes->questionIds(['type' => 'doc', 'content' => array_slice($doc['content'], 1, 3)]));
    }

    public function testAppendWithoutCardsLeavesDocumentUntouched(): void
    {
        $doc = ['type' => 'doc', 'content' => [$this->paragraph('Hola')]];

        $this->assertSame($doc, $this->notes->appendFailureCards($doc, []));
    }
}
