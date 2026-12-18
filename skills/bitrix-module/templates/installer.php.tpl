<?php

use Bitrix\Main\Application;
use Bitrix\Main\ModuleManager;

class {{CLASS}} extends CModule
{
    public $MODULE_ID = '{{ID}}';
    public $MODULE_NAME = '{{ID}}';
    public $MODULE_DESCRIPTION = 'Модуль управления данными';

    public function __construct()
    {
        require __DIR__ . '/version.php';
        $this->MODULE_VERSION = $arModuleVersion['VERSION'];
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
    }

    public function DoInstall()
    {
        global $APPLICATION;

        try
        {
            $source = __DIR__ . '/admin/{{CLASS}}.php';
            $target = $_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/{{CLASS}}.php';
            if (!is_file($source) || is_link($target) || (file_exists($target)
                && (!is_file($target) || hash_file('sha256', $target) !== hash_file('sha256', $source))))
            {
                throw new RuntimeException('Не удалось подготовить административный файл.');
            }
            $this->runSql('install');
            if (!is_file($target) && !copy($source, $target))
            {
                throw new RuntimeException('Не удалось установить административный файл.');
            }
            ModuleManager::registerModule($this->MODULE_ID);
            return true;
        }
        catch (Throwable $e)
        {
            $APPLICATION->ThrowException($e->getMessage());
            return false;
        }
    }

    public function DoUninstall()
    {
        global $APPLICATION;

        try
        {
            $source = __DIR__ . '/admin/{{CLASS}}.php';
            $target = $_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/{{CLASS}}.php';
            if (is_link($target) || (file_exists($target)
                && (!is_file($target) || !is_file($source)
                    || hash_file('sha256', $target) !== hash_file('sha256', $source))))
            {
                throw new RuntimeException('Административный файл изменён. Удалите его вручную.');
            }
            $this->runSql('uninstall');
            if (is_file($target) && !unlink($target))
            {
                throw new RuntimeException('Не удалось удалить административный файл.');
            }
            ModuleManager::unRegisterModule($this->MODULE_ID);
            return true;
        }
        catch (Throwable $e)
        {
            $APPLICATION->ThrowException($e->getMessage());
            return false;
        }
    }

    private function runSql(string $action): void
    {
        $connection = Application::getConnection();
        if ($connection->getType() !== 'mysql')
        {
            throw new RuntimeException('Модуль поддерживает только MySQL.');
        }
        $sql = file_get_contents(__DIR__ . '/db/mysql/' . $action . '.sql');
        if ($sql === false)
        {
            throw new RuntimeException('SQL-файл не найден.');
        }
        $errors = $connection->executeSqlBatch($sql);
        if (!empty($errors))
        {
            throw new RuntimeException(implode("\n", $errors));
        }
    }
}
