<?php
if (($_POST['action']??'')==='add') file_put_contents(getenv('PROVIDER_TEST_COUNTER'),"accepted\n",FILE_APPEND|LOCK_EX);
$mode=$_GET['mode']??'invalid';
header('Content-Type: application/json');
switch($mode){
case 'rate':http_response_code(429);header('Retry-After: 123');echo '{"error":"rate_limit"}';break;
case 'success':echo '{"order":123}';break;
case 'catalog':echo '[{"service":1},{"service":2}]';break;
case 'jsonapi':echo '[[{"id":456}]]';break;
case 'redirect':http_response_code(302);header('Location: /?mode=success');echo '{}';break;
default:header('Content-Type: text/html');echo '<html>Accepted</html>';
}
