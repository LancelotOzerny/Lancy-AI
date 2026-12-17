<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli')
{
    exit;
}
require dirname(__DIR__) . '/api/workspace.php';

function check(bool $condition, string $message): void
{
    if (!$condition)
    {
        throw new RuntimeException($message);
    }
}

function denied(callable $action): void
{
    try
    {
        $action();
    }
    catch (RuntimeException)
    {
        return;
    }
    throw new RuntimeException('Запрещённое действие не заблокировано.');
}

$root = sys_get_temp_dir() . '/lancy-workspace-' . bin2hex(random_bytes(6));
$store = new Workspace($root);

try
{
    $store->create('lancy.settings');
    $store->create('other.project');
    check($store->projects() === ['lancy.settings', 'other.project'], 'Не созданы независимые проекты.');
    denied(fn() => $store->create('../outside'));
    denied(fn() => $store->read('lancy.settings', '../other.project/test.php'));
    denied(fn() => $store->read('lancy.settings', '/etc/passwd'));

    $operations = [
        ['type' => 'mkdir', 'path' => 'install'],
        ['type' => 'write', 'path' => 'lib/SettingsTable.php', 'content' => '<?php // Version 1'],
    ];
    $prepared = $store->prepare('lancy.settings', $operations, []);
    check($store->tree('lancy.settings') === [], 'Предложение записало файлы без подтверждения.');
    $result = $store->apply('lancy.settings', $prepared);
    check(count($result['applied']) === 2, 'Не записаны файлы.');
    check($store->tree('other.project') === [], 'Изменён другой проект.');

    $file = $store->read('lancy.settings', 'lib/SettingsTable.php');
    check($file['content'] === '<?php // Version 1', 'Не прочитан файл.');
    $edit = [['type' => 'write', 'path' => $file['path'], 'content' => '<?php // Version 2']];
    denied(fn() => $store->prepare('lancy.settings', $edit, []));
    denied(fn() => $store->apply('lancy.settings', $prepared));
    $preparedEdit = $store->prepare('lancy.settings', $edit, [$file['path'] => $file['hash']]);
    check($store->read('lancy.settings', $file['path'])['content'] === $file['content'], 'Файл перезаписан рано.');
    $store->apply('lancy.settings', $preparedEdit);
    check($store->read('lancy.settings', $file['path'])['content'] === '<?php // Version 2', 'Не изменён файл.');
    denied(fn() => $store->apply('lancy.settings', $preparedEdit));

    file_put_contents($root . '/outside.txt', 'private');
    symlink($root . '/outside.txt', $root . '/lancy.settings/link.txt');
    symlink($root . '/other.project', $root . '/lancy.settings/linked');
    denied(fn() => $store->read('lancy.settings', 'link.txt'));
    denied(fn() => $store->prepare('lancy.settings', [
        ['type' => 'write', 'path' => 'linked/test.php', 'content' => 'test'],
    ], []));
    link($root . '/outside.txt', $root . '/lancy.settings/hard.txt');
    denied(fn() => $store->read('lancy.settings', 'hard.txt'));
    denied(fn() => $store->prepare('lancy.settings', [
        ['type' => 'write', 'path' => '.env', 'content' => 'secret'],
    ], []));
    denied(fn() => $store->prepare('lancy.settings', [
        ['type' => 'delete', 'path' => $file['path']],
    ], []));
    check(file_get_contents($root . '/outside.txt') === 'private', 'Изменён файл вне проекта.');
    echo "Рабочие пространства и ограничения проверены.\n";
}
finally
{
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file)
    {
        $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($root);
}
