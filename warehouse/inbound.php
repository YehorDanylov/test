<?php
$page_title = "Прийом товару на склад";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';

// Перевірка прав
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'warehouse' && $_SESSION['role'] !== 'admin')) {
    header("Location: ../index.php");
    exit;
}

$message = "";

// ---------------------------------------------------------
// ОБРОБКА ФОРМИ (Прийом товару)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['receive_stock'])) {
    $product_id = intval($_POST['product_id']);
    $supplier_id = intval($_POST['supplier_id']);
    $quantity = intval($_POST['quantity']);
    $expiry_date = $_POST['expiry_date'];
    
    // Якщо це прийом по конкретній заявці
    $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;

    if ($quantity > 0 && !empty($expiry_date)) {
        $conn->begin_transaction();
        try {
            // 1. Додаємо в Batches
            $stmt1 = $conn->prepare("INSERT INTO batches (product_id, supplier_id, initial_quantity, quantity, expiry_date) VALUES (?, ?, ?, ?, ?)");
            $stmt1->bind_param("iisss", $product_id, $supplier_id, $quantity, $quantity, $expiry_date);
            $stmt1->execute();

            // 2. Оновлюємо Products
            $stmt2 = $conn->prepare("UPDATE products SET total_quantity = total_quantity + ? WHERE id = ?");
            $stmt2->bind_param("ii", $quantity, $product_id);
            $stmt2->execute();

            // 3. ЯКЩО ЦЕ БУЛО ЗАМОВЛЕННЯ -> Закриваємо його (Status = received)
            if ($order_id > 0) {
                $conn->query("UPDATE orders SET status = 'received' WHERE id = $order_id");
            }

            $conn->commit();
            $message = '<div class="alert alert-success">Товар прийнято на склад! ' . ($order_id > 0 ? 'Заявку закрито.' : '') . '</div>';
        } catch (Exception $e) {
            $conn->rollback();
            $message = '<div class="alert alert-danger">Помилка: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-warning">Введіть коректну дату та кількість.</div>';
    }
}

// ---------------------------------------------------------
// ОТРИМАННЯ ОЧІКУВАНИХ ПОСТАВОК (Approved Orders)
// ---------------------------------------------------------
// Ми з'єднуємо orders з supplier_offers, щоб дізнатися термін доставки (delivery_days)
// Логіка дати: created_at + delivery_days = Дата прибуття
$sql_expected = "
    SELECT o.*, 
           p.name as prod_name, p.unit, 
           s.name as supp_name,
           so.delivery_days
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN suppliers s ON o.supplier_id = s.id
    LEFT JOIN supplier_offers so ON (o.product_id = so.product_id AND o.supplier_id = so.supplier_id)
    WHERE o.status = 'approved'
    ORDER BY o.created_at ASC
";
$expected_orders = $conn->query($sql_expected);

// Списки для ручного вводу (якщо приїхало без заявки)
$products = $conn->query("SELECT id, name, unit FROM products ORDER BY name");
$suppliers = $conn->query("SELECT id, name FROM suppliers ORDER BY name");
?>

