<?php $h = fn($v) => htmlspecialchars((string)$v); use App\Services\SupportService as S; use App\Helpers\Csrf; ?>
<div style="max-width:720px">
  <?php if ($flashError): ?><div class="alert alert-error"><?= $h($flashError) ?></div><?php endif; ?>
  <p><a href="/support">← Все обращения</a></p>
  <div class="card" style="padding:14px">
    <h3 style="overflow-wrap:anywhere"><?= $h($ticket['subject']) ?></h3>
    <p class="muted"><?= $h(S::number((int)$ticket['id'])) ?> · <?= $h(S::TENANT_STATUS[$ticket['status']]) ?></p>
    <?php foreach ($ticket['messages'] as $m): ?>
    <div style="padding:10px 0;border-top:1px solid #eef1f0" data-testid="msg">
      <b><?= $m['author_type'] === 'admin' ? 'Поддержка SAVFIN' : $h($m['author_name']) ?></b> <small class="muted"><?= $h(date('d.m.Y H:i', strtotime($m['created_at']))) ?></small>
      <div style="white-space:pre-line;overflow-wrap:anywhere"><?= $h($m['body']) ?></div>
      <?php if ($m['file_path']): ?><a href="/support/file/<?= (int)$m['id'] ?>" target="_blank" rel="noopener">Файл: <?= $h($m['file_name']) ?></a><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php if ($ticket['status'] !== 'closed'): ?>
  <form class="card" style="padding:14px" method="POST" action="/support/<?= (int)$ticket['id'] ?>/reply" data-testid="reply-form"><?= Csrf::field() ?>
    <div class="form-group"><label class="form-label" for="r_body">Ваш ответ</label><textarea id="r_body" class="form-control" name="body" rows="3" maxlength="2000" required></textarea></div>
    <button type="submit" class="btn btn-primary btn-full">Отправить</button>
  </form>
  <?php endif; ?>
</div>
