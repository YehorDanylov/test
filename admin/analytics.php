<?php
$page_title = "Аналітика та ABC/XYZ";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$message = "";

// ---------------------------------------------------------
// АЛГОРИТМ ПОВНОГО АНАЛІЗУ (ABC + XYZ)
// ---------------------------------------------------------
if (isset($_POST['run_analysis'])) {
    
    // ========================
    // ЕТАП 1: ABC АНАЛІЗ (ГРОШІ)
    // ========================
    $sql_abc = "SELECT p.id, SUM(s.quantity * s.sale_price) as revenue 
                FROM sales s 
                JOIN products p ON s.product_id = p.id 
                WHERE s.sale_date >= DATE_SUB(NOW(), INTERVAL 90 DAY)
                GROUP BY p.id 
                ORDER BY revenue DESC";
    $result_abc = $conn->query($sql_abc);

    $products_abc = [];
    $total_revenue = 0;

    while ($row = $result_abc->fetch_assoc()) {
        $products_abc[] = $row;
        $total_revenue += $row['revenue'];
    }

    $cumulative = 0;
    if ($total_revenue > 0) {
        foreach ($products_abc as $item) {
            $cumulative += $item['revenue'];
            $percentage = ($cumulative / $total_revenue) * 100;

            // Класичні межі: A=80%, B=15%, C=5%
            if ($percentage <= 80) $cat = 'A';
            elseif ($percentage <= 95) $cat = 'B';
            else $cat = 'C';

            $conn->query("UPDATE products SET abc_category = '$cat' WHERE id = " . $item['id']);
        }
    }

    // ========================
    // ЕТАП 2: XYZ АНАЛІЗ (СТАБІЛЬНІСТЬ)
    // ========================
    
    // Беремо лише ПОВНІ минулі тижні (ігноруємо поточний)
    $sql_xyz = "
        SELECT product_id, YEARWEEK(sale_date, 1) as sale_week, SUM(quantity) as weekly_qty
        FROM sales
        WHERE sale_date >= DATE_SUB(NOW(), INTERVAL 12 WEEK) 
          AND YEARWEEK(sale_date, 1) < YEARWEEK(NOW(), 1) 
        GROUP BY product_id, sale_week
    ";
    $result_xyz = $conn->query($sql_xyz);
    
    $stats = [];
    while($row = $result_xyz->fetch_assoc()) {
        $stats[$row['product_id']][] = $row['weekly_qty'];
    }

    foreach ($stats as $prod_id => $sales_array) {
        // Статистика має бути хоча б за 3-4 тижні
        if (count($sales_array) < 3) {
            $conn->query("UPDATE products SET xyz_category = 'Z' WHERE id = $prod_id");
            continue;
        }

        // 1. Середнє арифметичне
        $mean = array_sum($sales_array) / count($sales_array);
        
        if ($mean > 0) {
            // 2. Стандартне відхилення
            $variance = 0;
            foreach ($sales_array as $val) {
                $variance += pow($val - $mean, 2);
            }
            $std_dev = sqrt($variance / count($sales_array)); 
            
            // 3. Коефіцієнт варіації (CV) у відсотках
            $cv = ($std_dev / $mean) * 100; 

            // -----------------------------------------------------
            // (!) ЗМІНА ТУТ: Розширені межі для симуляції
            // -----------------------------------------------------
            // 0-25% = X (Стабільно) - раніше було 15%
            // 25-50% = Y (Сезонно/Коливання) - раніше було 30%
            // >50% = Z (Хаос)
            if ($cv <= 25) $xyz = 'X';      
            elseif ($cv <= 50) $xyz = 'Y';  
            else $xyz = 'Z';                
        } else {
            $xyz = 'Z';
        }

        $conn->query("UPDATE products SET xyz_category = '$xyz' WHERE id = $prod_id");
    }

    // Ті товари, що не потрапили в статистику, стають Z
    $conn->query("UPDATE products SET xyz_category = 'Z' WHERE xyz_category IS NULL");

    $message = '<div class="alert alert-success">Комплексний аналіз (ABC+XYZ) успішно завершено!</div>';
}

// Отримуємо дані для діаграм
$abc_stats = $conn->query("SELECT abc_category, COUNT(*) as count FROM products WHERE abc_category IS NOT NULL GROUP BY abc_category");
$labels_abc = []; $data_abc = [];
while($row = $abc_stats->fetch_assoc()) { $labels_abc[] = "Група " . $row['abc_category']; $data_abc[] = $row['count']; }

