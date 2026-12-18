<?php

global $USER;

if (!is_object($USER) || !$USER->IsAdmin())
{
    return false;
}

return [
    'parent_menu' => 'global_menu_services',
    'sort' => 100,
    'text' => '{{ID}}',
    'title' => '{{ID}}',
    'url' => '{{CLASS}}.php?lang=' . LANGUAGE_ID,
    'items_id' => '{{CLASS}}',
    'items' => [],
];
