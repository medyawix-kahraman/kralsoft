<?php
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

$action = $_GET['action'] ?? $_POST['action'] ?? '';

function checkAuth() {
    $user = $_POST['user'] ?? '';
    $pass = $_POST['pass'] ?? '';
    $dbUser = ADMIN_USER;
    $dbPassHash = ADMIN_PASS_HASH;
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT value FROM settings WHERE key_name = ?");
        $stmt->execute(['admin_user']);
        $uRow = $stmt->fetch();
        if ($uRow && !empty($uRow['value'])) { $dbUser = $uRow['value']; }
        $stmt->execute(['admin_pass_hash']);
        $pRow = $stmt->fetch();
        if ($pRow && !empty($pRow['value'])) { $dbPassHash = $pRow['value']; }
    } catch (Exception $e) {}
    if ($user !== $dbUser || hash('sha256', $pass) !== $dbPassHash) {
        http_response_code(401);
        die(json_encode(['ok'=>false,'msg'=>'Kullanıcı adı veya şifre hatalı']));
    }
}

function saveImage($fileKey, $prefix) {
    if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] !== UPLOAD_ERR_OK) return null;
    $tmp  = $_FILES[$fileKey]['tmp_name'];
    if (!@getimagesize($tmp)) return null;
    $filename = $prefix . '_' . time() . '_' . rand(1000,9999) . '.jpg';
    $dest = UPLOAD_DIR . $filename;
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    return move_uploaded_file($tmp, $dest) ? $filename : null;
}

