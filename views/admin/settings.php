<?php require __DIR__ . '/_h.php'; use App\Controllers\Admin\AdminAuthController as AA; $ro = AA::can('manage') ? '' : 'disabled'; ?>
<div class="cols">
<div class="card"><h2>Подписки</h2><form method="POST" action="/admin/settings" data-testid="settings-form"><?= $csrf() ?>
<?php foreach (['trial_days' => 'Пробный период, дней (для новых компаний)', 'grace_days' => 'Отсрочка после окончания, дней', 'notify_days' => 'Предупреждать за, дней'] as $k => $label): ?>
<div class="field"><label for="s_<?= $k ?>"><?= $label ?></label><input id="s_<?= $k ?>" type="number" name="<?= $k ?>" value="<?= $h($s[$k]) ?>" <?= $ro ?>></div><?php endforeach; ?>
<div class="field"><label for="s_pi">Инструкция по оплате (видит клиент)</label><textarea id="s_pi" name="payment_instructions" rows="4" <?= $ro ?>><?= $h($s['payment_instructions']) ?></textarea></div>
<div class="field"><label for="s_sc">Канал поддержки (Telegram, телефон)</label><input id="s_sc" name="support_contact" maxlength="100" value="<?= $h($s['support_contact']) ?>" <?= $ro ?>></div>
<div class="kv"><span>Валюта</span><b>TJS</b></div>
<button type="submit" <?= $ro ?>>Сохранить</button></form>
<h2 style="margin-top:16px">Режим обслуживания</h2><p class="sub">Сейчас: <b data-testid="maintenance-state"><?= $maintenance ? 'включён' : 'выключен' ?></b>. CRM и сайт отвечают 503, консоль администратора работает.</p>
<form method="POST" action="/admin/maintenance" data-testid="maintenance-form" <?= $maintenance ? '' : 'onsubmit="return confirm(\'Остановить CRM и сайт для всех клиентов?\')"' ?>><?= $csrf() ?><input type="hidden" name="mode" value="<?= $maintenance ? 'off' : 'on' ?>"><button class="<?= $maintenance ? '' : 'danger' ?>" type="submit" <?= $ro ?>><?= $maintenance ? 'Выключить' : 'Включить' ?></button></form></div>
<div class="card"><h2>Администраторы и роли</h2><p class="sub">superadmin — всё; billing — оплаты и подписки; support — только просмотр. Главный администратор из .env всегда superadmin.</p>
<?php foreach ($admins as $a): ?><form method="POST" action="/admin/admins" class="inline"><?= $csrf() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><b><?= $h($a['username']) ?></b>
<select name="role" aria-label="Роль <?= $h($a['username']) ?>" <?= $ro ?>><?php foreach (['superadmin', 'billing', 'support'] as $r): ?><option <?= $a['role'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select>
<label><input type="checkbox" name="is_active" value="1" <?= $a['is_active'] ? 'checked' : '' ?> <?= $ro ?>> активен</label><input type="password" name="password" placeholder="новый пароль" aria-label="Новый пароль <?= $h($a['username']) ?>" autocomplete="new-password" <?= $ro ?>><button class="btn2" type="submit" <?= $ro ?>>Сохранить</button></form><?php endforeach; ?>
<?php if (!$ro): ?><h2>Новый администратор</h2><form method="POST" action="/admin/admins" class="inline" data-testid="admin-form"><?= $csrf() ?><input name="username" placeholder="логин" aria-label="Логин" required><input type="password" name="password" placeholder="пароль (≥10)" aria-label="Пароль" required autocomplete="new-password"><select name="role" aria-label="Роль"><option>support</option><option>billing</option><option>superadmin</option></select><button type="submit">Добавить</button></form><?php endif; ?>
</div></div>
<div class="card" data-testid="widget-settings"><h2>Виджет поддержки</h2><p class="sub">Показывается на всех страницах маркетингового сайта. Нажмите на кнопку в предпросмотре, чтобы открыть меню.</p>
<form method="POST" action="/admin/settings/widget" data-testid="widget-form"><?= $csrf() ?>
<style>.sw-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(380px,100%),1fr));gap:16px;margin-bottom:14px}.sw-card{border:2px solid #e1ece6;border-radius:16px;padding:12px;min-width:0}.sw-card:has(input:checked){border-color:#16845B}.sw-head{display:flex;justify-content:space-between;gap:8px;align-items:center;flex-wrap:wrap}.sw-badge{background:#16845B;color:#fff;border-radius:999px;padding:3px 10px;font-size:12px;font-weight:700}.sw-card iframe{display:block;width:100%;max-width:100%;height:470px;border:1px solid #e1ece6;border-radius:12px;margin:10px auto}.sw-modes button[aria-pressed=false]{opacity:.55}.sw-pick{display:flex;gap:8px;align-items:center;font-weight:700;cursor:pointer}</style>
<div class="sw-grid"><?php foreach (\App\Services\SupportWidget::VARIANTS as $v => $name): $src = '/admin/settings/widget-preview?v=' . $v; ?>
<div class="sw-card" data-widget-card="<?= $v ?>"><div class="sw-head"><b>Вариант <?= $v ?> — <?= $h($name) ?></b><?php if ($widgetVariant === (int)$v): ?><span class="sw-badge" data-testid="widget-active">Активен</span><?php endif; ?></div>
<div class="sw-modes"><button type="button" class="btn2" data-widget-mode="desktop" aria-pressed="true">Desktop</button> <button type="button" class="btn2" data-widget-mode="mobile" aria-pressed="false">Mobile</button></div>
<iframe title="Предпросмотр варианта <?= $v ?>" data-base="<?= $src ?>" src="<?= $src ?>&mode=desktop"></iframe>
<label class="sw-pick"><input type="radio" name="widget_variant" value="<?= $v ?>" <?= $widgetVariant === (int)$v ? 'checked' : '' ?> <?= $ro ?>> Выбрать</label></div>
<?php endforeach; ?></div>
<button type="submit" <?= $ro ?>>Сохранить настройки</button></form></div>
<script src="/assets/js/widget-admin.js" defer></script>
