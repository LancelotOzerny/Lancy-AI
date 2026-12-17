<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli')
{
    exit;
}
require dirname(__DIR__) . '/api/common.php';
require dirname(__DIR__) . '/api/knowledge.php';

function check(bool $condition, string $message): void
{
    if (!$condition)
    {
        throw new RuntimeException($message);
    }
}

$directory = sys_get_temp_dir() . '/lancy-knowledge-' . bin2hex(random_bytes(6));
mkdir($directory, 0700, true);

function article(string $directory, string $url, string $body): void
{
    $path = (string)parse_url($url, PHP_URL_PATH);
    $file = $directory . substr($path, 0, -5) . '.md';
    if (!is_dir(dirname($file)))
    {
        mkdir(dirname($file), 0700, true);
    }
    file_put_contents($file, "Источник: <$url>\n\n" . $body . "\n");
}

try
{
    $base = 'https://docs.1c-bitrix.ru';
    $grid = $base . '/pages/ui/main-ui-grid.html';
    $filter = $base . '/pages/ui/main-ui-filter.html';
    $manager = $base . '/pages/api-reference/main/orm/data/data-manager/index.html';
    $reference = $base . '/api/classes/Bitrix-Main-ORM-Data-DataManager.html';

    article($directory, $grid, '# main.ui.grid' . "\n\nКомпонент таблицы с настройками колонок и записей.");
    article($directory, $manager, '# DataManager' . "\n\nКласс Bitrix\\Main\\ORM\\Data\\DataManager. Методы getList и add.");
    article($directory, $reference, '# DataManager' . "\n\nМетоды: query, getCount, update и delete. Справочник API.");
    article(
        $directory,
        $base . '/pages/modules/architecture.html',
        '# Архитектура модулей' . "\n\nКласс CModule применяется при создании модуля и его установщика."
    );

    $knowledge = new Knowledge($directory);
    $result = $knowledge->search('Изучи main.ui.grid и main.ui.filter', 2, 200);
    check(!$result['complete'] && count($result['sources']) === 1, 'Нужен резервный поиск фильтра.');
    check($result['sources'][0]['url'] === $grid, 'Выбрана неверная страница.');
    article($directory, $filter, '# main.ui.filter' . "\n\nКомпонент фильтра по полям и параметрам таблицы.");
    $result = $knowledge->search('Изучи main.ui.grid и main.ui.filter', 2, 200);
    check($result['complete'] && count($result['sources']) === 2, 'Не найдены оба локальных компонента.');
    check($result['sources'][1]['url'] === $filter, 'Не найден фильтр.');
    check($result['sources'][0]['local'], 'Утерян признак локальной копии.');

    $result = $knowledge->search('Методы Bitrix\\Main\\ORM\\Data\\DataManager', 2, 200);
    check($result['complete'] && $result['sources'][0]['url'] === $manager, 'Не найден точный класс.');
    $result = $knowledge->search('Что такое CModule в Битриксе?', 2, 200);
    check($result['complete'] && str_contains($result['sources'][0]['url'], 'architecture'), 'Не работает поиск по тексту.');

    $result = $knowledge->search('Методы Bitrix\\Main\\NonexistentThing', 2, 200);
    check(!$result['complete'] && !$result['sources'], 'Выбран нерелевантный источник.');
    echo "Локальный поиск проверен.\n";
}
finally
{
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file)
    {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($directory);
}
