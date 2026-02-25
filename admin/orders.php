<?php
$page_title = "Розумні закупівлі (Бюджет + Логістика)";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$message = "";

// =========================================================
// 1. ОБРОБКА ДІЙ (СТВОРЕННЯ ЗАМОВЛЕННЯ)
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_order'])) {
    $product_id = intval($_POST['product_id']);
    $supplier_id = intval($_POST['supplier_id']);
    $qty = intval($_POST['quantity']);

    // 1. Отримуємо АКТУАЛЬНУ ціну та вартість доставки з прайсу
    // Це важливо, щоб зафіксувати вартість на момент замовлення
    $sql_offer = "SELECT purchase_price, delivery_cost FROM supplier_offers 
                  WHERE product_id = ? AND supplier_id = ? LIMIT 1";
    $stmt_offer = $conn->prepare($sql_offer);
    $stmt_offer->bind_param("ii", $product_id, $supplier_id);
    $stmt_offer->execute();
    $offer = $stmt_offer->get_result()->fetch_assoc();

    if ($offer) {
        $price = $offer['purchase_price'];
        $delivery = $offer['delivery_cost'];

        // 2. Записуємо замовлення з фіксацією всіх витрат
        $stmt = $conn->prepare("INSERT INTO orders (product_id, supplier_id, quantity, price_per_unit, delivery_cost, status) VALUES (?, ?, ?, ?, ?, 'new')");
        $stmt->bind_param("iiidd", $product_id, $supplier_id, $qty, $price, $delivery);
        
        if ($stmt->execute()) {
            $message = '<div class="alert alert-success">Заявку створено! Витрати (Товар + Доставка) зафіксовано.</div>';
        } else {
            $message = '<div class="alert alert-danger">Помилка БД: ' . $conn->error . '</div>';
        }
    } else {
        $message = '<div class="alert alert-danger">Помилка: Пропозицію постачальника не знайдено!</div>';
    }
}

// Дії зі статусами (Затвердити / Видалити)
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $action = $_GET['action'];
    if ($action == 'approve') {
        $conn->query("UPDATE orders SET status = 'approved' WHERE id = $id");
        $message = '<div class="alert alert-success">Заявку затверджено!</div>';
    } elseif ($action == 'delete') {
        $conn->query("DELETE FROM orders WHERE id = $id");
        $message = '<div class="alert alert-warning">Заявку видалено.</div>';
    }
}

// =========================================================
// 2. ФІНАНСОВИЙ АНАЛІЗ (З УРАХУВАННЯМ ДОСТАВКИ)
// =========================================================

// А. Бюджет на місяць
$budget_row = $conn->query("SELECT setting_value FROM financial_settings WHERE setting_key = 'monthly_budget'")->fetch_assoc();
$monthly_budget = $budget_row ? floatval($budget_row['setting_value']) : 0;

// Б. Витрачено в цьому місяці
// Формула: (Кількість * Ціна) + Вартість Доставки
$current_month_start = date('Y-m-01 00:00:00');
$current_month_end = date('Y-m-t 23:59:59');

$sql_spent = "
    SELECT SUM((quantity * price_per_unit) + delivery_cost) as spent
    FROM orders 
    WHERE status IN ('approved', 'received') 
    AND created_at BETWEEN '$current_month_start' AND '$current_month_end'
";
$spent = $conn->query($sql_spent)->fetch_assoc()['spent'] ?? 0;
$available_funds = $monthly_budget - $spent;


