<?php
$agentName = trim((string)($agent['display_name'] ?: trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))));
?>
<div class="emp-page">
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/agents/<?= (int)$agent['id'] ?>" class="btn btn-secondary btn-sm">← <?= htmlspecialchars($agentName) ?></a>
</div>

<?php if ($canManage): ?>
<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Назначить клиента</h3>
  <div class="search-bar" style="margin-bottom:8px;">
    <span class="search-icon">🔍</span>
    <input type="text" id="unassignedSearch" placeholder="Поиск клиента по имени или телефону..." autocomplete="off">
  </div>
  <div id="unassignedResults"></div>
</div>
<?php endif; ?>

<?php if (empty($assigned)): ?>
<div class="empty-state">
  <div class="empty-text">Клиентов пока не назначено</div>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($assigned as $c): ?>
<div class="list-item">
  <div class="list-item-icon cl-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($c['name'], 0, 1))) ?></div>
  <div class="list-item-body">
    <div class="list-item-title"><?= htmlspecialchars($c['name']) ?></div>
    <div class="list-item-sub"><?= htmlspecialchars($c['phone'] ?? '—') ?></div>
  </div>
  <div class="list-item-right">
    <?php if ((float)$c['current_debt'] > 0): ?>
    <div class="fw-700 text-red"><?= number_format((float)$c['current_debt'], 2, '.', ' ') ?> с.</div>
    <?php endif; ?>
    <?php if ($canManage): ?>
    <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/clients/<?= (int)$c['id'] ?>/remove" onsubmit="return confirm('Открепить клиента от агента?');">
      <?= \App\Helpers\Csrf::field() ?>
      <button type="submit" class="btn btn-sm btn-secondary">Открепить</button>
    </form>
    <?php endif; ?>
  </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>

<?php if ($canManage): ?>
<script>
const agentId = <?= (int)$agent['id'] ?>;
const csrfToken = <?= json_encode(\App\Helpers\Csrf::token()) ?>;
let searchTimer;
function escHtml(s) { return String(s).replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
document.getElementById('unassignedSearch').addEventListener('input', function () {
  clearTimeout(searchTimer);
  const q = this.value.trim();
  searchTimer = setTimeout(async () => {
    const res = await fetch(`/agents/${agentId}/clients/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const list = await res.json();
    const target = document.getElementById('unassignedResults');
    if (!Array.isArray(list) || !list.length) { target.innerHTML = '<div class="muted" style="padding:8px;">Ничего не найдено</div>'; return; }
    target.innerHTML = list.map((c) => `
      <form method="POST" action="/agents/${agentId}/clients" style="display:flex; justify-content:space-between; align-items:center; padding:8px; border-radius:10px; background:#fff; margin-bottom:6px; box-shadow:0 1px 4px rgba(0,0,0,.06);">
        <input type="hidden" name="_csrf_token" value="${csrfToken}">
        <input type="hidden" name="client_id" value="${c.id}">
        <span>${escHtml(c.name)}</span>
        <button type="submit" class="btn btn-sm btn-primary">Назначить</button>
      </form>`).join('');
  }, 350);
});
</script>
<?php endif; ?>
