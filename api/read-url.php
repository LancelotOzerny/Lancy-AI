<?php
declare(strict_types=1);
require __DIR__.'/common.php';
guard();
$data=input();
$url=is_string($data['url']??null)?$data['url']:'';
try{jsonOut(readUrl($url));}catch(Throwable $e){jsonOut(['error'=>$e->getMessage()],422);}
