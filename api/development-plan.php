<?php
declare(strict_types=1);

require_once __DIR__ . '/workspace.php';

final class DevelopmentPlan
{
    public static function steps(array $steps): array
    {
        if (!array_is_list($steps) || !$steps || count($steps) > 12)
        {
            throw new RuntimeException('План должен содержать от 1 до 12 этапов.');
        }
        return array_map([self::class, 'step'], $steps);
    }

    public static function step(mixed $step): array
    {
        if (!is_array($step) || !is_string($step['title'] ?? null) || !is_string($step['task'] ?? null)
            || trim($step['title']) === '' || mb_strlen($step['title']) > 120
            || trim($step['task']) === '' || mb_strlen($step['task']) > 450
            || !is_array($step['files'] ?? null) || !array_is_list($step['files'])
            || !$step['files'] || count($step['files']) > 2)
        {
            throw new RuntimeException('Этап должен содержать название, задачу и один или два файла.');
        }
        $files = [];
        foreach ($step['files'] as $path)
        {
            if (!is_string($path) || in_array($path, $files, true))
            {
                throw new RuntimeException('Некорректный список файлов этапа.');
            }
            Workspace::segments($path);
            $files[] = $path;
        }
        return ['title' => trim($step['title']), 'task' => trim($step['task']), 'files' => $files];
    }

    public static function validateOperations(array $step, array $operations): void
    {
        $written = [];
        foreach ($operations as $operation)
        {
            if (!is_array($operation) || !is_string($operation['path'] ?? null))
            {
                throw new RuntimeException('Некорректная операция этапа.');
            }
            $path = $operation['path'];
            if (($operation['type'] ?? null) === 'write' && in_array($path, $step['files'], true))
            {
                $written[] = $path;
                continue;
            }
            if (($operation['type'] ?? null) === 'mkdir')
            {
                foreach ($step['files'] as $file)
                {
                    if (str_starts_with($file, $path . '/'))
                    {
                        continue 2;
                    }
                }
            }
            throw new RuntimeException('Операция за пределами текущего этапа: ' . $path);
        }
        $expected = $step['files'];
        sort($expected);
        sort($written);
        if ($written !== $expected)
        {
            throw new RuntimeException('Модель не подготовила все файлы текущего этапа. Повтори этап.');
        }
    }
}
