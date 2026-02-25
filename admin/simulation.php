<?php
$page_title = "Симуляція бізнес-процесів";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$message = "";

// =========================================================
// ЛОГІКА ГЕНЕРАТОРА ІСТОРІЇ (V3 - REALISTIC RETAIL)
// =========================================================
if (isset($_POST['generate_history'])) {
    // 1. Очищення
    if (isset($_POST['clear_old'])) {
        $conn->query("TRUNCATE TABLE sales");
    }

    // 2. Отримання товарів
    $products = [];
    $res = $conn->query("SELECT * FROM products");
    while ($row = $res->fetch_assoc()) {
        $name = mb_strtolower($row['name']);
        
        // ПРИМУСОВИЙ РОЗПОДІЛ РОЛЕЙ (Hardcoded Logic)
        
        // ГРУПА 1: "Дійні корови" (AX) - Дешеві, але масові.
        // Треба продавати БАГАТО, щоб потрапити в категорію A за виторгом.
        if (strpos($name, 'хліб') !== false || strpos($name, 'молоко') !== false || strpos($name, 'яйця') !== false) {
            $row['role'] = 'STAPLE_AX'; 
        } 
        // ГРУПА 2: "Зірки" (AY/BX) - Середня ціна, популярні, сезонні.
        elseif (strpos($name, 'банани') !== false || strpos($name, 'cola') !== false || strpos($name, 'шоколад') !== false || strpos($name, 'йогурт') !== false) {
            $row['role'] = 'POPULAR_AY';
        }
        // ГРУПА 3: "Проблемні" (CZ) - Дорогі або рідкісні.
        else {
            $row['role'] = 'RISKY_CZ'; 
        }
        
        $products[] = $row;
    }

    $total_sales = 0;
    $days_back = 90; // 3 місяці

    $conn->begin_transaction();
    try {
        for ($i = $days_back; $i >= 1; $i--) {
            // Ігноруємо поточний день, щоб тиждень був повним при аналізі, 
            // але для генерації це не критично.
            $timestamp = strtotime("-$i days");
            $date_str = date('Y-m-d', $timestamp);
            $day_of_week = date('N', $timestamp);
            $is_weekend = ($day_of_week >= 5);

            foreach ($products as $p) {
                $qty = 0;
                $orders = 1;

                // --- СЦЕНАРІЇ ПРОДАЖІВ ---

                if ($p['role'] == 'STAPLE_AX') {
                    // ХЛІБ/МОЛОКО (Ціна ~30 грн).
                    // Щоб наздогнати Каву (120 грн), треба продати в 4 рази більше.
                    // Робимо продажі від 100 до 110 шт в день.
                    // Варіація мізерна (±5%), тому буде чіткий X.
                    $qty = rand(100, 110); 
                    $orders = rand(10, 20); // Багато чеків

                } elseif ($p['role'] == 'POPULAR_AY') {
                    // БАНАНИ/КОЛА.
                    // У будні: 20-30 шт.
                    // У вихідні: 60-80 шт. (Стрибок дасть категорію Y).
                    if ($is_weekend) {
                        $qty = rand(60, 80);
                    } else {
                        $qty = rand(20, 30);
                    }
                    $orders = rand(5, 10);

                } else { // RISKY_CZ
                    // КАВА/ХІМІЯ.
                    // Купують рідко. 
                    // Шанс 40% що куплять 1-2 штуки.
                    if (rand(1, 100) <= 40) {
                        $qty = rand(1, 3);
                        $orders = 1;
                    }
                }

                // ЗАПИС У БД
                if ($qty > 0) {
                    $qty_left = $qty;
                    for ($k = 0; $k < $orders; $k++) {
                        if ($qty_left <= 0) break;
                        
                        // Розбиваємо на частини
                        $current_qty = ($k == $orders - 1) ? $qty_left : ceil($qty_left / ($orders - $k));
                        
                        // Час
                        $hour = rand(9, 21);
                        $minute = rand(0, 59);
                        $sale_time = "$date_str $hour:$minute:00";

                        $stmt = $conn->prepare("INSERT INTO sales (product_id, quantity, sale_price, sale_date) VALUES (?, ?, ?, ?)");
                        $stmt->bind_param("idds", $p['id'], $current_qty, $p['price'], $sale_time);
                        $stmt->execute();
                        
                        $qty_left -= $current_qty;
                        $total_sales++;
                    }
                }
            }
        }
        $conn->commit();
        $message = "<div class='alert alert-success alert-dismissible fade show'>
                        <i class='fa-solid fa-check-circle'></i> <b>Успіх!</b> Історія згенерована.<br>
                        Хліб і Молоко тепер мають величезний оборот (Група A) і стабільність (Група X).
                        <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                    </div>";
    } catch (Exception $e) {
        $conn->rollback();
        $message = "<div class='alert alert-danger'>Помилка: " . $e->getMessage() . "</div>";
    }
}
?>

<div class="container">
    <h2 class="mb-4"><i class="fa-solid fa-gamepad"></i> Центр симуляції</h2>
    <?= $message ?>

    <div class="card shadow-sm border-primary mb-4" style="max-width: 600px;">
        <div class="card-header bg-primary text-white">
            <i class="fa-solid fa-wand-magic-sparkles"></i> Генератор "Ідеальної" Аналітики
        </div>
        <div class="card-body">
            <p>Цей скрипт створить продажі так, щоб:</p>
            <ul>
                <li><b>Хліб, Молоко</b> були в <b>AX</b> (Багато грошей, Стабільно)</li>
                <li><b>Банани, Кола</b> були в <b>AY</b> (Багато грошей, Сезонно)</li>
                <li><b>Кава, Хімія</b> були в <b>CZ</b> (Мало грошей, Нестабільно)</li>
            </ul>
            <form method="POST">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="clear_old" id="clearCheck" checked>
                    <label class="form-check-label" for="clearCheck">Очистити стару історію</label>
                </div>
                <button type="submit" name="generate_history" class="btn btn-primary btn-lg w-100">
                    Згенерувати дані
                </button>
            </form>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>