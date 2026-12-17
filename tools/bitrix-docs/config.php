<?php
declare(strict_types=1);

return [
    'host' => 'docs.1c-bitrix.ru',
    'directory' => dirname(__DIR__, 2) . '/knowledge/bitrix',
    'delay_seconds' => 2,
    'max_pages_per_run' => 150,
    'max_known_pages' => 5000,

    // Новые разделы можно добавлять сюда, не меняя парсер.
    'prefixes' => [
        '/pages/orm/',
        '/pages/ui/',
        '/pages/modules/',
        '/pages/api-reference/main/orm/',
        '/pages/api-reference/main/grid/',
        '/pages/api-reference/main/ui/',
        '/pages/api-reference/main/filter/',
        '/api/classes/Bitrix-Main-ORM-',
    ],
    'seeds' => [
        '/pages/orm/orm-concepts.html',
        '/pages/api-reference/main/orm/data/data-manager/index.html',
        '/pages/api-reference/main/orm/fields/scalar-field/index.html',
        '/api/classes/Bitrix-Main-ORM-Data-DataManager.html',
        '/pages/ui/main-ui-grid.html',
        '/pages/ui/main-ui-filter.html',
        '/pages/modules/architecture.html',
        '/pages/get-started/create-module.html',
        '/pages/api-reference/main/index.html',
    ],
];
