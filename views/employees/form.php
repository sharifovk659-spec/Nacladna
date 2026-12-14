<?php

use App\Middleware\CurrentCompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Services\PermissionRegistry;

$actorRole = CurrentCompanyMiddleware::role();
$assignable = ['admin', 'manager', 'cashier', 'accountant'];
$roleOptions = array_values(array_filter($assignable, fn ($r) => PermissionRegistry::canAssignRole($actorRole, $r)));
$error = $_SESSION['employee_error'] ?? null;
unset($_SESSION['employee_error']);
$isEdit = ($mode ?? '') === 'edit';
$effective = $isEdit ? Permission::effectiveForMembership($employee) : [];
$overrides = $overrides ?? [];
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);

$permLabels = [
    'dashboard.view' => 'Просмотр главной',
    'clients.view' => 'Клиенты: просмотр',
    'clients.create' => 'Клиенты: создание',
    'clients.edit' => 'Клиенты: редактирование',
    'clients.delete' => 'Клиенты: удаление',
    'products.view' => 'Товары: просмотр',
    'products.create' => 'Товары: создание',
    'products.edit' => 'Товары: редактирование',
    'products.delete' => 'Товары: удаление',
    'invoices.view' => 'Накладные: просмотр',
    'invoices.create' => 'Накладные: создание',
    'invoices.edit' => 'Накладные: редактирование',
    'invoices.cancel' => 'Накладные: отмена',
    'invoices.delete' => 'Накладные: удаление',
    'invoices.print' => 'Накладные: печать/PDF',
    'invoices.share' => 'Накладные: публикация',
    'payments.view' => 'Платежи: просмотр',
    'payments.create' => 'Платежи: создание',
    'debts.view' => 'Долги: просмотр',
    'debts.manage' => 'Долги: управление',
    'reports.view' => 'Отчёты',
    'settings.view' => 'Настройки: просмотр',
    'settings.edit' => 'Настройки: изменение',
    'subscription.view' => 'Подписка',
    'employees.view' => 'Сотрудники: просмотр',
    'employees.create' => 'Сотрудники: добавление',
    'employees.edit' => 'Сотрудники: редактирование',
    'employees.disable' => 'Сотрудники: отключение',
    'employees.permissions' => 'Сотрудники: права доступа',
];

$moduleTitles = [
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

$roleDescriptions = [
    'admin' => 'Почти все разделы и сотрудники',
    'manager' => 'Продажи, клиенты, товары',
    'cashier' => 'Накладные и оплаты',
    'accountant' => 'Просмотр и отчёты',
];

$displayName = $isEdit
    ? trim((string)($employee['display_name'] ?: trim(($employee['first_name'] ?? '') . ' ' . ($employee['last_name'] ?? ''))))
    : '';
$initials = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1) . (mb_strpos($displayName, ' ') !== false ? mb_substr($displayName, (int)mb_strpos($displayName, ' ') + 1, 1) : '')) : '?';

$permsByModule = [];
foreach (PermissionRegistry::ALL as $slug) {
    $mod = explode('.', $slug, 2)[0];
    $permsByModule[$mod][] = $slug;
}

