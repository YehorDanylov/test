<?php
$page_title = "Керування товарами";
require_once '../includes/header.php';
require_once '../includes/nav.php';
require_once '../config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$message = "";

// ---------------------------------------------------------
// 1. ЛОГІКА ВИДАЛЕННЯ
// ---------------------------------------------------------
if (isset($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    
    if ($stmt->execute()) {
        $message = '<div class="alert alert-warning">Товар успішно видалено.</div>';
    } else {
        $message = '<div class="alert alert-danger">Помилка видалення: ' . $conn->error . '</div>';
    }
}

// ---------------------------------------------------------
// 2. ОБРОБКА ФОРМИ (Створення + Редагування)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_product'])) {
    $name = trim($_POST['name']);
    $unit = trim($_POST['unit']);
    $price = floatval($_POST['price']);
    $min_stock = intval($_POST['min_stock']);
    $max_stock = intval($_POST['max_stock']);
    $abc = isset($_POST['abc_category']) ? $_POST['abc_category'] : null;

    if (!empty($_POST['product_id'])) {
        // --- РЕДАГУВАННЯ (UPDATE) ---
        $id = intval($_POST['product_id']);
        $stmt = $conn->prepare("UPDATE products SET name=?, unit=?, price=?, min_stock=?, max_stock=?, abc_category=? WHERE id=?");
        $stmt->bind_param("ssddisi", $name, $unit, $price, $min_stock, $max_stock, $abc, $id);
        $success_msg = "Товар оновлено!";
    } else {
        // --- ДОДАВАННЯ (INSERT) ---
        $stmt = $conn->prepare("INSERT INTO products (name, unit, price, min_stock, max_stock, abc_category) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssddis", $name, $unit, $price, $min_stock, $max_stock, $abc);
        $success_msg = "Товар успішно додано!";
    }

    if ($stmt->execute()) {
        $message = '<div class="alert alert-success">' . $success_msg . '</div>';
    } else {
        $message = '<div class="alert alert-danger">Помилка: ' . $conn->error . '</div>';
    }
}

// 3. ОТРИМАННЯ СПИСКУ
$result = $conn->query("SELECT * FROM products ORDER BY id DESC");
?>

<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fa-solid fa-boxes-stacked"></i> Каталог товарів</h2>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#productModal" onclick="clearForm()">
            <i class="fa-solid fa-plus"></i> Додати товар
        </button>
    </div>

    <?= $message ?>

    <div class="card shadow">
        <div class="card-body">
            <table class="table table-striped table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Назва</th>
                        <th>Од.</th>
                        <th>Ціна</th>
                        <th>Залишок</th>
                        <th>ABC / XYZ</th>
                        <th>Дії</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result->num_rows > 0): ?>
                        <?php while($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= $row['id'] ?></td>
                                <td class="fw-bold"><?= htmlspecialchars($row['name']) ?></td>
                                <td><?= $row['unit'] ?></td>
                                <td><?= number_format($row['price'], 2) ?></td>
                                <td>
                                    <?php if($row['total_quantity'] <= $row['min_stock']): ?>
                                        <span class="badge bg-danger"><?= $row['total_quantity'] ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-success"><?= $row['total_quantity'] ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-info text-dark"><?= $row['abc_category'] ?? '-' ?></span>
                                    <span class="badge bg-warning text-dark"><?= $row['xyz_category'] ?? '-' ?></span>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#productModal"
                                            onclick='fillForm(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    
                                    <a href="products.php?delete=<?= $row['id'] ?>" 
                                       class="btn btn-sm btn-outline-danger" 
                                       onclick="return confirm('Ви впевнені, що хочете видалити цей товар? Це незворотно.');">
                                        <i class="fa-solid fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">Товарів немає.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Новий товар</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="save_product" value="1">
                    <input type="hidden" name="product_id" id="prod_id">

                    <div class="mb-3">
                        <label class="form-label">Назва товару</label>
                        <input type="text" name="name" id="prod_name" class="form-control" required>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Одиниця</label>
                            <select name="unit" id="prod_unit" class="form-select">
                                <option value="шт">шт</option>
                                <option value="кг">кг</option>
                                <option value="л">л</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Ціна (грн)</label>
                            <input type="number" step="0.01" name="price" id="prod_price" class="form-control" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Категорія ABC</label>
                        <select name="abc_category" id="prod_abc" class="form-select">
                            <option value="A">A - Висока</option>
                            <option value="B">B - Середня</option>
                            <option value="C">C - Низька</option>
                        </select>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Мін. запас</label>
                            <input type="number" name="min_stock" id="prod_min" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Макс. запас</label>
                            <input type="number" name="max_stock" id="prod_max" class="form-control" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Скасувати</button>
                    <button type="submit" class="btn btn-primary">Зберегти</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function clearForm() {
        document.getElementById('modalTitle').innerText = "Новий товар";
        document.getElementById('prod_id').value = ""; 
        document.getElementById('prod_name').value = "";
        document.getElementById('prod_unit').value = "шт";
        document.getElementById('prod_price').value = "";
        document.getElementById('prod_min').value = "10";
        document.getElementById('prod_max').value = "100";
        document.getElementById('prod_abc').value = "B";
    }

    function fillForm(data) {
        document.getElementById('modalTitle').innerText = "Редагування товару";
        document.getElementById('prod_id').value = data.id;
        document.getElementById('prod_name').value = data.name;
        document.getElementById('prod_unit').value = data.unit;
        document.getElementById('prod_price').value = data.price;
        document.getElementById('prod_min').value = data.min_stock;
        document.getElementById('prod_max').value = data.max_stock;
        document.getElementById('prod_abc').value = data.abc_category || 'B';
    }
</script>

<?php require_once '../includes/footer.php'; ?>