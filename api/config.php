<?php
declare(strict_types=1);

return [
    // Только адрес вашего локального Ollama. Не принимайте его из HTTP-запроса.
    'ollama' => 'http://127.0.0.1:11434',
    'allowed_hosts' => ['localhost', '127.0.0.1', '::1'],
    // Для своего локального Apache vhost добавьте его имя в allowed_hosts.
    'search_provider' => 'duckduckgo', // duckduckgo | searxng
    'searxng_url' => 'http://127.0.0.1:8888/search',
    // Рабочие проекты хранятся вне каталога сайта.
    'workspace_directory' => dirname(__DIR__, 2) . '/lancy-ai-workspaces',
    // PHP CLI проверяет синтаксис без выполнения файлов.
    'php_binary' => in_array(PHP_SAPI, ['cli', 'cli-server'], true) ? PHP_BINARY : '/usr/bin/php',
    'agent_num_predict' => 1600,
    'knowledge_directory' => dirname(__DIR__) . '/knowledge/bitrix',
    'default_web' => 'auto', // auto | on | off
    'num_ctx' => 4096,
    'num_predict' => 900,
    'max_sources' => 2,
    'source_chars' => 2000,
    'history_chars' => 2200,
    'max_page_bytes' => 2000000,
    'web_timeout' => 12,
    'company_hosts' => ['www.1c-bitrix.ru', '1c-bitrix.ru'],
    'official_hosts' => ['docs.1c-bitrix.ru', 'dev.1c-bitrix.ru'],
];
