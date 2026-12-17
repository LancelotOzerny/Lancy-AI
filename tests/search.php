<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli')
{
    exit;
}

require dirname(__DIR__) . '/api/common.php';

function check(bool $condition, string $message): void
{
    if (!$condition)
    {
        throw new RuntimeException($message);
    }
}

$company = "Найди в интернете сайт компании 1С-Битрикс.\nРасскажи, какие продукты она предлагает.";
$manager = "Найди в официальной документации 1С-Битрикс\nBitrix\\Main\\ORM\\Data\\DataManager.";
$settings = "Изучи ORM Битрикса.\nСоздай класс SettingsTable.";
$grid = "Создай страницу D7 с компонентами\nmain.ui.grid и main.ui.filter.";
$unknown = "Есть ли метод Bitrix\\Main\\ORM\\Data\\DataManager::getRandomEntity()?";

check(isCompanyQuery($company), 'Не распознана компания.');
check(!isCompanyQuery($manager), 'Запрос API распознан как запрос о компании.');
check(str_contains(searchQuery($manager, true), 'DataManager'), 'Потерян класс во второй строке.');
check(str_contains(searchQuery($unknown, true), 'getRandomEntity'), 'Потеряно название метода.');

$cases = [
    [$company, ['https://www.1c-bitrix.ru/products/']],
    [$manager, ['data-manager/index.html', 'Bitrix-Main-ORM-Data-DataManager.html']],
    [$settings, ['orm-concepts.html', 'scalar-field/index.html']],
    [$grid, ['main-ui-grid.html', 'main-ui-filter.html']],
    [$unknown, ['Bitrix-Main-ORM-Data-DataManager.html', 'data-manager/index.html']],
];

foreach ($cases as [$query, $expected])
{
    $result = searchWeb($query, true);
    foreach ($expected as $index => $suffix)
    {
        check(str_ends_with($result['results'][$index]['url'], $suffix), 'Неверный источник: ' . $query);
    }
}

$code = "Пример:\n\n```\nnew IntegerField('ID');\n\n    ->configurePrimary();\n```";
$context = excerpt($code, 'Создай пример IntegerField', 200);
check(str_contains($context, "    ->configurePrimary()"), 'Потеряно форматирование кода.');
check(mb_strlen($context) <= 200, 'Превышен лимит контекста.');

echo "Поиск и подготовка контекста проверены.\n";
