<?php

use Bitrix\Main\Loader;
use Bitrix\Main\UI\PageNavigation;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

global $APPLICATION, $USER;

if (!$USER->IsAdmin())
{
    $APPLICATION->AuthForm('Доступ запрещён.');
    return;
}
if (!Loader::includeModule('{{ID}}'))
{
    $APPLICATION->AuthForm('Модуль не установлен.');
    return;
}

$APPLICATION->SetTitle('{{ID}}');
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

$tables = [
{{TABLES}}
];

foreach ($tables as $gridId => $definition)
{
    $table = $definition['class'];
    $nav = new PageNavigation($gridId . '_nav');
    $nav->setPageSize(20)->initFromUri();
    $nav->setRecordCount($table::getCount());

    $columns = [];
    foreach ($definition['fields'] as $field)
    {
        $columns[] = ['id' => $field, 'name' => $field, 'default' => true];
    }

    $rows = [];
    $result = $table::getList([
        'select' => $definition['fields'],
        'order' => ['ID' => 'ASC'],
        'limit' => $nav->getLimit(),
        'offset' => $nav->getOffset(),
    ]);
    while ($row = $result->fetch())
    {
        $values = array_map(static fn($value) => htmlspecialcharsbx((string)$value), $row);
        $rows[] = ['id' => (int)$row['ID'], 'data' => $values];
    }

    echo '<h2>' . htmlspecialcharsbx($gridId) . '</h2>';
    $APPLICATION->IncludeComponent('bitrix:main.ui.grid', '', [
        'GRID_ID' => $gridId,
        'COLUMNS' => $columns,
        'ROWS' => $rows,
        'NAV_OBJECT' => $nav,
        'TOTAL_ROWS_COUNT' => $nav->getRecordCount(),
        'SHOW_PAGINATION' => true,
        'SHOW_TOTAL_COUNTER' => true,
        'SHOW_ROW_CHECKBOXES' => false,
        'SHOW_ACTION_PANEL' => false,
        'ALLOW_SORT' => false,
        'AJAX_MODE' => 'N',
    ]);
}

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
