<?php
declare(strict_types=1);

final class PhpSyntaxException extends RuntimeException
{
}

final class PhpLint
{
    public function __construct(private readonly string $binary)
    {
    }

    public static function defaultBinary(): string
    {
        return in_array(PHP_SAPI, ['cli', 'cli-server'], true) ? PHP_BINARY : '/usr/bin/php';
    }

    public static function supports(string $path): bool
    {
        return preg_match('/\.(?:php[0-9]*|phtml)$/iD', $path) === 1;
    }

    public function inspect(string $path, string $content): ?array
    {
        if (!self::supports($path))
        {
            return null;
        }
        try
        {
            $error = $this->check($content, $path);
            return $error === null
                ? ['status' => 'ok', 'message' => 'PHP-проверка пройдена.']
                : ['status' => 'error', 'message' => $error];
        }
        catch (RuntimeException $e)
        {
            return ['status' => 'unavailable', 'message' => $e->getMessage()];
        }
    }

    public function validate(array $operations): void
    {
        $errors = [];
        foreach ($operations as $operation)
        {
            if ($operation['type'] !== 'write' || !self::supports($operation['path']))
            {
                continue;
            }

            $error = $this->check($operation['content'], $operation['path']);
            if ($error !== null)
            {
                $errors[] = $operation['path'] . ': ' . $error;
            }
        }
        if ($errors)
        {
            throw new PhpSyntaxException(implode("\n", $errors));
        }
    }

    private function check(string $content, string $path): ?string
    {
        if (!function_exists('proc_open') || !is_file($this->binary) || !is_executable($this->binary))
        {
            throw new RuntimeException('PHP CLI для проверки недоступен. Проверь php_binary в config.php.');
        }
        $temporary = tempnam(sys_get_temp_dir(), 'lancy-lint-');
        if ($temporary === false)
        {
            throw new RuntimeException('Не удалось создать временный файл проверки.');
        }

        try
        {
            if (file_put_contents($temporary, $content) !== strlen($content))
            {
                throw new RuntimeException('Не удалось подготовить файл проверки.');
            }
            [$exitCode, $output] = $this->run($temporary);
            if ($exitCode !== 0)
            {
                if (!preg_match('/(?:Parse error|Fatal error|Errors parsing)/i', $output))
                {
                    throw new RuntimeException('PHP CLI не смог выполнить проверку синтаксиса.');
                }
                return trim(str_replace($temporary, $path, $output));
            }

            // Служебные разделители за закрывающим тегом PHP не считаются синтаксической ошибкой.
            $inline = function_exists('token_get_all')
                ? array_filter(token_get_all($content), fn($token) => is_array($token) && $token[0] === T_INLINE_HTML)
                : [[0, $content]];

            foreach ($inline as $token)
            {
                if (preg_match('/^\h*(?:Конец файла\.|\x60{3,}(?:php)?)\h*\r?$/imu', $token[1]))
                {
                    return 'Обнаружен служебный разделитель или Markdown-разметка вне PHP.';
                }
            }

            return null;
        }
        finally
        {
            unlink($temporary);
        }
    }

    private function run(string $file): array
    {
        // Массив аргументов исключает оболочку; -n отключает php.ini, -l не исполняет проверяемый код.
        $process = proc_open(
            [$this->binary, '-n', '-d', 'display_errors=1', '-d', 'log_errors=0', '-l', $file],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            sys_get_temp_dir()
        );
        if (!is_resource($process))
        {
            throw new RuntimeException('Не удалось запустить PHP CLI.');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        $output = '';
        $deadline = microtime(true) + 5;
        $exitCode = -1;
        try
        {
            do
            {
                $output .= stream_get_contents($pipes[1], 8192);
                $status = proc_get_status($process);
                if (strlen($output) > 16000 || microtime(true) > $deadline)
                {
                    proc_terminate($process, 9);
                    throw new RuntimeException('PHP CLI превысил лимит проверки.');
                }
                if (!$status['running'])
                {
                    $exitCode = $status['exitcode'];
                    $output .= stream_get_contents($pipes[1], 8192);
                    break;
                }
                usleep(10000);
            }
            while (true);
        }
        finally
        {
            fclose($pipes[1]);
            $closed = proc_close($process);
            if ($exitCode === -1)
            {
                $exitCode = $closed;
            }
        }
        return [$exitCode, $output];
    }
}
