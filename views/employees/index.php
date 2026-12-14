<?php

use App\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Services\PermissionRegistry;

$inviteLink = $_SESSION['employee_invite_link'] ?? null;
unset($_SESSION['employee_invite_link']);

$moduleLabels = [
    'dashboard' => 'Главная',
    'clients' => 'Клиенты',
    'products' => 'Товары',
    'invoices' => 'Накладные',
    'payments' => 'Платежи',
    'debts' => 'Долги',
    'reports' => 'Отчёты',
    'settings' => 'Настройки',
    'subscription' => 'Подписка',
    'employees' => 'Сотрудники',
];

$empPermSummary = static function (array $emp) use ($moduleLabels): string {
    $role = (string)($emp['role'] ?? '');
    if ($role === 'owner') {
        return 'Полный доступ ко всем разделам';
    }
    $effective = Permission::effectiveForMembership($emp);
    $mods = [];
    foreach ($effective as $slug) {
        $mod = explode('.', (string)$slug, 2)[0];
        $mods[$mod] = $moduleLabels[$mod] ?? $mod;
    }
    if ($mods === []) {
        return 'Права по роли не заданы';
    }
    $names = array_values($mods);
    if (count($names) <= 5) {
        return implode(' · ', $names);
    }
    return implode(' · ', array_slice($names, 0, 5)) . ' · +' . (count($names) - 5);
};

$empDisplayName = static function (array $emp): string {
    return trim((string)($emp['display_name'] ?: trim(($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? ''))));
};

$empInitials = static function (string $name): string {
    $name = trim($name);
    if ($name === '') {
        return '?';
    }
    $parts = preg_split('/\s+/u', $name, 2) ?: [];
    $a = mb_substr($parts[0], 0, 1);
    $b = isset($parts[1]) ? mb_substr($parts[1], 0, 1) : '';
    return mb_strtoupper($a . $b);
};

$empSearchBlob = static function (array $emp) use ($empDisplayName): string {
    $label = PermissionRegistry::ROLE_LABELS[$emp['role']] ?? (string)$emp['role'];
    $name = $empDisplayName($emp);
    $user = (string)($emp['telegram_username'] ?? '');
    return mb_strtolower($name . ' ' . $label . ' ' . $user);
};

$activeCount = 0;
$inactiveCount = 0;
foreach ($employees as $e) {
    if (($e['status'] ?? '') === 'active') {
        $activeCount++;
    } else {
        $inactiveCount++;
    }
}
$pendingCount = count($invites);
?>
<div class="emp-page">
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" data-autohide><?= htmlspecialchars($error) ?></div><?php endif; ?>

<?php if ($inviteLink): ?>
<div class="emp-invite-banner" id="empInviteBanner">
  <div class="emp-invite-banner-icon">🔗</div>
  <div>
    <h3>Ссылка для Telegram</h3>
    <p class="muted">Отправьте ссылку сотруднику — он откроет её в Telegram и подключится автоматически.</p>
    <div class="emp-invite-row">
      <input type="text" id="empInviteLink" readonly value="<?= htmlspecialchars($inviteLink) ?>" aria-label="Ссылка приглашения">
      <button type="button" class="btn btn-primary btn-sm" id="empCopyInvite">Копировать</button>
    </div>
    <div class="emp-copy-toast" id="empCopyToast" aria-live="polite"></div>
  </div>
</div>
<?php endif; ?>

<div class="emp-stats-row">
  <span class="emp-stat-pill"><strong><?= count($employees) ?></strong> в команде</span>
  <span class="emp-stat-pill emp-stat-green"><strong><?= $activeCount ?></strong> активных</span>
  <?php if ($pendingCount > 0): ?>
  <span class="emp-stat-pill emp-stat-amber"><strong><?= $pendingCount ?></strong> ожидают</span>
  <?php endif; ?>
</div>

<div class="emp-toolbar-card">
  <div class="emp-search-wrap search-bar">
    <span class="search-icon">🔍</span>
    <input type="search" id="empSearch" class="emp-search-input" placeholder="Поиск по имени или роли..." autocomplete="off" enterkeyhint="search">
  </div>
  <?php if ($canCreate): ?>
  <a href="/employees/create" class="btn btn-primary emp-add-btn">+ Добавить сотрудника</a>
  <?php endif; ?>
  <div class="filter-chips emp-filter-pills" id="empFilters">
    <button type="button" class="chip active" data-filter="all">Все</button>
    <button type="button" class="chip" data-filter="active">Активные</button>
    <button type="button" class="chip" data-filter="inactive">Отключённые</button>
  </div>
