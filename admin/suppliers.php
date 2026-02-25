<?php
$page_title = "База постачальників";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

// 1. ВИДАЛЕННЯ
if (isset($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    $conn->query("DELETE FROM suppliers WHERE id = $delete_id");
}

// 2. ПРОСТЕ ДОДАВАННЯ (Рейтинг = 0, бо ще немає товарів)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_supplier'])) {
    $name = trim($_POST['name']);
    $contact = trim($_POST['contact_info']);
    
    // Новий постачальник завжди починає з нуля. 
    // Його рейтинг з'явиться, коли ми додамо йому товари і ціни.
    $stmt = $conn->prepare("INSERT INTO suppliers (name, contact_info, rating_spi) VALUES (?, ?, 0.00)");
    $stmt->bind_param("ss", $name, $contact);
    $stmt->execute();
}

// 3. СПИСОК
$sql = "SELECT s.*, 
               GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') as supplied_products
        FROM suppliers s
        LEFT JOIN supplier_offers so ON s.id = so.supplier_id
        LEFT JOIN products p ON so.product_id = p.id
        GROUP BY s.id
        ORDER BY s.rating_spi DESC";
$result = $conn->query($sql);
?>

<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fa-solid fa-truck-field"></i> Постачальники</h2>
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addSupplierModal">
            <i class="fa-solid fa-plus"></i> Новий постачальник
        </button>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Назва</th>
                        <th>Асортимент</th>
                        <th>Динамічний Рейтинг (SPI)</th>
                        <th>Дії</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = $result->fetch_assoc()): ?>
                        <tr style="cursor: pointer;" onclick="window.location='supplier_details.php?id=<?= $row['id'] ?>';">
                            <td class="fw-bold"><?= htmlspecialchars($row['name']) ?></td>
                            <td><small class="text-muted"><?= mb_strimwidth($row['supplied_products'] ?? 'Немає пропозицій', 0, 40, "...") ?></small></td>
                            <td>
                                <?php 
                                    $r = $row['rating_spi']; 
                                    $color = ($r >= 0.8) ? 'success' : (($r >= 0.5) ? 'warning' : 'danger');
                                ?>
                                <span class="badge bg-<?= $color ?> fs-6"><?= number_format($r, 2) ?></span>
                            </td>
                            <td><i class="fa-solid fa-chevron-right text-muted"></i></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="addSupplierModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Новий контрагент</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="add_supplier" value="1">
                    <div class="mb-3">
                        <label>Назва компанії</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Контакти</label>
                        <textarea name="contact_info" class="form-control"></textarea>
                    </div>
                    <div class="alert alert-info small">
                        <i class="fa-solid fa-info-circle"></i> Рейтинг буде розраховано автоматично на основі цін та швидкості доставки порівняно з конкурентами.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Створити</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>