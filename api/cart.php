<?php 

include __DIR__.'/header_cors.php';

require_once __DIR__ . '/vendor/autoload.php';

require_once __DIR__ . '/ClerkAuth.php';
include_once __DIR__ . '/class/class.globalinfo.php';

$gi = new globalInfo();
$db = $gi->getMysqli();

use Sqids\Sqids;
$sqids = new Sqids(minLength: 10, alphabet:"iwf2UnDlRmsKSI0XTxqMvZ84y1EWkVrejzGhNAY9pFPbCQ37gJodOtcLH56aBu");

$userToken = ClerkAuth::authenticate();

$clerkUserId = $userToken->sub;  // Subject ID unik dari Clerk

$rawInput = file_get_contents('php://input');
$_POST = json_decode($rawInput, true);

$tokoid = -1;
if (isset($_POST['tokoId'])) {
  $decId = $sqids->decode($_POST['tokoId']);
  if (is_array($decId)) {
    $tokoid = $decId[0];
  }
}

$getOutputData = function ($tokoid) use ($db,$sqids,$clerkUserId,$formatRp) {
  // Fungsi Muktahir JSON dari mariaDB
  // JSON_ARRAYAGG,JSON_ARRAY,JSON_OBJECT
  $qry = "
  SELECT c._id, 
  JSON_ARRAYAGG(
    JSON_OBJECT(
      '_id', ci._id,
      'quantity', ci.quantity,
      'product', JSON_OBJECT(
        '_id', p._id,
        'name', p.name,
        'price', p.price,
        'image', JSON_EXTRACT(p.images, '$[0]')
      )
    )
  ) AS items, 
    COALESCE(SUM(ci.quantity*p.price),0) AS subtotal 
  FROM cartitem AS ci
  LEFT JOIN cart AS c ON ci.Cart_id = c._id 
  LEFT JOIN product AS p ON ci.Product_id = p._id
  WHERE c.clerkid = ? AND c.Toko_id = ?
  ";
  $stmt = $db->prepare($qry);
  $stmt->bind_param('si',$clerkUserId,$tokoid);
  $stmt->execute();
  $stmt->bind_result($idCart,$itemsCart,$subTotal);
  $stmt->fetch();

  $outputCart = [];
  if ($itemsCart!==null) {
    $items = json_decode($itemsCart,true);
    foreach ($items as $ki => $vi) {
      $items[$ki]['product']['_id'] = $sqids->encode([$vi['product']['_id']]);
    }
    $outputCart = [
      '_id'=>$sqids->encode([$idCart]),
      'clerkId'=> $clerkUserId,
      'tokoId' => $sqids->encode([$tokoid]),
      'items'=>$items,
      'subTotal'=>$subTotal
    ];
  }

  return $outputCart;
};


// Handle product id
$productId = "";
if (isset($_POST['id']) && is_string($_POST['id'])) {
  $decId = $sqids->decode($_POST['id']);
  if (is_array($decId)) {
    $productId = $decId[0];
  }
}