</div>

<?php if ($employees === [] && $invites === []): ?>
<div class="empty-state emp-empty">
  <div class="empty-icon">👥</div>
  <div class="empty-text">Сотрудников пока нет</div>
  <div class="empty-sub">Добавьте коллегу через приглашение в Telegram</div>
  <?php if ($canCreate): ?>
  <a href="/employees/create" class="btn btn-primary mt-16">+ Добавить сотрудника</a>
  <?php endif; ?>
</div>
<?php else: ?>

<div class="emp-list mobile-list emp-mobile-list">
<?php foreach ($employees as $emp):
    $label = PermissionRegistry::ROLE_LABELS[$emp['role']] ?? $emp['role'];
    $name = $empDisplayName($emp);
    $active = ($emp['status'] ?? '') === 'active';
    $roleClass = 'badge-role-' . preg_replace('/[^a-z]/', '', (string)$emp['role']);
    $activityTs = $emp['last_activity_at'] ?: $emp['last_login_at'] ?? null;
    $activityStr = $activityTs ? date('d.m.Y H:i', strtotime((string)$activityTs)) : '—';
    $tgLine = $emp['telegram_username'] ? '@' . $emp['telegram_username'] : 'Telegram подключён';
    ?>
  <article class="emp-card-premium emp-row"
           data-status="<?= $active ? 'active' : 'inactive' ?>"
           data-search="<?= htmlspecialchars($empSearchBlob($emp)) ?>">
    <div class="emp-card-top">
      <div class="emp-avatar emp-avatar-lg" aria-hidden="true"><?= htmlspecialchars($empInitials($name)) ?></div>
      <div class="emp-card-main">
        <div class="emp-name"><?= htmlspecialchars($name) ?></div>
        <div class="emp-tg"><?= htmlspecialchars($tgLine) ?></div>
        <div class="emp-badges">
          <span class="badge <?= htmlspecialchars($roleClass) ?>"><?= htmlspecialchars($label) ?></span>
          <span class="badge badge-<?= $active ? 'active' : 'inactive' ?>"><?= $active ? 'Активен' : 'Отключён' ?></span>
        </div>
      </div>
    </div>
    <div class="emp-perm-summary">
      <span class="emp-perm-label">Права</span>
      <?= htmlspecialchars($empPermSummary($emp)) ?>
    </div>
    <div class="emp-activity-row">
      <span class="emp-activity-icon">🕐</span>
      <span>Активность: <strong><?= htmlspecialchars($activityStr) ?></strong></span>
    </div>
    <?php if (PermissionMiddleware::can('employees.edit')): ?>
    <div class="emp-card-actions">
      <a href="/employees/<?= (int)$emp['id'] ?>/edit" class="btn btn-outline btn-sm emp-edit-btn">Изменить</a>
    </div>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</div>

<div class="emp-desktop-panel desktop-only">
  <div class="emp-desktop-panel-head">
    <h3>Список сотрудников</h3>
    <span class="muted"><?= count($employees) ?> чел.</span>
  </div>
  <div class="table-wrap">
    <table class="data-table emp-data-table" id="empDesktopTable">
      <thead>
        <tr>
          <th>Сотрудник</th>
          <th>Роль</th>
          <th>Статус</th>
          <th>Права (кратко)</th>
          <th>Активность</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($employees as $emp):
          $label = PermissionRegistry::ROLE_LABELS[$emp['role']] ?? $emp['role'];
          $name = $empDisplayName($emp);
          $active = ($emp['status'] ?? '') === 'active';
          $roleClass = 'badge-role-' . preg_replace('/[^a-z]/', '', (string)$emp['role']);
          $activityTs = $emp['last_activity_at'] ?: $emp['last_login_at'] ?? null;
          $activityStr = $activityTs ? date('d.m.Y H:i', strtotime((string)$activityTs)) : '—';
          ?>
        <tr class="emp-row emp-table-row"
            data-status="<?= $active ? 'active' : 'inactive' ?>"
            data-search="<?= htmlspecialchars($empSearchBlob($emp)) ?>">
          <td>
            <div class="emp-table-person">
              <div class="emp-avatar"><?= htmlspecialchars($empInitials($name)) ?></div>
              <div>
                <strong><?= htmlspecialchars($name) ?></strong>
                <div class="emp-tg"><?= $emp['telegram_username'] ? '@' . htmlspecialchars($emp['telegram_username']) : 'Telegram подключён' ?></div>
              </div>
            </div>
          </td>
          <td><span class="badge <?= htmlspecialchars($roleClass) ?>"><?= htmlspecialchars($label) ?></span></td>
          <td>
            <span class="badge badge-<?= $active ? 'active' : 'inactive' ?>">
              <?= $active ? 'Активен' : 'Отключён' ?>
            </span>
          </td>
          <td class="emp-table-perms"><?= htmlspecialchars($empPermSummary($emp)) ?></td>
          <td><?= htmlspecialchars($activityStr) ?></td>
          <td>
            <?php if (PermissionMiddleware::can('employees.edit')): ?>
            <a href="/employees/<?= (int)$emp['id'] ?>/edit" class="btn btn-sm btn-secondary">Изменить</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div id="empEmptyFilter" class="empty-state emp-empty" style="display:none;">
  <div class="empty-icon">🔍</div>
  <div class="empty-text">Никого не найдено</div>
  <div class="empty-sub">Измените поиск или фильтр</div>
