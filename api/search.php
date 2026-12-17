<?php
declare(strict_types=1);
require __DIR__.'/common.php';
guard();
$data=input();
$q=trim(is_string($data['query']??null)?$data['query']:'');
if($q==='')jsonOut(['error'=>'Укажите query.'],400);
jsonOut(searchWeb($q,($data['bitrix']??false)===true||isBitrix($q)));
