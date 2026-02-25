<?php
session_start();
require_once 'config/db.php';

// Якщо користувач вже увійшов, перекидаємо його куди треба
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: warehouse/dashboard.php");
    }
    exit;
}

$error = '';

// Обробка форми
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    // Шукаємо користувача в базі
    $stmt = $conn->prepare("SELECT id, role, password FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($user = $result->fetch_assoc()) {
        // Перевіряємо пароль (для диплома пряме порівняння, в реалі - хеш)
        if ($password === $user['password']) {
            // Записуємо дані в сесію
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['username'] = $username;

            // Перенаправляємо
            if ($user['role'] === 'admin') {
                header("Location: admin/dashboard.php");
            } else {
                header("Location: warehouse/dashboard.php");
            }
            exit;
        } else {
            $error = "Невірний пароль!";
        }
    } else {
        $error = "Користувача не знайдено!";
    }
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вхід | IMS Diploma</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #e9ecef; display: flex; align-items: center; justify-content: center; height: 100vh; }
        .card { width: 100%; max-width: 400px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
    </style>
</head>
<body>

<div class="card p-4">
    <h3 class="text-center mb-4">Вхід у систему</h3>
    
    <?php if($error): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label>Логін</label>
            <input type="text" name="username" class="form-control" required placeholder="admin або sklad">
        </div>
        <div class="mb-3">
            <label>Пароль</label>
            <input type="password" name="password" class="form-control" required placeholder="1234">
        </div>
        <button type="submit" class="btn btn-primary w-100">Увійти</button>
    </form>
    <div class="text-center mt-3 text-muted">
    </div>
</div>

</body>
</html>