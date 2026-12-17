<?php
declare(strict_types=1);

require __DIR__ . '/common.php';

guard();
$data = input();
$query = trim(is_string($data['query'] ?? null) ? $data['query'] : '');

if ($query === '')
{
    jsonOut(['error' => 'Укажите query.'], 400);
}

jsonOut(searchWeb($query, ($data['bitrix'] ?? false) === true || isBitrix($query)));
