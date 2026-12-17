<?php
declare(strict_types=1);
require __DIR__.'/common.php';
guard('GET');
$ch=curl_init(cfg()['ollama'].'/api/tags');
curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>5,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false]);
$raw=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
if(!is_string($raw)||$code!==200)jsonOut(['error'=>'Ollama недоступен.'],502);
$d=json_decode($raw,true);
if(!is_array($d))jsonOut(['error'=>'Некорректный ответ Ollama.'],502);
jsonOut($d);
