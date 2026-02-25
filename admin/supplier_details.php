<?php
// admin/supplier_details.php
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';

if (!isset($_GET['id'])) exit("Помилка ID");
$supplier_id = intval($_GET['id']);
$message = "";

// =========================================================
// ФУНКЦІЯ ПЕРЕРАХУНКУ РЕЙТИНГІВ
// =========================================================
function recalculateRatings($conn) {
    // 1. Спочатку скидаємо всі рейтинги в 0
    $conn->query("UPDATE suppliers SET rating_spi = 0");

    // 2. Збираємо ID всіх постачальників у масив (щоб звільнити з'єднання з БД)
    $supplier_ids = [];
    $result = $conn->query("SELECT id, name FROM suppliers");
    while ($row = $result->fetch_assoc()) {
        $supplier_ids[] = $row;
    }

    // 3. Проходимо по кожному постачальнику окремо
    foreach ($supplier_ids as $supplier) {
        $sid = $supplier['id'];
        $sname = $supplier['name'];
        
        $total_score = 0;
        $products_count = 0;

        // Беремо товари цього постачальника
        $offers = $conn->query("SELECT * FROM supplier_offers WHERE supplier_id = $sid");

        while ($offer = $offers->fetch_assoc()) {
            $pid = $offer['product_id'];
            $my_price = floatval($offer['purchase_price']);
            $my_days = intval($offer['delivery_days']);

            // Шукаємо найкращі умови на ринку для цього товару
            $market_query = "SELECT MIN(purchase_price) as best_price, MIN(delivery_days) as best_days 
                             FROM supplier_offers WHERE product_id = $pid";
            $market = $conn->query($market_query)->fetch_assoc();

            $best_price = floatval($market['best_price']);
            $best_days = intval($market['best_days']);

            // --- МАТЕМАТИКА ---
            // Якщо я єдиний, то my_price == best_price, отже score = 1.0
            $price_score = ($my_price > 0) ? ($best_price / $my_price) : 0;
            $time_score = ($my_days > 0) ? ($best_days / $my_days) : 0;

            // Вага: Ціна 70%, Час 30%
            $item_score = ($price_score * 0.7) + ($time_score * 0.3);
            
            $total_score += $item_score;
            $products_count++;
        }

        if ($products_count > 0) {
            $final_rating = round($total_score / $products_count, 2);
            // Оновлюємо рейтинг у базі
            $conn->query("UPDATE suppliers SET rating_spi = $final_rating WHERE id = $sid");
        }
    }
}

// ---------------------------------------------------------
// ОБРОБКА ФОРМИ
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_offer'])) {
    $product_id = intval($_POST['product_id']);
    $price = floatval($_POST['purchase_price']);
    $days = intval($_POST['delivery_days']);
    $cost = floatval($_POST['delivery_cost']);

    $stmt = $conn->prepare("INSERT INTO supplier_offers (supplier_id, product_id, purchase_price, delivery_days, delivery_cost) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("iidid", $supplier_id, $product_id, $price, $days, $cost);
    
    if ($stmt->execute()) {
        recalculateRatings($conn);
        $message = '<div class="alert alert-success">Товар додано! Рейтинг перераховано.</div>';
    }
}

if (isset($_GET['delete_offer'])) {
    $conn->query("DELETE FROM supplier_offers WHERE id = " . intval($_GET['delete_offer']));
    recalculateRatings($conn);
    echo "<script>window.location='supplier_details.php?id=$supplier_id';</script>";
}

// ---------------------------------------------------------
// ВІДОБРАЖЕННЯ
// ---------------------------------------------------------
$supplier = $conn->query("SELECT * FROM suppliers WHERE id = $supplier_id")->fetch_assoc();
if (!$supplier) exit("Постачальника не знайдено");

$sql_offers = "SELECT so.*, p.name as product_name, p.unit FROM supplier_offers so JOIN products p ON so.product_id = p.id WHERE so.supplier_id = $supplier_id ORDER BY p.name";
$offers = $conn->query($sql_offers);
$products_list = $conn->query("SELECT id, name, unit FROM products ORDER BY name");
?>

<div class="container">
    <a href="suppliers.php" class="btn btn-outline-secondary mb-3"><i class="fa-solid fa-arrow-left"></i> Назад</a>
    <?= $message ?>

    <div class="row">
        <div class="col-md-4">
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-dark text-white">
                    <h4 class="mb-0"><?= htmlspecialchars($supplier['name']) ?></h4>
                </div>
                <div class="card-body text-center">
                    <h1 class="display-4 fw-bold 
                        <?= ($supplier['rating_spi'] >= 0.8) ? 'text-success' : 'text-warning' ?>">
                        <?= $supplier['rating_spi'] ?>
                    </h1>
                    <p class="text-muted">Динамічний рейтинг (SPI)</p>
                    
                    <div class="alert alert-light border small text-start mb-4">
                        <i class="fa-solid fa-robot"></i> Рейтинг залежить від того, наскільки ціни та умови цього постачальника кращі за конкурентів.
                    </div>

                    <div class="d-grid gap-2">
                        <a href="suppliers.php?delete=<?= $supplier_id ?>" 
                           class="btn btn-outline-danger"
                           onclick="return confirm('Видалити цього постачальника і всі його ціни?');">
                            <i class="fa-solid fa-trash"></i> Видалити партнера
                        </a>
                    </div>

                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between">
                    <h5 class="mb-0">Прайс-лист</h5>
                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addOfferModal">
                        <i class="fa-solid fa-plus"></i> Додати товар
                    </button>
                </div>
                <div class="card-body">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Товар</th><th>Ціна</th><th>Час</th><th>Дія</th></tr></thead>
                        <tbody>
                            <?php while($row = $offers->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['product_name']) ?></td>
                                    <td><?= number_format($row['purchase_price'], 2) ?> грн</td>
                                    <td><?= $row['delivery_days'] ?> дн.</td>
                                    <td><a href="supplier_details.php?id=<?= $supplier_id ?>&delete_offer=<?= $row['id'] ?>" class="text-danger" onclick="return confirm('Видалити ціну?')"><i class="fa-solid fa-times"></i></a></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addOfferModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Додати позицію</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="add_offer" value="1">
                    <div class="mb-3">
                        <label>Товар</label>
                        <select name="product_id" class="form-select" required>
                            <?php $products_list->data_seek(0); while($p = $products_list->fetch_assoc()): ?>
                                <option value="<?= $p['id'] ?>"><?= $p['name'] ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3"><label>Ціна (грн)</label><input type="number" step="0.01" name="purchase_price" class="form-control" required></div>
                        <div class="col-6 mb-3"><label>Днів</label><input type="number" name="delivery_days" class="form-control" required value="1"></div>
                    </div>
                    <div class="mb-3"><label>Доставка (грн)</label><input type="number" step="0.01" name="delivery_cost" class="form-control" value="0"></div>
                </div>
                <div class="modal-footer"><button type="submit" class="btn btn-primary">Зберегти</button></div>
            </form>
        </div>
    </div>
</div>
<?php require_once '../includes/footer.php'; ?>