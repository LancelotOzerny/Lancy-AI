<?php
declare(strict_types=1);

final class DevelopmentSkills
{
    private const IDS = ['general', 'bitrix-module', 'bitrix-orm', 'bitrix-component', 'bitrix-admin'];

    public static function check(mixed $id): string
    {
        if (!is_string($id) || !in_array($id, self::IDS, true))
        {
            throw new RuntimeException('Неизвестный навык.');
        }
        return $id;
    }

    public static function instructions(string $id): string
    {
        self::check($id);
        if ($id === 'general')
        {
            return '';
        }
        $content = file_get_contents(dirname(__DIR__) . '/skills/' . $id . '/SKILL.md');
        if ($content === false)
        {
            throw new RuntimeException('Не удалось загрузить инструкции навыка.');
        }
        return trim($content);
    }
}
