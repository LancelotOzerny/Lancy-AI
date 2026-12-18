<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli')
{
    exit;
}
require dirname(__DIR__) . '/api/development-plan.php';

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
    throw new RuntimeException('Некорректный план или операция не отклонены.');
}

$step = ['title' => 'ORM', 'task' => 'Создать ORM', 'files' => ['lib/GroupTable.php', 'lib/SettingTable.php']];
$steps = DevelopmentPlan::steps([$step]);
if ($steps !== [$step])
{
    throw new RuntimeException('Валидный план изменился при проверке.');
}
rejected(fn() => DevelopmentPlan::steps([]));
rejected(fn() => DevelopmentPlan::steps(array_fill(0, 13, $step)));
rejected(fn() => DevelopmentPlan::step([...$step, 'files' => ['../outside.php']]));
rejected(fn() => DevelopmentPlan::step([...$step, 'files' => ['lib/A.php', 'lib/B.php', 'lib/C.php']]));
rejected(fn() => DevelopmentPlan::step([...$step, 'files' => ['lib/A.php', 'lib/A.php']]));

$operations = [
    ['type' => 'mkdir', 'path' => 'lib'],
    ['type' => 'write', 'path' => 'lib/GroupTable.php'],
    ['type' => 'write', 'path' => 'lib/SettingTable.php'],
];
DevelopmentPlan::validateOperations($step, $operations);
rejected(fn() => DevelopmentPlan::validateOperations($step, array_slice($operations, 0, 2)));
rejected(fn() => DevelopmentPlan::validateOperations($step, [
    ...$operations,
    ['type' => 'write', 'path' => 'install/index.php'],
]));
rejected(fn() => DevelopmentPlan::validateOperations($step, [
    ...$operations,
    ['type' => 'mkdir', 'path' => 'unrelated'],
]));

echo "План разработки и границы этапов проверены.\n";
