<?php
session_start();
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <title><?= isset($page_title) ? $page_title : 'Система управління запасами'; ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="stylesheet" href="../css/style.css">

    <style>
        /* Додаткове вирівнювання, щоб футер не прилипав до верху на пустих сторінках */
        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background-color: #f8f9fa; /* Світло-сірий фон, приємний для очей */
        }
        main {
            flex: 1; /* Основний контент розтягується */
        }
        .card {
            box-shadow: 0 4px 6px rgba(0,0,0,0.1); /* Легка тінь для всіх карток */
            border: none; /* Прибираємо грубі рамки */
        }
    </style>
</head>
<body>