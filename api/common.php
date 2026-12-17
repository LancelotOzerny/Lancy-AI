<?php
declare(strict_types=1);

function cfg(): array {
    static $config;
    return $config ??= require __DIR__ . '/config.php';
}
function jsonOut(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function guard(string $method = 'POST'): void {
    // API для локальной разработки: не публиковать на внешнем сервере.
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($remote, ['127.0.0.1', '::1'], true)) jsonOut(['error'=>'Доступ разрешён только с локального компьютера.'], 403);
    $hostHeader = $_SERVER['HTTP_HOST'] ?? '';
    $host = strtolower(trim((string)parse_url('http://' . $hostHeader, PHP_URL_HOST), '[]'));
    if (!in_array($host, cfg()['allowed_hosts'], true)) jsonOut(['error'=>'Добавьте имя локального сайта в allowed_hosts в config.php.'], 403);
    if (isset($_SERVER['HTTP_ORIGIN'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        if ($_SERVER['HTTP_ORIGIN'] !== $scheme . '://' . $hostHeader) jsonOut(['error'=>'Разрешены только запросы с того же сайта.'], 403);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) jsonOut(['error'=>'Используйте ' . $method], 405);
    foreach (['curl','dom','mbstring'] as $ext) {
        if (!extension_loaded($ext)) jsonOut(['error'=>'Не установлено расширение PHP: ' . $ext], 500);
    }
}
function input(): array {
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) jsonOut(['error'=>'Требуется application/json.'], 415);
    $raw = file_get_contents('php://input', false, null, 0, 262145);
    if ($raw === false || strlen($raw) > 262144) jsonOut(['error'=>'Слишком большой запрос.'], 413);
    try { $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR); }
    catch (Throwable) { jsonOut(['error'=>'Некорректный JSON.'], 400); }
    if (!is_array($data)) jsonOut(['error'=>'Ожидается JSON-объект.'], 400);
    return $data;
}
function clip(string $s, int $n): string {return mb_substr($s, 0, $n, 'UTF-8');}
function clean(string $s): string {
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';
    $s = preg_replace('/[\t ]+/u', ' ', $s) ?? '';
    return trim(preg_replace('/\n{3,}/u', "\n\n", $s) ?? '');
}
function publicIp(string $ip): bool {
    // IPv4 only: fail closed on IPv6, special ranges and DNS rebinding.
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    $n = ip2long($ip);
    foreach (['0.0.0.0/8','100.64.0.0/10','192.0.0.0/24','192.0.2.0/24','198.18.0.0/15','198.51.100.0/24','203.0.113.0/24','224.0.0.0/4','240.0.0.0/4'] as $cidr) {
        [$base,$bits] = explode('/', $cidr); $mask = -1 << (32-(int)$bits);
        if (($n & $mask) === (ip2long($base) & $mask)) return false;
    }
    return true;
}
function resolvePublic(string $url): array {
    if (strlen($url)>2048 || preg_match('/[\x00-\x20\\\\]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) throw new RuntimeException('Некорректный URL.');
    $p = parse_url($url);
    $scheme = strtolower($p['scheme'] ?? '');
    $host = strtolower($p['host'] ?? '');
    $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
    if (!in_array($scheme,['http','https'],true) || isset($p['user']) || isset($p['pass']) || $port !== ($scheme==='https'?443:80) || !preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/D',$host) || !str_contains($host,'.')) throw new RuntimeException('Разрешены только публичные HTTP(S) адреса на портах 80/443.');
    // Запрещены IP-литералы и нестандартные числовые хосты.
    if (!preg_match('/\.[a-z][a-z0-9-]*$/D',$host) || filter_var($host,FILTER_VALIDATE_IP)) throw new RuntimeException('Требуется публичное доменное имя.');
    $ips = gethostbynamel($host);
    if (!$ips) throw new RuntimeException('Не удалось разрешить домен.');
    foreach ($ips as $ip) if (!publicIp($ip)) throw new RuntimeException('Непубличный IP заблокирован.');
    return [$host,$port,$ips[0]];
}
function redirectUrl(string $base,string $location): string {
    $location=trim($location);
    if (preg_match('~^https?://~i',$location)) return $location;
    $p=parse_url($base); $origin=$p['scheme'].'://'.$p['host'];
    if (str_starts_with($location,'//')) return $p['scheme'].':'.$location;
    if (str_starts_with($location,'/')) return $origin.$location;
    if (str_starts_with($location,'?')) return $origin.($p['path']??'/').$location;
    if ($location === '' || str_starts_with($location,'#') || preg_match('~^[a-z][a-z0-9+.-]*:~i',$location)) throw new RuntimeException('Неподдерживаемый редирект.');
    return $origin.rtrim(dirname($p['path']??'/'),'/').'/'.$location;
}
function fetchPublic(string $url, ?array $allowed = null, ?callable $beforeRequest = null): array {
    for ($i=0;$i<=3;$i++) {
        if ($beforeRequest !== null)
        {
            $beforeRequest($url);
        }
        [$host,$port,$ip]=resolvePublic($url);
        if ($allowed!==null && !in_array($host,$allowed,true)) throw new RuntimeException('Домен вне разрешённого списка.');
        $body='';$location='';$tooLarge=false;
        $ch=curl_init($url);
        curl_setopt_array($ch,[
            CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,
            CURLOPT_RESOLVE=>[$host.':'.$port.':'.$ip], CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
            CURLOPT_PROXY=>'', CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>cfg()['web_timeout'],
            CURLOPT_USERAGENT=>'LancyAI/0.1 (local personal assistant)',
            CURLOPT_ENCODING=>'', CURLOPT_HTTPHEADER=>['Accept: text/html,application/xhtml+xml,text/plain,application/json'],
            CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$location){if(stripos($line,'Location:')===0)$location=trim(substr($line,9));return strlen($line);},
            CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$body,&$tooLarge){if(strlen($body)+strlen($chunk)>cfg()['max_page_bytes']){$tooLarge=true;return 0;}$body.=$chunk;return strlen($chunk);}
        ]);
        $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);$err=curl_error($ch);curl_close($ch);
        if($tooLarge)throw new RuntimeException('Страница превышает лимит размера.');
        if($ok===false)throw new RuntimeException('Ошибка загрузки: '.$err);
        if($code>=300&&$code<400&&$location!==''){$url=redirectUrl($url,$location);continue;}
        if($code<200||$code>=300)throw new RuntimeException('Сайт ответил HTTP '.$code);
        if(!preg_match('~^(text/(html|plain|markdown)|application/(xhtml\+xml|json))\b~i',$type))throw new RuntimeException('Неподдерживаемый тип содержимого: '.$type);
        return ['url'=>$url,'body'=>$body,'type'=>$type];
    }
    throw new RuntimeException('Слишком много перенаправлений.');
}
function dom(string $html): DOMDocument {
    if (!mb_check_encoding($html,'UTF-8')) {
        $charset = preg_match('/charset\s*=\s*["\']?([a-z0-9_-]+)/i',substr($html,0,5000),$m)?$m[1]:'Windows-1251';
        try{$html=mb_convert_encoding($html,'UTF-8',$charset);}catch(Throwable){$html=mb_convert_encoding($html,'UTF-8','Windows-1251');}
    }
    $doc=new DOMDocument();$previous=libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    libxml_clear_errors();libxml_use_internal_errors($previous);return $doc;
}
function readUrl(string $url, ?array $allow = null): array
{
    $page = fetchPublic($url, $allow);
    if (preg_match('~^text/(?:plain|markdown)~i', $page['type']))
    {
        return ['url' => $page['url'], 'title' => $page['url'], 'text' => clip(trim($page['body']), 80000)];
    }

    $doc = dom($page['body']);
    $xp = new DOMXPath($doc);
    $title = trim($xp->evaluate('string(//title)'));
    $noise = '//script|//style|//nav|//footer|//header|//aside|//form|//noscript|//svg|//button';
    foreach ($xp->query($noise) as $node)
    {
        $node->parentNode?->removeChild($node);
    }

    $main = $xp->query('//main|//article|//*[@role="main"]')->item(0)
        ?? $doc->getElementsByTagName('body')->item(0);
    $parts = [];
    if ($main !== null)
    {
        $blocks = './/h1|.//h2|.//h3|.//h4|.//p[not(ancestor::li or ancestor::td or ancestor::pre)]'
            . '|.//pre|.//li[not(ancestor::li)]|.//tr|.//dt|.//dd';
        foreach ($xp->query($blocks, $main) as $block)
        {
            $line = trim($block->textContent);
            if ($block->nodeName === 'tr')
            {
                $cells = [];
                foreach ($xp->query('./th|./td', $block) as $cell)
                {
                    $cells[] = clean($cell->textContent);
                }
                $line = implode(' | ', $cells);
            }
            if ($block->nodeName === 'pre')
            {
                $line = "```\n" . $line . "\n```";
            }
            else
            {
                $line = clean($line);
            }
            if ($line !== '')
            {
                $parts[] = $line;
            }
        }
        if (mb_strlen(implode(' ', $parts)) < 140)
        {
            $parts = [clean($main->textContent)];
        }
    }

    $out = implode("\n\n", array_unique($parts));
    if (mb_strlen($out) < 40)
    {
        throw new RuntimeException('Не удалось извлечь текст страницы.');
    }
    return ['url' => $page['url'], 'title' => $title ?: $page['url'], 'text' => clip($out, 80000)];
}
function official(string $url): bool {return in_array(strtolower(parse_url($url,PHP_URL_HOST)??''),cfg()['official_hosts'],true);}
function isBitrix(string $q): bool
{
    return (bool)preg_match('/битрикс|bitrix|\bD7\b|\b(?:DataManager|UI.Grid|UI.Filter|SidePanel|Iblock|SettingsTable)\b/iu', $q);
}

