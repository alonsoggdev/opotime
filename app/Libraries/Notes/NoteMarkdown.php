<?php

declare(strict_types=1);

namespace App\Libraries\Notes;

// Conversión entre el documento de los apuntes (JSON de TipTap/ProseMirror) y Markdown, para que un
// asistente de IA pueda leerlos y editarlos por MCP.
//
// Markdown normal: títulos (#, ##, ###), párrafos, negrita, cursiva, tachado, código, enlaces,
// <u>subrayado</u>, ==resaltado==, <sub>/<sup>, listas (con viñetas, numeradas y de tareas), citas,
// bloques de código, separadores y tablas sencillas.
//
// Lo que Markdown no expresa va entre marcadores HTML (invisibles en cualquier visor):
//
//   <!-- opotime:toggleHeading 3 nivel=2 -->      título desplegable: 1.ª línea = título, resto = contenido
//   <!-- opotime:details 4 -->                    desplegable: 1.ª línea = título, resto = contenido
//   <!-- opotime:callout 5 icono=💡 -->           recuadro destacado: todo es contenido. Con preguntas=12,34
//                                                 queda enlazado a esas preguntas falladas y se puede retirar
//                                                 cuando estén aprendidas
//   <!-- opotime:failureCard 6 -->                pregunta fallada: la cita inicial (>) es de solo lectura;
//                                                 lo que va detrás son las notas editables del opositor
//   <!-- opotime:block 7 tipo=table -->           bloque que solo se puede conservar o borrar
//   …y su cierre <!-- /opotime:TIPO N -->
//   ![texto](opotime:image/8)                     imagen pegada en los apuntes
//
// Al volver de Markdown, cada bloque que no ha cambiado recupera el nodo original tal cual (colores,
// alineación, enlaces entre apuntes, menciones…): editar un párrafo no estropea el resto del documento.
class NoteMarkdown
{
    // Contenedores cuyo interior se edita como Markdown
    private const CONTAINERS = ['toggleHeading', 'details', 'callout', 'failureCard'];

    // Bloques de texto sencillos que no tienen tipos propios dentro
    private const LIST_TYPES = ['bulletList', 'orderedList', 'taskList'];

    /** @var array<int, array> Nodos con id (contenedores, imágenes, bloques conservados) */
    private array $refs = [];

    /** @var array<string, list<array>> Nodos originales por su Markdown, para reutilizarlos */
    private array $pool = [];

    /** @var array<int, string> Markdown de cada contenedor con id, para saber si ha cambiado */
    private array $rendered = [];

    /** @var array<string, list<string>> Claves del pool por su primera línea */
    private array $byFirstLine = [];

    private int $nextId = 0;

    // ── JSON → Markdown ──────────────────────────────────────────────────────

    public function toMarkdown(array $doc): string
    {
        $this->refs     = [];
        $this->rendered = [];
        $this->pool     = [];
        $this->nextId   = 0;

        return $this->blocks((array) ($doc['content'] ?? []));
    }

    /** @param list<array> $nodes */
    private function blocks(array $nodes): string
    {
        $out = [];
        foreach ($nodes as $node) {
            if (is_array($node)) {
                $out[] = $this->block($node);
            }
        }

        return implode("\n\n", $out);
    }

    // Markdown de un bloque (sin sangría: quien lo anida la añade)
    private function block(array $node): string
    {
        $type = (string) ($node['type'] ?? '');

        $md = match ($type) {
            // Un párrafo vacío (separador) se conserva como <br>
            'paragraph'      => empty($node['content']) ? '<br>' : $this->inline($node),
            'heading'        => str_repeat('#', $this->level($node)) . ' ' . $this->inline($node),
            'blockquote'     => $this->quote($this->blocks((array) ($node['content'] ?? []))),
            'codeBlock'      => $this->codeBlock($node),
            'horizontalRule' => '---',
            'bulletList', 'orderedList', 'taskList' => $this->listBlock($node),
            'image'          => $this->image($node),
            'table'          => $this->table($node) ?? $this->preserved($node),
            'toggleHeading', 'details', 'callout', 'failureCard' => $this->container($node),
            default          => $this->preserved($node),
        };

        $this->pool[$md][] = $node;

        return $md;
    }

    private function level(array $node): int
    {
        return max(1, min(3, (int) ($node['attrs']['level'] ?? 1)));
    }

    private function quote(string $md): string
    {
        return implode("\n", array_map(static fn (string $l) => $l === '' ? '>' : '> ' . $l, explode("\n", $md)));
    }

    private function codeBlock(array $node): string
    {
        $text  = $this->plain($node);
        $fence = str_contains($text, '```') ? '~~~~' : '```';

        return $fence . (string) ($node['attrs']['language'] ?? '') . "\n" . $text . "\n" . $fence;
    }

