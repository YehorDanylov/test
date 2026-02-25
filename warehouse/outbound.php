<?php
$page_title = "Списання / Продаж товару";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';

// Перевірка прав
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'warehouse' && $_SESSION['role'] !== 'admin')) {
    header("Location: ../index.php");
    exit;
}

$message = "";
$expiry_report = ""; // Повідомлення про автоматичні списання

// ---------------------------------------------------------
// 1. АВТОМАТИЧНЕ СПИСАННЯ ПРОСТРОЧКИ (Auto-Expiry Check)
// ---------------------------------------------------------
// Знаходимо партії, де дата менша за сьогоднішню і є залишок
$sql_expired = "
    SELECT b.*, p.name as product_name 
    FROM batches b 
    JOIN products p ON b.product_id = p.id 
    WHERE b.expiry_date < CURDATE() AND b.quantity > 0
";
$expired_batches = $conn->query($sql_expired);

if ($expired_batches->num_rows > 0) {
    $conn->begin_transaction();
    $expired_count = 0;
    try {
        while ($batch = $expired_batches->fetch_assoc()) {
            $qty = $batch['quantity'];
            $p_id = $batch['product_id'];
            $b_id = $batch['id'];

            // 1. Віднімаємо від загального залишку товару
            $conn->query("UPDATE products SET total_quantity = total_quantity - $qty WHERE id = $p_id");

            // 2. Обнуляємо партію
            $conn->query("UPDATE batches SET quantity = 0 WHERE id = $b_id");

            // 3. Записуємо в історію продажів з поміткою (якщо є колонка note)
            // Перевіряємо, чи існує колонка 'note' в базі (щоб код не ламався, якщо ви не оновили БД)
            $check_col = $conn->query("SHOW COLUMNS FROM sales LIKE 'note'");
            if ($check_col->num_rows > 0) {
                $note = "AUTO-EXPIRY: Партія #$b_id (від {$batch['expiry_date']})";
                $stmt = $conn->prepare("INSERT INTO sales (product_id, quantity, note) VALUES (?, ?, ?)");
                $stmt->bind_param("iis", $p_id, $qty, $note);
            } else {
                // Старий варіант без нотаток
                $stmt = $conn->prepare("INSERT INTO sales (product_id, quantity) VALUES (?, ?)");
                $stmt->bind_param("ii", $p_id, $qty);
            }
            $stmt->execute();
            
            $expired_count++;
            $expiry_report .= "<li>{$batch['product_name']}: списано <strong>$qty</strong> шт. (Термін вийшов {$batch['expiry_date']})</li>";
        }
        $conn->commit();
        $message .= '<div class="alert alert-warning border-warning shadow-sm">
                        <h5 class="alert-heading"><i class="fa-solid fa-trash-can"></i> Автоматичне списання прострочки!</h5>
                        <p>Система виявила товари, термін яких вийшов. Вони були списані з балансу:</p>
                        <ul class="mb-0">' . $expiry_report . '</ul>
                     </div>';
    } catch (Exception $e) {
        $conn->rollback();
        $message .= '<div class="alert alert-danger">Помилка авто-списання: ' . $e->getMessage() . '</div>';
    }
}

// ---------------------------------------------------------
// 2. РУЧНИЙ ПРОДАЖ (АЛГОРИТМ FEFO)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sell_stock'])) {
    $product_id = intval($_POST['product_id']);
    $qty_needed = intval($_POST['quantity']);

    if ($qty_needed > 0) {
        $conn->begin_transaction();
        try {
            // Перевіряємо наявність
            $stmt = $conn->prepare("SELECT name, total_quantity FROM products WHERE id = ?");
            $stmt->bind_param("i", $product_id);
            $stmt->execute();
            $product = $stmt->get_result()->fetch_assoc();

            if ($product['total_quantity'] < $qty_needed) {
                throw new Exception("Недостатньо товару! На залишку: " . $product['total_quantity']);
            }

            // FEFO: Спочатку найстаріші
            $sql_batches = "SELECT * FROM batches WHERE product_id = ? AND quantity > 0 ORDER BY expiry_date ASC";
            $stmt_batches = $conn->prepare($sql_batches);
            $stmt_batches->bind_param("i", $product_id);
            $stmt_batches->execute();
            $batches = $stmt_batches->get_result();

            $qty_left_to_pick = $qty_needed;

            while ($row = $batches->fetch_assoc()) {
                if ($qty_left_to_pick <= 0) break;

                $batch_id = $row['id'];
                $batch_qty = $row['quantity'];

                if ($batch_qty <= $qty_left_to_pick) {
                    $take = $batch_qty;
                    $conn->query("UPDATE batches SET quantity = 0 WHERE id = $batch_id");
                } else {
                    $take = $qty_left_to_pick;
                    $conn->query("UPDATE batches SET quantity = quantity - $take WHERE id = $batch_id");
                }
                $qty_left_to_pick -= $take;
            }

            // Оновлюємо товар
            $conn->query("UPDATE products SET total_quantity = total_quantity - $qty_needed WHERE id = $product_id");

            // Записуємо продаж
            $check_col = $conn->query("SHOW COLUMNS FROM sales LIKE 'note'");
            if ($check_col->num_rows > 0) {
                $note = "Продаж";
                $stmt_sales = $conn->prepare("INSERT INTO sales (product_id, quantity, note) VALUES (?, ?, ?)");
                $stmt_sales->bind_param("iis", $product_id, $qty_needed, $note);
            } else {
                $stmt_sales = $conn->prepare("INSERT INTO sales (product_id, quantity) VALUES (?, ?)");
                $stmt_sales->bind_param("ii", $product_id, $qty_needed);
            }
            $stmt_sales->execute();

            $conn->commit();
            $message = '<div class="alert alert-success">Товар успішно продано (FEFO)!</div>';

        } catch (Exception $e) {
            $conn->rollback();
            $message = '<div class="alert alert-danger">Помилка: ' . $e->getMessage() . '</div>';
        }
    }
}

