<?php
declare(strict_types=1);

final class DocumentationUrl
{
    public static function absolute(string $href, string $base): ?string
    {
        $href = trim($href);
        if ($href === '' || preg_match('/[\x00-\x20\\\\]/', $href))
        {
            return null;
        }
        if (str_starts_with($href, '//'))
        {
            $href = 'https:' . $href;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $href))
        {
            return preg_match('~^https?://~i', $href) && filter_var($href, FILTER_VALIDATE_URL) ? $href : null;
        }

        $origin = parse_url($base, PHP_URL_SCHEME) . '://' . parse_url($base, PHP_URL_HOST);
        $basePath = parse_url($base, PHP_URL_PATH) ?: '/';
        if (str_starts_with($href, '#') || str_starts_with($href, '?'))
        {
            return $origin . $basePath . $href;
        }

        // На сайте документации ссылки такого вида задаются от корня.
        if (parse_url($base, PHP_URL_HOST) === 'docs.1c-bitrix.ru' && preg_match('~^(?:pages/|api/classes/)~', $href))
        {
            $href = '/' . $href;
        }
        $directory = str_ends_with($basePath, '/') ? $basePath : rtrim(dirname($basePath), '/') . '/';
        $path = str_starts_with($href, '/') ? $href : $directory . $href;
        $parts = parse_url($path);
        if ($parts === false)
        {
            return null;
        }

        $segments = [];
        foreach (explode('/', $parts['path'] ?? '') as $segment)
        {
            if ($segment === '..')
            {
                array_pop($segments);
            }
            elseif ($segment !== '' && $segment !== '.')
            {
                $segments[] = $segment;
            }
        }
        $url = $origin . '/' . implode('/', $segments);
        if ($segments && str_ends_with($parts['path'] ?? '', '/'))
        {
            $url .= '/';
        }
        if (isset($parts['query']))
        {
            $url .= '?' . $parts['query'];
        }
        if (isset($parts['fragment']))
        {
            $url .= '#' . $parts['fragment'];
        }
        return $url;
    }

    public static function canonical(string $url, array $config): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https'
            || ($parts['host'] ?? '') !== $config['host']
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']))
        {
            return null;
        }
        $path = $parts['path'] ?? '';
        if (!preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.html$~D', $path))
        {
            return null;
        }
        // Исключаем ошибочные адреса из очереди старой версии парсера.
        if (preg_match('~^/(?:pages|api)/.+/(?:pages/|api/classes/)~', $path))
        {
            return null;
        }
        foreach ($config['prefixes'] as $prefix)
        {
            if (str_starts_with($path, $prefix))
            {
                return 'https://' . $config['host'] . $path;
            }
        }
        return in_array($path, $config['seeds'], true) ? 'https://' . $config['host'] . $path : null;
    }

    public static function relativeFile(string $url): string
    {
        $path = ltrim((string)parse_url($url, PHP_URL_PATH), '/');
        return substr($path, 0, -5) . '.md';
    }
}
