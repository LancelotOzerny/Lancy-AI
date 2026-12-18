<?php
declare(strict_types=1);

require_once __DIR__ . '/development-plan.php';

final class ModuleBlueprint
{
    private const TYPES = [
        'integer' => ['sql' => 'INT', 'orm' => 'IntegerField'],
        'string' => ['sql' => 'VARCHAR(255)', 'orm' => 'StringField'],
        'text' => ['sql' => 'TEXT', 'orm' => 'TextField'],
    ];

    public static function moduleId(string $goal): string
    {
        preg_match_all('/(?<![a-zA-Z0-9_.-])[a-z][a-z0-9]{0,15}\.[a-z][a-z0-9]{0,15}(?![a-zA-Z0-9_-]|\.[a-zA-Z0-9])/', $goal, $ids);
        $ids = array_values(array_unique($ids[0]));
        if (count($ids) !== 1)
        {
            throw new RuntimeException('Укажи в задаче один ID модуля, например lancy.settings.');
        }
        return $ids[0];
    }

    public static function normalize(mixed $design): array
    {
        if (!is_array($design) || !is_string($design['id'] ?? null)
            || !preg_match('/^[a-z][a-z0-9]{0,15}\.[a-z][a-z0-9]{0,15}$/D', $design['id'])
            || !is_string($design['date'] ?? null)
            || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $design['date'])
            || !is_array($design['entities'] ?? null) || !array_is_list($design['entities'])
            || !$design['entities'] || count($design['entities']) > 4)
        {
            throw new RuntimeException('Схема модуля должна содержать от одной до четырёх сущностей.');
        }