function isCompanyQuery(string $q): bool
{
    return isBitrix($q)
        && preg_match('/компани|продукт|лицензи|тариф|редакци/iu', $q)
        && !preg_match('/\b(?:ORM|D7|API|PHP)\b|документаци|компонент|класс|метод/iu', $q);
}

function curated(string $q): array
{
    $results = [];
    $add = function(string $title, string $url) use (&$results): void
    {
        $results[] = ['title' => $title, 'url' => $url, 'snippet' => 'Официальная документация.'];
    };
    $base = 'https://docs.1c-bitrix.ru/pages/';
    $manager = $base . 'api-reference/main/orm/data/data-manager/';

    if (isCompanyQuery($q))
    {
        $add('Продукты 1С-Битрикс', 'https://www.1c-bitrix.ru/products/');
        return $results;
    }

    if (preg_match('/\b(?:main\.ui\.grid|grid|грид)\b/iu', $q))
    {
        $add('Таблица main.ui.grid', $base . 'ui/main-ui-grid.html');
    }
    if (preg_match('/\b(?:main\.ui\.filter|filter)\b|фильтр/iu', $q) && !preg_match('/\bDataManager\b/i', $q))
    {
        $add('Фильтр main.ui.filter', $base . 'ui/main-ui-filter.html');
    }
    if (preg_match('/\bDataManager\b/iu', $q) && !preg_match('/\bSettingsTable\b|создай.*класс/isu', $q))
    {
        if (preg_match('/\bgetList\b/i', $q))
        {
            $add('DataManager::getList', $manager . 'get-list.html');
        }
        if (preg_match('/\bgetRow\b/i', $q))
        {
            $add('DataManager::getRow', $manager . 'get-row.html');
        }
        $reference = 'https://docs.1c-bitrix.ru/api/classes/Bitrix-Main-ORM-Data-DataManager.html';
        if (preg_match('/DataManager::[a-zA-Z_]/i', $q))
        {
            $add('Справочник методов DataManager', $reference);
            $add('DataManager', $manager . 'index.html');
        }
        else
        {
            $add('DataManager', $manager . 'index.html');
            $add('Справочник методов DataManager', $reference);
        }
    }
    if (preg_match('/\b(?:ORM|SettingsTable|DataManager)\b/iu', $q))
    {
        $add('Концепция ORM', $base . 'orm/orm-concepts.html');
        $add('ScalarField', $base . 'api-reference/main/orm/fields/scalar-field/index.html');
    }
    return $results;
}