// Завантажуємо список товарів
$products = $conn->query("SELECT id, name, unit, total_quantity FROM products WHERE total_quantity > 0 ORDER BY name");
?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-9">
            <h2 class="mb-4 text-danger"><i class="fa-solid fa-cart-arrow-down"></i> Видаткова накладна</h2>
            
            <?= $message ?>

            <div class="card shadow border-danger mb-5">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">Оформлення продажу</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="sell_stock" value="1">
                        <div class="row">
                            <div class="col-md-8 mb-3">
                                <label class="form-label">Оберіть товар</label>
                                <select name="product_id" class="form-select" required>
                                    <option value="" selected disabled>Що списуємо?</option>
                                    <?php while($p = $products->fetch_assoc()): ?>
                                        <option value="<?= $p['id'] ?>">
                                            <?= $p['name'] ?> (Є: <?= $p['total_quantity'] ?> <?= $p['unit'] ?>)
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <div class="form-text">Працює алгоритм FEFO (First Expired First Out).</div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Кількість</label>
                                <input type="number" name="quantity" class="form-control" required min="1">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-danger w-100">
                            <i class="fa-solid fa-check"></i> Провести списання
                        </button>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-light">
                    <h5 class="mb-0"><i class="fa-solid fa-clock-rotate-left"></i> Історія руху товарів (Продажі та Списання)</h5>
                </div>
                <div class="card-body">
                    <?php
                    // Оновлений запит для відображення
                    // Якщо колонки 'note' немає, просто не вибираємо її
                    $has_note = $conn->query("SHOW COLUMNS FROM sales LIKE 'note'")->num_rows > 0;
                    $query = $has_note 
                        ? "SELECT s.*, p.name FROM sales s JOIN products p ON s.product_id = p.id ORDER BY s.sale_date DESC LIMIT 10"
                        : "SELECT s.*, p.name, '' as note FROM sales s JOIN products p ON s.product_id = p.id ORDER BY s.sale_date DESC LIMIT 10";
                    
                    $history = $conn->query($query);
                    ?>
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Дата</th>
                                <th>Товар</th>
                                <th>Операція / Кількість</th>
                                <th>Примітка</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($history->num_rows > 0): ?>
                                <?php while($h = $history->fetch_assoc()): ?>
                                    <?php 
                                        // Визначаємо стиль рядка
                                        // Якщо в примітці є слово "EXPIRY" або "AUTO", підсвічуємо червоним
                                        $is_expired = (strpos($h['note'] ?? '', 'EXPIRY') !== false);
                                        $row_class = $is_expired ? "table-warning" : "";
                                        $icon = $is_expired ? '<i class="fa-solid fa-trash-can text-danger"></i>' : '<i class="fa-solid fa-cart-shopping text-success"></i>';
                                    ?>
                                    <tr class="<?= $row_class ?>">
                                        <td><?= date('d.m H:i', strtotime($h['sale_date'])) ?></td>
                                        <td class="fw-bold"><?= htmlspecialchars($h['name']) ?></td>
                                        <td>
                                            <?= $icon ?> 
                                            <span class="<?= $is_expired ? 'text-danger fw-bold' : '' ?>">
                                                -<?= $h['quantity'] ?>
                                            </span>
                                        </td>
                                        <td class="small text-muted">
                                            <?= htmlspecialchars($h['note'] ?? 'Продаж') ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="4" class="text-center text-muted">Історія порожня.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>