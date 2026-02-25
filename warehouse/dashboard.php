<?php
$page_title = "Робоче місце складника";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';
require_once '../includes/functions.php'; // <--- ВАЖЛИВО: Підключаємо логіку розрахунків

// Перевірка прав
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'warehouse' && $_SESSION['role'] !== 'admin')) {
    header("Location: ../index.php");
    exit;
}

// ---------------------------------------------------------
// РОЗУМНИЙ SQL ЗАПИТ
// ---------------------------------------------------------
// Окрім даних про товар, ми "на льоту" рахуємо, скільки було продано за останні 30 днів.
// Це потрібно для функції calculateStockStatus, щоб визначити "жовтий" статус.
$sql = "SELECT p.*, 
               (SELECT COALESCE(SUM(quantity), 0) 
                FROM sales 
                WHERE product_id = p.id 
                AND sale_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
               ) as sold_last_30_days
        FROM products p 
        ORDER BY p.name ASC";

$result = $conn->query($sql);
?>

<div class="container">
    <div class="mb-4">
        <h2 class="display-6"><i class="fa-solid fa-warehouse"></i> Складський термінал</h2>
        <p class="text-muted">Моніторинг залишків з урахуванням динаміки попиту (Burn Rate).</p>
    </div>

    <div class="card shadow">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fa-solid fa-boxes-stacked"></i> Аналіз складу</h5>
            <span class="badge bg-white text-primary"><?= $result->num_rows ?> позицій</span>
        </div>
        <div class="card-body">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Назва товару</th>
                        <th class="text-center">Залишок</th>
                        <th>Стан запасів</th>
                        <th>Прогноз / Статус</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result->num_rows > 0): ?>
                        <?php while($row = $result->fetch_assoc()): ?>
                            <?php 
                                // ВИКЛИКАЄМО ФУНКЦІЮ З functions.php
                                // Вона поверне масив $status з класами кольорів, текстом і відсотками
                                $status = calculateStockStatus(
                                    $row['total_quantity'], 
                                    $row['min_stock'], 
                                    $row['max_stock'], 
                                    $row['sold_last_30_days']
                                );
                            ?>
                            <tr>
                                <td class="text-muted">#<?= $row['id'] ?></td>
                                <td class="fw-bold">
                                    <?= htmlspecialchars($row['name']) ?>
                                    
                                    <?php if($status['avg_daily'] > 0): ?>
                                        <br>
                                        <span class="badge bg-light text-muted border" style="font-size: 0.65rem;">
                                            <i class="fa-solid fa-fire text-danger"></i> 
                                            Продажі: ~<?= number_format($status['avg_daily'], 1) ?> <?= $row['unit'] ?>/день
                                        </span>
                                    <?php endif; ?>
                                </td>
                                
                                <td class="text-center">
                                    <span class="fs-5 fw-bold"><?= $row['total_quantity'] ?></span> 
                                    <small class="text-muted"><?= $row['unit'] ?></small>
                                </td>
                                
                                <td style="width: 30%;">
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar <?= $status['class'] ?>" 
                                             role="progressbar" 
                                             style="width: <?= min($status['percent'], 100) ?>%;" 
                                             aria-valuenow="<?= $row['total_quantity'] ?>" 
                                             aria-valuemin="0" 
                                             aria-valuemax="<?= $row['max_stock'] ?>">
                                             <?= round($status['percent']) ?>%
                                        </div>
                                    </div>
                                    <div class="d-flex justify-content-between text-muted" style="font-size: 0.75rem;">
                                        <span>Мін: <?= $row['min_stock'] ?></span>
                                        <span>Макс: <?= $row['max_stock'] ?></span>
                                    </div>
                                </td>
                                
                                <td>
                                    <span class="badge <?= $status['class'] ?> mb-1"><?= $status['text'] ?></span>
                                    
                                    <?php if($status['hint']): ?>
                                        <div class="small text-muted fw-bold" style="font-size: 0.75rem;">
                                            <i class="fa-solid fa-circle-info"></i> <?= $status['hint'] ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Склад порожній.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>