$xyz_stats = $conn->query("SELECT xyz_category, COUNT(*) as count FROM products WHERE xyz_category IS NOT NULL GROUP BY xyz_category");
$labels_xyz = []; $data_xyz = [];
while($row = $xyz_stats->fetch_assoc()) { $labels_xyz[] = "Група " . $row['xyz_category']; $data_xyz[] = $row['count']; }
?>

<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fa-solid fa-chart-pie"></i> Аналітичний центр</h2>
        <form method="POST">
            <button type="submit" name="run_analysis" class="btn btn-primary">
                <i class="fa-solid fa-calculator"></i> Запустити перерахунок (ABC + XYZ)
            </button>
        </form>
    </div>

    <?= $message ?>

    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card shadow h-100">
                <div class="card-header">Розподіл за важливістю (ABC)</div>
                <div class="card-body"><canvas id="abcChart" style="max-height: 250px;"></canvas></div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow h-100">
                <div class="card-header">Розподіл за стабільністю (XYZ)</div>
                <div class="card-body"><canvas id="xyzChart" style="max-height: 250px;"></canvas></div>
            </div>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header bg-light">
            <h5 class="mb-0">Стратегічна матриця товарів</h5>
        </div>
        <div class="card-body">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>Товар</th>
                        <th>ABC (Вклад)</th>
                        <th>XYZ (Стабільність)</th>
                        <th>Стратегія</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Сортуємо: спочатку A, потім X (найкращі зверху)
                    $report = $conn->query("SELECT name, abc_category, xyz_category FROM products WHERE abc_category IS NOT NULL ORDER BY abc_category ASC, xyz_category ASC");

                    while($row = $report->fetch_assoc()): 
                        $abc = $row['abc_category'];
                        $xyz = $row['xyz_category'];
                        $matrix = $abc . $xyz; 
                        
                        $strategy = "Моніторинг";
                        $row_class = "";

                        // ГРУПА A (Лідер)
                        if ($abc == 'A') {
                            if ($xyz == 'X') {
                                $strategy = "💎 <b>JIT (Just-In-Time)</b>. Поповнювати автоматично, мінімальний запас.";
                                $row_class = "table-success"; // Зелений
                            } elseif ($xyz == 'Y') {
                                $strategy = "⚡ Тримати страховий запас. Поповнювати часто.";
                                $row_class = "table-info"; // Синій
                            } else { // Z
                                $strategy = "⚠️ <b>Ризик!</b> Високий дохід, але непередбачуваний. Ручний контроль.";
                                $row_class = "table-warning"; // Жовтий
                            }
                        }
                        // ГРУПА B (Середняк)
                        elseif ($abc == 'B') {
                            if ($xyz == 'X' || $xyz == 'Y') {
                                $strategy = "Планове поповнення. Можна автоматизувати.";
                            } else {
                                $strategy = "Замовляти тільки під наявність замовлень.";
                            }
                        }
                        // ГРУПА C (Аутсайдер)
                        else {
                            if ($xyz == 'Z') {
                                $strategy = "🗑 <b>Кандидат на виведення</b>. Заморожує гроші.";
                                $row_class = "table-danger"; // Червоний
                            } else {
                                $strategy = "Замовляти рідко, великими партіями (раз на місяць).";
                            }
                        }
                    ?>
                        <tr class="<?= $row_class ?>">
                            <td class="fw-bold"><?= htmlspecialchars($row['name']) ?></td>
                            <td class="text-center">
                                <span class="badge bg-primary"><?= $abc ?></span>
                            </td>
                            <td class="text-center">
                                <?php 
                                    $xyz_color = ($xyz == 'X') ? 'success' : (($xyz == 'Y') ? 'warning' : 'secondary');
                                ?>
                                <span class="badge bg-<?= $xyz_color ?> text-dark"><?= $xyz ?></span>
                            </td>
                            <td><small><?= $strategy ?></small></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    new Chart(document.getElementById('abcChart'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($labels_abc) ?>,
            datasets: [{
                data: <?= json_encode($data_abc) ?>,
                backgroundColor: ['#198754', '#ffc107', '#dc3545']
            }]
        }
    });

    new Chart(document.getElementById('xyzChart'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($labels_xyz) ?>,
            datasets: [{
                data: <?= json_encode($data_xyz) ?>,
                backgroundColor: ['#198754', '#0d6efd', '#6c757d'] // Зелений, Синій, Сірий
            }]
        }
    });
</script>

<?php require_once '../includes/footer.php'; ?>