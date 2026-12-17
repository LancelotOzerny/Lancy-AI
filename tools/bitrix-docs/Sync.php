<?php
declare(strict_types=1);

final class Sync
{
    private array $state = [];
    private Robots $robots;
    private float $lastRequest = 0;
    private float $delay = 0;

    public function __construct(private readonly array $config)
    {
    }

    public function run(int $limit, bool $refresh = false): int
    {
        $directory = $this->config['directory'];
        self::makeDirectory($directory);
        $lock = fopen($directory . '/.sync.lock', 'c');
        if ($lock === false)
        {
            throw new RuntimeException('Не удалось открыть файл блокировки.');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB))
        {
            fclose($lock);
            $this->log('Синхронизация уже запущена.');
            return 0;
        }

        try
        {
            $this->loadState();
            if ($refresh)
            {
                $this->state = array_fill_keys(array_keys($this->state), 0);
            }
            $queue = [];
            $today = strtotime('today');
            foreach ($this->state as $url => $checked)
            {
                if ($checked < $today)
                {
                    $queue[$url] = $checked;
                }
            }
            asort($queue);
            $queue = array_keys($queue);
            if (!$queue)
            {
                $this->log('Все известные страницы уже проверены сегодня.');
                return 0;
            }

            $this->robots = $this->readRobots();
            $this->delay = max((float)$this->config['delay_seconds'], $this->robots->delay());
            if ($this->delay > 60)
            {
                throw new RuntimeException('robots.txt требует слишком большой интервал. Обход остановлен.');
            }

            return $this->crawl($queue, $limit);
        }
        finally
        {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function crawl(array $queue, int $limit): int
    {
        $updated = $unchanged = $skipped = $errors = $consecutiveErrors = $processed = 0;
        $parser = new Markdown();
        for ($i = 0; $i < count($queue) && $processed < $limit; $i++)
        {
            $url = $queue[$i];
            if ($this->state[$url] >= strtotime('today'))
            {
                continue;
            }

            $processed++;
            $this->state[$url] = time();
            if (!$this->robots->allows((string)parse_url($url, PHP_URL_PATH)))
            {
                $skipped++;
                $this->log('Пропуск по robots.txt: ' . $url);
                $this->saveState();
                continue;
            }

            $stop = false;
            try
            {
                $page = fetchPublic($url, [$this->config['host']], $this->beforeRequest(...));
                $source = DocumentationUrl::canonical($page['url'], $this->config);
                if ($source === null || !preg_match('~^(text/html|application/xhtml\+xml)~i', $page['type']))
                {
                    throw new RuntimeException('Ответ не является страницей документации.');
                }
                $result = $parser->parse($page['body'], $source);
                if ($this->saveMarkdown($source, $result['markdown']))
                {
                    $updated++;
                    $this->log('Сохранено: ' . DocumentationUrl::relativeFile($source));
                }
                else
                {
                    $unchanged++;
                    $this->log('Без изменений: ' . DocumentationUrl::relativeFile($source));
                }

                $this->state[$source] = time();
                foreach ($result['links'] as $link)
                {
                    $next = DocumentationUrl::canonical($link, $this->config);
                    if ($next !== null && !isset($this->state[$next])
                        && count($this->state) < $this->config['max_known_pages'])
                    {
                        $this->state[$next] = 0;
                        $queue[] = $next;
                    }
                }
                $consecutiveErrors = 0;
            }
            catch (Throwable $e)
            {
                $errors++;
                if (preg_match('/HTTP (404|410)\b/', $e->getMessage()))
                {
                    $consecutiveErrors = 0;
                }
                else
                {
                    $consecutiveErrors++;
                }
                $this->log('Ошибка: ' . $url . ' — ' . $e->getMessage());
                // При ограничении запросов или недоступности сайта не продолжаем обход.
                $stop = preg_match('/HTTP (429|503)\b/', $e->getMessage()) || $consecutiveErrors >= 5;
            }

            $this->saveState();
            if ($stop)
            {
                $this->log('Обход досрочно остановлен. Продолжение при следующем запуске.');
                break;
            }
        }

        $this->log("Обновлено: $updated; без изменений: $unchanged; пропущено: $skipped; ошибок: $errors.");
        $this->log('Известных страниц: ' . count($this->state));
        return $errors > 0 ? 1 : 0;
    }

    private function readRobots(): Robots
    {
        $url = 'https://' . $this->config['host'] . '/robots.txt';
        try
        {
            $page = fetchPublic($url, [$this->config['host']]);
        }
        catch (RuntimeException $e)
        {
            if (preg_match('/HTTP (404|410)\b/', $e->getMessage()))
            {
                $this->lastRequest = microtime(true);
                return new Robots('');
            }
            throw new RuntimeException('Не удалось проверить robots.txt: ' . $e->getMessage(), 0, $e);
        }

        $this->lastRequest = microtime(true);
        if (!str_starts_with(strtolower($page['type']), 'text/plain'))
        {
            throw new RuntimeException('Не удалось распознать robots.txt. Обход остановлен.');
        }
        return new Robots($page['body']);
    }

    private function beforeRequest(string $url): void
    {
        $canonical = DocumentationUrl::canonical($url, $this->config);
        $path = (string)parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);
        if ($query !== null)
        {
            $path .= '?' . $query;
        }

        if ($canonical === null || !$this->robots->allows($path))
        {
            throw new RuntimeException('Адрес вне разрешённой области обхода или запрещён robots.txt.');
        }

        $wait = $this->delay - (microtime(true) - $this->lastRequest);
        if ($wait > 0)
        {
            usleep((int)ceil($wait * 1000000));
        }
        $this->lastRequest = microtime(true);
    }

