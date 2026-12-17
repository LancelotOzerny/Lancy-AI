<?php
declare(strict_types=1);

final class Knowledge
{
    public function __construct(private readonly string $directory)
    {
    }

    public function search(string $query, int $limit, int $chars): array
    {
        $result = ['sources' => [], 'complete' => false];
        if (!is_dir($this->directory) || $limit < 1)
        {
            return $result;
        }

        // Для известных классов и компонентов используем точные локальные страницы.
        $symbols = $this->symbols($query);
        $known = preg_match('/\b(?:DataManager|SettingsTable|main\.ui\.grid|main\.ui\.filter)\b/iu', $query);
        $orm = preg_match('/\bORM\b/iu', $query) && (!$symbols || preg_match('/создай|сгенерируй|напиши/iu', $query));
        if ($known || $orm)
        {
            $targets = array_slice(curated($query), 0, $limit);
            foreach ($targets as $target)
            {
                $path = (string)parse_url($target['url'], PHP_URL_PATH);
                $file = $this->directory . substr($path, 0, -5) . '.md';
                $document = $this->read($file);
                if ($document !== null && $document['url'] === $target['url'])
                {
                    $result['sources'][] = $this->source($document, $query, $chars);
                }
            }
            if ($targets)
            {
                $result['complete'] = count($result['sources']) === count($targets);
                return $result;
            }
        }

        // Остальные запросы ищем по именам классов, заголовкам и содержимому статей.
        $terms = $this->terms($query);
        if (!$symbols && !$terms)
        {
            return $result;
        }

        $candidates = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $this->directory,
            FilesystemIterator::SKIP_DOTS
        ));
        foreach ($files as $file)
        {
            if (!$file->isFile() || $file->isLink() || $file->getExtension() !== 'md')
            {
                continue;
            }

            $document = $this->read($file->getPathname());
            if ($document === null)
            {
                continue;
            }
            $score = $this->rank($document, $symbols, $terms);
            if ($score > 0)
            {
                $candidates[] = ['score' => $score, 'document' => $document];
                usort($candidates, fn($a, $b) => $b['score'] <=> $a['score']);
                $candidates = array_slice($candidates, 0, $limit);
            }
        }

        $result['sources'] = array_map(
            fn($candidate) => $this->source($candidate['document'], $query, $chars),
            $candidates
        );
        $result['complete'] = (bool)$result['sources'];
        return $result;
    }

    private function read(string $file): ?array
    {
        if (!is_file($file) || is_link($file) || !is_readable($file))
        {
            return null;
        }
        // Ограничиваем размер одного локального документа.
        $markdown = @file_get_contents($file, false, null, 0, 2000001);
        if ($markdown === false || strlen($markdown) > 2000000
            || !preg_match('~\AИсточник: <(https://docs\.1c-bitrix\.ru/[a-zA-Z0-9_./-]+\.html)>\R\s*~u', $markdown, $m))
        {
            return null;
        }

        $body = substr($markdown, strlen($m[0]));
        if (mb_strlen(trim($body)) < 40)
        {
            return null;
        }
        $title = preg_match('/^#\s+(.+)$/mu', $body, $heading) ? trim($heading[1]) : basename($file, '.md');
        return ['title' => $title, 'url' => $m[1], 'text' => $body];
    }

    private function symbols(string $query): array
    {
        preg_match_all('~\bBitrix(?:\\\\[a-zA-Z_][a-zA-Z0-9_]*)+~i', $query, $classes);
        preg_match_all('~\b(?:[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){2,}|(?:[A-Z][a-z]+[A-Z]|[A-Z]{2,}[a-z])[a-zA-Z0-9]*)\b~', $query, $names);
        $symbols = $names[0];
        foreach ($classes[0] as $class)
        {
            $parts = explode('\\', $class);
            $symbols[] = end($parts);
        }
        return array_values(array_unique(array_map('strtolower', $symbols)));
    }

    private function terms(string $query): array
    {
        preg_match_all('/[\p{L}\p{N}_]{4,}/u', mb_strtolower($query), $matches);
        $stop = [
            'битрикс', 'битрикса', 'bitrix', 'официальной', 'документации', 'документацию', 'документация',
            'информацию', 'найди', 'изучи', 'создай', 'напиши', 'пример', 'примеры', 'используй', 'объясни',
            'расскажи', 'перечисли', 'основные', 'современный', 'класса', 'класс', 'метод', 'метода', 'методы',
            'назначение', 'применение', 'использования', 'помощью', 'фреймворка', 'интернете', 'страницу',
        ];
        return array_slice(array_values(array_diff(array_unique($matches[0]), $stop)), 0, 16);
    }

    private function rank(array $document, array $symbols, array $terms): int
    {
        $title = mb_strtolower($document['title'] . ' ' . $document['url']);
        $compactTitle = preg_replace('/[^a-z0-9]+/', '', $title);
        $body = mb_strtolower($document['text']);
        $score = 0;
        $symbolHits = 0;
        foreach ($symbols as $symbol)
        {
            $compact = preg_replace('/[^a-z0-9]+/', '', $symbol);
            if ($compact !== '' && str_contains($compactTitle, $compact))
            {
                $score += 20;
                $symbolHits++;
            }
            elseif (str_contains($body, $symbol))
            {
                $score += 6;
                $symbolHits++;
            }
        }
        if ($symbols && !$symbolHits)
        {
            return 0;
        }

        $termHits = 0;
        foreach ($terms as $term)
        {
            // Общий корень помогает находить русские словоформы.
            $needle = preg_match('/^[а-яё]{6,}$/u', $term) ? mb_substr($term, 0, 5) : $term;
            if (str_contains($title, $needle))
            {
                $score += 4;
                $termHits++;
            }
            elseif (str_contains($body, $needle))
            {
                $score++;
                $termHits++;
            }
        }
        return $symbolHits || $termHits >= 2 || $score >= 4 ? $score : 0;
    }

    private function source(array $document, string $query, int $chars): array
    {
        return [
            'title' => clip($document['title'], 110),
            'url' => $document['url'],
            'text' => excerpt($document['text'], $query, $chars),
            'local' => true,
        ];
    }
}
