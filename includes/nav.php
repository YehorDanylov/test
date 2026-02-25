<?php
// Визначаємо поточну сторінку, щоб підсвітити активний пункт меню
$current_page = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? 'guest'; // Отримуємо роль (якщо немає - гість)
?>

<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="#">
            <i class="fa-solid fa-boxes-stacked me-2"></i>IMS Diploma
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarCollapse">
            <ul class="navbar-nav me-auto mb-2 mb-md-0">
                
                <?php if ($role === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'dashboard.php') ? 'active' : '' ?>" href="../admin/dashboard.php">
                            <i class="fa-solid fa-chart-line"></i> Дашборд
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'products.php') ? 'active' : '' ?>" href="../admin/products.php">
                            <i class="fa-solid fa-box-open"></i> Товари
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'suppliers.php') ? 'active' : '' ?>" href="../admin/suppliers.php">
                            <i class="fa-solid fa-truck"></i> Постачальники
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'orders.php') ? 'active' : '' ?>" href="../admin/orders.php">
                            <i class="fa-solid fa-file-invoice-dollar"></i> Заявки
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'analytics.php') ? 'active' : '' ?>" href="../admin/analytics.php">
                            <i class="fa-solid fa-chart-pie"></i> Аналітика
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'settings.php') ? 'active' : '' ?>" href="../admin/settings.php">
                            <i class="fa-solid fa-sliders"></i> Налаштування
                        </a>
                    </li>
                <?php endif; ?>

                <?php if ($role === 'warehouse'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'dashboard.php') ? 'active' : '' ?>" href="../warehouse/dashboard.php">
                            <i class="fa-solid fa-warehouse"></i> Огляд складу
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'inbound.php') ? 'active' : '' ?>" href="../warehouse/inbound.php">
                            <i class="fa-solid fa-dolly"></i> Прийом товару
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'outbound.php') ? 'active' : '' ?>" href="../warehouse/outbound.php">
                            <i class="fa-solid fa-cart-shopping"></i> Списання/Продаж
                        </a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex text-white align-items-center">
                <div class="me-3">
                    <i class="fa-regular fa-user-circle"></i> 
                    <?= htmlspecialchars($_SESSION['username'] ?? 'Гість') ?> 
                    <small class="text-muted">(<?= $role ?>)</small>
                </div>
                <a href="../logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="fa-solid fa-right-from-bracket"></i> Вихід
                </a>
            </div>
        </div>
    </div>
</nav>