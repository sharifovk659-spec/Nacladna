<?php

use App\Middleware\PermissionMiddleware;

$inviteLink = $_SESSION['agent_invite_link'] ?? null;
unset($_SESSION['agent_invite_link']);

$agDisplayName = static function (array $a): string {
    return trim((string)($a['display_name'] ?: trim(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? ''))));
};

$agInitials = static function (string $name): string {
    $name = trim($name);
    if ($name === '') {
        return '?';
    }
    $parts = preg_split('/\s+/u', $name, 2) ?: [];
    $a = mb_substr($parts[0], 0, 1);
    $b = isset($parts[1]) ? mb_substr($parts[1], 0, 1) : '';
    return mb_strtoupper($a . $b);
};

$agSearchBlob = static function (array $a) use ($agDisplayName): string {
    $name = $agDisplayName($a);
    $user = (string)($a['telegram_username'] ?? '');
    return mb_strtolower($name . ' ' . $user);
};

$activeCount = 0;
$inactiveCount = 0;
foreach ($agents as $a) {
    if (($a['status'] ?? '') === 'active') {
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
  <div class="emp-invite-banner-icon">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" width="22" height="22"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7z"/></svg>
  </div>
  <div>
    <h3>Ссылка для Telegram</h3>
    <p class="muted">Отправьте ссылку агенту — он откроет её в Telegram и подключится автоматически.</p>
    <div class="emp-invite-row">
      <input type="text" id="empInviteLink" readonly value="<?= htmlspecialchars($inviteLink) ?>" aria-label="Ссылка приглашения">
      <button type="button" class="btn btn-primary btn-sm" id="empCopyInvite">Копировать</button>
    </div>
    <div class="emp-copy-toast" id="empCopyToast" aria-live="polite"></div>
  </div>
</div>
<?php endif; ?>

<div class="emp-stats-row">
  <span class="emp-stat-pill"><strong><?= count($agents) ?></strong> агентов</span>
  <span class="emp-stat-pill emp-stat-green"><strong><?= $activeCount ?></strong> активных</span>
  <?php if ($pendingCount > 0): ?>
  <span class="emp-stat-pill emp-stat-amber"><strong><?= $pendingCount ?></strong> ожидают</span>
  <?php endif; ?>
</div>

<div class="emp-toolbar-card">
  <div class="emp-search-wrap search-bar">
    <input type="search" id="empSearch" class="emp-search-input" placeholder="Поиск по имени..." autocomplete="off" enterkeyhint="search">
  </div>
  <?php if ($canCreate): ?>
  <a href="/agents/create" class="btn btn-primary emp-add-btn">+ Добавить агента</a>
  <?php endif; ?>
  <?php if (\App\Middleware\PermissionMiddleware::can('agent_stock.view')): ?>
  <a href="/agents/stock" class="btn btn-outline">Контроль агентов</a>
  <?php endif; ?>
  <div class="filter-chips emp-filter-pills" id="empFilters">
    <button type="button" class="chip active" data-filter="all">Все</button>
    <button type="button" class="chip" data-filter="active">Активные</button>
    <button type="button" class="chip" data-filter="inactive">Заблокированные</button>
  </div>
</div>

<?php if ($agents === [] && $invites === []): ?>
<div class="empty-state emp-empty">
  <div class="empty-text">Агентов пока нет</div>
  <div class="empty-sub">Добавьте торгового представителя через приглашение в Telegram</div>
  <?php if ($canCreate): ?>
  <a href="/agents/create" class="btn btn-primary mt-16">+ Добавить агента</a>
  <?php endif; ?>
</div>
<?php else: ?>

<div class="emp-list mobile-list emp-mobile-list">
<?php foreach ($agents as $a):
    $name = $agDisplayName($a);
    $active = ($a['status'] ?? '') === 'active';
    $activityTs = $a['last_activity_at'] ?: $a['last_login_at'] ?? null;
    $activityStr = $activityTs ? date('d.m.Y H:i', strtotime((string)$activityTs)) : '—';
    $tgLine = $a['telegram_username'] ? '@' . $a['telegram_username'] : 'Telegram подключён';
    ?>
  <a href="/agents/<?= (int)$a['id'] ?>" class="emp-card-premium emp-row" style="text-decoration:none;color:inherit;display:block;"
     data-status="<?= $active ? 'active' : 'inactive' ?>"
     data-search="<?= htmlspecialchars($agSearchBlob($a)) ?>">
    <div class="emp-card-top">
      <div class="emp-avatar emp-avatar-lg" aria-hidden="true"><?= htmlspecialchars($agInitials($name)) ?></div>
      <div class="emp-card-main">
        <div class="emp-name"><?= htmlspecialchars($name) ?></div>
        <div class="emp-tg"><?= htmlspecialchars($tgLine) ?></div>
        <div class="emp-badges">
          <span class="badge badge-role-salesagent">Торговый представитель</span>
          <span class="badge badge-<?= $active ? 'active' : 'inactive' ?>"><?= $active ? 'Активен' : 'Заблокирован' ?></span>
        </div>
      </div>
      <span class="chev">›</span>
    </div>
    <div class="emp-activity-row">
      <span>Активность: <strong><?= htmlspecialchars($activityStr) ?></strong></span>
    </div>
  </a>
<?php endforeach; ?>
</div>

<div class="emp-desktop-panel desktop-only">
  <div class="emp-desktop-panel-head">
    <h3>Список агентов</h3>
    <span class="muted"><?= count($agents) ?> чел.</span>
  </div>
  <div class="table-wrap">
    <table class="data-table emp-data-table" id="empDesktopTable">
      <thead>
        <tr>
          <th>Агент</th>
          <th>Статус</th>
          <th>Активность</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($agents as $a):
          $name = $agDisplayName($a);
          $active = ($a['status'] ?? '') === 'active';
          $activityTs = $a['last_activity_at'] ?: $a['last_login_at'] ?? null;
          $activityStr = $activityTs ? date('d.m.Y H:i', strtotime((string)$activityTs)) : '—';
          ?>
        <tr class="emp-row emp-table-row"
            data-status="<?= $active ? 'active' : 'inactive' ?>"
            data-search="<?= htmlspecialchars($agSearchBlob($a)) ?>">
          <td>
            <div class="emp-table-person">
              <div class="emp-avatar"><?= htmlspecialchars($agInitials($name)) ?></div>
              <div>
                <strong><?= htmlspecialchars($name) ?></strong>
                <div class="emp-tg"><?= $a['telegram_username'] ? '@' . htmlspecialchars($a['telegram_username']) : 'Telegram подключён' ?></div>
              </div>
            </div>
          </td>
          <td>
            <span class="badge badge-<?= $active ? 'active' : 'inactive' ?>">
              <?= $active ? 'Активен' : 'Заблокирован' ?>
            </span>
          </td>
          <td><?= htmlspecialchars($activityStr) ?></td>
          <td>
            <a href="/agents/<?= (int)$a['id'] ?>" class="btn btn-sm btn-secondary">Карточка</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div id="empEmptyFilter" class="empty-state emp-empty" style="display:none;">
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
  </div>
  <div class="emp-pending-list">
  <?php foreach ($invites as $inv):
    $expires = date('d.m.Y', strtotime($inv['expires_at']));
    ?>
    <article class="emp-pending-card">
      <div class="emp-pending-body">
        <div class="emp-name"><?= htmlspecialchars($inv['display_name']) ?></div>
        <div class="emp-badges">
          <span class="badge badge-role-salesagent">Торговый представитель</span>
          <span class="badge badge-trial">До <?= htmlspecialchars($expires) ?></span>
        </div>
      </div>
      <?php if (PermissionMiddleware::can('agents.edit')): ?>
      <form method="POST" action="/agents/invites/<?= (int)$inv['id'] ?>/revoke" class="emp-pending-revoke">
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