$selectedRole = $isEdit ? (string)($employee['role'] ?? '') : ($roleOptions[0] ?? 'cashier');
if (!$isEdit && isset($_POST['role'])) {
    $selectedRole = (string)$_POST['role'];
}
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" data-autohide><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="emp-form-layout">
  <form method="POST" action="<?= $isEdit ? '/employees/' . (int)$employee['id'] : '/employees' ?>" id="empForm">
    <?= \App\Helpers\Csrf::field() ?>

    <?php if ($isEdit): ?>
    <div class="card emp-form-card">
      <div class="emp-profile-head">
        <div class="emp-avatar"><?= htmlspecialchars($initials) ?></div>
        <div style="min-width:0;">
          <div class="emp-name"><?= htmlspecialchars($displayName) ?></div>
          <div class="emp-meta">
            <?= !empty($employee['telegram_username']) ? '@' . htmlspecialchars($employee['telegram_username']) : 'Telegram подключён' ?>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="card emp-form-card">
      <div class="form-group">
        <label class="form-label" for="display_name">Имя в компании</label>
        <input type="text" name="display_name" id="display_name" class="form-control" required maxlength="200"
          placeholder="Как отображать в списке"
          value="<?= htmlspecialchars($isEdit ? (string)($employee['display_name'] ?: $employee['first_name']) : '') ?>">
      </div>

      <?php if ($isEdit && (string)$employee['role'] === 'owner'): ?>
        <div class="form-group">
          <span class="form-label">Роль</span>
          <p class="badge badge-role-owner" style="margin-top:6px;">Владелец</p>
        </div>
      <?php elseif ($roleOptions !== []): ?>
        <div class="form-group">
          <span class="form-label">Роль</span>
          <div class="role-picker">
            <?php foreach ($roleOptions as $r):
              $checked = $selectedRole === $r;
              ?>
            <label class="role-option">
              <input type="radio" name="role" value="<?= htmlspecialchars($r) ?>" <?= $checked ? 'checked' : '' ?> required>
              <div class="role-option-inner">
                <div class="role-option-title"><?= htmlspecialchars(PermissionRegistry::ROLE_LABELS[$r] ?? $r) ?></div>
                <div class="role-option-desc"><?= htmlspecialchars($roleDescriptions[$r] ?? '') ?></div>
              </div>
            </label>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($isEdit && (string)$employee['role'] !== 'owner' && PermissionMiddleware::can('employees.disable')): ?>
        <div class="form-group">
          <span class="form-label">Статус</span>
          <div class="status-toggle" id="statusToggle">
            <label class="active-on">
              <input type="radio" name="status" value="active" <?= ($employee['status'] ?? '') === 'active' ? 'checked' : '' ?>>
              <span>Активен</span>
            </label>
            <label class="active-off">
              <input type="radio" name="status" value="inactive" <?= ($employee['status'] ?? '') === 'inactive' ? 'checked' : '' ?>>
              <span>Отключён</span>
            </label>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!$isEdit): ?>
    <div class="emp-telegram-note">
      <div class="emp-telegram-note-icon">✈️</div>
      <div>
        <strong style="display:block;margin-bottom:4px;">Приглашение через Telegram</strong>
        <span class="muted" style="font-size:13px;line-height:1.45;">
          После создания вы получите ссылку. Сотрудник откроет её в Telegram — аккаунт привяжется автоматически, без пароля.
        </span>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($isEdit && !empty($canPermissions) && (string)$employee['role'] !== 'owner'): ?>
    <div class="card emp-form-card span-2">
      <h3 style="font-size:16px;font-weight:700;margin-bottom:6px;">Дополнительные права</h3>
      <p class="muted" style="font-size:13px;margin-bottom:14px;">
        Отметьте только отличия от роли. «По роли» — без переопределения.
      </p>
      <div class="perm-groups">
        <?php foreach ($permsByModule as $mod => $slugs): ?>
        <div class="perm-group-card">
          <div class="perm-group-head"><?= htmlspecialchars($moduleTitles[$mod] ?? $mod) ?></div>
          <?php foreach ($slugs as $slug):
            $checked = array_key_exists($slug, $overrides) ? ($overrides[$slug] ? '1' : '0') : '';
            $hasRole = in_array($slug, $effective, true);
            $tri = $checked === '' ? 'default' : ($checked === '1' ? 'on' : 'off');
            ?>
          <div class="perm-item">
            <span class="perm-item-name"><?= htmlspecialchars($permLabels[$slug] ?? $slug) ?></span>
            <div class="perm-tri" data-perm="<?= htmlspecialchars($slug) ?>">
              <label class="perm-tri-btn is-<?= $tri === 'default' ? 'default' : ($tri === 'on' ? 'on' : 'off') ?>" data-value="">
                <input type="radio" name="perm[<?= htmlspecialchars($slug) ?>]" value="" <?= $checked === '' ? 'checked' : '' ?>>
                <?= $hasRole ? 'Роль ✓' : 'Роль ✗' ?>
              </label>
              <label class="perm-tri-btn <?= $tri === 'on' ? 'is-on' : '' ?>" data-value="1">
                <input type="radio" name="perm[<?= htmlspecialchars($slug) ?>]" value="1" <?= $checked === '1' ? 'checked' : '' ?>>
                ✓
              </label>
              <label class="perm-tri-btn <?= $tri === 'off' ? 'is-off' : '' ?>" data-value="0">
                <input type="radio" name="perm[<?= htmlspecialchars($slug) ?>]" value="0" <?= $checked === '0' ? 'checked' : '' ?>>
                ✗
              </label>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="emp-form-actions">
      <a href="/employees" class="btn btn-secondary">Назад</a>
      <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить' : 'Создать приглашение' ?></button>
    </div>
  </form>
</div>

<script>
(function () {
  document.querySelectorAll('.perm-tri').forEach(function (wrap) {
    wrap.addEventListener('change', function (e) {
      if (!e.target.matches('input[type=radio]')) return;
      wrap.querySelectorAll('.perm-tri-btn').forEach(function (btn) {
        btn.classList.remove('is-default', 'is-on', 'is-off');
      });
      var label = e.target.closest('.perm-tri-btn');
      if (!label) return;
      var v = label.getAttribute('data-value');
      if (v === '1') label.classList.add('is-on');
      else if (v === '0') label.classList.add('is-off');
      else label.classList.add('is-default');
    });
  });

  var toggle = document.getElementById('statusToggle');
  if (toggle) {
    toggle.querySelectorAll('label').forEach(function (lab) {
      lab.addEventListener('click', function () {
        toggle.querySelectorAll('label').forEach(function (l) { l.style.background = ''; l.style.boxShadow = ''; });
        lab.style.background = 'var(--white)';
        lab.style.boxShadow = 'var(--shadow)';
      });
    });
  }
})();
</script>
