<?php
declare(strict_types=1);

require_once __DIR__ . '/php-lint.php';

final class Workspace
{
    private const MAX_FILE = 131072;
    private const MAX_OPERATIONS = 12;
    private string $root;
    private PhpLint $lint;

    public function __construct(string $root, ?PhpLint $lint = null)
    {
        if (is_link($root) || (!is_dir($root) && !mkdir($root, 0700, true)))
        {
            throw new RuntimeException('Не удалось создать каталог рабочих пространств.');
        }
        $this->lint = $lint ?? new PhpLint(PhpLint::defaultBinary());
        $this->root = realpath($root) ?: throw new RuntimeException('Каталог рабочих пространств недоступен.');
    }

    private function name(string $name): string
    {
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}$/D', $name))
        {
            throw new RuntimeException('Имя проекта: до 64 латинских букв, цифр, точек, дефисов и подчёркиваний.');
        }
        return $name;
    }

    private function project(string $name): string
    {
        $path = $this->root . '/' . $this->name($name);
        if (is_link($path) || !is_dir($path))
        {
            throw new RuntimeException('Рабочее пространство не найдено.');
        }
        return $path;
    }

    public function projects(): array
    {
        $names = [];
        foreach (new DirectoryIterator($this->root) as $entry)
        {
            if (!$entry->isDot() && !$entry->isLink() && $entry->isDir()
                && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}$/D', $entry->getFilename()))
            {
                $names[] = $entry->getFilename();
            }
        }
        sort($names);
        return $names;
    }

    public function create(string $name): void
    {
        $path = $this->root . '/' . $this->name($name);
        if (file_exists($path) || is_link($path) || !mkdir($path, 0700))
        {
            throw new RuntimeException('Рабочее пространство уже существует или недоступно.');
        }
    }

    public static function segments(string $path): array
    {
        if ($path === '' || strlen($path) > 240)
        {
            throw new RuntimeException('Некорректный относительный путь.');
        }
        $parts = explode('/', $path);
        if (count($parts) > 12)
        {
            throw new RuntimeException('Слишком глубокий путь.');
        }
        foreach ($parts as $part)
        {
            $allowedHidden = in_array($part, ['.description.php', '.parameters.php', '.settings.php', '.gitignore'], true);
            if (!$allowedHidden && !preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9._-]{0,79}$/D', $part))
            {
                throw new RuntimeException('Запрещённый путь: ' . $path);
            }
        }
        return $parts;
    }

    private function path(string $name, string $relative, bool $parents = false): string
    {
        $path = $this->project($name);
        $parts = self::segments($relative);
        foreach ($parts as $index => $part)
        {
            $path .= '/' . $part;
            clearstatcache(true, $path);
            if (is_link($path))
            {
                throw new RuntimeException('Символические ссылки запрещены.');
            }
            if ($index < count($parts) - 1)
            {
                if (file_exists($path) && !is_dir($path))
                {
                    throw new RuntimeException('Родительский путь не является каталогом.');
                }
                if ($parents && !is_dir($path) && !mkdir($path, 0700))
                {
                    throw new RuntimeException('Не удалось создать каталог.');
                }
            }
        }
        return $path;
    }

    public function tree(string $name): array
    {
        $root = $this->project($name);
        $entries = [];
        $this->scan($root, '', $entries, 0);
        sort($entries);
        return $entries;
    }

    private function scan(string $root, string $prefix, array &$entries, int $depth): void
    {
        if ($depth >= 12)
        {
            return;
        }
        foreach (new DirectoryIterator($root) as $entry)
        {
            if (count($entries) >= 300)
            {
                return;
            }
            if ($entry->isDot() || $entry->isLink())
            {
                continue;
            }
            $relative = $prefix . $entry->getFilename();
            try
            {
                self::segments($relative);
            }
            catch (RuntimeException)
            {
                continue;
            }
            if ($entry->isDir())
            {
                $entries[] = $relative . '/';
                $this->scan($entry->getPathname(), $relative . '/', $entries, $depth + 1);
            }
            elseif ($entry->isFile() && $entry->getSize() <= self::MAX_FILE)
            {
                $entries[] = $relative;
            }
        }
    }

    public function read(string $name, string $relative): array
    {
        $path = $this->path($name, $relative);
        $stat = is_file($path) ? stat($path) : false;
        if ($stat === false || $stat['nlink'] !== 1 || $stat['size'] > self::MAX_FILE)
        {
            throw new RuntimeException('Файл недоступен, слишком велик или является жёсткой ссылкой.');
        }
        $content = file_get_contents($path, false, null, 0, self::MAX_FILE + 1);
        if ($content === false || strlen($content) > self::MAX_FILE
            || str_contains($content, "\0") || preg_match('//u', $content) !== 1)
        {
            throw new RuntimeException('Разрешены только текстовые файлы UTF-8.');
        }
        return ['path' => $relative, 'content' => $content, 'hash' => hash('sha256', $content)];
    }

    public function prepare(string $name, array $operations, array $readHashes): array
    {
        if (!array_is_list($operations) || !$operations || count($operations) > self::MAX_OPERATIONS)
        {
            throw new RuntimeException('Разрешено от 1 до 12 операций за раз.');
        }
        $prepared = [];
        foreach ($operations as $operation)
        {
            if (!is_array($operation) || !is_string($operation['path'] ?? null))
            {
                throw new RuntimeException('Неверная операция модели.');
            }
            $relative = $operation['path'];
            $path = $this->path($name, $relative);
            if (($operation['type'] ?? null) === 'write')
            {
                $operation['expected'] = $readHashes[$relative] ?? null;
                if (file_exists($path) && $operation['expected'] === null)
                {
                    throw new RuntimeException('Перед изменением прочитай существующий файл: ' . $relative);
                }
            }
            $prepared[] = $operation;
        }
        $validated = $this->validate($name, $prepared);
        $this->lint->validate($validated);
        return $validated;
    }

    private function validate(string $name, array $operations): array
    {
        if (!array_is_list($operations) || !$operations || count($operations) > self::MAX_OPERATIONS)
        {
            throw new RuntimeException('Разрешено от 1 до 12 операций за раз.');
        }
        $validated = [];
        $types = [];
        $bytes = 0;
        foreach ($operations as $operation)
        {
            if (!is_array($operation) || !is_string($operation['path'] ?? null)
                || !in_array($operation['type'] ?? null, ['mkdir', 'write'], true))
            {
                throw new RuntimeException('Неизвестная операция.');
            }
            $relative = $operation['path'];
            $path = $this->path($name, $relative);
            if (isset($types[$relative]))
            {
                throw new RuntimeException('Повторяющийся путь: ' . $relative);
            }
            $type = $operation['type'];
            $item = ['type' => $type, 'path' => $relative];
            $types[$relative] = $type;
            if ($type === 'mkdir')
            {
                if (file_exists($path) && !is_dir($path))
                {
                    throw new RuntimeException('Путь занят файлом: ' . $relative);
                }
            }
            else
            {
                $content = $operation['content'] ?? null;
                $expected = $operation['expected'] ?? null;
                if (!array_key_exists('expected', $operation) || !is_string($content)
                    || strlen($content) > self::MAX_FILE || str_contains($content, "\0")
                    || preg_match('//u', $content) !== 1
                    || ($expected !== null && (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D', $expected))))
                {
                    throw new RuntimeException('Некорректное содержимое или контрольная сумма.');
                }
                $bytes += strlen($content);
                if ($bytes > self::MAX_FILE)
                {
                    throw new RuntimeException('Слишком много данных для одной операции.');
                }
                $exists = file_exists($path);
                if (($exists && ($expected === null || $this->read($name, $relative)['hash'] !== $expected))
                    || (!$exists && $expected !== null))
                {
                    throw new RuntimeException('Файл изменился или уже существует: ' . $relative);
                }
                $item += ['content' => $content, 'expected' => $expected];
            }
            $validated[] = $item;
        }

        foreach ($types as $relative => $type)
        {
            foreach ($types as $parent => $parentType)
            {
                if ($parentType === 'write' && str_starts_with($relative, $parent . '/'))
                {
                    throw new RuntimeException('Файл не может быть родительским каталогом: ' . $parent);
                }
            }
        }
        return $validated;
    }

    public function apply(string $name, array $operations): array
    {
        $lockPath = $this->root . '/.workspace.lock';
        if (is_link($lockPath))
        {
            throw new RuntimeException('Файл блокировки недоступен.');
        }
        $lock = fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX))
        {
            throw new RuntimeException('Не удалось заблокировать запись.');
        }
        try
        {
            $validated = $this->validate($name, $operations);
            $this->lint->validate($validated);
            $applied = [];
            foreach ($validated as $item)
            {
                try
                {
                    $path = $this->path($name, $item['path'], true);
                    if ($item['type'] === 'mkdir')
                    {
                        if (!is_dir($path) && !mkdir($path, 0700))
                        {
                            throw new RuntimeException('Не удалось создать каталог.');
                        }
                    }
                    else
                    {
                        $this->write($name, $path, $item);
                    }
                    $applied[] = $item['path'];
                }
                catch (Throwable $e)
                {
                    return ['applied' => $applied, 'error' => $e->getMessage()];
                }
            }
            return ['applied' => $applied];
        }
        finally
        {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function write(string $name, string $path, array $item): void
    {
        $temporary = tempnam(dirname($path), '.lancy-');
        if ($temporary === false)
        {
            throw new RuntimeException('Не удалось создать временный файл.');
        }
        try
        {
            if (file_put_contents($temporary, $item['content']) !== strlen($item['content']))
            {
                throw new RuntimeException('Ошибка записи.');
            }
            if ($item['expected'] === null)
            {
                // link не перезаписывает появившийся параллельно файл.
                if (!link($temporary, $path))
                {
                    throw new RuntimeException('Не удалось создать новый файл.');
                }
            }
            elseif ($this->read($name, $item['path'])['hash'] !== $item['expected'] || !rename($temporary, $path))
            {
                throw new RuntimeException('Файл изменился или недоступен для записи.');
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
}
