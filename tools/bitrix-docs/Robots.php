<?php
declare(strict_types=1);

final class Robots
{
    private array $rules = [];
    private float $delay = 0;

    public function __construct(string $text, string $agent = 'LancyAI')
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $groups = [];
        $group = ['agents' => [], 'rules' => [], 'delay' => 0];
        $directives = false;
        foreach (preg_split('/\r\n|\n|\r/', $text) as $line)
        {
            $line = trim(explode('#', $line, 2)[0]);
            if (!str_contains($line, ':'))
            {
                continue;
            }
            [$name, $value] = array_map('trim', explode(':', $line, 2));
            $name = strtolower($name);
            if ($name === 'user-agent')
            {
                if ($directives)
                {
                    $groups[] = $group;
                    $group = ['agents' => [], 'rules' => [], 'delay' => 0];
                    $directives = false;
                }
                $group['agents'][] = strtolower($value);
            }
            elseif ($group['agents'])
            {
                $directives = true;
                if (in_array($name, ['allow', 'disallow'], true) && $value !== '')
                {
                    $group['rules'][] = ['allow' => $name === 'allow', 'path' => $value];
                }
                elseif ($name === 'crawl-delay' && is_numeric($value))
                {
                    $group['delay'] = max(0, (float)$value);
                }
            }
        }
        $groups[] = $group;
        $best = -1;
        foreach ($groups as $group)
        {
            $match = -1;
            foreach ($group['agents'] as $name)
            {
                if ($name === '*')
                {
                    $match = max($match, 0);
                }
                elseif ($name !== '' && str_contains(strtolower($agent), $name))
                {
                    $match = max($match, strlen($name));
                }
            }
            if ($match < 0 || $match < $best)
            {
                continue;
            }
            if ($match > $best)
            {
                $this->rules = [];
                $this->delay = 0;
                $best = $match;
            }
            $this->rules = array_merge($this->rules, $group['rules']);
            $this->delay = max($this->delay, (float)$group['delay']);
        }
    }

    public function allows(string $path): bool
    {
        $allowed = true;
        $best = -1;
        foreach ($this->rules as $rule)
        {
            $pattern = $rule['path'];
            $end = str_ends_with($pattern, '$');
            $pattern = $end ? substr($pattern, 0, -1) : $pattern;
            $regex = str_replace('\\*', '.*', preg_quote($pattern, '~'));
            if (!preg_match('~^' . $regex . ($end ? '$' : '') . '~', $path))
            {
                continue;
            }
            $length = strlen(str_replace('*', '', $pattern));
            if ($length > $best || ($length === $best && $rule['allow']))
            {
                $best = $length;
                $allowed = $rule['allow'];
            }
        }
        return $allowed;
    }

    public function delay(): float
    {
        return $this->delay;
    }
}
