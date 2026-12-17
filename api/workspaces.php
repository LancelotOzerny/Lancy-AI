<?php
declare(strict_types=1);

require __DIR__ . '/common.php';
require __DIR__ . '/workspace.php';

guard();
ini_set('display_errors', '0');
$data = input();

try
{
    $workspace = new Workspace(cfg()['workspace_directory'], new PhpLint(cfg()['php_binary']));
    $name = $data['workspace'] ?? '';
    if (!is_string($name))
    {
        throw new RuntimeException('Укажите имя рабочего пространства.');
    }
    if (($data['action'] ?? null) === 'apply' && ($data['confirmed'] ?? false) !== true)
    {
        throw new RuntimeException('Подтвердите запись файлов.');
    }
    $result = match ($data['action'] ?? null)
    {
        'list' => ['projects' => $workspace->projects()],
        'create' => (function() use ($workspace, $name)
        {
            $workspace->create($name);
            return ['projects' => $workspace->projects()];
        })(),
        'tree' => ['files' => $workspace->tree($name)],
        'read' => $workspace->read($name, is_string($data['path'] ?? null) ? $data['path'] : ''),
        'apply' => $workspace->apply($name, is_array($data['operations'] ?? null) ? $data['operations'] : []),
        default => throw new RuntimeException('Неизвестное действие.'),
    };
    jsonOut($result);
}
catch (Throwable $e)
{
    jsonOut(['error' => $e->getMessage()], 400);
}
