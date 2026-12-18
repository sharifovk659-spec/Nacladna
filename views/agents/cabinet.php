<?php
$initials = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1)) : '?';
$joinedStr = $joinedAt ? date('d.m.Y', strtotime((string)$joinedAt)) : '—';
?>
<div class="agent-cabinet">
  <div class="card agent-cab-card">
    <div class="emp-profile-head">
      <div class="emp-avatar emp-avatar-lg"><?= htmlspecialchars($initials) ?></div>
      <div style="min-width:0;">
        <div class="emp-name"><?= htmlspecialchars($displayName ?: 'Агент') ?></div>
        <div class="emp-meta"><?= htmlspecialchars($companyName) ?></div>
        <div class="emp-badges" style="margin-top:8px;">
          <span class="badge badge-role-salesagent">Торговый представитель</span>
          <span class="badge badge-<?= $statusActive ? 'active' : 'inactive' ?>"><?= $statusActive ? 'Активен' : 'Заблокирован' ?></span>
        </div>
      </div>
    </div>
  </div>

  <div class="card agent-cab-card">
    <div class="emp-activity-row"><span>Дата подключения: <strong><?= htmlspecialchars($joinedStr) ?></strong></span></div>
  </div>

  <div class="card agent-cab-card" style="display:flex; flex-direction:column; gap:10px;">
    <a href="/agent/clients" class="btn btn-outline btn-full">Мои клиенты</a>
    <a href="/agent/route" class="btn btn-outline btn-full">Маршрут на сегодня</a>
    <a href="/agent/stock" class="btn btn-outline btn-full">Товар у меня</a>
    <a href="/agent/orders" class="btn btn-outline btn-full">Мои заказы</a>
    <a href="/agent/cash" class="btn btn-outline btn-full">Моя касса</a>
    <a href="/agent/commission" class="btn btn-outline btn-full">Моя комиссия</a>
    <a href="/agent/report" class="btn btn-outline btn-full">Мой отчёт</a>
  </div>
</div>