switch ($action) {

case 'get_all':
case 'get_categories':
    $db = getDB();
    $cats = $db->query("SELECT * FROM categories WHERE active=1 ORDER BY sort_order")->fetchAll();
    if ($action === 'get_categories') { echo json_encode(['ok'=>true,'categories'=>$cats]); break; }
    $prods = $db->query("SELECT p.*, (SELECT filename FROM product_images WHERE product_id=p.id AND is_primary=1 LIMIT 1) as main_img FROM products p WHERE p.active=1 ORDER BY p.category_id, p.sort_order")->fetchAll();
    foreach ($prods as &$p) {
        $p['main_image'] = $p['main_img'] ? UPLOAD_URL.$p['main_img'] : null;
        $ei = $db->prepare("SELECT filename FROM product_images WHERE product_id=? AND is_primary=0 ORDER BY sort_order");
        $ei->execute([$p['id']]);
        $p['extra_images'] = array_map(fn($r)=>UPLOAD_URL.$r['filename'], $ei->fetchAll());
    }
    $banners = $db->query("SELECT * FROM banners WHERE active=1 ORDER BY sort_order")->fetchAll();
    foreach ($banners as &$b) { $b['url'] = $b['filename'] ? UPLOAD_URL.$b['filename'] : null; }
    $settings = [];
    foreach ($db->query("SELECT key_name, value FROM settings")->fetchAll() as $r) { $settings[$r['key_name']] = $r['value']; }
    echo json_encode(['ok'=>true,'categories'=>$cats,'products'=>$prods,'banners'=>$banners,'settings'=>$settings]);
    break;

case 'get_products':
    checkAuth();
    $db = getDB();
    $prods = $db->query("SELECT p.*, c.name as cat_name, (SELECT filename FROM product_images WHERE product_id=p.id AND is_primary=1 LIMIT 1) as main_img FROM products p LEFT JOIN categories c ON c.id=p.category_id GROUP BY p.id ORDER BY p.category_id, p.sort_order")->fetchAll();
    foreach ($prods as &$p) {
        $p['main_image'] = $p['main_img'] ? UPLOAD_URL.$p['main_img'] : null;
        $ei = $db->prepare("SELECT filename FROM product_images WHERE product_id=? AND is_primary=0 ORDER BY sort_order");
        $ei->execute([$p['id']]);
        $p['extra_images'] = array_map(fn($r)=>UPLOAD_URL.$r['filename'], $ei->fetchAll());
    }
    echo json_encode(['ok'=>true,'products'=>$prods]);
    break;

case 'save_product':
    checkAuth();
    $db = getDB();
    $id = intval($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    if (!$name) { echo json_encode(['ok'=>false,'msg'=>'Ad gerekli']); break; }
    $colors = $_POST['colors'] ?? '[]';
    $stock = intval($_POST['stock'] ?? 0);
    $d = [$name, trim($_POST['code']??''), trim($_POST['desc']??''), floatval($_POST['price']??0), ($_POST['old_price']??'')?floatval($_POST['old_price']):null, intval($_POST['cat_id']??0), trim($_POST['unit']??'adet'), trim($_POST['badge']??'')?:null, intval($_POST['active']??1), $colors, $stock];
    if ($id > 0) { $d[]=$id; $db->prepare("UPDATE products SET name=?,code=?,description=?,price=?,old_price=?,category_id=?,unit=?,badge=?,active=?,colors=?,stock=?,updated_at=NOW() WHERE id=?")->execute($d); }
    else { $db->prepare("INSERT INTO products (name,code,description,price,old_price,category_id,unit,badge,active,colors,stock) VALUES (?,?,?,?,?,?,?,?,?,?,?)")->execute($d); $id=$db->lastInsertId(); }
    if (!empty($_FILES['main_image']['name'])) {
        $fn = saveImage('main_image','prod_'.$id);
        if ($fn) { $old=$db->prepare("SELECT filename FROM product_images WHERE product_id=? AND is_primary=1"); $old->execute([$id]); if($r=$old->fetch()){@unlink(UPLOAD_DIR.$r['filename']);} $db->prepare("DELETE FROM product_images WHERE product_id=? AND is_primary=1")->execute([$id]); $db->prepare("INSERT INTO product_images (product_id,filename,is_primary,sort_order) VALUES (?,?,1,0)")->execute([$id,$fn]); }
    }
    for ($i=1;$i<=4;$i++) {
        if (!empty($_FILES['image_'.$i]['name'])) {
            $cnt=$db->prepare("SELECT COUNT(*) FROM product_images WHERE product_id=? AND is_primary=0"); $cnt->execute([$id]);
            if (intval($cnt->fetchColumn())>=4) break;
            $fn=saveImage('image_'.$i,'extra_'.$id.'_'.$i);
            if ($fn) $db->prepare("INSERT INTO product_images (product_id,filename,is_primary,sort_order) VALUES (?,?,0,?)")->execute([$id,$fn,$i]);
        }
    }
    echo json_encode(['ok'=>true,'id'=>$id]);
    break;

case 'delete_product':
    checkAuth();
    $db=getDB(); $id=intval($_POST['id']??0);
    $imgs=$db->prepare("SELECT filename FROM product_images WHERE product_id=?"); $imgs->execute([$id]);
    foreach($imgs->fetchAll() as $img){@unlink(UPLOAD_DIR.$img['filename']);}
    $db->prepare("DELETE FROM product_images WHERE product_id=?")->execute([$id]);
    $db->prepare("DELETE FROM products WHERE id=?")->execute([$id]);
    echo json_encode(['ok'=>true]);
    break;

case 'delete_extra_by_filename':
    checkAuth();
    $db=getDB(); $pid=intval($_POST['product_id']??0); $file=basename($_POST['filename']??'');
    $row=$db->prepare("SELECT id FROM product_images WHERE product_id=? AND filename=? AND is_primary=0"); $row->execute([$pid,$file]);
    if ($r=$row->fetch()){@unlink(UPLOAD_DIR.$file);$db->prepare("DELETE FROM product_images WHERE id=?")->execute([$r['id']]);echo json_encode(['ok'=>true]);}
    else echo json_encode(['ok'=>false]);
    break;

case 'save_banner':
    checkAuth();
    $db=getDB(); $id=intval($_POST['id']??0);
    if (!empty($_FILES['banner_image']['name'])) {
        $fn=saveImage('banner_image','banner_'.$id);
        if ($fn){$old=$db->prepare("SELECT filename FROM banners WHERE id=?");$old->execute([$id]);if($r=$old->fetch()&&$r['filename'])@unlink(UPLOAD_DIR.$r['filename']);$db->prepare("UPDATE banners SET filename=? WHERE id=?")->execute([$fn,$id]);echo json_encode(['ok'=>true,'url'=>UPLOAD_URL.$fn]);}
        else echo json_encode(['ok'=>false,'msg'=>'Yüklenemedi']);
    } else echo json_encode(['ok'=>false,'msg'=>'Görsel yok']);
    break;

case 'delete_banner':
    checkAuth();
    $db=getDB(); $id=intval($_POST['id']??0);
    $old=$db->prepare("SELECT filename FROM banners WHERE id=?");$old->execute([$id]);
    if($r=$old->fetch()&&isset($r['filename']))@unlink(UPLOAD_DIR.$r['filename']);
    $db->prepare("UPDATE banners SET filename=NULL WHERE id=?")->execute([$id]);
    echo json_encode(['ok'=>true]);
    break;

case 'save_category':
    checkAuth();
    $db=getDB(); $id=intval($_POST['id']??0); $name=trim($_POST['name']??''); $sort=intval($_POST['sort']??0);
    $slug=strtolower(preg_replace('/[^a-zA-Z0-9]+/','-',$name));
    if(!$name){echo json_encode(['ok'=>false,'msg'=>'Ad gerekli']);break;}
    if($id>0){$db->prepare("UPDATE categories SET name=?,slug=?,sort_order=? WHERE id=?")->execute([$name,$slug,$sort,$id]);}
    else{$db->prepare("INSERT INTO categories (name,slug,sort_order) VALUES (?,?,?)")->execute([$name,$slug,$sort]);$id=$db->lastInsertId();}
    echo json_encode(['ok'=>true,'id'=>$id]);
    break;

case 'get_settings':
    checkAuth();
    $db=getDB();$s=[];
    foreach($db->query("SELECT key_name,value FROM settings")->fetchAll() as $r){$s[$r['key_name']]=$r['value'];}
    unset($s['admin_pass_hash']); // Güvenlik amacıyla şifre hash'ini silelim
    echo json_encode(['ok'=>true,'settings'=>$s]);
    break;

case 'change_admin_credentials':
    checkAuth();
    $db = getDB();
    $new_user = trim($_POST['new_user'] ?? '');
    $new_pass = $_POST['new_pass'] ?? '';
    if (strlen($new_user) < 3) {
        echo json_encode(['ok' => false, 'msg' => 'Kullanıcı adı en az 3 karakter olmalıdır.']);
        break;
    }
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO settings (key_name, value) VALUES ('admin_user', ?) ON DUPLICATE KEY UPDATE value = ?")->execute([$new_user, $new_user]);
        if (!empty($new_pass)) {
            if (strlen($new_pass) < 6) {
                throw new Exception('Şifre en az 6 karakter olmalıdır.');
            }
            $hash = hash('sha256', $new_pass);
            $db->prepare("INSERT INTO settings (key_name, value) VALUES ('admin_pass_hash', ?) ON DUPLICATE KEY UPDATE value = ?")->execute([$hash, $hash]);
        }
        $db->commit();
        echo json_encode(['ok' => true]);
    } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    break;

case 'save_settings':
    checkAuth();
    $db=getDB();
    foreach(['brand_name','brand_sub','phone','whatsapp','email','address','instagram','facebook','youtube','iban','iban_name','about'] as $f){
        if(isset($_POST[$f]))$db->prepare("INSERT INTO settings (key_name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=?")->execute([$f,$_POST[$f],$_POST[$f]]);
    }
    echo json_encode(['ok'=>true]);
    break;


case 'save_logo':
    checkAuth();
    if (!empty($_FILES['logo']['name'])) {
        $fn = saveImage('logo', 'logo');
        if ($fn) {
            $db = getDB();
            $db->prepare("INSERT INTO settings (key_name,value) VALUES ('logo',?) ON DUPLICATE KEY UPDATE value=?")->execute([$fn,$fn]);
            echo json_encode(['ok'=>true,'url'=>UPLOAD_URL.$fn]);
        } else { echo json_encode(['ok'=>false,'msg'=>'Yüklenemedi']); }
    } else { echo json_encode(['ok'=>false,'msg'=>'Dosya seçilmedi']); }
    break;


case 'delete_category':
    checkAuth();
    $db = getDB();
    $id = intval($_POST['id'] ?? 0);
    $db->prepare("DELETE FROM categories WHERE id=?")->execute([$id]);
    echo json_encode(['ok'=>true]);
    break;

case 'create_order':
    $db = getDB();
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $note = trim($_POST['note'] ?? '');
    $itemsJson = $_POST['items'] ?? '[]';
    if (!$name || !$phone || !$address) { echo json_encode(['ok'=>false,'msg'=>'Lütfen gerekli alanları doldurunuz.']); break; }
    $items = json_decode($itemsJson, true);
    if (!is_array($items) || count($items) === 0) { echo json_encode(['ok'=>false,'msg'=>'Sepetiniz boş.']); break; }
    $totalPrice = 0; $verifiedItems = [];
    foreach ($items as $item) {
        $pid = intval($item['id']); $qty = intval($item['qty']); if ($qty <= 0) continue;
        $pStmt = $db->prepare("SELECT name, code, price, stock FROM products WHERE id=?");
        $pStmt->execute([$pid]); $prod = $pStmt->fetch();
        if ($prod) {
            $itemTotal = floatval($prod['price']) * $qty;
            $totalPrice += $itemTotal;
            $verifiedItems[] = ['id' => $pid, 'name' => $prod['name'], 'code' => $prod['code'], 'price' => floatval($prod['price']), 'qty' => $qty, 'current_stock' => intval($prod['stock'])];
        }
    }
    if (count($verifiedItems) === 0) { echo json_encode(['ok'=>false,'msg'=>'Sepetteki ürünler geçerli değil.']); break; }
    $db->beginTransaction();
    try {
        $orderStmt = $db->prepare("INSERT INTO orders (customer_name, customer_phone, customer_address, customer_note, total_price, payment_method, status) VALUES (?,?,?,?,?,?,?)");
        $orderStmt->execute([$name, $phone, $address, $note, $totalPrice, 'havale', 'pending']);
        $orderId = $db->lastInsertId();
        $itemStmt = $db->prepare("INSERT INTO order_items (order_id, product_id, product_name, product_code, price, qty) VALUES (?,?,?,?,?,?)");
        $stockStmt = $db->prepare("UPDATE products SET stock=? WHERE id=?");
        foreach ($verifiedItems as $vi) {
            $itemStmt->execute([$orderId, $vi['id'], $vi['name'], $vi['code'], $vi['price'], $vi['qty']]);
            $newStock = max(0, $vi['current_stock'] - $vi['qty']);
            $stockStmt->execute([$newStock, $vi['id']]);
        }
        $db->commit();
        echo json_encode(['ok'=>true, 'order_id'=>$orderId, 'total'=>$totalPrice]);
    } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['ok'=>false, 'msg'=>'Sipariş oluşturulurken hata: '.$e->getMessage()]);
    }
    break;

