<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli')
{
    exit;
}

require dirname(__DIR__) . '/api/common.php';
require dirname(__DIR__) . '/tools/bitrix-docs/DocumentationUrl.php';
require dirname(__DIR__) . '/tools/bitrix-docs/Robots.php';
require dirname(__DIR__) . '/tools/bitrix-docs/Markdown.php';

function check(bool $condition, string $message): void
{
    if (!$condition)
    {
        throw new RuntimeException($message);
    }
}

$config = require dirname(__DIR__) . '/tools/bitrix-docs/config.php';
$url = 'https://docs.1c-bitrix.ru/pages/orm/orm-concepts.html';
$link = DocumentationUrl::absolute('../ui/main-ui-grid.html#rows', $url);
check(
    DocumentationUrl::absolute('pages/orm/entity-operations.html', $url)
        === 'https://docs.1c-bitrix.ru/pages/orm/entity-operations.html',
    'Ссылка из корня документации разрешена неверно.'
);
check(
    DocumentationUrl::canonical('https://docs.1c-bitrix.ru/pages/orm/pages/orm/objects.html', $config) === null,
    'Не отфильтрован старый ошибочный адрес.'
);
check(
    DocumentationUrl::absolute('main-ui-grid.html', 'https://docs.1c-bitrix.ru/pages/ui/')
        === 'https://docs.1c-bitrix.ru/pages/ui/main-ui-grid.html',
    'Потерян каталог базового URL.'
);

check($link === 'https://docs.1c-bitrix.ru/pages/ui/main-ui-grid.html#rows', 'Не разрешена относительная ссылка.');
check(
    DocumentationUrl::canonical($link, $config) === 'https://docs.1c-bitrix.ru/pages/ui/main-ui-grid.html',
    'Не удалён якорь.'
);
check(DocumentationUrl::canonical('https://example.com/pages/orm/example.html', $config) === null, 'Чужой домен.');
check(DocumentationUrl::canonical('https://docs.1c-bitrix.ru/pages/other/test.html', $config) === null, 'Чужой раздел.');
check(DocumentationUrl::canonical('https://docs.1c-bitrix.ru/pages/orm/../test.html', $config) === null, 'Обход пути.');
check(DocumentationUrl::absolute('javascript:alert(1)', $url) === null, 'Опасная ссылка.');
check(DocumentationUrl::relativeFile($url) === 'pages/orm/orm-concepts.md', 'Неверное имя файла.');

$robots = new Robots(<<<'ROBOTS'
User-agent: *
Disallow: /pages/
Allow: /pages/orm/
Disallow: /pages/orm/private*
Crawl-delay: 3
ROBOTS);
check($robots->allows('/pages/orm/example.html'), 'Не работает Allow.');
check(!$robots->allows('/pages/orm/private-example.html'), 'Не работает маска.');
check(!$robots->allows('/pages/ui/main-ui-grid.html'), 'Не работает Disallow.');
check($robots->delay() === 3.0, 'Не учтён Crawl-delay.');
$robots = new Robots("User-agent: *\nDisallow: /\nUser-agent: LancyAI\nAllow: /pages/\n");
check($robots->allows('/pages/orm/example.html'), 'Не выбран приоритетный User-agent.');

$html = <<<'HTML'
<!DOCTYPE html>
<html>
<head><title>ORM | BitrixFramework</title></head>
<body>
<nav><a href="../ui/main-ui-grid.html">МЕНЮ</a></nav>
<main>
    <h1>ORM</h1>
    <p>Пример таблицы ORM. Первичный ключ настраивается методом <code>configurePrimary()</code>.</p>
    <pre><code class="language-php">class SettingsTable
{
    public function example()
    {
        return 1;
    }
}</code></pre>
    <table>
        <thead><tr><th>Поле</th><th>Назначение</th></tr></thead>
        <tbody><tr><td>ID</td><td>Ключ</td></tr></tbody>
    </table>
    <ul><li>Первый</li><li>Второй</li></ul>
    <p><a href="../ui/main-ui-filter.html">Фильтр</a></p>
</main>
<footer>ПОДВАЛ</footer>
</body>
</html>
HTML;

$result = (new Markdown())->parse($html, $url);
$markdown = $result['markdown'];
check(str_contains($markdown, "Источник: <$url>"), 'Нет исходного URL.');
check(str_contains($markdown, '# ORM'), 'Нет заголовка.');
check(str_contains($markdown, chr(96) . 'configurePrimary()' . chr(96)), 'Нет встроенного кода.');
check(str_contains($markdown, str_repeat(chr(96), 3) . 'php'), 'Не определён язык кода.');
check(str_contains($markdown, '        return 1;'), 'Потеряны отступы.');
check(str_contains($markdown, '| ID | Ключ |'), 'Не преобразована таблица.');
check(str_contains($markdown, '- Первый'), 'Не преобразован список.');
check(!str_contains($markdown, 'МЕНЮ') && !str_contains($markdown, 'ПОДВАЛ'), 'Сохранена навигация.');
check(in_array('https://docs.1c-bitrix.ru/pages/ui/main-ui-grid.html', $result['links'], true), 'Потеряна ссылка.');

echo "Преобразование документации и правила обхода проверены.\n";
