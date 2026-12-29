<?php
// تنظیمات: قبل از آپلود پر کنید
// مقدارها را در Railway → Variables تنظیم کنید
define('ADMIN_USER', getenv('ADMIN_USER') ?: 'amir');
define('ADMIN_PASS', getenv('ADMIN_PASS') ?: '1234');
define('DATA_DIR', getenv('DATA_DIR') ?: __DIR__.'/data');
define('SMS_KEY', getenv('SMS_KEY') ?: '');              // کلید API کاوه‌نگار
define('SMS_TEMPLATE', getenv('SMS_TEMPLATE') ?: 'verify');   // نام قالب تأیید در پنل
define('DEMO', getenv('DEMO')==='true');
define('ZARIN_MERCHANT', getenv('ZARIN_MERCHANT') ?: '');        // مرچنت‌کد ۳۶ کاراکتری زرین‌پال
define('SITE_URL', getenv('SITE_URL') ?: 'http://localhost:8000'); // آدرس سایت شما، بدون / آخر
define('SANDBOX', getenv('SANDBOX')!=='false');

function zhost(){return SANDBOX?'https://sandbox.zarinpal.com':'https://payment.zarinpal.com';}
function zarin($m,$d){
  $r=@file_get_contents(zhost()."/pg/v4/payment/$m.json",false,stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nAccept: application/json",'content'=>json_encode(['merchant_id'=>ZARIN_MERCHANT]+$d),'timeout'=>20,'ignore_errors'=>true]]));
  return json_decode((string)$r,true)?:[];
}

session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Strict','cookie_secure'=>str_starts_with(SITE_URL,'https')]);
header('Content-Type: application/json; charset=utf-8');
function out($d,$c=200){http_response_code($c);echo json_encode($d,JSON_UNESCAPED_UNICODE);exit;}
function db($f,$fn=null){ // فایل‌ها با پیشوند exit از دسترسی مستقیم محافظت می‌شوند
  $h=fopen(DATA_DIR."/$f.php",'c+'); if(!$h) out(['error'=>'پوشه data قابل نوشتن نیست'],500);
  flock($h,LOCK_EX); $d=json_decode(substr(stream_get_contents($h),14),true)?:[];
  if($fn){$d=$fn($d);ftruncate($h,0);rewind($h);fwrite($h,"<?php exit;?>\n".json_encode($d,JSON_UNESCAPED_UNICODE));}
  fclose($h); return $d;
}
$a=$_GET['a']??'';
$in=json_decode(file_get_contents('php://input'),true)?:[];
$me=$_SESSION['user']??null;
$admin=!empty($_SESSION['admin']);
$ip=$_SERVER['HTTP_X_REAL_IP']??$_SERVER['REMOTE_ADDR'];
if($a==='load') out(['site'=>db('site')?:null,'user'=>$me,'admin'=>$admin]);
if($a==='callback'){ // بازگشت از درگاه
  $au=$_GET['Authority']??'';$res='fail';$ref='';
  db('orders',function($o)use($au,&$res,&$ref){
    foreach($o as &$x){
      if(($x['authority']??'')!==$au||$au==='') continue;
      if(($_GET['Status']??'')==='OK'){
        $r=zarin('verify',['amount'=>$x['total'],'authority'=>$au]);$c=$r['data']['code']??0;
        if($c==100||$c==101){$x['status']='پرداخت شد';$x['ref']=$r['data']['ref_id']??($x['ref']??'');$res='ok';$ref=$x['ref'];}
      } elseif($x['status']!=='پرداخت شد') $x['status']='لغو شد';
    }
    return $o;});
  header('Location: '.SITE_URL."/index.html?pay=$res&ref=".urlencode($ref));exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST') out(['error'=>'درخواست نامعتبر'],405);
if($a==='admin'){
  $now=time();
  db('tries',function($t)use($ip,$now){$t=array_values(array_filter($t,fn($x)=>$x[0]>$now-900));
    if(count(array_filter($t,fn($x)=>$x[1]===$ip))>=5) out(['error'=>'۱۵ دقیقه دیگر دوباره تلاش کنید'],429);$t[]=[$now,$ip];return $t;});
  if(!hash_equals(ADMIN_USER,(string)($in['user']??''))||!hash_equals(ADMIN_PASS,(string)($in['pass']??''))) out(['error'=>'نام کاربری یا رمز اشتباه است'],401);
  session_regenerate_id(true);$_SESSION['admin']=true;out(['ok'=>1]);
}
if($a==='send'){
  $p=$in['phone']??''; if(!preg_match('/^09\d{9}$/',$p)) out(['error'=>'شماره موبایل درست نیست'],422);
  $code=(string)random_int(10000,99999); $now=time();
  db('limit',function($l)use($p,$ip,$now){
    $l=array_values(array_filter($l,fn($x)=>$x[0]>$now-3600));
    $mine=array_filter($l,fn($x)=>$x[1]===$p); $byIp=array_filter($l,fn($x)=>$x[2]===$ip);
    if(count($mine)>=5||count($byIp)>=10||($mine&&max(array_column($mine,0))>$now-60)) out(['error'=>'کمی بعد دوباره تلاش کنید'],429);
    $l[]=[$now,$p,$ip]; return $l;});
  $_SESSION['otp']=['p'=>$p,'c'=>$code,'t'=>$now+180,'n'=>0];
  if(DEMO) out(['ok'=>1,'demo'=>$code]);
  $r=@file_get_contents('https://api.kavenegar.com/v1/'.SMS_KEY.'/verify/lookup.json?'.http_build_query(['receptor'=>$p,'token'=>$code,'template'=>SMS_TEMPLATE]));
  if($r===false) out(['error'=>'ارسال پیامک ناموفق بود'],502);
  out(['ok'=>1]);
}
if($a==='verify'){
  $o=$_SESSION['otp']??null;
  if(!$o||time()>$o['t']||$o['n']>=5) out(['error'=>'کد منقضی شده، کد تازه بگیرید'],422);
  $_SESSION['otp']['n']++;
  if(!hash_equals($o['c'],(string)($in['code']??''))) out(['error'=>'کد اشتباه است'],422);
  $p=$o['p']; $name=mb_substr(trim($in['name']??''),0,50);
  $u=db('users',function($u)use($p,$name){$u[$p]=['phone'=>$p,'name'=>$name?:($u[$p]['name']??'')];return $u;});
  session_regenerate_id(true); unset($_SESSION['otp']); $_SESSION['user']=$u[$p]; out(['ok'=>1]);
}
if($a==='logout'){session_destroy();out(['ok'=>1]);}
if($a==='news'){
  $e=filter_var($in['email']??'',FILTER_VALIDATE_EMAIL);if(!$e) out(['error'=>'ایمیل نامعتبر'],422);
  db('subs',function($s)use($e){if(count($s)<5000&&!in_array($e,$s))$s[]=$e;return $s;});out(['ok'=>1]);
}
if($a==='order'){
  if(!$me) out(['error'=>'برای خرید با شماره موبایل وارد شوید'],401);
  $price=array_column(db('site')['prods']??[],'price','name'); // قیمت فقط از سرور
  if(!$price) out(['error'=>'مدیر باید یک بار محصولات را در پنل ذخیره کند'],422);
  $items=[];$total=0;
  foreach($in['items']??[] as $x){$n=$x['name']??'';if(!isset($price[$n])||$price[$n]<=0) out(['error'=>'سبد خرید قدیمی است؛ دوباره محصولات را اضافه کنید'],422);$items[]=['name'=>$n,'price'=>(int)$price[$n]];$total+=(int)$price[$n];}
  if(!$items) out(['error'=>'سبد خالی است'],422);
  $r=zarin('request',['amount'=>$total,'currency'=>'IRT','callback_url'=>SITE_URL.'/api.php?a=callback','description'=>'سفارش آرتا','metadata'=>['mobile'=>$me['phone']]]);
  $au=$r['data']['authority']??'';
  if(($r['data']['code']??0)!=100||!$au) out(['error'=>'اتصال به زرین‌پال ناموفق بود'],502);
  db('orders',function($o)use($me,$in,$items,$total,$au){$o[]=['user'=>$me,'items'=>$items,'total'=>$total,'authority'=>$au,'status'=>'در انتظار پرداخت','address'=>mb_substr($in['address']??'',0,300),'time'=>date('Y-m-d H:i')];return $o;});
  out(['url'=>zhost().'/pg/StartPay/'.$au]);
}
if(!$admin) out(['error'=>'دسترسی ندارید'],403);
if($a==='save'){db('site',fn()=>$in);out(['ok'=>1]);}
if($a==='subs') out(db('subs'));
if($a==='orders') out(db('orders'));
if($a==='upload'){
  $f=$_FILES['file']['tmp_name']??''; $i=$f?@getimagesize($f):false;
  $ext=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'][$i[2]??0]??null;
  if(!$ext||filesize($f)>3e6) out(['error'=>'فقط عکس تا ۳ مگابایت'],422);
  $n='img/uploads/u'.bin2hex(random_bytes(6)).".$ext"; if(!is_dir(__DIR__.'/img/uploads')) mkdir(__DIR__.'/img/uploads');if(!move_uploaded_file($f,__DIR__."/$n")) out(['error'=>'ذخیره عکس ناموفق بود'],500); out(['url'=>$n]);
}
out(['error'=>'ناشناخته'],404);
