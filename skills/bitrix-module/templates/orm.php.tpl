<?php

namespace {{NAMESPACE}}\ORM;

use Bitrix\Main\ORM\Data\DataManager;
{{IMPORTS}}

class {{ENTITY}} extends DataManager
{
    public static function getTableName(): string
    {
        return '{{TABLE}}';
    }

    public static function getMap(): array
    {
        return [
            (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
{{FIELDS}}
        ];
    }
}
