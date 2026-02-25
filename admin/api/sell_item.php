<?php
// admin/api/sell_item.php
header('Content-Type: application/json');
require_once '../../config/db.php';

// 1. Шукаємо товари, які є в наявності
$sql = "SELECT * FROM products WHERE total_quantity > 0";
$result = $conn->query($sql);
$products = [];

while ($row = $result->fetch_assoc()) {
    $products[] = $row;
}

if (empty($products)) {
    echo json_encode(['status' => 'error', 'message' => 'Склад порожній!']);
    exit;
}

// 2. Лотерея: Товари категорії A випадають частіше
$weighted_list = [];
foreach ($products as $p) {
    // A = 10 квитків, B = 3 квитки, C = 1 квиток
    $weight = ($p['abc_category'] == 'A') ? 10 : (($p['abc_category'] == 'B') ? 3 : 1);
    for ($i = 0; $i < $weight; $i++) {
        $weighted_list[] = $p;
    }
}
$selected = $weighted_list[array_rand($weighted_list)];

// 3. Визначаємо кількість (1-3 шт, або більше для вагових)
$qty = rand(1, 3);
if ($selected['unit'] == 'кг') $qty = rand(2, 5); 

// Не продати більше, ніж є
if ($qty > $selected['total_quantity']) $qty = $selected['total_quantity'];

// 4. Транзакція
$conn->begin_transaction();
try {
    // Записуємо продаж (sale_price беремо з картки товару)
    $stmt = $conn->prepare("INSERT INTO sales (product_id, quantity, sale_price, sale_date) VALUES (?, ?, ?, NOW())");
    $stmt->bind_param("idd", $selected['id'], $qty, $selected['price']);
    $stmt->execute();

    // Списуємо зі складу
    $new_qty = $selected['total_quantity'] - $qty;
    $conn->query("UPDATE products SET total_quantity = $new_qty WHERE id = " . $selected['id']);

    $conn->commit();

    echo json_encode([
        'status' => 'success',
        'product' => $selected['name'],
        'qty' => $qty,
        'unit' => $selected['unit'],
        'revenue' => $qty * $selected['price'],
        'time' => date('H:i:s')
    ]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>