    private function listBlock(array $node): string
    {
        $type  = (string) $node['type'];
        $start = max(1, (int) ($node['attrs']['start'] ?? 1));
        $items = [];
        $n     = $start;

        foreach ((array) ($node['content'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $marker = match ($type) {
                'orderedList' => ($n++) . '.',
                'taskList'    => '- [' . (! empty($item['attrs']['checked']) ? 'x' : ' ') . ']',
                default       => '-',
            };
            // Dentro de un elemento, la sublista va pegada al texto (lista compacta)
            $body = '';
            foreach (array_values(array_filter((array) ($item['content'] ?? []), 'is_array')) as $k => $child) {
                $body .= ($k === 0 ? '' : (in_array($child['type'] ?? '', self::LIST_TYPES, true) ? "\n" : "\n\n")) . $this->block($child);
            }
            $indent = str_repeat(' ', $type === 'orderedList' ? strlen($marker) + 1 : 2);
            $lines  = explode("\n", $body);
            $first  = array_shift($lines);
            $item   = $marker . ($first === '' ? '' : ' ' . $first);
            foreach ($lines as $line) {
                $item .= "\n" . ($line === '' ? '' : $indent . $line);
            }
            $items[] = $item;
        }

        return $items === [] ? $marker ?? '-' : implode("\n", $items);
    }

    private function image(array $node): string
    {
        $src = (string) ($node['attrs']['src'] ?? '');
        $alt = $this->escapeLabel((string) ($node['attrs']['alt'] ?? $node['attrs']['title'] ?? ''));

        if (preg_match('#^https?://#i', $src) === 1) {
            return "![{$alt}](" . str_replace([' ', ')'], ['%20', '%29'], $src) . ')';
        }

        $id              = ++$this->nextId;
        $this->refs[$id] = $node;

        return "![{$alt}](opotime:image/{$id})";
    }

    // Tabla en formato GFM si es sencilla (sin celdas combinadas y con un párrafo por celda)
    private function table(array $node): ?string
    {
        $rows = [];
        foreach ((array) ($node['content'] ?? []) as $row) {
            $cells = [];
            foreach ((array) ($row['content'] ?? []) as $cell) {
                $attrs   = (array) ($cell['attrs'] ?? []);
                $content = (array) ($cell['content'] ?? []);
                if ((int) ($attrs['colspan'] ?? 1) > 1 || (int) ($attrs['rowspan'] ?? 1) > 1 || count($content) > 1
                    || ($content !== [] && ($content[0]['type'] ?? '') !== 'paragraph')) {
                    return null;
                }
                $cells[] = str_replace('|', '\|', $content === [] ? '' : $this->inline($content[0]));
            }
            $rows[] = $cells;
        }

        $width = max(array_map('count', $rows ?: [[]]));
        if ($width === 0) {
            return null;
        }

        $line = static fn (array $cells) => '| ' . implode(' | ', array_pad($cells, $width, '')) . ' |';
        $out  = [$line($rows[0]), '|' . str_repeat(' --- |', $width)];
        foreach (array_slice($rows, 1) as $cells) {
            $out[] = $line($cells);
        }

        return implode("\n", $out);
    }

    private function container(array $node): string
    {
        $type            = (string) $node['type'];
        $id              = ++$this->nextId;
        $this->refs[$id] = $node;
        $children        = (array) ($node['content'] ?? []);

        [$head, $body] = match ($type) {
            'toggleHeading' => [
                'nivel=' . $this->level($node),
                str_repeat('#', $this->level($node)) . ' ' . $this->inline($this->child($children, 'toggleHeadingSummary'))
                    . "\n\n" . $this->blocks((array) ($this->child($children, 'toggleHeadingContent')['content'] ?? [])),
            ],
            'details' => [
                '',
                $this->inline($this->child($children, 'detailsSummary'))
                    . "\n\n" . $this->blocks((array) ($this->child($children, 'detailsContent')['content'] ?? [])),
            ],
            'callout' => [
                'icono=' . str_replace(' ', '', (string) ($node['attrs']['icon'] ?? '💡'))
                    . (! empty($node['attrs']['questionIds']) ? ' preguntas=' . implode(',', (array) $node['attrs']['questionIds']) : ''),
                $this->blocks($children),
            ],
            default => ['', $this->quote($this->failureSummary($node)) . "\n\n" . $this->blocks($children)],
        };

        $md = "<!-- opotime:{$type} {$id}" . ($head !== '' ? " {$head}" : '') . " -->\n"
            . rtrim($body) . "\n<!-- /opotime:{$type} {$id} -->";
        $this->rendered[$id] = $md;

        return $md;
    }

    private function child(array $children, string $type): array
    {
        foreach ($children as $child) {
            if (is_array($child) && ($child['type'] ?? null) === $type) {
                return $child;
            }
        }

        return [];
    }

    // Copia de la pregunta fallada (solo lectura)
    private function failureSummary(array $node): string
    {
        $a     = (array) ($node['attrs'] ?? []);
        $lines = ['**Pregunta fallada' . (! empty($a['date']) ? ' (' . $a['date'] . ')' : '') . ':** ' . $this->oneLine((string) ($a['statement'] ?? ''))];
        foreach ((array) ($a['options'] ?? []) as $i => $o) {
            $o       = (array) $o;
            $mark    = ! empty($o['correct']) ? '✅' : (! empty($o['selected']) ? '❌' : '▫️');
            $lines[] = '- ' . $mark . ' ' . chr(97 + (int) $i) . ') ' . $this->oneLine((string) ($o['text'] ?? ''))
                . (! empty($o['selected']) ? ' ← tu respuesta' : '');
        }
        if (! empty($a['explanation'])) {
            $lines[] = '';
            $lines[] = '*Explicación:* ' . $this->oneLine((string) $a['explanation']);
        }

        return implode("\n", $lines);
    }

    private function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    // Bloque que Markdown no expresa: se muestra su texto y se conserva tal cual
    private function preserved(array $node): string
    {
        $id              = ++$this->nextId;
        $this->refs[$id] = $node;
        $type            = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($node['type'] ?? '')) ?: 'bloque';
        $text            = $this->plain($node);

        return "<!-- opotime:block {$id} tipo={$type} -->\n" . ($text === '' ? '' : $text . "\n") . "<!-- /opotime:block {$id} -->";
    }

    // Texto plano de un nodo (filas de tabla en líneas, celdas separadas por " | ")
    private function plain(array $node): string
    {
        if (isset($node['text'])) {
            return (string) $node['text'];
        }
        if (($node['type'] ?? '') === 'hardBreak') {
            return "\n";
        }
        $sep = match ($node['type'] ?? '') {
            'tableRow' => ' | ',
            'paragraph', 'heading', 'codeBlock', 'text' => '',
            default => "\n",
        };
        $parts = [];
        foreach ((array) ($node['content'] ?? []) as $child) {
            if (is_array($child)) {
                $parts[] = $this->plain($child);
            }
        }

        return trim(implode($sep, $parts), $sep === '' ? '' : "\n");
    }

    // ── Texto con formato ────────────────────────────────────────────────────

    private const MARK_ORDER = ['link', 'bold', 'italic', 'strike', 'underline', 'highlight', 'subscript', 'superscript', 'code'];

    private function inline(array $node): string
    {
        $out   = '';
        $open  = [];   // marcas abiertas (claves de self::MARK_ORDER), de fuera a dentro
        $links = [];   // href de cada enlace abierto

        $items = array_values(array_filter((array) ($node['content'] ?? []), 'is_array'));
        foreach ($items as $item) {
            $type = (string) ($item['type'] ?? '');
            if ($type === 'hardBreak') {
                $out .= $this->closeMarks($open, 0, $links) . '<br>';
                $open = [];
                continue;
            }
            if ($type === 'mention') {
                $text  = '@' . (string) ($item['attrs']['label'] ?? $item['attrs']['id'] ?? '');
                $marks = [];
            } elseif ($type === 'text') {
                $text  = (string) ($item['text'] ?? '');
                $marks = $this->marksOf($item, $href);
            } elseif ($type === 'image') {
                $out .= $this->closeMarks($open, 0, $links) . $this->image($item);
                $open = [];
                continue;
            } else {
                $text  = $this->plain($item);
                $marks = [];
            }

            // Se cierran las marcas que ya no siguen (y las que van dentro de ellas)
            $keep = 0;
            while ($keep < count($open) && $keep < count($marks) && $open[$keep] === $marks[$keep]
                && ($open[$keep] !== 'link' || ($links[$keep] ?? null) === ($href ?? null))) {
                $keep++;
            }
            $out .= $this->closeMarks($open, $keep, $links);
            $open = array_slice($open, 0, $keep);

            if (in_array('code', $marks, true)) {
                // El código no lleva otras marcas dentro: se abre y se cierra en cada trozo
                foreach (array_slice($marks, $keep) as $m) {
                    if ($m !== 'code') {
                        $out .= $this->openMark($m, $href ?? '');
                        $open[] = $m;
                        $links[count($open) - 1] = $href ?? null;
                    }
                }
                $fence = str_contains($text, '`') ? '`` ' : '`';
                $out  .= $fence . $text . strrev($fence);
                continue;
            }

            foreach (array_slice($marks, $keep) as $m) {
                $out .= $this->openMark($m, $href ?? '');
                $open[] = $m;
                $links[count($open) - 1] = $href ?? null;
            }
            $out .= $this->escape($text);
        }

        $out .= $this->closeMarks($open, 0, $links);

        // Una línea que empezaría otro bloque (# título, - lista, 1. lista, > cita…) se escapa
        $out = (string) preg_replace('/^(\s*)([#>]|[-+](?=\s|$))/', '$1\\\\$2', $out);

        return (string) preg_replace('/^(\s*\d+)([.)])(?=\s|$)/', '$1\\\\$2', $out);
    }

    // Marcas de un texto en orden fijo (enlace por fuera, código por dentro)
    private function marksOf(array $item, ?string &$href): array
    {
        $href  = null;
        $found = [];
        foreach ((array) ($item['marks'] ?? []) as $mark) {
            $type = (string) ($mark['type'] ?? '');
            if ($type === 'link') {
                $href = (string) ($mark['attrs']['href'] ?? '');
                if ($href === '') {
                    continue;
                }
            }
            if (in_array($type, self::MARK_ORDER, true)) {
                $found[$type] = true;
            }
        }

        return array_values(array_filter(self::MARK_ORDER, static fn ($m) => isset($found[$m])));
    }

    private function openMark(string $mark, string $href): string
    {
        return match ($mark) {
            'link'        => '[',
            'bold'        => '**',
            'italic'      => '*',
            'strike'      => '~~',
            'underline'   => '<u>',
            'highlight'   => '==',
            'subscript'   => '<sub>',
            'superscript' => '<sup>',
            default       => '',
        };
    }

    private function closeMarks(array $open, int $keep, array $links = []): string
    {
        $out = '';
        for ($i = count($open) - 1; $i >= $keep; $i--) {
            $out .= match ($open[$i]) {
                'link'        => '](' . str_replace([' ', '(', ')'], ['%20', '%28', '%29'], (string) ($links[$i] ?? '')) . ')',
                'bold'        => '**',
                'italic'      => '*',
                'strike'      => '~~',
                'underline'   => '</u>',
                'highlight'   => '==',
                'subscript'   => '</sub>',
                'superscript' => '</sup>',
                default       => '',
            };
        }

        return $out;
    }

    private function escape(string $text): string
    {
        // Solo lo que el Markdown leería como formato: así el texto sigue siendo legible
        $text = (string) preg_replace('/([\\\\`*\[\]])/u', '\\\\$1', $text);
        $text = (string) preg_replace('/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u', '\\\\_', $text);
        $text = (string) preg_replace('/~(?=~)|(?<=~)~|=(?==)|(?<==)=/u', '\\\\$0', $text);
        $text = (string) preg_replace('/<(?=[A-Za-z\/!])/u', '\\\\<', $text);

        // Un salto de línea dentro de un texto equivale a un espacio
        return str_replace("\n", ' ', $text);
    }

    private function escapeLabel(string $text): string
    {
        return (string) preg_replace('/([\\\\\[\]])/', '\\\\$1', str_replace("\n", ' ', $text));
    }

    // ── Markdown → JSON ──────────────────────────────────────────────────────

    // Documento a partir del Markdown. Con $original, los bloques sin cambios conservan su nodo original
    // y los marcadores (opotime:…) recuperan los bloques a los que apuntan.
    public function fromMarkdown(string $markdown, ?array $original = null): array
    {
        $this->toMarkdown($original ?? ['type' => 'doc', 'content' => []]);
        $this->byFirstLine = [];
        foreach (array_keys($this->pool) as $md) {
            $md = (string) $md;
            if (trim($md) !== '') {
                $this->byFirstLine[explode("\n", $md, 2)[0]][] = $md;
            }
        }
        // Las más largas primero (un párrafo no debe tapar a la lista que empieza igual)
        foreach ($this->byFirstLine as &$keys) {
            usort($keys, static fn ($a, $b) => strlen($b) <=> strlen($a));
        }
        unset($keys);

        $lines   = explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown));
        $content = $this->parseBlocks($lines);