function searchQuery(string $q, bool $bitrix): string
{
    // Передаём поисковику краткие термины, а не историю диалога или исходный код.
    if (!$bitrix || isCompanyQuery($q))
    {
        return clip(trim(explode("\n", $q, 2)[0]), 220);
    }

    preg_match_all('~\bBitrix(?:\\\\[a-zA-Z_][a-zA-Z0-9_]*)+(?:::[a-zA-Z_][a-zA-Z0-9_]*)?~i', $q, $classes);
    preg_match_all('~\b(?:[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){2,}|[A-Z][a-z]+[A-Z][a-zA-Z0-9]*|ORM|D7)\b~', $q, $symbols);
    $terms = array_unique(array_merge($classes[0], $symbols[0]));
    if ($terms)
    {
        return 'Bitrix ' . clip(implode(' ', array_slice($terms, 0, 8)), 180);
    }
    $first = trim(explode("\n", $q, 2)[0]);
    return 'Bitrix D7 ' . clip($first, 180);
}
function ddgSearch(string $q): array {
    $page=fetchPublic('https://html.duckduckgo.com/html/?q='.rawurlencode($q),['html.duckduckgo.com','duckduckgo.com']);
    $xp=new DOMXPath(dom($page['body']));$results=[];
    foreach($xp->query('//a[contains(concat(" ",normalize-space(@class)," ")," result__a ")]') as $a){
        $link=$a->getAttribute('href');
        if(str_starts_with($link,'//'))$link='https:'.$link;
        if(str_starts_with($link,'/'))$link='https://html.duckduckgo.com'.$link;
        $p=parse_url($link);$h=strtolower($p['host']??'');
        if(in_array($h,['duckduckgo.com','html.duckduckgo.com'],true)){
            parse_str($p['query']??'',$params);$link=is_string($params['uddg']??null)?$params['uddg']:'';
        }
        if(!preg_match('~^https?://~i',$link))continue;
        $results[]=['title'=>clean($a->textContent),'url'=>$link,'snippet'=>''];
        if(count($results)>=8)break;
    }
    if(!$results)throw new RuntimeException('DuckDuckGo не вернул результаты (возможна CAPTCHA).');
    return $results;
}
function searxSearch(string $q): array {
    // URL задаётся только администратором в config.php; редиректы запрещены.
    $ch=curl_init(cfg()['searxng_url'].'?'.http_build_query(['q'=>$q,'format'=>'json','language'=>'ru-RU']));
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>cfg()['web_timeout']]);
    $raw=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    if($code!==200||!is_string($raw)||strlen($raw)>2000000)throw new RuntimeException('SearXNG недоступен или JSON отключён.');
    $data=json_decode($raw,true);$out=[];
    foreach(array_slice($data['results']??[],0,8) as $r){if(is_string($r['url']??null)&&preg_match('~^https?://~i',$r['url']))$out[]=['title'=>(string)($r['title']??$r['url']),'url'=>$r['url'],'snippet'=>clip((string)($r['content']??''),300)];}
    return $out;
}
function searchWeb(string $q, bool $bitrix = false): array
{
    $query = searchQuery($q, $bitrix);
    $company = $bitrix && isCompanyQuery($q);
    $preferred = $bitrix ? curated($q) : [];
    $warnings = [];
    $results = [];

    if ($bitrix)
    {
        $query .= $company ? ' site:1c-bitrix.ru' : ' site:docs.1c-bitrix.ru';
    }

    $direct = $company || preg_match('/\b(?:DataManager|main\.ui\.grid|main\.ui\.filter|SettingsTable)\b/iu', $q);
    // Для известных классов и компонентов сначала используем точные адреса.
    if (!$preferred || !$direct)
    {
        try
        {
            $results = cfg()['search_provider'] === 'searxng' ? searxSearch($query) : ddgSearch($query);
        }
        catch (Throwable $e)
        {
            $warnings[] = $e->getMessage();
        }
    }

    if ($bitrix)
    {
        $hosts = $company ? cfg()['company_hosts'] : cfg()['official_hosts'];
        $results = array_filter($results, fn($r) => in_array(parse_url($r['url'], PHP_URL_HOST), $hosts, true));
    }

    if ($bitrix && $results)
    {
        preg_match_all('/[a-z][a-z0-9_]{3,}/i', $query, $matches);
        $terms = array_diff(array_unique(array_map('strtolower', $matches[0])), ['bitrix', 'site', 'docs']);
        $score = function(array $result) use ($terms): int
        {
            $haystack = strtolower($result['title'] . ' ' . $result['url']);
            $value = 0;
            foreach ($terms as $term)
            {
                if (str_contains($haystack, $term))
                {
                    $value++;
                }
            }
            $path = parse_url($result['url'], PHP_URL_PATH) ?? '';
            return $value - (in_array(rtrim($path, '/'), ['', '/api_d7', '/pages'], true) ? 5 : 0);
        };
        usort($results, fn($a, $b) => $score($b) <=> $score($a));
    }

    $unique = [];
    foreach (array_merge($results, $preferred) as $result)
    {
        $unique[$result['url']] ??= $result;
    }
    return ['query' => $query, 'results' => array_slice(array_values($unique), 0, 8), 'warnings' => $warnings];
}
function extractUrls(string $q): array {
    preg_match_all('~https?://[^\s<>"\']+|(?<![@/\w.])(?:[a-z0-9-]+\.)+(?:ru|com|org|net|io|dev|ai|рф)(?:/[^\s<>"\']*)?~iu',$q,$m);
    $urls=[];foreach($m[0]??[] as $url){$url=rtrim($url,'.,);!?');if(!preg_match('~^https?://~i',$url))$url='https://'.$url;$urls[]=$url;}
    return array_slice(array_values(array_unique($urls)),0,2);
}
function excerpt(string $text, string $query, int $limit): string
{
    // Примеры кода оставляем цельными блоками, методы и параметры поднимаем выше общего текста.
    $parts = [];
    foreach (preg_split('~(\x60\x60\x60[\s\S]*?(?:\x60\x60\x60|$))~', $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $part)
    {
        $blocks = str_starts_with($part, "```") ? [$part] : preg_split('/\n\s*\n/u', $part);
        foreach ($blocks as $block)
        {
            if (trim($block) !== '')
            {
                $parts[] = trim($block);
            }
        }
    }
    preg_match_all('/[\p{L}\p{N}_]{3,}/u', mb_strtolower($query), $terms);
    $terms = array_unique($terms[0]);
    $terms = array_diff($terms, ['bitrix', 'битрикс', 'найди', 'информацию', 'документации', 'используй']);
    $scored = [];
    foreach ($parts as $i => $part)
    {
        $score = 0;
        foreach ($terms as $term)
        {
            if (mb_stripos($part, $term) !== false)
            {
                $score += preg_match('/^[a-z0-9_]+$/i', $term) ? 4 : 1;
            }
        }
        if (str_starts_with($part, "```") && preg_match('/создай|пример|код|синтаксис/iu', $query))
        {
            $score += 5;
        }
        $scored[] = ['i' => $i, 'score' => $score, 'text' => $part];
    }
    usort($scored, fn($a, $b) => $b['score'] <=> $a['score'] ?: $a['i'] <=> $b['i']);
    $chosen = [];
    $remaining = $limit;
    foreach ($scored as $part)
    {
        if ($remaining <= 0)
        {
            break;
        }
        $segment = clip($part['text'], $remaining);
        if (str_starts_with($segment, "```") && !str_ends_with($segment, "```"))
        {
            if ($remaining < 100)
            {
                continue;
            }
            $segment = clip($segment, $remaining - 4) . "\n```";
        }
        $chosen[$part['i']] = $segment;
        $remaining -= mb_strlen($segment) + 2;
    }
    ksort($chosen);
    return implode("\n\n", $chosen);
}
