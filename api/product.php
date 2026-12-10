<?php

include __DIR__.'/header_cors.php';

require_once __DIR__ . '/vendor/autoload.php';

require_once __DIR__ . '/ClerkAuth.php';
include_once __DIR__ . '/class/class.globalinfo.php';


$gi = new globalInfo();
$db = $gi->getMysqli();

use Sqids\Sqids;
$sqids = new Sqids(minLength: 10, alphabet:"iwf2UnDlRmsKSI0XTxqMvZ84y1EWkVrejzGhNAY9pFPbCQ37gJodOtcLH56aBu");

// Jika token invalid/missing, script langsung mati dan me-return HTTP 401 otomatis
// $userToken = ClerkAuth::authenticate();

// Ambil data dari payload JWT jika token VALID
// $clerkUserId = $userToken->sub; 

$formatRp = function($nomi) {
  $nfo = 'Rp.'. number_format($nomi,0,',','.');
  return $nfo;
};

// Dipanggil dengan POST 
$rawInput = file_get_contents('php://input');
$_POST = json_decode($rawInput, true);
$decId = $sqids->decode($_POST['id']);
if (is_array($decId)) {
  $ID = $decId[0];
} else {
  echo json_encode(['isSuccess'=>false,'produk'=>[]]);
  exit;
}

$colSel = "_id,name,description,price,stock,category,images,averageRating,totalReviews";

# ++++ DATA UNTUK DETAIL PRODUK  +++++++
  $qry = "
  SELECT JSON_ARRAYAGG(
    JSON_OBJECT(
      '_id', p._id,
      'toko_id', p.Toko_id,
      'toko_nama', t.name,
      'toko_image', t.imageurl,
      'name', p.name,
      'description', p.description,
      'price', p.price,
      'stock', p.stock, 
      'category', p.category,
      'images', p.images,
      'averageRating', p.averageRating,
      'totalReviews', p.totalReviews
    )
    ORDER BY p._id DESC 
  ) AS items 
   FROM product AS p 
   LEFT JOIN toko AS t ON p.Toko_id = t._id 
   WHERE p.aktif = TRUE AND p._id = ? LIMIT 1
  ";
  $hs = $db->execute_query($qry,[$ID]);
  $dtProduk = [];
  if ($hs->num_rows > 0) {
    $row = $hs->fetch_assoc();
    $dtProduk = (json_decode($row['items'],true))[0];
    // Encode id 
    $encId = $sqids->encode([$dtProduk['_id']]);
    $dtProduk['_id'] = $encId;
    // decode json images 
    $dtProduk['images'] = json_decode($dtProduk['images']);
  }

  echo json_encode(['produk'=>$dtProduk,'isSuccess'=>$true]);


?>