<?php
require __DIR__.'/../../core/lib/autoload.php';
require __DIR__.'/../../core/lib/payment_stripe.php';
final class StripeFixtureHttp implements \Stripe\HttpClient\ClientInterface {
    public array $requests=[];
    public function request($method,$url,$headers,$params,$hasFile,$apiMode='v1',$maxNetworkRetries=null) {
        $this->requests[]=compact('method','url','headers','params');
        return [json_encode(['id'=>'cs_fixture','object'=>'checkout.session','url'=>'https://checkout.stripe.com/fixture','payment_status'=>'paid','currency'=>'myr','amount_total'=>1000,'payment_intent'=>'pi_fixture']),200,[]];
    }
}
$http=new StripeFixtureHttp();\Stripe\ApiRequestor::setHttpClient($http);
$client=paymentStripeClient(['stripe_secret_key'=>'sk_test_synthetic']);
$session=$client->checkout->sessions->create(['mode'=>'payment','line_items'=>[['price_data'=>['currency'=>'myr','unit_amount'=>1000,'product_data'=>['name'=>'Fixture']],'quantity'=>1]]]);
if($session->id!=='cs_fixture')throw new RuntimeException('Checkout creation contract failed');
$client->checkout->sessions->retrieve('cs_fixture',[]);
foreach($http->requests as $request)foreach($request['headers'] as $header)if(str_starts_with($header,'Stripe-Version:')&&trim(substr($header,15))!=='')throw new RuntimeException('SDK changed account API version: '.$header);
$client=paymentStripeClient(['stripe_secret_key'=>'sk_test_synthetic','stripe_api_version'=>'2024-06-20']);$client->checkout->sessions->retrieve('cs_fixture',[]);
if(!in_array('Stripe-Version: 2024-06-20',$http->requests[2]['headers'],true))throw new RuntimeException('Explicit API version not honored');
$payload=json_encode(['id'=>'evt_fixture','object'=>'event','type'=>'checkout.session.completed','data'=>['object'=>['id'=>'cs_fixture','object'=>'checkout.session']]]);$now=time();$secret='whsec_fixture';$signature='t='.$now.',v1='.hash_hmac('sha256',$now.'.'.$payload,$secret);
if(\Stripe\Webhook::constructEvent($payload,$signature,$secret)->id!=='evt_fixture')throw new RuntimeException('Signed webhook failed');
try{\Stripe\Webhook::constructEvent($payload,$signature,'wrong-secret');throw new RuntimeException('Invalid signature accepted');}catch(\Stripe\Exception\SignatureVerificationException $expected){}
$google=new \Google\Client(['client_id'=>'fixture','client_secret'=>'synthetic','redirect_uri'=>'https://example.invalid/google']);$google->addScope('email');$google->setState('fixture-state');$url=$google->createAuthUrl();if(!str_contains($url,'fixture-state'))throw new RuntimeException('OAuth authorize contract failed');
$oauth=new \Google\Service\Oauth2($google);$profile=new \Google\Service\Oauth2\Userinfo(['email'=>'fixture@example.invalid','verified_email'=>true]);if(!$profile->verifiedEmail)throw new RuntimeException('Verified email mapping failed');
foreach([\Stripe\StripeClient::class,\Google\Client::class,\GuzzleHttp\Client::class,\Firebase\JWT\JWT::class] as $class){$file=str_replace('\\','/',(new ReflectionClass($class))->getFileName());if(!str_contains($file,'/vendor/')||str_contains($file,'/core/'))throw new RuntimeException('Legacy SDK loaded: '.$class);}
echo "PASS: managed Stripe create/retrieve/webhook/version and Google OAuth contracts\n";