        return ['type' => 'doc', 'content' => $content === [] ? [['type' => 'paragraph']] : $content];
    }

    // Bloques sueltos a partir de Markdown (para añadirlos a un documento), con los mismos marcadores
    public function parseFragment(string $markdown, ?array $original = null): array
    {
        return $this->fromMarkdown($markdown, $original)['content'];
    }

    /** @param list<string> $lines */
    private function parseBlocks(array $lines): array
    {
        $blocks = [];
        $i      = 0;
        $n      = count($lines);

        while ($i < $n) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            // Un bloque que está igual que en el original se recupera tal cual, sin volver a interpretarlo
            if (($match = $this->matchOriginal($lines, $i)) !== null) {
                [$blocks[], $i] = $match;
                continue;
            }

            // Marcadores de contenedores y bloques conservados
            if (preg_match('/^\s*<!--\s*opotime:(\w+)(?:\s+(\d+))?([^>]*?)-->\s*$/u', $line, $m) === 1) {
                $end = $this->findClose($lines, $i + 1, $m[1], $m[2] ?? '');
                $block = $this->parseMarked($m[1], $m[2] !== '' ? (int) $m[2] : null, trim($m[3]), array_slice($lines, $i + 1, $end - $i - 1));
                if ($block !== null) {
                    $blocks[] = $block;
                }
                $i = $end + 1;
                continue;
            }
            // Comentario HTML suelto (o cierre huérfano): se ignora
            if (preg_match('/^\s*<!--.*-->\s*$/u', $line) === 1) {
                $i++;
                continue;
            }

            // Bloque de código
            if (preg_match('/^\s*(`{3,}|~{3,})\s*([\w+#.-]*)/', $line, $m) === 1) {
                $code = [];
                $i++;
                while ($i < $n && ! preg_match('/^\s*' . preg_quote($m[1][0], '/') . '{' . strlen($m[1]) . ',}\s*$/', $lines[$i])) {
                    $code[] = $lines[$i];
                    $i++;
                }
                $i++;
                $text  = implode("\n", $code);
                $block = ['type' => 'codeBlock', 'attrs' => ['language' => $m[2] !== '' ? $m[2] : null]];
                if ($text !== '') {
                    $block['content'] = [['type' => 'text', 'text' => $text]];
                }
                $blocks[] = $this->reuse($block);
                continue;
            }

            // Título
            if (preg_match('/^\s{0,3}(#{1,6})\s+(.*?)(?:\s+#+)?\s*$/u', $line, $m) === 1 || preg_match('/^\s{0,3}(#{1,6})\s*$/', $line, $m) === 1) {
                $blocks[] = $this->reuse($this->withInline(['type' => 'heading', 'attrs' => ['level' => min(3, strlen($m[1]))]], $m[2] ?? ''));
                $i++;
                continue;
            }

            // Separador
            if (preg_match('/^\s{0,3}([-*_])(\s*\1){2,}\s*$/', $line) === 1) {
                $blocks[] = $this->reuse(['type' => 'horizontalRule']);
                $i++;
                continue;
            }

            // Cita
            if (preg_match('/^\s{0,3}>/', $line) === 1) {
                $inner = [];
                while ($i < $n && preg_match('/^\s{0,3}>\s?(.*)$/u', $lines[$i], $m) === 1) {
                    $inner[] = $m[1];
                    $i++;
                }
                $content  = $this->parseBlocks($inner);
                $blocks[] = $this->reuse(['type' => 'blockquote', 'content' => $content === [] ? [['type' => 'paragraph']] : $content]);
                continue;
            }

            // Lista
            if ($this->listMarker($line) !== null) {
                [$block, $i] = $this->parseList($lines, $i);
                $blocks[] = $block;
                continue;
            }

            // Tabla GFM
            if ($i + 1 < $n && str_contains($line, '|') && preg_match('/^\s*\|?\s*:?-{1,}:?\s*(\|\s*:?-{1,}:?\s*)*\|?\s*$/', $lines[$i + 1]) === 1) {
                $rows = [$line];
                $i += 2;
                while ($i < $n && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
                    $rows[] = $lines[$i];
                    $i++;
                }
                $blocks[] = $this->reuse($this->parseTable($rows));
                continue;
            }

            // Párrafo: hasta una línea en blanco o el comienzo de otro bloque
            $text = [trim($line)];
            $i++;
            while ($i < $n && trim($lines[$i]) !== '' && ! $this->startsBlock($lines, $i)) {
                $text[] = trim($lines[$i]);
                $i++;
            }
            $joined = implode("\n", $text);

            // Una imagen sola en su línea es un bloque de imagen
            if (preg_match('/^!\[((?:\\\\.|[^\]\\\\])*)\]\(([^)\s]+)\)$/u', $joined, $m) === 1) {
                $image = $this->imageNode($this->unescape($m[1]), $m[2]);
                if ($image !== null) {
                    $blocks[] = $image;
                }
                continue;
            }

            $blocks[] = $this->reuse(preg_match('/^<br\s*\/?>$/i', $joined) === 1
                ? ['type' => 'paragraph']
                : $this->withInline(['type' => 'paragraph'], $joined));
        }

        return $blocks;
    }

    // [nodo original, línea siguiente] si las líneas desde $i son el Markdown exacto de un bloque original
    private function matchOriginal(array $lines, int $i): ?array
    {
        foreach ($this->byFirstLine[$lines[$i]] ?? [] as $md) {
            if (empty($this->pool[$md])) {
                continue;
            }
            $want = explode("\n", $md);
            $end  = $i + count($want);
            if (array_slice($lines, $i, count($want)) !== $want) {
                continue;
            }
            // Tiene que acabar ahí: fin, línea en blanco o comienzo de otro bloque
            if ($end < count($lines) && trim($lines[$end]) !== '' && ! $this->startsBlock($lines, $end)
                && ! preg_match('/^\s*<!--/', $lines[$end])) {
                continue;
            }
            // Una lista no puede seguir con más elementos del mismo tipo
            if ($end < count($lines) && $this->listMarker($want[0]) !== null && $this->listMarker($lines[$end]) !== null) {
                continue;
            }

            return [array_shift($this->pool[$md]), $end];
        }

        return null;
    }

    private function startsBlock(array $lines, int $i): bool
    {
        $line = $lines[$i];

        return preg_match('/^\s{0,3}(#{1,6}(\s|$)|>|```|~~~|<!--)/', $line) === 1
            || preg_match('/^\s{0,3}([-*_])(\s*\1){2,}\s*$/', $line) === 1
            || $this->listMarker($line) !== null
            || (isset($lines[$i + 1]) && str_contains($line, '|') && preg_match('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $lines[$i + 1]) === 1);
    }

    // Línea del cierre del marcador (o la última línea, si no lo tiene)
    private function findClose(array $lines, int $from, string $type, string $id): int
    {
        $depth = 0;
        for ($i = $from; $i < count($lines); $i++) {
            if (preg_match('/^\s*<!--\s*opotime:' . preg_quote($type, '/') . '(?:\s+(\d+))?[^>]*-->\s*$/u', $lines[$i], $m) === 1) {
                $depth++;
            } elseif (preg_match('/^\s*<!--\s*\/opotime:' . preg_quote($type, '/') . '(?:\s+(\d+))?\s*-->\s*$/u', $lines[$i], $m) === 1) {
                if ($depth === 0 || ($id !== '' && ($m[1] ?? '') === $id)) {
                    return $i;
                }
                $depth--;
            }
        }

        return count($lines);
    }

    // Bloque entre marcadores. $id apunta al nodo original (si lo hay).
    private function parseMarked(string $type, ?int $id, string $head, array $inner): ?array
    {
        $original = $id !== null ? ($this->refs[$id] ?? null) : null;
        if ($original !== null && ($original['type'] ?? null) !== $type && $type !== 'block') {
            $original = null;
        }

        if ($type === 'block') {
            // Solo se puede conservar (o borrar quitando el marcador)
            return $original;
        }

        if (! in_array($type, self::CONTAINERS, true)) {
            return $original;
        }

        // Preguntas falladas que explica un recuadro (sin indicarlas, conserva las que tenía)
        $questionIds = $type === 'callout' && preg_match('/preguntas=([\d,]*)/', $head, $hm) === 1
            ? array_values(array_unique(array_filter(array_map('intval', explode(',', $hm[1])))))
            : (array) ($original['attrs']['questionIds'] ?? []);
        if ($original !== null && $type === 'callout' && $questionIds !== (array) ($original['attrs']['questionIds'] ?? [])) {
            $original['attrs']['questionIds'] = $questionIds;
        }

        // Si el contenido no ha cambiado, el nodo original tal cual
        if ($original !== null && isset($this->rendered[$id])) {
            $lines = explode("\n", $this->rendered[$id]);
            if ($this->sameLines(array_slice($lines, 1, -1), $inner)) {
                return $original;
            }
        }

        $attrs = (array) ($original['attrs'] ?? []);

        switch ($type) {
            case 'toggleHeading':
                [$summary, $rest] = $this->splitSummary($inner);
                $level = preg_match('/^(#{1,6})\s*/', $summary, $m) === 1 ? min(3, strlen($m[1])) : null;
                if (preg_match('/nivel=(\d)/', $head, $hm) === 1 && $level === null) {
                    $level = max(1, min(3, (int) $hm[1]));
                }
                $summary = (string) preg_replace('/^#{1,6}\s*/', '', $summary);

                return [
                    'type'    => 'toggleHeading',
                    'attrs'   => ['level' => $level ?? $this->level($original ?? []), 'open' => $attrs['open'] ?? true],
                    'content' => [
                        $this->withInline(['type' => 'toggleHeadingSummary'], $summary),
                        ['type' => 'toggleHeadingContent', 'content' => $this->parseBlocks($rest) ?: [['type' => 'paragraph']]],
                    ],
                ];

            case 'details':
                [$summary, $rest] = $this->splitSummary($inner);

                return [
                    'type'    => 'details',
                    'attrs'   => $attrs !== [] ? $attrs : ['open' => true],
                    'content' => [
                        $this->withInline(['type' => 'detailsSummary'], $summary),
                        ['type' => 'detailsContent', 'content' => $this->parseBlocks($rest) ?: [['type' => 'paragraph']]],
                    ],
                ];

            case 'callout':
                if (preg_match('/icono=(\S+)/u', $head, $hm) === 1) {
                    $attrs['icon'] = mb_substr($hm[1], 0, 8);
                }

                return [
                    'type'    => 'callout',
                    'attrs'   => [
                        'icon' => $attrs['icon'] ?? '💡',
                        'tone' => $attrs['tone'] ?? 'info',
                        ...($questionIds !== [] ? ['questionIds' => $questionIds] : []),
                    ],
                    'content' => $this->parseBlocks($inner) ?: [['type' => 'paragraph']],
                ];

            default: // failureCard: la cita inicial es la copia de la pregunta (no editable)
                $start = 0;
                while ($start < count($inner) && (trim($inner[$start]) === '' || preg_match('/^\s{0,3}>/', $inner[$start]) === 1)) {
                    $start++;
                }
                $content = $this->parseBlocks(array_slice($inner, $start));
                if ($original === null) {
                    // No se pueden crear tarjetas nuevas: el contenido queda como bloques normales
                    return $content === [] ? null : ['type' => 'blockquote', 'content' => $content];
                }
                $original['content'] = $content === [] ? [['type' => 'paragraph']] : $content;

                return $original;
        }
    }

    // Primera línea no vacía (título) y el resto
    private function splitSummary(array $inner): array
    {
        foreach ($inner as $i => $line) {
            if (trim($line) !== '') {
                return [trim($line), array_slice($inner, $i + 1)];
            }
        }

        return ['', []];
    }

    private function sameLines(array $a, array $b): bool
    {
        $norm = static fn (array $l) => trim((string) preg_replace("/[ \t]+\n/", "\n", implode("\n", $l)));

        return $norm($a) === $norm($b);
    }

    private function imageNode(string $alt, string $src): ?array
    {
        if (preg_match('#^opotime:image/(\d+)$#', $src, $m) === 1) {
            return $this->refs[(int) $m[1]] ?? null;
        }
        if (preg_match('#^https?://#i', $src) !== 1) {
            return null;
        }

        return $this->reuse(['type' => 'image', 'attrs' => ['src' => $src, 'alt' => $alt !== '' ? $alt : null, 'title' => null]]);
    }

    // Marcador de lista de la línea: [tipo, sangría, ancho hasta el texto, número, marcado] o null
    private function listMarker(string $line): ?array
    {
        if (preg_match('/^(\s*)([-+*])\s+\[([ xX])\](?:\s+|$)/', $line, $m) === 1) {
            return ['taskList', strlen($m[1]), strlen($m[0]), null, strtolower($m[3]) === 'x'];
        }
        if (preg_match('/^(\s*)([-+*])(?:\s+|$)/', $line, $m) === 1 && preg_match('/^\s*([-*_])(\s*\1){2,}\s*$/', $line) !== 1) {
            return ['bulletList', strlen($m[1]), strlen($m[0]), null, false];
        }
        if (preg_match('/^(\s*)(\d{1,9})[.)](?:\s+|$)/', $line, $m) === 1) {
            return ['orderedList', strlen($m[1]), strlen($m[0]), (int) $m[2], false];
        }

        return null;
    }

    // Lista desde la línea $i. Devuelve [nodo, línea siguiente].
    private function parseList(array $lines, int $i): array
    {
        $first  = $this->listMarker($lines[$i]);
        $type   = $first[0];
        $indent = $first[1];
        $items  = [];
        $n      = count($lines);

        while ($i < $n) {
            $marker = $this->listMarker($lines[$i]);
            if ($marker === null || $marker[0] !== $type || $marker[1] !== $indent) {
                break;
            }

            // Texto del elemento: lo que sigue al marcador y las líneas sangradas que vienen detrás
            $width   = max($marker[2], $indent + 2);
            $content = [substr($lines[$i], $marker[2])];
            $i++;
            while ($i < $n) {
                $line = $lines[$i];
                if (trim($line) === '') {
                    // Una línea en blanco sigue dentro del elemento si lo siguiente va sangrado
                    $next = $i + 1;
                    while ($next < $n && trim($lines[$next]) === '') {
                        $next++;
                    }
                    if ($next < $n && strlen($lines[$next]) - strlen(ltrim($lines[$next])) >= $width) {
                        $content[] = '';
                        $i++;
                        continue;
                    }
                    break;
                }
                $lead = strlen($line) - strlen(ltrim($line));
                if ($lead >= $width || ($lead > $indent && $this->listMarker($line) !== null)) {
                    $content[] = substr($line, min($lead, $width));
                    $i++;
                    continue;
                }
                // Continuación perezosa de un párrafo (sin sangría)
                if ($this->listMarker($line) === null && ! $this->startsBlock($lines, $i) && trim(end($content)) !== '') {
                    $content[] = ltrim($line);
                    $i++;
                    continue;
                }
                break;
            }

            $children = $this->parseBlocks($content) ?: [['type' => 'paragraph']];
            $item     = ['type' => $type === 'taskList' ? 'taskItem' : 'listItem'];
            if ($type === 'taskList') {
                $item['attrs'] = ['checked' => $marker[4]];
            }
            $item['content'] = $children;
            $items[]         = $item;

            // Se salta una línea en blanco entre elementos de la misma lista
            if ($i < $n && trim($lines[$i]) === '' && $i + 1 < $n) {
                $next = $this->listMarker($lines[$i + 1]);
                if ($next !== null && $next[0] === $type && $next[1] === $indent) {
                    $i++;
                }
            }
        }

        $node = ['type' => $type];
        if ($type === 'orderedList') {
            $node['attrs'] = ['start' => $first[3] ?? 1];
        }
        $node['content'] = $items;

        return [$this->reuse($node), $i];
    }

    private function parseTable(array $rows): array
    {
        $split = function (string $row): array {
            $row   = trim($row);
            $row   = (string) preg_replace('/^\||(?<!\\\\)\|$/', '', $row);
            $cells = preg_split('/(?<!\\\\)\|/', $row) ?: [];

            return array_map(static fn ($c) => str_replace('\|', '|', trim($c)), $cells);
        };

        $out = [];
        foreach ($rows as $r => $row) {
            $cells = [];
            foreach ($split($row) as $cell) {
                $paragraph = $this->withInline(['type' => 'paragraph'], $cell);
                $cells[]   = ['type' => $r === 0 ? 'tableHeader' : 'tableCell', 'attrs' => ['colspan' => 1, 'rowspan' => 1, 'colwidth' => null], 'content' => [$paragraph]];
            }
            $out[] = ['type' => 'tableRow', 'content' => $cells];
        }

        return ['type' => 'table', 'content' => $out];
    }

    // Reutiliza el nodo original con el mismo Markdown (conserva colores, alineación, enlaces…)
    private function reuse(array $node): array
    {
        if ($this->pool === []) {
            return $node;
        }

        $saved = [$this->refs, $this->rendered, $this->pool, $this->nextId];
        $md    = $this->block($node);
        [$this->refs, $this->rendered, $this->pool, $this->nextId] = $saved;

        if (! empty($this->pool[$md])) {
            return array_shift($this->pool[$md]);
        }

        return $node;
    }

    private function withInline(array $node, string $text): array
    {
        $content = $this->parseInline($text, []);
        if ($content !== []) {
            $node['content'] = $content;
        }

        return $node;
    }

    // ── Texto con formato: Markdown → nodos ──────────────────────────────────

    private const TAGS = ['u' => 'underline', 'sub' => 'subscript', 'sup' => 'superscript', 'mark' => 'highlight', 'b' => 'bold', 'strong' => 'bold', 'i' => 'italic', 'em' => 'italic', 's' => 'strike', 'del' => 'strike'];

    private function parseInline(string $text, array $marks): array
    {
        $out = [];
        $buf = '';
        $len = strlen($text);
        $i   = 0;

        $flush = function () use (&$buf, &$out, $marks): void {
            if ($buf !== '') {
                $node = ['type' => 'text', 'text' => $buf];
                if ($marks !== []) {
                    $node['marks'] = $marks;
                }
                $out[] = $node;
                $buf   = '';
            }
        };

        while ($i < $len) {
            $c    = $text[$i];
            $rest = substr($text, $i);

            // Escape
            if ($c === '\\' && $i + 1 < $len) {
                if ($text[$i + 1] === "\n") {
                    $flush();
                    $out[] = ['type' => 'hardBreak'];
                    $i += 2;
                    continue;
                }
                if (ctype_punct($text[$i + 1])) {
                    $buf .= $text[$i + 1];
                    $i += 2;
                    continue;
                }
            }

            // Salto de línea: <br> o salto suave (un espacio)
            if (preg_match('/^<br\s*\/?>/i', $rest, $m) === 1) {
                $flush();
                $out[] = ['type' => 'hardBreak'];
                $i += strlen($m[0]);
                continue;
            }
            if ($c === "\n") {
                $buf .= ' ';
                $i++;
                continue;
            }

            // Código
            if ($c === '`' && preg_match('/^(`+)(.+?)(?<!`)\1(?!`)/s', $rest, $m) === 1) {
                $flush();
                $code = $m[2];
                if (strlen($code) > 2 && $code[0] === ' ' && $code[strlen($code) - 1] === ' ') {
                    $code = substr($code, 1, -1);
                }
                $out[] = ['type' => 'text', 'text' => $code, 'marks' => [...$marks, ['type' => 'code']]];
                $i += strlen($m[0]);
                continue;
            }

            // Imagen en línea
            if ($c === '!' && preg_match('/^!\[((?:\\\\.|[^\]\\\\])*)\]\(([^)\s]+)\)/u', $rest, $m) === 1) {
                $image = $this->imageNode($this->unescape($m[1]), $m[2]);
                if ($image !== null) {
                    $flush();
                    $out[] = $image;
                }
                $i += strlen($m[0]);
                continue;
            }

            // Enlace
            if ($c === '[' && ($end = $this->matchBracket($text, $i)) !== null
                && preg_match('/^\(\s*<?((?:[^()\s>]|\([^()\s]*\))*)>?(?:\s+"[^"]*")?\s*\)/', substr($text, $end + 1), $m) === 1) {
                $href = $m[1];
                $flush();
                $label = substr($text, $i + 1, $end - $i - 1);
                if ($href !== '' && preg_match('#^(https?://|mailto:|tel:|/|\#)#i', $href) === 1) {
                    $href = str_replace(['%20', '%28', '%29'], [' ', '(', ')'], $href);
                    array_push($out, ...$this->parseInline($label, [...$marks, ['type' => 'link', 'attrs' => ['href' => $href, 'target' => '_blank', 'rel' => 'noopener noreferrer nofollow', 'class' => null]]]));
                } else {
                    array_push($out, ...$this->parseInline($label, $marks));
                }
                $i = $end + 1 + strlen($m[0]);
                continue;
            }

            // Etiquetas HTML sencillas (<u>, <sub>, <sup>, <mark>…)
            if ($c === '<' && preg_match('/^<(u|sub|sup|mark|b|strong|i|em|s|del)>/i', $rest, $m) === 1) {
                $tag   = strtolower($m[1]);
                $close = stripos($text, "</{$tag}>", $i + strlen($m[0]));
                if ($close !== false) {
                    $flush();
                    $inner = substr($text, $i + strlen($m[0]), $close - $i - strlen($m[0]));
                    array_push($out, ...$this->parseInline($inner, $this->addMark($marks, self::TAGS[$tag])));
                    $i = $close + strlen("</{$tag}>");
                    continue;
                }
            }

            // Énfasis: **, __, *, _, ~~, ==
            foreach (['**' => 'bold', '__' => 'bold', '~~' => 'strike', '==' => 'highlight', '*' => 'italic', '_' => 'italic'] as $delim => $mark) {
                if (! str_starts_with($rest, $delim)) {
                    continue;
                }
                $dl = strlen($delim);
                // Tiene que abrir pegado a texto
                if ($i + $dl >= $len || ctype_space($text[$i + $dl])) {
                    break;
                }
                // "_" dentro de una palabra no es cursiva (nombre_de_variable)
                if ($delim[0] === '_' && $i > 0 && ctype_alnum($text[$i - 1])) {
                    break;
                }
                $close = $this->findDelimiter($text, $i + $dl, $delim);
                if ($close === null) {
                    break;
                }
                $flush();
                array_push($out, ...$this->parseInline(substr($text, $i + $dl, $close - $i - $dl), $this->addMark($marks, $mark)));
                $i = $close + $dl;
                continue 2;
            }

            $buf .= $c;
            $i++;
        }

        $flush();

        return $this->mergeTexts($out);
    }

    private function addMark(array $marks, string $type): array
    {
        foreach ($marks as $m) {
            if ($m['type'] === $type) {
                return $marks;
            }
        }
        $marks[] = $type === 'highlight' ? ['type' => 'highlight', 'attrs' => ['color' => null]] : ['type' => $type];

        return $marks;
    }

    // Cierre del énfasis: el delimitador pegado a texto, sin escapar y fuera de código
    private function findDelimiter(string $text, int $from, string $delim): ?int
    {
        $len = strlen($text);
        $dl  = strlen($delim);
        for ($j = $from; $j < $len; $j++) {
            $c = $text[$j];
            if ($c === '\\') {
                $j++;
                continue;
            }
            if ($c === '`' && preg_match('/^(`+).+?(?<!`)\1(?!`)/s', substr($text, $j), $m) === 1) {
                $j += strlen($m[0]) - 1;
                continue;
            }
            if (substr($text, $j, $dl) !== $delim || $j === $from || ctype_space($text[$j - 1])) {
                continue;
            }
            // Racha de delimitadores ("***"): cierra con los últimos, los primeros cierran lo de dentro
            $k = $j;
            while (($text[$k] ?? '') === $delim[0]) {
                $k++;
            }
            // Un "**" no cierra una cursiva: es una negrita dentro de ella
            if ($dl === 1 && ($k - $j) % 2 === 0) {
                $j = $k - 1;
                continue;
            }
            if ($delim[0] === '_' && ctype_alnum($text[$k] ?? ' ')) {
                $j = $k - 1;
                continue;
            }

            return $k - $dl;
        }

        return null;
    }

    private function matchBracket(string $text, int $open): ?int
    {
        $depth = 0;
        for ($j = $open; $j < strlen($text); $j++) {
            if ($text[$j] === '\\') {
                $j++;
            } elseif ($text[$j] === '[') {
                $depth++;
            } elseif ($text[$j] === ']' && --$depth === 0) {
                return $j;
            }
        }

        return null;
    }

    // Une los textos seguidos con las mismas marcas
    private function mergeTexts(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $node) {
            $last = count($out) - 1;
            if ($last >= 0 && $node['type'] === 'text' && $out[$last]['type'] === 'text'
                && ($node['marks'] ?? []) === ($out[$last]['marks'] ?? [])) {
                $out[$last]['text'] .= $node['text'];
                continue;
            }
            $out[] = $node;
        }

        return $out;
    }

    private function unescape(string $text): string
    {
        return (string) preg_replace('/\\\\([[:punct:]])/', '$1', $text);
    }
}
