<?php
declare(strict_types=1);

final class Markdown
{
    private DOMXPath $xpath;

    public function parse(string $html, string $url): array
    {
        $document = dom($html);
        $this->xpath = new DOMXPath($document);
        $base = $url;
        $baseHref = $this->xpath->evaluate('string(//base[1]/@href)');
        $absoluteBase = DocumentationUrl::absolute($baseHref, $url);
        if ($absoluteBase !== null && parse_url($absoluteBase, PHP_URL_HOST) === parse_url($url, PHP_URL_HOST))
        {
            $base = $absoluteBase;
        }

        // Навигация нужна для поиска страниц, но не должна попадать в Markdown.
        $links = [];
        foreach ($this->xpath->query('//a[@href]') as $link)
        {
            $absolute = DocumentationUrl::absolute($link->getAttribute('href'), $base);
            if ($absolute !== null)
            {
                $links[$absolute] = true;
            }
        }

        $title = trim($this->xpath->evaluate('string(//title)'));
        $noise = '//script|//style|//nav|//footer|//aside|//form|//noscript|//svg|//button'
            . '|//*[@hidden or @aria-hidden="true"]'
            . '|//*[contains(concat(" ",normalize-space(@class)," ")," sidebar ")]'
            . '|//*[contains(concat(" ",normalize-space(@class)," ")," toc ")]'
            . '|//*[contains(concat(" ",normalize-space(@class)," ")," table-of-contents ")]';
        foreach ($this->xpath->query($noise) as $node)
        {
            $node->parentNode?->removeChild($node);
        }

        $main = $this->content($document);
        $heading = trim($this->xpath->evaluate('string(.//h1)', $main));
        $title = $heading ?: $title;
        $body = trim($this->children($main, $base));

        // Не перезаписываем сохранённую статью пустой страницей или заглушкой.
        if (mb_strlen($body) < 80 || $title === ''
            || preg_match('/^(?:404|403|503|access denied|page not found|страница не найдена|captcha)\b/iu', $title))
        {
            throw new RuntimeException('Не удалось извлечь содержимое документации.');
        }
        if ($heading === '')
        {
            $body = '# ' . $title . "\n\n" . $body;
        }

        return [
            'markdown' => 'Источник: <' . $url . ">\n\n" . $body . "\n",
            'links' => array_keys($links),
        ];
    }

    private function content(DOMDocument $document): DOMNode
    {
        $selectors = [
            '//*[contains(concat(" ",normalize-space(@class)," ")," vp-doc ") and .//h1]',
            '//*[contains(concat(" ",normalize-space(@class)," ")," theme-doc-markdown ") and .//h1]',
            '//*[contains(concat(" ",normalize-space(@class)," ")," md-content__inner ") and .//h1]',
            '//*[contains(concat(" ",normalize-space(@class)," ")," markdown-body ") and .//h1]',
            '//article[.//h1]',
            '//main[.//h1]',
            '//*[@role="main" and .//h1]',
            '//*[@id="content" and .//h1]',
            '//*[@id="main-content" and .//h1]',
            '//article',
            '//main',
        ];
        foreach ($selectors as $selector)
        {
            $node = $this->xpath->query($selector)->item(0);
            if ($node !== null && mb_strlen(trim($node->textContent)) >= 80)
            {
                return $node;
            }
        }

        $heading = $this->xpath->query('//h1')->item(0);
        if ($heading !== null)
        {
            $node = $heading->parentNode;
            while ($node instanceof DOMElement && !in_array($node->nodeName, ['html', 'body'], true))
            {
                if ($this->xpath->query('.//p|.//pre|.//table|.//h2', $node)->length >= 2)
                {
                    return $node;
                }
                $node = $node->parentNode;
            }
        }
        if ($heading !== null)
        {
            return $document->getElementsByTagName('body')->item(0)
                ?? throw new RuntimeException('В документе нет содержимого.');
        }
        throw new RuntimeException('Не найден основной блок документации.');
    }

    private function children(DOMNode $node, string $url): string
    {
        $text = '';
        foreach ($node->childNodes as $child)
        {
            $text .= $this->render($child, $url);
        }
        return $text;
    }