        $entities = [];
        $names = [];
        $tables = [];
        foreach ($design['entities'] as $entity)
        {
            if (!is_array($entity) || !is_string($entity['class'] ?? null)
                || !preg_match('/^[A-Z][A-Za-z0-9]{0,23}Table$/D', $entity['class'])
                || !is_array($entity['fields'] ?? null) || !array_is_list($entity['fields'])
                || count($entity['fields']) > 12)
            {
                throw new RuntimeException('Некорректная сущность. Нужен класс с суффиксом Table и список полей.');
            }
            $name = strtolower($entity['class']);
            $table = self::table($design['id'], $entity['class']);
            if (isset($names[$name]) || isset($tables[$table]) || strlen($table) > 64)
            {
                throw new RuntimeException('Недопустимое или повторяющееся имя сущности.');
            }
            $names[$name] = true;
            $tables[$table] = true;

            $fields = [];
            $fieldNames = ['ID' => true];
            foreach ($entity['fields'] as $field)
            {
                if (!is_array($field) || !is_string($field['name'] ?? null)
                    || !preg_match('/^[A-Z][A-Z0-9_]{0,39}$/D', $field['name'])
                    || isset($fieldNames[$field['name']]) || !is_string($field['type'] ?? null)
                    || !isset(self::TYPES[$field['type']])
                    || !is_bool($field['nullable'] ?? false))
                {
                    throw new RuntimeException('Некорректное поле: ID создаётся автоматически, типы integer/string/text.');
                }
                $fieldNames[$field['name']] = true;
                $fields[] = [
                    'name' => $field['name'],
                    'type' => $field['type'],
                    'nullable' => $field['nullable'] ?? false,
                ];
            }
            $entities[] = ['class' => $entity['class'], 'fields' => $fields];
        }
        return ['id' => $design['id'], 'date' => $design['date'], 'entities' => $entities];
    }

    private static function slug(string $id): string
    {
        return str_replace('.', '_', $id);
    }

    private static function moduleNamespace(string $id): string
    {
        return implode('\\', array_map('ucfirst', explode('.', $id)));
    }

    private static function table(string $id, string $class): string
    {
        $base = substr($class, 0, -5);
        return self::slug($id) . '_' . strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $base));
    }

    private static function root(string $workspace, string $id): string
    {
        return $workspace === $id ? '' : $id . '/';
    }

    public static function steps(string $workspace, array $design): array
    {
        $id = $design['id'];
        $root = self::root($workspace, $id);
        $steps = [
            ['title' => 'Установщик', 'task' => 'Подготовить регистрацию, установку и удаление модуля по шаблону.',
                'files' => [$root . 'install/index.php', $root . 'install/version.php']],
            ['title' => 'Подключение и меню', 'task' => 'Добавить файл подключения и пункт меню для администратора.',
                'files' => [$root . 'include.php', $root . 'admin/menu.php']],
            ['title' => 'Таблицы MySQL', 'task' => 'Создать SQL установки и удаления по общей схеме сущностей.',
                'files' => [$root . 'install/db/mysql/install.sql', $root . 'install/db/mysql/uninstall.sql']],
        ];
        foreach ($design['entities'] as $entity)
        {
            $fields = array_map(fn($field) => $field['name'], $entity['fields']);
            $steps[] = [
                'title' => 'ORM: ' . $entity['class'],
                'task' => 'Таблица ' . self::table($id, $entity['class']) . ', поля ID'
                    . ($fields ? ', ' . implode(', ', $fields) : '') . '.',
                'files' => [$root . 'lib/orm/' . strtolower($entity['class']) . '.php'],
            ];
        }
        $steps[] = [
            'title' => 'Административная страница',
            'task' => 'Добавить обёртку и main.ui.grid для просмотра записей с пагинацией и проверкой прав.',
            'files' => [$root . 'install/admin/' . self::slug($id) . '.php', $root . 'admin/settings.php'],
        ];
        // Краткий план должен помещаться в ограничения общего агента.
        foreach ($steps as &$step)
        {
            $step['task'] = mb_substr($step['task'], 0, 450);
        }
        unset($step);
        return DevelopmentPlan::steps($steps);
    }

    private static function template(string $name, array $replacements): string
    {
        $path = dirname(__DIR__) . '/skills/bitrix-module/templates/' . $name . '.php.tpl';
        $content = file_get_contents($path);
        if ($content === false)
        {
            throw new RuntimeException('Шаблон модуля не найден.');
        }
        return strtr($content, $replacements);
    }

    private static function orm(array $entity, array $tokens, string $table): string
    {
        $imports = ['IntegerField'];
        $fields = [];
        foreach ($entity['fields'] as $field)
        {
            $type = self::TYPES[$field['type']]['orm'];
            $imports[] = $type;
            $fields[] = "            (new {$type}('{$field['name']}'))"
                . ($field['nullable'] ? '->configureNullable()' : '->configureRequired()') . ',';
        }
        $tokens += [
            '{{ENTITY}}' => $entity['class'],
            '{{TABLE}}' => $table,
            '{{IMPORTS}}' => implode("\n", array_map(
                fn($type) => 'use Bitrix\\Main\\ORM\\Fields\\' . $type . ';',
                array_unique($imports)
            )),
            '{{FIELDS}}' => implode("\n", $fields),
        ];
        return self::template('orm', $tokens);
    }

    public static function files(string $workspace, array $design): array
    {
        $id = $design['id'];
        $root = self::root($workspace, $id);
        $tokens = ['{{ID}}' => $id, '{{CLASS}}' => self::slug($id), '{{NAMESPACE}}' => self::moduleNamespace($id)];
        $files = [
            'install/index.php' => self::template('installer', $tokens),
            'install/version.php' => "<?php\n\n\$arModuleVersion = [\n    'VERSION' => '1.0.0',\n"
                . "    'VERSION_DATE' => '{$design['date']}',\n];\n",
            'include.php' => "<?php\n\n// D7 автоматически подключает классы из lib.\n",
            'admin/menu.php' => self::template('menu', $tokens),
            'install/admin/' . self::slug($id) . '.php' => self::template('admin', $tokens),
        ];
        $create = [];
        $drop = [];
        $grids = [];
        foreach ($design['entities'] as $entity)
        {
            $table = self::table($id, $entity['class']);
            $columns = ['    `ID` INT NOT NULL AUTO_INCREMENT'];
            foreach ($entity['fields'] as $field)
            {
                $columns[] = '    `' . $field['name'] . '` ' . self::TYPES[$field['type']]['sql']
                    . ($field['nullable'] ? ' NULL' : ' NOT NULL');
            }
            $columns[] = '    PRIMARY KEY (`ID`)';
            $create[] = 'CREATE TABLE IF NOT EXISTS `' . $table . "` (\n" . implode(",\n", $columns) . "\n);";
            $drop[] = 'DROP TABLE IF EXISTS `' . $table . '`;';

            $path = 'lib/orm/' . strtolower($entity['class']) . '.php';
            $files[$path] = self::orm($entity, $tokens, $table);
            $names = ['ID', ...array_column($entity['fields'], 'name')];
            $values = implode(', ', array_map(fn($name) => var_export($name, true), $names));
            $grids[] = "    '{$table}' => [\n        'class' => \\" . self::moduleNamespace($id) . '\\ORM\\'
                . $entity['class'] . "::class,\n        'fields' => [" . $values . "],\n    ],";
        }
        $files['install/db/mysql/install.sql'] = implode("\n\n", $create) . "\n";
        $files['install/db/mysql/uninstall.sql'] = implode("\n", array_reverse($drop)) . "\n";
        $files['admin/settings.php'] = self::template('grid', $tokens + ['{{TABLES}}' => implode("\n", $grids)]);

        $result = [];
        foreach ($files as $path => $content)
        {
            $result[$root . $path] = $content;
        }
        return $result;
    }

    public static function prepare(Workspace $workspace, string $name, array $design, array $step): array
    {
        $valid = false;
        foreach (self::steps($name, $design) as $candidate)
        {
            if ($candidate['files'] === $step['files'])
            {
                $valid = true;
                break;
            }
        }
        if (!$valid)
        {
            throw new RuntimeException('Этап не соответствует каркасу модуля.');
        }
        $tree = $workspace->tree($name);
        $files = self::files($name, $design);
        $operations = [];
        $hashes = [];
        foreach ($step['files'] as $path)
        {
            // Каркас не перезаписывает существующий изменённый код.
            if (in_array($path, $tree, true))
            {
                $existing = $workspace->read($name, $path);
                if ($existing['content'] !== $files[$path])
                {
                    throw new RuntimeException('Файл уже существует и отличается от каркаса: ' . $path);
                }
                $hashes[$path] = $existing['hash'];
            }
            $operations[] = ['type' => 'write', 'path' => $path, 'content' => $files[$path]];
        }
        DevelopmentPlan::validateOperations($step, $operations);
        return $workspace->prepare($name, $operations, $hashes);
    }
}
