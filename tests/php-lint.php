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

function syntaxError(callable $action): void
{
    try
    {
        $action();
    }
    catch (PhpSyntaxException $e)
    {
        check(str_contains($e->getMessage(), 'GroupTable.php'), 'Не указано имя файла с ошибкой.');
        return;
    }
    throw new RuntimeException('Некорректный PHP прошёл проверку.');
}

$root = sys_get_temp_dir() . '/lancy-lint-test-' . bin2hex(random_bytes(6));
$workspace = new Workspace($root);

try
{
    $workspace->create('test');
    $path = 'lib/GroupTable.php';
    $valid = "<?php\nclass GroupTable {}\n";
    $invalid = $valid . "\nКонец файла.\n";
    $operation = ['type' => 'write', 'path' => $path, 'content' => $invalid];

    // Ошибка в одном файле блокирует всё предложение, включая новые каталоги.
    syntaxError(fn() => $workspace->prepare('test', [
        ['type' => 'mkdir', 'path' => 'install'],
        $operation,
    ], []));
    check($workspace->tree('test') === [], 'Повреждённое предложение изменило проект.');

    $operation['content'] = $valid;
    $prepared = $workspace->prepare('test', [$operation], []);
    $tampered = $prepared;
    $tampered[0]['content'] = $invalid;
    syntaxError(fn() => $workspace->apply('test', $tampered));
    check($workspace->tree('test') === [], 'Невалидный файл записан через API.');

    $workspace->apply('test', $prepared);
    $file = $workspace->read('test', $path);
    check($file['content'] === $valid, 'Валидный файл не записан.');

    $operation['content'] = $valid . "?>\nКонец файла.\n";
    syntaxError(fn() => $workspace->prepare('test', [$operation], [$path => $file['hash']]));
    check($workspace->read('test', $path)['hash'] === $file['hash'], 'Старый файл повреждён.');

    // Проверка синтаксиса не исполняет даже корректный PHP.
    $marker = $root . '/executed.txt';
    $content = '<?php file_put_contents(' . var_export($marker, true) . ', "executed");';
    $workspace->prepare('test', [
        ['type' => 'write', 'path' => 'check.php', 'content' => $content],
        ['type' => 'write', 'path' => 'README.md', 'content' => 'Документация'],
    ], []);
    check(!file_exists($marker), 'Проверяемый код был выполнен.');

    echo "Проверка синтаксиса и блокировка записи проверены.\n";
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
