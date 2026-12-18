<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli')
{
    exit;
}
require dirname(__DIR__) . '/api/module-blueprint.php';
require dirname(__DIR__) . '/api/development-skills.php';

function check(bool $condition, string $message): void
{
    if (!$condition)
    {
        throw new RuntimeException($message);
    }
}

function rejected(callable $action): void
{
    try
    {
        $action();
    }
    catch (RuntimeException)
    {
        return;
    }
    throw new RuntimeException('Некорректная схема или операция не отклонена.');
}

$id = ModuleBlueprint::moduleId('Создай lancy.settings с main.ui.grid.');
check($id === 'lancy.settings', 'Не найден ID модуля.');
check(ModuleBlueprint::moduleId('Создай lancy.settings.') === $id, 'Не обработана точка в конце задачи.');
rejected(fn() => ModuleBlueprint::moduleId('Создай модуль'));
rejected(fn() => DevelopmentSkills::check('../outside'));
check(str_contains(DevelopmentSkills::instructions('bitrix-orm'), 'configureAutocomplete'), 'Навык не прочитан.');

$design = ModuleBlueprint::normalize([
    'id' => $id,
    'date' => '2026-12-18 00:00:00',
    'entities' => [
        ['class' => 'GroupTable', 'fields' => [
            ['name' => 'NAME', 'type' => 'string'],
            ['name' => 'PARENT_ID', 'type' => 'integer', 'nullable' => true],
        ]],
        ['class' => 'SettingTable', 'fields' => [
            ['name' => 'GROUP_ID', 'type' => 'integer'],
            ['name' => 'VALUE', 'type' => 'text', 'nullable' => true],
        ]],
    ],
]);
rejected(fn() => ModuleBlueprint::normalize([...$design, 'id' => '../outside']));
rejected(fn() => ModuleBlueprint::normalize([...$design, 'entities' => [
    ['class' => 'GroupTable', 'fields' => [['name' => 'ID', 'type' => 'integer']]],
]]));
rejected(fn() => ModuleBlueprint::normalize([...$design, 'entities' => [
    ['class' => 'GroupTable', 'fields' => [['name' => 'NAME', 'type' => 'bad']]],
]]));

$files = ModuleBlueprint::files($id, $design);
check(str_contains($files['install/index.php'], 'class lancy_settings extends CModule'), 'Неверный установщик.');
check(str_contains($files['install/index.php'], 'ModuleManager::registerModule'), 'Нет регистрации.');
check(str_contains($files['lib/orm/grouptable.php'], 'namespace Lancy\\Settings\\ORM;'), 'Неверное пространство имён.');
check(str_contains($files['lib/orm/grouptable.php'], "IntegerField('PARENT_ID'))->configureNullable()"),
    'Неверное ORM-поле.');
check(str_contains($files['install/db/mysql/install.sql'], '`PARENT_ID` INT NULL'), 'Несовместимая SQL-схема.');
check(str_contains($files['install/db/mysql/uninstall.sql'], 'DROP TABLE IF EXISTS `lancy_settings_group`'),
    'Нет SQL удаления.');
check(str_contains($files['admin/settings.php'], 'bitrix:main.ui.grid'), 'Нет грида.');
check(str_contains($files['admin/settings.php'], '\\Lancy\\Settings\\ORM\\GroupTable::class'), 'Неверный ORM в гриде.');
check(isset(ModuleBlueprint::files('test.project', $design)['lancy.settings/install/index.php']),
    'Не учтён каталог модуля.');

$root = sys_get_temp_dir() . '/lancy-blueprint-' . bin2hex(random_bytes(6));
$workspace = new Workspace($root);
try
{
    $workspace->create($id);
    $steps = ModuleBlueprint::steps($id, $design);
    $written = [];
    foreach ($steps as $step)
    {
        $operations = ModuleBlueprint::prepare($workspace, $id, $design, $step);
        $result = $workspace->apply($id, $operations);
        check(!isset($result['error']), 'Ошибка записи каркаса.');
        $written = [...$written, ...$result['applied']];
    }
    sort($written);
    $expected = array_keys($files);
    sort($expected);
    check($written === $expected, 'План и файлы не совпадают.');
    ModuleBlueprint::prepare($workspace, $id, $design, $steps[0]);
    file_put_contents($root . '/' . $id . '/install/index.php', '<?php // Пользовательское изменение');
    rejected(fn() => ModuleBlueprint::prepare($workspace, $id, $design, $steps[0]));
    rejected(fn() => ModuleBlueprint::prepare($workspace, $id, $design, [
        'title' => 'Лишний файл', 'task' => 'Проверка', 'files' => ['extra.php'],
    ]));
    echo "Навыки, согласованный каркас и защита существующих файлов проверены.\n";
}
finally
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry)
    {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