    private function loadState(): void
    {
        $file = $this->config['directory'] . '/.state.json';
        if (is_file($file))
        {
            $raw = file_get_contents($file);
            if ($raw === false)
            {
                throw new RuntimeException('Не удалось прочитать состояние синхронизации.');
            }
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($data))
            {
                throw new RuntimeException('Некорректное состояние синхронизации.');
            }
            foreach ($data as $url => $checked)
            {
                if (is_string($url) && is_int($checked) && DocumentationUrl::canonical($url, $this->config) === $url)
                {
                    $this->state[$url] = max(0, $checked);
                }
            }
        }

        foreach ($this->config['seeds'] as $path)
        {
            $url = DocumentationUrl::canonical('https://' . $this->config['host'] . $path, $this->config);
            if ($url !== null)
            {
                $this->state[$url] ??= 0;
            }
        }
    }

    private function saveState(): void
    {
        self::atomicWrite(
            $this->config['directory'] . '/.state.json',
            json_encode($this->state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
        );
    }

    private function saveMarkdown(string $url, string $markdown): bool
    {
        $file = $this->config['directory'] . '/' . DocumentationUrl::relativeFile($url);
        // Не меняем время модификации файла, если статья осталась прежней.
        if (is_file($file) && hash_file('sha256', $file) === hash('sha256', $markdown))
        {
            return false;
        }
        self::makeDirectory(dirname($file));
        self::atomicWrite($file, $markdown);
        return true;
    }

    private static function makeDirectory(string $directory): void
    {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory))
        {
            throw new RuntimeException('Не удалось создать каталог: ' . $directory);
        }
    }

    private static function atomicWrite(string $file, string $content): void
    {
        $temporary = tempnam(dirname($file), '.sync-');
        if ($temporary === false)
        {
            throw new RuntimeException('Не удалось создать временный файл.');
        }
        try
        {
            if (file_put_contents($temporary, $content) !== strlen($content) || !rename($temporary, $file))
            {
                throw new RuntimeException('Не удалось сохранить файл: ' . $file);
            }
        }
        finally
        {
            if (is_file($temporary))
            {
                unlink($temporary);
            }
        }
    }

    private function log(string $message): void
    {
        echo '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    }
}
