Админка: prolog_admin_before.php, проверка прав, Loader::includeModule, prolog_admin_after.php, epilog_admin.php.
main.ui.grid: GRID_ID, COLUMNS (id, name, default), ROWS (id, data). Данные подготовь из ORM.
Для main.ui.filter передавай FILTER_ID и GRID_ID, определения полей FILTER, а значения получай через
Bitrix\Main\UI\Filter\Options. Для навигации Bitrix\Main\UI\PageNavigation.
Экранируй пользовательские значения. Изменения только POST, check_bitrix_sessid() и проверка прав.
Без запроса не добавляй удаление или массовые операции.
