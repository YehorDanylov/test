<?php
$page_title = "Панель керування";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

// =========================================================
// 1. ЛОГІКА БЮДЖЕТУВАННЯ
// =========================================================

// А. Збереження бюджету
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_budget'])) {
    $new_budget = floatval($_POST['monthly_budget']);
    $stmt = $conn->prepare("INSERT INTO financial_settings (setting_key, setting_value) VALUES ('monthly_budget', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("dd", $new_budget, $new_budget);
    $stmt->execute();
}

// Б. Отримання поточного бюджету
$budget_query = $conn->query("SELECT setting_value FROM financial_settings WHERE setting_key = 'monthly_budget'");
$monthly_budget = ($budget_query->num_rows > 0) ? floatval($budget_query->fetch_assoc()['setting_value']) : 0;

// В. Розрахунок ВИТРАТ за поточний місяць
// Використовуємо нову колонку price_per_unit з таблиці orders для точності
$current_month_start = date('Y-m-01');
$current_month_end = date('Y-m-t');

$sql_spent = "
    SELECT SUM(quantity * price_per_unit) as spent
    FROM orders
    WHERE status IN ('approved', 'received')
    AND created_at BETWEEN '$current_month_start 00:00:00' AND '$current_month_end 23:59:59'
";
$spent_this_month = $conn->query($sql_spent)->fetch_assoc()['spent'] ?? 0;

// Г. Фінальні цифри
$budget_left = $monthly_budget - $spent_this_month;
$budget_percent = ($monthly_budget > 0) ? ($spent_this_month / $monthly_budget) * 100 : 0;


// =========================================================
// 2. ІНШІ KPI (Статистика)
// =========================================================

// 1. Дефіцит
$sql_low = "SELECT COUNT(*) as count FROM products WHERE total_quantity <= min_stock";
$low_stock_count = $conn->query($sql_low)->fetch_assoc()['count'];

// 2. Активні замовлення
$sql_orders = "SELECT COUNT(*) as count FROM orders WHERE status IN ('new', 'approved')";
$active_orders = $conn->query($sql_orders)->fetch_assoc()['count'];

// 3. Топ постачальник
$sql_best_supplier = "SELECT name, rating_spi FROM suppliers ORDER BY rating_spi DESC LIMIT 1";
$best_supplier = $conn->query($sql_best_supplier)->fetch_assoc();

// 4. ДАНІ ДЛЯ ГРАФІКА (Продажі за 7 днів)
// ТЕПЕР ВИКОРИСТОВУЄМО ВАШУ НОВУ КОЛОНКУ sale_price З ТАБЛИЦІ sales!
$sales_data = [];
$sales_labels = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $sales_labels[] = date('d.m', strtotime($date));
    
    // Беремо точну ціну продажу з історії (sale_price), а не поточну ціну товару
    $sql_day = "SELECT SUM(quantity * sale_price) as revenue 
                FROM sales 
                WHERE DATE(sale_date) = '$date'";
    
    $revenue = $conn->query($sql_day)->fetch_assoc()['revenue'] ?? 0;
    $sales_data[] = $revenue;
}
?>

<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4 p-3 bg-white rounded shadow-sm">
        <div>
            <h2 class="mb-0"><i class="fa-solid fa-gauge-high"></i> Огляд системи</h2>
            <small class="text-muted">Останнє оновлення: <?= date('H:i') ?></small>
        </div>
        
        <form method="POST" class="d-flex align-items-center gap-2">
            <label class="fw-bold text-nowrap mb-0">Бюджет на місяць:</label>
            <div class="input-group">
                <input type="number" name="monthly_budget" value="<?= $monthly_budget ?>" class="form-control" style="width: 130px;" step="0.01" placeholder="0.00">
                <button type="submit" name="update_budget" class="btn btn-primary"><i class="fa-solid fa-save"></i></button>
            </div>
        </form>
    </div>

    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-white bg-primary shadow h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div style="width: 100%;">
                            <h6 class="card-title text-uppercase mb-0">Залишок Бюджету</h6>
                            <h3 class="fw-bold my-2"><?= number_format($budget_left, 0, ' ', ' ') ?> ₴</h3>
                            <div class="d-flex justify-content-between small text-white-50 mt-1">
                                <span>Витрачено: <?= number_format($spent_this_month, 0, ' ', ' ') ?></span>
                                <span>Ліміт: <?= number_format($monthly_budget, 0, ' ', ' ') ?></span>
                            </div>
                            <div class="progress mt-2" style="height: 6px; background-color: rgba(255,255,255,0.3);">
                                <div class="progress-bar bg-warning" role="progressbar" style="width: <?= min($budget_percent, 100) ?>%"></div>
                            </div>
                        </div>
                        <i class="fa-solid fa-wallet fa-2x opacity-50 ms-2"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card text-white <?= ($low_stock_count > 0) ? 'bg-danger' : 'bg-success' ?> shadow h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title text-uppercase mb-0">Дефіцит</h6>
                            <h3 class="fw-bold my-2"><?= $low_stock_count ?> поз.</h3>
                            <?php if($low_stock_count > 0): ?>
                                <a href="orders.php" class="text-white small text-decoration-underline">Створити замовлення -></a>
                            <?php else: ?>
                                <small class="text-white-50">Все в нормі</small>
                            <?php endif; ?>
                        </div>
                        <i class="fa-solid fa-triangle-exclamation fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card text-dark bg-warning shadow h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title text-uppercase mb-0">В дорозі</h6>
                            <h3 class="fw-bold my-2"><?= $active_orders ?> заяв.</h3>
                            <a href="orders.php" class="text-dark small">Переглянути статус</a>
                        </div>
                        <i class="fa-solid fa-truck-fast fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card text-white bg-info shadow h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title text-uppercase mb-0">Топ Постачальник</h6>
                            <?php if($best_supplier): ?>
                                <h4 class="fw-bold my-2"><?= mb_strimwidth($best_supplier['name'], 0, 12, "..") ?></h4>
                                <span class="badge bg-light text-dark">SPI: <?= $best_supplier['rating_spi'] ?></span>
                            <?php else: ?>
                                <h4 class="fw-bold my-2">-</h4>
                            <?php endif; ?>
                        </div>
                        <i class="fa-solid fa-medal fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-8">
            <div class="card shadow mb-4">
                <div class="card-header bg-light">
                    <i class="fa-solid fa-chart-area me-1"></i> Динаміка виторгу (7 днів)
                </div>
                <div class="card-body">
                    <canvas id="revenueChart" width="100%" height="40"></canvas>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card shadow mb-4">
                <div class="card-header bg-light">
                    <i class="fa-solid fa-bolt me-1"></i> Швидкий доступ
                </div>
                <div class="list-group list-group-flush">
                    <a href="products.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        Додати новий товар <i class="fa-solid fa-chevron-right text-muted small"></i>
                    </a>
                    <a href="suppliers.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        База постачальників <i class="fa-solid fa-chevron-right text-muted small"></i>
                    </a>
                    <a href="orders.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        Smart-закупівля <span class="badge bg-danger rounded-pill">Hot</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const ctx = document.getElementById('revenueChart');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($sales_labels) ?>,
            datasets: [{
                label: 'Виторг (грн)',
                data: <?= json_encode($sales_data) ?>,
                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13, 110, 253, 0.1)',
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            scales: { y: { beginAtZero: true } },
            plugins: { legend: { display: false } }
        }
    });
</script>

<?php require_once '../includes/footer.php'; ?>