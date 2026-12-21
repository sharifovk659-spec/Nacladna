<?php
$h = fn($v) => htmlspecialchars((string)$v);
$money = fn($v) => number_format((float)$v, 2, '.', ' ') . ' с.';
$d = fn($v) => $v ? date('d.m.Y', strtotime((string)$v)) : '—';
$dt = fn($v) => $v ? date('d.m.Y H:i', strtotime((string)$v)) : '—';
$states = ['trial' => 'Пробный', 'active' => 'Активна', 'expired' => 'Истекла', 'pending' => 'Ожидает', 'confirmed' => 'Подтверждена', 'rejected' => 'Отклонена', 'suspended' => 'Приостановлена'];
$badge = fn($s) => '<span class="badge b-' . $h($s) . '">' . $h($states[$s] ?? $s) . '</span>';
$csrf = fn() => \App\Helpers\Csrf::field();
