<?php
date_default_timezone_set('Asia/Baghdad');
header('Content-Type: application/json');
require __DIR__.'/_auth.php';
require __DIR__.'/_user.php';
require __DIR__.'/_notify.php';
header('Cache-Control: no-store');
$of = live_file('orders');
$pf = __DIR__.'/../data/products.json';
const DELIVERY_FEE=5000; // flat delivery fee in IQD; keep equal to DELIVERY in assets/js/cart.js
// Prices each cart line from the price lists: the list saved by the admin price screen (data/price-live.json)
// and the one built from price-calc.js (data/price-index.json). A line whose price is in neither list is set
// to the server's price and flagged; a line the lists do not know at all is kept and flagged for a manual check.
function check_prices(array $items): array {
  $lists=[];foreach(['price-live.json','price-index.json'] as $f){$d=json_read(__DIR__.'/../data/'.$f);if(!empty($d['index']))$lists[]=$d['index'];}
  $sum=0;$flags=[];$out=[];
  foreach($items as $it){
    if(!is_array($it))continue;
    $sc=fn($k)=>is_scalar($it[$k]??null)?(string)$it[$k]:'';$pid=$sc('productId');$client=max(0,(int)$sc('totalPrice'));
    $key=implode('|',[$sc('size'),(string)(int)$sc('qty'),$sc('paper'),$sc('coating'),$sc('sides')]);
    $valid=[];foreach($lists as $ix){if(isset($ix[$pid][$key]))$valid[]=(int)$ix[$pid][$key];}
    if(!$valid){$flags[]=['product'=>$pid,'issue'=>'not_in_price_list','client'=>$client];$price=$client;}
    elseif(in_array($client,$valid,true)){$price=$client;}
    else{$price=$valid[0];$flags[]=['product'=>$pid,'issue'=>'price_corrected','client'=>$client,'server'=>$price];}
    $it['totalPrice']=$price;$sum+=$price;$out[]=$it;
  }
  return ['items'=>$out,'total'=>$sum+($out?DELIVERY_FEE:0),'flags'=>$flags];
}
if($_SERVER['REQUEST_METHOD']==='GET'){
  if(isset($_GET['list'])){require_admin();$o=json_read($of);usort($o,fn($a,$b)=>strcmp($b['date']??'',$a['date']??''));echo json_encode(['orders'=>array_values($o)]);exit;}
  if(isset($_GET['track'])){
    if(!rate_hit('track',client_ip(),120,600))deny(429,'too_many'); // stops anyone walking through order numbers
    $id=is_string($_GET['track'])?strtoupper(trim($_GET['track'])):'';$f=null;
    foreach(json_read($of) as $x){if(($x['id']??'')===$id){$f=$x;break;}}
    echo json_encode($f?['found'=>true,'status'=>$f['status']??'pending','date'=>$f['date']??'']:['found'=>false]);exit;
  }
  if(isset($_GET['file'])){require_admin();$id=is_string($_GET['file'])?preg_replace('/[^A-Z0-9-]/','',$_GET['file']):'';$m=$id?glob(__DIR__.'/../data/uploads/'.$id.'.*'):[];if(!$m){http_response_code(404);exit;}header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="'.basename($m[0]).'"');header('Content-Length: '.filesize($m[0]));readfile($m[0]);exit;}
  echo json_encode(['ok'=>true]);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
  require_same_origin();
  // A file over the server's own limit arrives as an empty form.
  if(!$_POST&&(int)($_SERVER['CONTENT_LENGTH']??0)>0)deny(413,'file_too_big');
  $action=$_POST['action']??'new';
  if($action==='update_status'){
    require_admin();$id=post_text('id',40);$s=post_text('status',20);
    if(!in_array($s,['pending','printing','finishing','ready','delivered'],true)){echo json_encode(['success'=>false]);exit;}
    $u=json_update($of,function(array &$o)use($id,$s){foreach($o as &$x)if(($x['id']??'')===$id){$x['status']=$s;return true;}return false;});
    echo json_encode(['success'=>$u]);exit;
  }
  if($action==='save_products'){require_admin();$d=json_decode((string)($_POST['data']??''),true);if(!is_array($d)||!isset($d['products'])){echo json_encode(['success'=>false]);exit;}echo json_encode(['success'=>write_atomic($pf,json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),0644)]);exit;}
  if(!rate_hit('order',client_ip(),40,3600))deny(429,'too_many');
  $f=fn($k,$max)=>htmlspecialchars(post_text($k,$max));
  $name=$f('name',120);$phone=$f('phone',30);$city=$f('city',80);$address=$f('address',400);$notes=$f('notes',2000);$note=$f('note',1000);
  $cart=is_string($_POST['cart']??null)?$_POST['cart']:'';$total=(int)($_POST['total']??0);
  if($name===''||$phone===''){echo json_encode(['success'=>false,'error'=>'missing fields']);exit;}
  $items=strlen($cart)<=200000?json_decode($cart,true,8):null;
  if(!is_array($items)||!array_filter($items,'is_array')||count($items)>100){echo json_encode(['success'=>false,'error'=>'empty cart']);exit;}
  // Random order number: 32^8 possibilities, without letters and digits that look alike (0/O, 1/I).
  $oid='ITB-';for($i=0;$i<8;$i++)$oid.='23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[random_int(0,31)];
  // A design that cannot be accepted stops the order with a clear reason, so no order arrives with its file missing.
  $dp='';$up=$_FILES['design']??null;
  if($up&&!is_array($up['error'])&&$up['error']!==UPLOAD_ERR_NO_FILE){
    if(in_array($up['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)||$up['size']>=52428800)deny(413,'file_too_big');
    if($up['error']!==UPLOAD_ERR_OK)deny(400,'file_failed');
    $ext=strtolower(pathinfo($up['name'],PATHINFO_EXTENSION));
    if(!in_array($ext,['pdf','ai','psd','jpg','jpeg','png','zip'],true)||!upload_matches($up['tmp_name'],$ext))deny(400,'bad_file');
    if(!rate_hit('upload',client_ip(),25,3600))deny(429,'too_many');
    $ud=__DIR__.'/../data/uploads/';if(!is_dir($ud))@mkdir($ud,0755,true);
    if(!move_uploaded_file($up['tmp_name'],$ud.$oid.'.'.$ext))deny(500,'file_failed');
    @chmod($ud.$oid.'.'.$ext,0600);$dp='data/uploads/'.$oid.'.'.$ext;
  }
  // Never trust the total sent by the browser: price every line again from the server's own price lists.
  $chk=check_prices($items);$clientTotal=$total;$total=$chk['total'];
  $order=['id'=>$oid,'name'=>$name,'phone'=>$phone,'city'=>$city,'address'=>$address,'notes'=>$notes,'cart'=>$chk['items'],'total'=>$total,'delivery'=>DELIVERY_FEE,'note'=>$note,'design'=>$dp,'status'=>'pending','date'=>date('Y-m-d H:i')];
  $cu=current_user();if($cu)$order['user_id']=$cu['id'];
  if($chk['flags'])$order['price_flags']=$chk['flags'];
  if($clientTotal!==$total)$order['client_total']=$clientTotal;
  $saved=json_update($of,function(array &$o)use($order){$o[]=$order;return true;}); // locked: two orders at once are both kept
  echo json_encode(['success'=>$saved!==false,'order_id'=>$oid,'total'=>$total]);
  // Answer the customer first, then send the alerts (phone push + email): a slow mail server must not hold up checkout.
  ignore_user_abort(true);if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
  if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
  try{notify_new_order($order,$saved!==false);}catch(Throwable $e){error_log('order alert: '.$e->getMessage());}
  exit;
}
echo json_encode(['ok'=>true]);