<div class="container">
    <?= $message ?>

    <div class="card shadow mb-5 border-primary">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fa-solid fa-truck-fast"></i> Очікувані поставки (Погоджені адміном)</h5>
            <span class="badge bg-white text-primary"><?= $expected_orders->num_rows ?> шт.</span>
        </div>
        <div class="card-body">
            <?php if ($expected_orders->num_rows > 0): ?>
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>ID Заявки</th>
                            <th>Товар</th>
                            <th>Постачальник</th>
                            <th>Очікується</th>
                            <th>Статус доставки</th>
                            <th>Дія</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($ord = $expected_orders->fetch_assoc()): ?>
                            <?php
                                // Розрахунок днів до прибуття
                                $days_delivery = $ord['delivery_days'] ?? 1; // Якщо немає в прайсі, ставимо 1 день
                                $date_created = new DateTime($ord['created_at']);
                                $date_arrival = clone $date_created;
                                $date_arrival->modify("+$days_delivery days");
                                
                                $now = new DateTime();
                                $interval = $now->diff($date_arrival); // Різниця між зараз і прибуттям
                                $days_diff = (int)$interval->format('%r%a'); // %r дає знак мінус, якщо дата пройшла

                                // Візуалізація статусу
                                if ($days_diff < 0) {
                                    $status_badge = '<span class="badge bg-danger">Запізнення на ' . abs($days_diff) . ' дн.</span>';
                                } elseif ($days_diff == 0) {
                                    $status_badge = '<span class="badge bg-success">Має бути сьогодні</span>';
                                } else {
                                    $status_badge = '<span class="badge bg-info text-dark">Через ' . $days_diff . ' дн.</span>';
                                }
                            ?>
                            <tr>
                                <td>#<?= $ord['id'] ?></td>
                                <td class="fw-bold"><?= htmlspecialchars($ord['prod_name']) ?></td>
                                <td><?= htmlspecialchars($ord['supp_name']) ?></td>
                                <td><?= $ord['quantity'] ?> <?= $ord['unit'] ?></td>
                                <td>
                                    <?= $status_badge ?> <br>
                                    <small class="text-muted">Замовлено: <?= $date_created->format('d.m') ?></small>
                                </td>
                                <td>
                                    <button class="btn btn-success btn-sm" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#receiveOrderModal"
                                            onclick="fillReceiveModal(
                                                '<?= $ord['id'] ?>', 
                                                '<?= $ord['product_id'] ?>', 
                                                '<?= $ord['supplier_id'] ?>', 
                                                '<?= $ord['quantity'] ?>', 
                                                '<?= htmlspecialchars($ord['prod_name']) ?>'
                                            )">
                                        <i class="fa-solid fa-dolly"></i> Прийняти
                                    </button>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="text-center text-muted py-3">
                    <i class="fa-solid fa-clipboard-check fa-2x mb-2"></i><br>
                    Немає очікуваних заявок. Склад порожній.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card shadow collapsed-card">
        <div class="card-header bg-secondary text-white" data-bs-toggle="collapse" href="#manualForm" role="button" aria-expanded="false">
            <h6 class="mb-0"><i class="fa-solid fa-hand-holding-box"></i> Ручне оприбуткування (Позапланове) <i class="fa-solid fa-chevron-down float-end"></i></h6>
        </div>
        <div class="collapse" id="manualForm">
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="receive_stock" value="1">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label>Товар</label>
                            <select name="product_id" class="form-select">
                                <?php while($p = $products->fetch_assoc()): ?>
                                    <option value="<?= $p['id'] ?>"><?= $p['name'] ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Постачальник</label>
                            <select name="supplier_id" class="form-select">
                                <?php while($s = $suppliers->fetch_assoc()): ?>
                                    <option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label>Кількість</label>
                            <input type="number" name="quantity" class="form-control" placeholder="0">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label>Термін до</label>
                            <input type="date" name="expiry_date" class="form-control">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-secondary w-100">Додати на залишок</button>
                </form>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <h4><i class="fa-solid fa-clock-rotate-left"></i> Історія надходжень</h4>
        <?php
        $last_batches = $conn->query("
            SELECT b.*, p.name as prod_name, s.name as supp_name 
            FROM batches b
            JOIN products p ON b.product_id = p.id
            LEFT JOIN suppliers s ON b.supplier_id = s.id
            ORDER BY b.created_at DESC LIMIT 5
        ");
        ?>
        <table class="table table-sm table-bordered mt-2">
            <thead class="table-light"><tr><th>Товар</th><th>К-сть</th><th>Постачальник</th><th>Придатний до</th></tr></thead>
            <tbody>
                <?php while($batch = $last_batches->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($batch['prod_name']) ?></td>
                        <td class="fw-bold text-success">+<?= $batch['quantity'] ?></td>
                        <td><?= htmlspecialchars($batch['supp_name']) ?></td>
                        <td><?= $batch['expiry_date'] ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="receiveOrderModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title">Прийом товару по заявці</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="receive_stock" value="1">
                    <input type="hidden" name="order_id" id="modal_order_id">
                    <input type="hidden" name="product_id" id="modal_product_id">
                    <input type="hidden" name="supplier_id" id="modal_supplier_id">

                    <div class="mb-3">
                        <label class="form-label">Товар</label>
                        <input type="text" class="form-control" id="modal_product_name" readonly disabled>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Кількість (за фактом)</label>
                            <input type="number" name="quantity" id="modal_quantity" class="form-control fw-bold" required>
                            <div class="form-text">Можна змінити, якщо приїхало менше.</div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label text-danger">Термін придатності *</label>
                            <input type="date" name="expiry_date" class="form-control border-danger" required>
                            <div class="form-text">Подивіться на упаковці!</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Скасувати</button>
                    <button type="submit" class="btn btn-success">Підтвердити прийом</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function fillReceiveModal(orderId, prodId, suppId, qty, prodName) {
    document.getElementById('modal_order_id').value = orderId;
    document.getElementById('modal_product_id').value = prodId;
    document.getElementById('modal_supplier_id').value = suppId;
    document.getElementById('modal_quantity').value = qty;
    document.getElementById('modal_product_name').value = prodName;
}
</script>

<?php require_once '../includes/footer.php'; ?>