// Save Item to Cart
if ($sendMethod==="POST" && $_POST['act']==='addCart') 
{
  $tokoid = $_POST['tokoId'];
  // Cek di cart 
  $result = $db->execute_query("
  SELECT _id FROM cart WHERE clerkId = ? AND Toko_id = ?
  ",[$clerkUserId,$tokoid]);
  
  if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $idCart = $row['_id'];
    
  } else {
    // Insert ke cart, ambil insert_id
    $stmt = $db->execute_query("
      INSERT INTO cart (clerkId,Toko_id) VALUES (?,?)
    ",[$clerkUserId,$tokoid]);
    $idCart = $db->insert_id;
  }

  // delete dulu jika data sudah ada
  $db->execute_query("
  DELETE FROM cartitem WHERE Cart_id = ? AND Product_id = ?
  ",[$idCart,$productId]);

  // insert ke cartitem 
  $db->execute_query("
  INSERT INTO cartitem (Cart_id,Product_id,quantity) 
  VALUES (?,?,'1')
  ",[$idCart,$productId]);

}

// Delete cart item
if ($sendMethod==="POST" && $_POST['act']==="delCart") 
{
  // Hapus dengan link tabel 
  $qry = "
  DELETE FROM cartItem 
  WHERE Product_id = ? AND Cart_id = (
    SELECT _id FROM cart WHERE clerkId = ? AND Toko_id = ?
  )
  ";
  $db->execute_query($qry,[$productId,$clerkUserId,$tokoid]);

}

if ($sendMethod==="POST" && $_POST['act']==="updCart") 
{
  $qry = "
  UPDATE cartitem SET quantity = ? 
  WHERE Product_id = ? AND Cart_id = (
    SELECT _id FROM cart WHERE clerkId = ? AND Toko_id = ?
  )
  ";
  $db->execute_query($qry,[$_POST['qty'],$productId,$clerkUserId,$tokoid]);
  exit;
}

// Sinkron Payload
if ($sendMethod==="POST" && $_POST['act']==='syncCart') 
{
  $dataCart = $_POST['cartlist'];
  if (is_array($dataCart)) 
  {
    $db->begin_transaction();
    $db->query("CREATE TEMPORARY TABLE tmp_cartitem LIKE cartitem ");
    $stmt = $db->prepare("
    INSERT INTO tmp_cartitem (_id,Product_id,quantity) 
    VALUES (?,?,?)
    ");
    $stmt->bind_param('iii',$pid,$ppi,$pqt);
    foreach ($dataCart as $item)
    {
      $pid = $item['_id'];
      $decId = $sqids->decode($item['product']['_id']);
      $ppi = $decId[0];
      $pqt = $item['quantity'];

      $stmt->execute();
    }
    $stmt->close();

    // Update batch 
    $qry = "
    UPDATE cartitem AS c 
    JOIN tmp_cartitem AS t ON c._id = t._id
    SET c.quantity = t.quantity
    ";
    $db->query($qry);

    // Delete batch (ERROR DI MULTI TOKO)
    // $qry = "
    // DELETE ci 
    // FROM cartitem ci 
    // LEFT JOIN cart ca ON ci.Cart_id = ca._id 
    // LEFT JOIN tmp_cartitem t ON ci._id = t._id 
    // WHERE ca.Toko_id = ? AND t._id IS NULL
    // ";
    // $db->execute_query($qry,[$tokoid]);

    $db->commit();
    $db->query("DROP TEMPORARY TABLE tmp_cartitem");
  }
}



// GET Result (All cart item + list toko)
if (in_array($sendMethod,['GET','POST','PUT','DELETE'])) 
{
  // List toko (excludekan yg tidak punya list barang)
  $qry = "
  SELECT
    JSON_OBJECT(
      '_id', t._id,
      'name', t.name,
      'image', t.imageurl,
      'kotakab', t.kotakab,
      'desc', t.desc
  ) AS lstoko
  FROM toko AS t
  LEFT JOIN cart AS c ON c.Toko_id = t._id 
  LEFT JOIN cartitem AS ci ON ci.Cart_id  = c._id
  WHERE c.clerkid = ? 
  AND ci.Cart_id IS NOT NULL GROUP BY t._id
  ";
  $hs = $db->execute_query($qry,[$clerkUserId]);
  $tlist = [];
  if ($hs->num_rows > 0) {
    // Json dihasilkan perbaris
    while ($row = $hs->fetch_assoc()) 
    {
      $jitem = json_decode($row['lstoko'],true);
      if ($tokoid===-1) {
        $tokoid = $jitem['_id'];
      }

      $jitem['_id'] = $sqids->encode([$jitem['_id']]);
      
      $tlist[] = $jitem;
    }
  }
  // Jika paramater ID toko dikirim (addCart, reloadCart)
  // filter keranjang ke toko itu
   
  // Untuk init ambil toko pertama
  $ouData = $getOutputData($tokoid);
  echo json_encode(['cart'=>$ouData,'shop'=>$tlist]);
}


?>