</div>

<?php if ($invites !== []): ?>
<section class="emp-pending-section" aria-labelledby="empPendingTitle">
  <div class="emp-pending-section-head">
    <div>
      <h2 id="empPendingTitle" class="emp-section-title">Ожидают подключения</h2>
      <p class="muted emp-pending-sub">Приглашения в Telegram · <?= $pendingCount ?></p>
    </div>
    <span class="emp-pending-badge">⏳</span>
  </div>
  <div class="emp-pending-list">
  <?php foreach ($invites as $inv):
    $label = PermissionRegistry::ROLE_LABELS[$inv['role']] ?? $inv['role'];
    $roleClass = 'badge-role-' . preg_replace('/[^a-z]/', '', (string)$inv['role']);
    $expires = date('d.m.Y', strtotime($inv['expires_at']));
    ?>
    <article class="emp-pending-card">
      <div class="emp-pending-icon">✈️</div>
      <div class="emp-pending-body">
        <div class="emp-name"><?= htmlspecialchars($inv['display_name']) ?></div>
        <div class="emp-badges">
          <span class="badge <?= htmlspecialchars($roleClass) ?>"><?= htmlspecialchars($label) ?></span>
          <span class="badge badge-trial">До <?= htmlspecialchars($expires) ?></span>
        </div>
      </div>
      <?php if (PermissionMiddleware::can('employees.edit')): ?>
      <form method="POST" action="/employees/invites/<?= (int)$inv['id'] ?>/revoke" class="emp-pending-revoke">
        <?= \App\Helpers\Csrf::field() ?>
        <button type="submit" class="btn btn-secondary btn-sm">Отменить</button>
      </form>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php endif; ?>
</div>

<script>
(function () {
  var search = document.getElementById('empSearch');
  var filters = document.getElementById('empFilters');
  var empty = document.getElementById('empEmptyFilter');
  var rows = document.querySelectorAll('.emp-row');
  var state = { q: '', filter: 'all' };

  function apply() {
    var visible = 0;
    rows.forEach(function (row) {
      var blob = (row.getAttribute('data-search') || '').toLowerCase();
      var st = row.getAttribute('data-status') || 'active';
      var okQ = !state.q || blob.indexOf(state.q) !== -1;
      var okF = state.filter === 'all' || st === state.filter;
      var show = okQ && okF;
      row.style.display = show ? '' : 'none';
      if (show) visible++;
    });
    if (empty) empty.style.display = rows.length && visible === 0 ? '' : 'none';
  }

  if (search) {
    search.addEventListener('input', function () {
      state.q = (search.value || '').trim().toLowerCase();
      apply();
    });
  }
  if (filters) {
    filters.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-filter]');
      if (!btn) return;
      filters.querySelectorAll('.chip').forEach(function (c) { c.classList.remove('active'); });
      btn.classList.add('active');
      state.filter = btn.getAttribute('data-filter');
      apply();
    });
  }

  var copyBtn = document.getElementById('empCopyInvite');
  var linkInput = document.getElementById('empInviteLink');
  var toast = document.getElementById('empCopyToast');
  if (copyBtn && linkInput) {
    copyBtn.addEventListener('click', function () {
      var text = linkInput.value;
      function done(ok) {
        if (toast) toast.textContent = ok ? 'Ссылка скопирована' : 'Выделите ссылку и скопируйте вручную';
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () { done(true); }).catch(function () {
          linkInput.select();
          done(false);
        });
      } else {
        linkInput.select();
        try { document.execCommand('copy'); done(true); } catch (err) { done(false); }
      }
    });
  }
})();
</script>
