<?php
date_default_timezone_set('Asia/Baghdad');
header('Content-Type: application/json');
require __DIR__.'/_auth.php';
require __DIR__.'/_user.php';
require __DIR__.'/_notify.php';
$of = __DIR__.'/../data/orders.json';
$pf = __DIR__.'/../data/products.json';
function load($f){if(!file_exists($f))return[];$r=file_get_contents($f);return json_decode($r,true)?:[];}
function save($f,$d){return file_put_contents($f,json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));}
const DELIVERY_FEE=5000; // flat delivery fee in IQD; keep equal to DELIVERY in assets/js/cart.js
// Prices each cart line from the price lists: the list saved by the admin price screen (data/price-live.json)
// and the one built from price-calc.js (data/price-index.json). A line whose price is in neither list is set
// to the server's price and flagged; a line the lists do not know at all is kept and flagged for a manual check.
function check_prices(array $items): array {
  $lists=[];foreach(['price-live.json','price-index.json'] as $f){$d=load(__DIR__.'/../data/'.$f);if(!empty($d['index']))$lists[]=$d['index'];}
  $sum=0;$flags=[];$out=[];
  foreach($items as $it){
    if(!is_array($it))continue;
    $pid=(string)($it['productId']??'');$client=max(0,(int)($it['totalPrice']??0));
    $key=implode('|',[(string)($it['size']??''),(string)(int)($it['qty']??0),(string)($it['paper']??''),(string)($it['coating']??''),(string)($it['sides']??'')]);
    $valid=[];foreach($lists as $ix){if(isset($ix[$pid][$key]))$valid[]=(int)$ix[$pid][$key];}
    if(!$valid){$flags[]=['product'=>$pid,'issue'=>'not_in_price_list','client'=>$client];$price=$client;}
    elseif(in_array($client,$valid,true)){$price=$client;}
    else{$price=$valid[0];$flags[]=['product'=>$pid,'issue'=>'price_corrected','client'=>$client,'server'=>$price];}
    $it['totalPrice']=$price;$sum+=$price;$out[]=$it;
  }
  return ['items'=>$out,'total'=>$sum+($out?DELIVERY_FEE:0),'flags'=>$flags];
}
if($_SERVER['REQUEST_METHOD']==='GET'){
  if(isset($_GET['list'])){require_admin();$o=load($of);usort($o,fn($a,$b)=>strcmp($b['date']??'',$a['date']??''));echo json_encode(['orders'=>array_values($o)]);exit;}
  if(isset($_GET['track'])){$id=trim($_GET['track']);$o=load($of);$f=null;foreach($o as $x){if(($x['id']??'')===$id){$f=$x;break;}}echo json_encode($f?['found'=>true,'status'=>$f['status']??'pending','date'=>$f['date']??'']:['found'=>false]);exit;}
  if(isset($_GET['file'])){require_admin();$id=preg_replace('/[^A-Z0-9-]/','',$_GET['file']);$m=glob(__DIR__.'/../data/uploads/'.$id.'.*');if(!$id||!$m){http_response_code(404);exit;}header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="'.basename($m[0]).'"');header('Content-Length: '.filesize($m[0]));readfile($m[0]);exit;}
  echo json_encode(['ok'=>true]);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=$_POST['action']??'new';
  if($action==='update_status'){require_admin();$id=trim($_POST['id']??'');$s=trim($_POST['status']??'pending');$v=['pending','printing','finishing','ready','delivered'];if(!in_array($s,$v)){echo json_encode(['success'=>false]);exit;}$o=load($of);$u=false;foreach($o as &$x){if(($x['id']??'')===$id){$x['status']=$s;$u=true;break;}}unset($x);if($u)save($of,$o);echo json_encode(['success'=>$u]);exit;}
  if($action==='save_products'){require_admin();$raw=$_POST['data']??'';$d=json_decode($raw,true);if(!$d||!isset($d['products'])){echo json_encode(['success'=>false]);exit;}$ok=file_put_contents($pf,json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));echo json_encode(['success'=>$ok!==false]);exit;}
  $name=htmlspecialchars(trim($_POST['name']??''));$phone=htmlspecialchars(trim($_POST['phone']??''));$city=htmlspecialchars(trim($_POST['city']??''));$address=htmlspecialchars(trim($_POST['address']??''));$notes=htmlspecialchars(trim($_POST['notes']??''));$cart=$_POST['cart']??'[]';$total=intval($_POST['total']??0);$note=htmlspecialchars(trim($_POST['note']??''));
  if(!$name||!$phone){echo json_encode(['success'=>false,'error'=>'missing fields']);exit;}
  $oid='ITB-'.strtoupper(substr(md5(microtime()),0,6));
  $dp='';if(!empty($_FILES['design']['name'])){$ud=__DIR__.'/../data/uploads/';if(!is_dir($ud))mkdir($ud,0755,true);$ext=strtolower(pathinfo($_FILES['design']['name'],PATHINFO_EXTENSION));$al=['pdf','ai','psd','jpg','jpeg','png','zip'];if(in_array($ext,$al)&&$_FILES['design']['size']<52428800){$fn=$oid.'.'.$ext;move_uploaded_file($_FILES['design']['tmp_name'],$ud.$fn);$dp='data/uploads/'.$fn;}}
  // Never trust the total sent by the browser: price every line again from the server's own price lists.
  $items=json_decode($cart,true)?:[];if(!$items){echo json_encode(['success'=>false,'error'=>'empty cart']);exit;}
  $chk=check_prices($items);$clientTotal=$total;$total=$chk['total'];
  $order=['id'=>$oid,'name'=>$name,'phone'=>$phone,'city'=>$city,'address'=>$address,'notes'=>$notes,'cart'=>$chk['items'],'total'=>$total,'delivery'=>DELIVERY_FEE,'note'=>$note,'design'=>$dp,'status'=>'pending','date'=>date('Y-m-d H:i')];
  $cu=current_user();if($cu)$order['user_id']=$cu['id'];
  if($chk['flags'])$order['price_flags']=$chk['flags'];
  if($clientTotal!==$total)$order['client_total']=$clientTotal;
  $orders=load($of);$orders[]=$order;$saved=save($of,$orders);
  echo json_encode(['success'=>$saved!==false,'order_id'=>$oid,'total'=>$total]);
  // Answer the customer first, then send the alerts (phone push + email): a slow mail server must not hold up checkout.
  ignore_user_abort(true);if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
  if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
  try{notify_new_order($order,$saved!==false);}catch(Throwable $e){error_log('order alert: '.$e->getMessage());}
  exit;
}
echo json_encode(['ok'=>true]);
