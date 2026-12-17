<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli')
{
    http_response_code(403);
    exit;
}

require dirname(__DIR__, 2) . '/api/common.php';
require __DIR__ . '/DocumentationUrl.php';
require __DIR__ . '/Robots.php';
require __DIR__ . '/Markdown.php';
require __DIR__ . '/Sync.php';

$config = require __DIR__ . '/config.php';
$options = getopt('', ['limit:', 'refresh', 'help']);
if (isset($options['help']))
{
    echo "Использование: php tools/bitrix-docs/sync.php [--limit=150] [--refresh]\n";
    exit(0);
}
$limit = filter_var(
    $options['limit'] ?? $config['max_pages_per_run'],
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 1000]]
);
if ($limit === false)
{
    fwrite(STDERR, "Лимит должен быть от 1 до 1000.\n");
    exit(1);
}
foreach (['curl', 'dom', 'mbstring'] as $extension)
{
    if (!extension_loaded($extension))
    {
        fwrite(STDERR, 'Не установлено расширение PHP: ' . $extension . PHP_EOL);
        exit(1);
    }
}

try
{
    exit((new Sync($config))->run($limit, isset($options['refresh'])));
}
catch (Throwable $e)
{
    fwrite(STDERR, 'Синхронизация остановлена: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
