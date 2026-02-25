<?php
// includes/functions.php

/**
 * Функція для аналізу стану товару на складі
 * Розраховує прогноз закінчення (Burn Rate) та визначає статус (Колір)
 */
function calculateStockStatus($qty, $min, $max, $sold_last_30_days) {
    // Приводимо до чисел
    $qty = (float)$qty;
    $min = (float)$min;
    $max = (float)$max;
    $sold_30 = (float)$sold_last_30_days;

    // 1. АНАЛІТИКА ПОПИТУ
    $avg_daily_usage = $sold_30 / 30; // Середнє споживання в день
    
    // Прогноз: на скільки днів вистачить (якщо продажів немає - то надовго, 999 днів)
    $days_left = ($avg_daily_usage > 0) ? ($qty / $avg_daily_usage) : 999;

    // Відсоток заповненості для прогрес-бару
    $percent = ($max > 0) ? ($qty / $max) * 100 : 0;

    // 2. ВИЗНАЧЕННЯ СТАТУСУ (Пріоритет зверху вниз)
    // За замовчуванням - все добре
    $result = [
        'class' => 'bg-success',
        'text'  => 'В нормі',
        'hint'  => '',
        'percent' => $percent,
        'avg_daily' => $avg_daily_usage,
        'days_left' => $days_left
    ];

    if ($qty == 0) {
        // ПУСТО
        $result['class'] = 'bg-secondary';
        $result['text']  = 'Відсутній';
    } 
    elseif ($qty <= $min) {
        // ДЕФІЦИТ (Червоний)
        $result['class'] = 'bg-danger';
        $result['text']  = 'Критично мало';
        $result['hint']  = "Нижче порогу ($min)";
    } 
    elseif ($days_left <= 7) {
        // ПРОГНОЗ: ЗАКІНЧИТЬСЯ СКОРО (Жовтий)
        // Логіка: Товару наче вистачає (>min), але розбирають дуже швидко
        $result['class'] = 'bg-warning text-dark';
        $result['text']  = 'Високий попит';
        $result['hint']  = "Вистачить на ~" . round($days_left) . " дн.";
    } 
    elseif ($max > 0 && $qty > $max) {
        // ПЕРЕПОВНЕННЯ (Синій)
        $result['class'] = 'bg-info text-white';
        $result['text']  = 'Переповнення';
        $result['hint']  = "Більше норми ($max)";
    }

    return $result;
}
function getReorderAdvice($qty, $min_stock, $sold_last_30_days, $lead_time_days) {
    // Приведення типів
    $qty = (float)$qty;
    $min = (float)$min_stock;
    $sold_30 = (float)$sold_last_30_days;
    $lead_time = (int)$lead_time_days;
    
    // Якщо lead_time не вказано, беремо 1 день за замовчуванням
    if ($lead_time <= 0) $lead_time = 1;

    // 1. Розрахунок Burn Rate (Швидкість спалювання запасів)
    $avg_daily_usage = $sold_30 / 30;
    
    // 2. На скільки днів вистачить запасу?
    $days_left = ($avg_daily_usage > 0) ? ($qty / $avg_daily_usage) : 999;

    // 3. Точка перезамовлення (Reorder Point)
    // Формула: Час доставки + Страховий запас (Buffer)
    $buffer_days = 2; // Наприклад, 2 дні на форс-мажори
    $threshold_days = $lead_time + $buffer_days;

    // 4. ПЕРЕВІРКА УМОВ
    $result = [
        'is_critical' => false,
        'reason' => '',
        'badge_color' => ''
    ];

    if ($qty <= $min) {
        // Умова А: Фізичний дефіцит (впали нижче мінімуму)
        $result['is_critical'] = true;
        $result['reason'] = "Залишок ($qty) нижче мінімуму ($min)";
        $result['badge_color'] = "danger";
    } 
    elseif ($days_left <= $threshold_days) {
        // Умова Б: Прогностичний дефіцит (товар закінчиться раніше, ніж привезуть)
        $result['is_critical'] = true;
        $result['reason'] = "Закінчиться через " . round($days_left, 1) . " дн. Доставка займає $lead_time дн.";
        $result['badge_color'] = "warning text-dark";
    }

    return $result;
}
?>