// =========================================================
// 3. АНАЛІЗ ПОТРЕБ ТА РОЗПОДІЛ БЮДЖЕТУ
// =========================================================
$sql_products = "
    SELECT p.*,
           (SELECT COALESCE(SUM(quantity), 0) FROM sales WHERE product_id = p.id AND sale_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as sold_30,
           (SELECT MIN(delivery_days) FROM supplier_offers WHERE product_id = p.id) as min_lead_time
    FROM products p
";
$all_products = $conn->query($sql_products);

$purchase_list = [];

while ($item = $all_products->fetch_assoc()) {
    // 1. Перевірка: чи вже замовлено?
    $check = $conn->query("SELECT id FROM orders WHERE product_id = {$item['id']} AND status IN ('new', 'approved')");
    if ($check->num_rows > 0) continue;

    // 2. JIT Аналіз
    $advice = getReorderAdvice($item['total_quantity'], $item['min_stock'], $item['sold_30'], $item['min_lead_time']);

    if ($advice['is_critical']) {
        // 3. Розрахунок потреби
        $needed_qty = $item['max_stock'] - $item['total_quantity'];
        if ($needed_qty <= 0) $needed_qty = $item['min_stock'];

        // 4. Вибір стратегії (Економія vs Швидкість)
        // Враховуємо повну вартість: (Ціна * К-сть) + Доставка
        $order_clause = "total_cost_proj ASC"; // За замовчуванням - дешевше
        
        // Якщо це критична ситуація -> шукаємо швидше
        if (strpos($advice['badge_color'], 'warning') !== false || $item['total_quantity'] == 0) {
            $order_clause = "so.delivery_days ASC"; 
        }

        $sql_offer = "
            SELECT so.*, s.name as supplier_name, 
            ((so.purchase_price * $needed_qty) + so.delivery_cost) as total_cost_proj
            FROM supplier_offers so 
            JOIN suppliers s ON so.supplier_id = s.id 
            WHERE so.product_id = {$item['id']} 
            ORDER BY $order_clause 
            LIMIT 1
        ";
        $offer = $conn->query($sql_offer)->fetch_assoc();

        if ($offer) {
            $item['proposal'] = $offer;
            $item['needed_qty'] = $needed_qty;
            $item['smart_reason'] = $advice['reason'];
            $item['badge'] = $advice['badge_color'];
            
            // 5. Scoring (Бали пріоритетності)
            $score = 0;
            if ($item['abc_category'] == 'A') $score += 300;
            elseif ($item['abc_category'] == 'B') $score += 200;
            else $score += 100;

            if ($item['total_quantity'] == 0) $score += 500; // Stockout - найвищий пріоритет
            if (strpos($advice['badge_color'], 'warning') !== false) $score += 100;

            $item['priority_score'] = $score;
            $purchase_list[] = $item;
        }
    }
}

// 6. Сортування за важливістю
usort($purchase_list, function($a, $b) {
    return $b['priority_score'] <=> $a['priority_score'];
});

// 7. Розподіл по гаманцю
$affordable_items = [];
$deferred_items = [];
$running_balance = $available_funds;

foreach ($purchase_list as $item) {
    $cost = $item['proposal']['total_cost_proj'];
    
    // Якщо є гроші АБО це критично важливий товар (A + 0 на складі), який "мусимо" купити
    // (Але тут зробимо сувору перевірку для демонстрації)
    if ($running_balance >= $cost) {
        $affordable_items[] = $item;
        $running_balance -= $cost;
    } else {
        $deferred_items[] = $item;
    }
}
?>

<div class="container">
    <h2><i class="fa-solid fa-file-invoice-dollar"></i> Центр закупівель</h2>
    
    <div class="card bg-light border-primary mb-4 shadow-sm">
        <div class="card-body d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-0 text-primary">Доступно: <?= number_format($available_funds, 0, ' ', ' ') ?> ₴</h4>
                <small class="text-muted">
                    Бюджет: <?= number_format($monthly_budget, 0, ' ', ' ') ?> | 
                    Вже витрачено: <?= number_format($spent, 0, ' ', ' ') ?> 
                </small>
            </div>
            <?php if($available_funds < 0): ?>
                <span class="badge bg-danger fs-5">ПЕРЕВИТРАТА!</span>
            <?php endif; ?>
        </div>
    </div>
    
    <?= $message ?>

    <h5 class="text-success"><i class="fa-solid fa-cart-shopping"></i> Купуємо зараз (В межах бюджету)</h5>
    <div class="table-responsive mb-5">
        <table class="table table-hover align-middle shadow-sm">
            <thead class="table-success">
                <tr>
                    <th>Пріоритет</th>
                    <th>Товар</th>
                    <th>Причина</th>
                    <th>Постачальник</th>
                    <th>Фінанси</th>
                    <th>Дія</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($affordable_items as $item): ?>
                    <tr>
                        <td class="text-center"><span class="badge bg-dark"><?= $item['priority_score'] ?></span></td>
                        <td class="fw-bold">
                            <?= $item['name'] ?> 
                            <span class="badge bg-secondary rounded-pill" style="font-size: 0.7em;">Class <?= $item['abc_category'] ?></span>
                        </td>
                        <td><small><?= $item['smart_reason'] ?></small></td>
                        <td>
                            <?= $item['proposal']['supplier_name'] ?> 
                            <br><small class="text-muted"><i class="fa-solid fa-truck"></i> <?= $item['proposal']['delivery_days'] ?> дн.</small>
                        </td>
                        <td>
                            <div class="fw-bold text-success"><?= number_format($item['proposal']['total_cost_proj'], 0, ' ', ' ') ?> ₴</div>
                            <small class="text-muted" style="font-size: 0.75em;">
                                (<?= $item['needed_qty'] ?> шт × <?= $item['proposal']['purchase_price'] ?>) + 
                                <span class="text-danger">Дост: <?= $item['proposal']['delivery_cost'] ?></span>
                            </small>
                        </td>
                        <td>
                            <form method="POST">
                                <input type="hidden" name="create_order" value="1">
                                <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                <input type="hidden" name="supplier_id" value="<?= $item['proposal']['supplier_id'] ?>">
                                <input type="hidden" name="quantity" value="<?= $item['needed_qty'] ?>">
                                <button type="submit" class="btn btn-sm btn-success">Купити</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if(empty($affordable_items)): ?><tr><td colspan="6" class="text-center text-muted">Список порожній.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if(!empty($deferred_items)): ?>
    <h5 class="text-secondary"><i class="fa-solid fa-piggy-bank"></i> Відкладений попит (Бракує коштів)</h5>
    <div class="table-responsive mb-4">
        <table class="table table-hover align-middle border-start border-4 border-warning bg-light">
            <thead class="table-light">
                <tr>
                    <th>Пріоритет</th>
                    <th>Товар</th>
                    <th>Причина</th>
                    <th>Вартість</th>
                    <th>Дія</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($deferred_items as $item): ?>
                    <tr class="text-muted">
                        <td class="text-center"><span class="badge bg-secondary"><?= $item['priority_score'] ?></span></td>
                        <td><?= $item['name'] ?></td>
                        <td><small><?= $item['smart_reason'] ?></small></td>
                        <td class="fw-bold"><?= number_format($item['proposal']['total_cost_proj'], 0, ' ', ' ') ?> ₴</td>
                        <td>
                            <form method="POST">
                                <input type="hidden" name="create_order" value="1">
                                <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                <input type="hidden" name="supplier_id" value="<?= $item['proposal']['supplier_id'] ?>">
                                <input type="hidden" name="quantity" value="<?= $item['needed_qty'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Це перевищить бюджет! Продовжити?')">
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="card shadow-sm mt-5">
        <div class="card-header bg-light">
            <h5 class="mb-0">Активні заявки</h5>
        </div>
        <div class="card-body">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Товар</th>
                        <th>Постачальник</th>
                        <th>Сума</th>
                        <th>Статус</th>
                        <th>Дії</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $result_orders = $conn->query("
                        SELECT o.*, p.name as prod_name, p.unit, s.name as supp_name 
                        FROM orders o 
                        JOIN products p ON o.product_id = p.id 
                        JOIN suppliers s ON o.supplier_id = s.id 
                        ORDER BY o.created_at DESC LIMIT 10
                    ");
                    ?>
                    <?php while($row = $result_orders->fetch_assoc()): ?>
                        <?php 
                            // Рахуємо суму для відображення
                            $total_row = ($row['quantity'] * $row['price_per_unit']) + $row['delivery_cost'];
                        ?>
                        <tr>
                            <td>#<?= $row['id'] ?></td>
                            <td><?= htmlspecialchars($row['prod_name']) ?></td>
                            <td><?= htmlspecialchars($row['supp_name']) ?></td>
                            <td><?= number_format($total_row, 0, ' ', ' ') ?> ₴</td>
                            <td>
                                <?php if($row['status'] == 'new'): ?>
                                    <span class="badge bg-warning text-dark">Новий</span>
                                <?php elseif($row['status'] == 'approved'): ?>
                                    <span class="badge bg-primary">Затверджено</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Отримано</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($row['status'] == 'new'): ?>
                                    <a href="orders.php?action=approve&id=<?= $row['id'] ?>" class="text-success me-2"><i class="fa-solid fa-check"></i></a>
                                    <a href="orders.php?action=delete&id=<?= $row['id'] ?>" class="text-danger" onclick="return confirm('Видалити?')"><i class="fa-solid fa-trash"></i></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>