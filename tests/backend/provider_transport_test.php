<?php
require __DIR__.'/../../core/lib/provider_transport.php';
use RoyalPanel\Provider\Api;
use RoyalPanel\Provider\JsonApi;
function transportExpect(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo 'PASS: '.$label."\n";}
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
$log=tempnam(sys_get_temp_dir(),'rp_transport_');$counter=tempnam(sys_get_temp_dir(),'rp_counter_');putenv('PROVIDER_TEST_COUNTER='.$counter);
$proc=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/provider_response_fixture.php'],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes);fclose($pipes[0]);
try{
 for($i=0;$i<100;$i++){ $s=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($s){fclose($s);break;}usleep(20000); }
 $options=[CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>2];$web=new Api($options,false);$cron=new Api($options,true);$json=new JsonApi($options);
 $url='http://'.$address;
 transportExpect($web->action([], $url.'/?mode=success')->order===123,'web adapter retains object response');
 transportExpect($cron->action([], $url.'/?mode=success')['order']===123,'worker adapter retains array response');
 $result=$cron->action([], $url.'/?mode=rate');transportExpect($result['_http_code']===429&&$result['retry_after']===123,'HTTP status and Retry-After header retained');
 transportExpect(count($web->action([], $url.'/?mode=catalog'))===2,'catalog list remains a list');
 transportExpect($json->query(['apiurl'=>$url.'/?mode=jsonapi'])[0][0]['id']===456,'JSON-envelope provider contract retained');
 foreach([$web,$cron] as $client){$r=(array)$client->action([], $url);transportExpect($r['_outcome_uncertain']===true,'malformed response is uncertain in both adapters');}
 transportExpect($cron->action([], $url.'/?mode=redirect')['_http_code']===302,'provider redirects are not followed');
 transportExpect($cron->action([], 'file:///etc/passwd')['_outcome_uncertain']===true,'non-HTTP protocols rejected');
}finally{proc_terminate($proc);proc_close($proc);unlink($log);unlink($counter);}
