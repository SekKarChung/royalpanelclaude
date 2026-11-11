<?php
// Local test router. The document root must be public/.
$public=realpath(dirname(__DIR__,2).'/public');
if(realpath($_SERVER['DOCUMENT_ROOT'])!==$public){http_response_code(500);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$file=realpath($public.'/'.$path);
if($path!=='/'&&$file&&str_starts_with($file,$public.DIRECTORY_SEPARATOR)&&is_file($file))return false;
require $public.'/index.php';
