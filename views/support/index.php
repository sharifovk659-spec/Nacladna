<?php $h = fn($v) => htmlspecialchars((string)$v); use App\Services\SupportService as S; use App\Helpers\Csrf; ?>
<div class="support-page" style="max-width:720px">
  <?php if ($flashSuccess): ?><div class="alert alert-success"><?= $h($flashSuccess) ?></div><?php endif; ?>
  <?php if ($flashError): ?><div class="alert alert-error" data-testid="flash-error"><?= $h($flashError) ?></div><?php endif; ?>
  <?php foreach ($access as $r): if ($r['status'] !== 'pending' && !$r['live']) { continue; } ?>
  <div class="card" data-testid="access-request" style="padding:14px">
    <h3><?= $r['live'] ? 'Открыт временный доступ поддержки' : 'Поддержка просит временный доступ' ?></h3>
    <p><?= $h($r['reason']) ?> · <?= (int)$r['minutes'] ?> мин. · <?= $h(S::number((int)$r['ticket_id'])) ?></p>
    <p class="muted">Открываются только метаданные: участники, роли, названия последних действий. Суммы, документы и пароли не передаются.</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php foreach ($r['live'] ? ['revoke' => 'Отозвать доступ'] : ['approve' => 'Разрешить', 'deny' => 'Отклонить'] as $a => $label): ?>
      <form method="POST" action="/support/access/<?= (int)$r['id'] ?>/<?= $a ?>" style="margin:0"><?= Csrf::field() ?><button type="submit" class="btn <?= $a === 'approve' ? 'btn-primary' : 'btn-secondary' ?>" data-act="<?= $a ?>"><?= $label ?></button></form>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
  <?php if ($botUrl !== ''): ?>
  <div class="card" style="padding:14px">
    <h3>Поддержка в Telegram</h3>
    <p class="muted">Можно отправить скриншот, голосовое сообщение или файл.</p>
    <a class="btn btn-secondary btn-full" href="<?= $h($botUrl) ?>" target="_blank" rel="noopener" data-testid="support-bot">Написать в Telegram</a>
  </div>
  <?php endif; ?>
  <div class="card" style="padding:14px">
    <h3>Новое обращение</h3>
    <form method="POST" action="/support" data-testid="ticket-form"><?= Csrf::field() ?>
      <div class="form-group"><label class="form-label" for="s_subject">Тема</label><input id="s_subject" class="form-control" name="subject" maxlength="150" required></div>
      <div class="form-group"><label class="form-label" for="s_body">Что случилось</label><textarea id="s_body" class="form-control" name="body" rows="3" maxlength="2000" required></textarea></div>
      <div class="form-group"><label class="form-label" for="s_pr">Приоритет</label><select id="s_pr" class="form-control" name="priority"><option value="normal">Обычный</option><option value="high">Срочно — не могу работать</option></select></div>
      <button type="submit" class="btn btn-primary btn-full">Отправить</button>
    </form>
    <?php if ($contact !== ''): ?><p class="muted">Связь: <?= $h($contact) ?></p><?php endif; ?>
  </div>
  <div class="card" style="padding:14px" data-testid="tickets">
    <h3>Мои обращения</h3>
    <?php if (!$tickets): ?><p class="muted">Обращений пока нет.</p><?php endif; ?>
    <?php foreach ($tickets as $t): ?>
    <a href="/support/<?= (int)$t['id'] ?>" style="display:flex;justify-content:space-between;gap:10px;padding:10px 0;border-bottom:1px solid #eef1f0;text-decoration:none;color:inherit;min-height:44px;overflow-wrap:anywhere">
      <span><?= $h(S::number((int)$t['id'])) ?> · <?= $h($t['subject']) ?></span><b style="white-space:nowrap"><?= $h(S::TENANT_STATUS[$t['status']]) ?></b></a>
    <?php endforeach; ?>
  </div>
</div>