case 'get_orders':
    checkAuth();
    $db = getDB();
    $orders = $db->query("SELECT * FROM orders ORDER BY id DESC")->fetchAll();
    foreach ($orders as &$o) {
        $itemsStmt = $db->prepare("SELECT * FROM order_items WHERE order_id=?");
        $itemsStmt->execute([$o['id']]);
        $o['items'] = $itemsStmt->fetchAll();
    }
    echo json_encode(['ok'=>true, 'orders'=>$orders]);
    break;

case 'update_order_status':
    checkAuth();
    $db = getDB();
    $id = intval($_POST['id'] ?? 0);
    $status = trim($_POST['status'] ?? 'pending');
    $db->prepare("UPDATE orders SET status=? WHERE id=?")->execute([$status, $id]);
    echo json_encode(['ok'=>true]);
    break;

case 'delete_order':
    checkAuth();
    $db = getDB();
    $id = intval($_POST['id'] ?? 0);
    $db->prepare("DELETE FROM orders WHERE id=?")->execute([$id]);
    $db->prepare("DELETE FROM order_items WHERE order_id=?")->execute([$id]);
    echo json_encode(['ok'=>true]);
    break;

case 'get_sales_stats':
    checkAuth();
    $db = getDB();
    $stats = $db->query("SELECT DATE(created_at) as date, COUNT(*) as count, SUM(total_price) as total FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY DATE(created_at)")->fetchAll();
    $totals = [];
    $totals['total_sales'] = floatval($db->query("SELECT SUM(total_price) FROM orders WHERE status != 'cancelled'")->fetchColumn() ?: 0);
    $totals['total_orders'] = intval($db->query("SELECT COUNT(*) FROM orders")->fetchColumn() ?: 0);
    $totals['pending_orders'] = intval($db->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn() ?: 0);
    $totals['active_products'] = intval($db->query("SELECT COUNT(*) FROM products WHERE active = 1")->fetchColumn() ?: 0);
    $totals['active_categories'] = intval($db->query("SELECT COUNT(*) FROM categories WHERE active = 1")->fetchColumn() ?: 0);
    echo json_encode(['ok'=>true, 'stats'=>$stats, 'totals'=>$totals]);
    break;

default:
    echo json_encode(['ok'=>false,'msg'=>'Geçersiz']);
}