    private function render(DOMNode $node, string $url): string
    {
        if ($node instanceof DOMText)
        {
            return preg_replace('/\s+/u', ' ', $node->nodeValue) ?? '';
        }
        if (!$node instanceof DOMElement)
        {
            return '';
        }

        $tag = strtolower($node->tagName);
        if ($tag === 'pre')
        {
            $code = trim($node->textContent, "\r\n");
            $language = '';
            $element = $this->xpath->query('.//code', $node)->item(0) ?? $node;
            if (preg_match('/(?:language|lang)-([a-z0-9_#+.-]+)/i', $element->getAttribute('class'), $match))
            {
                $language = $match[1];
            }
            $fence = self::fence($code, 3);
            return "\n\n" . $fence . $language . "\n" . $code . "\n" . $fence . "\n\n";
        }
        if ($tag === 'table')
        {
            return $this->table($node, $url);
        }
        if ($tag === 'ul' || $tag === 'ol')
        {
            return $this->listing($node, $url);
        }
        if ($tag === 'code')
        {
            $code = trim($node->textContent);
            $fence = self::fence($code, 1);
            return $fence . $code . $fence;
        }
        if ($tag === 'img')
        {
            return $node->getAttribute('alt') !== '' ? '[' . $node->getAttribute('alt') . ']' : '';
        }

        $text = $this->children($node, $url);
        $value = trim($text);
        if (preg_match('/^h([1-6])$/', $tag, $match))
        {
            return "\n\n" . str_repeat('#', (int)$match[1]) . ' ' . $value . "\n\n";
        }
        return match ($tag)
        {
            'p', 'div', 'section', 'article', 'main', 'header', 'blockquote', 'dl', 'dt', 'dd'
                => $value === '' ? '' : "\n\n" . $value . "\n\n",
            'br' => "\n",
            'hr' => "\n\n---\n\n",
            'strong', 'b' => $value === '' ? '' : '**' . $value . '**',
            'em', 'i' => $value === '' ? '' : '*' . $value . '*',
            'a' => $this->link($node, $url, $value),
            default => $text,
        };
    }

    private function link(DOMElement $node, string $url, string $text): string
    {
        $href = DocumentationUrl::absolute($node->getAttribute('href'), $url);
        if ($text === '' || $href === null || str_starts_with($node->getAttribute('href'), '#'))
        {
            return $text;
        }
        return '[' . str_replace([']', '['], ['\\]', '\\['], $text) . '](<' . $href . '>)';
    }

    private function listing(DOMElement $node, string $url): string
    {
        $lines = [];
        foreach ($this->xpath->query('./li', $node) as $item)
        {
            $text = trim($this->children($item, $url));
            if ($text === '')
            {
                continue;
            }
            $marker = $node->tagName === 'ol' ? (count($lines) + 1) . '. ' : '- ';
            $indent = str_repeat(' ', strlen($marker));
            $lines[] = $marker . str_replace("\n", "\n" . $indent, $text);
        }
        return "\n\n" . implode("\n", $lines) . "\n\n";
    }

    private function table(DOMElement $table, string $url): string
    {
        $rows = [];
        $header = false;
        foreach ($this->xpath->query('./tr|./thead/tr|./tbody/tr|./tfoot/tr', $table) as $row)
        {
            $cells = [];
            foreach ($this->xpath->query('./th|./td', $row) as $cell)
            {
                if (!$rows && $cell->nodeName === 'th')
                {
                    $header = true;
                }
                $value = preg_replace('/\s+/u', ' ', trim($this->children($cell, $url))) ?? '';
                $cells[] = str_replace('|', '\\|', $value);
            }
            if ($cells)
            {
                $rows[] = $cells;
            }
        }
        if (!$rows)
        {
            return '';
        }
        $width = max(array_map('count', $rows));
        if (!$header)
        {
            array_unshift($rows, array_fill(0, $width, ''));
        }
        array_splice($rows, 1, 0, [array_fill(0, $width, '---')]);
        $lines = array_map(fn($row) => '| ' . implode(' | ', array_pad($row, $width, '')) . ' |', $rows);
        return "\n\n" . implode("\n", $lines) . "\n\n";
    }

    private static function fence(string $text, int $min): string
    {
        preg_match_all('/\x60+/', $text, $matches);
        $lengths = array_map('strlen', $matches[0]);
        return str_repeat(chr(96), max($min, $lengths ? max($lengths) + 1 : 0));
    }
}
