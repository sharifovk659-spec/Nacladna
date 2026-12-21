<?php
/** Message history of the open ticket. Needs $t. */
use App\Controllers\Admin\AdminAuthController as AA;
$h = fn($v) => htmlspecialchars((string)$v);
$day = '';
foreach ($t['messages'] as $m):
    $date = date('d.m.Y', strtotime($m['created_at']));
    if ($date !== $day) { $day = $date; echo '<div class="sc-day">' . $date . '</div>'; }
    $mine = $m['author_type'] === 'admin';
    $url = '/admin/support/file/' . (int)$m['id'];
    $mime = (string)$m['file_mime'];
?>
<div class="sc-msg<?= $mine ? ' mine' : '' ?>" data-testid="msg">
  <b><?= $h($m['author_name']) ?></b>
  <?php if ($m['file_path']): ?>
    <?php if (str_starts_with($mime, 'image/')): ?><a href="<?= $url ?>" target="_blank" rel="noopener"><img src="<?= $url ?>" alt="<?= $h($m['file_name']) ?>" loading="lazy"></a>
    <?php elseif (str_starts_with($mime, 'audio/')): ?><audio controls preload="none" src="<?= $url ?>"></audio>
    <?php elseif ($mime === 'video/mp4' || $mime === 'video/webm'): ?><video controls preload="metadata" src="<?= $url ?>"></video>
    <?php else: ?><a class="sc-file" href="<?= $url ?>"><?= $h($m['file_name']) ?> · <?= number_format((int)$m['file_size'] / 1024, 0, '.', ' ') ?> КБ</a><?php endif; ?>
  <?php endif; ?>
  <?php if ($m['body'] !== ''): ?><div class="sc-text"><?= $h($m['body']) ?></div><?php endif; ?>
  <small><?= date('H:i', strtotime($m['created_at'])) ?><?php if ($mine && $m['delivery'] !== 'none'): ?> · <span class="dlv dlv-<?= $m['delivery'] ?>" data-testid="delivery"><?=
      ['pending' => 'Ожидает отправки', 'sending' => 'Отправляется', 'sent' => 'Доставлено в Telegram', 'failed' => 'Не доставлено'][$m['delivery']] ?></span><?php endif; ?></small>
  <?php if ($m['delivery'] === 'failed'): ?>
    <small class="sc-err"><?= $h($m['error']) ?></small>
    <?php if (AA::can('support')): ?><form method="POST" action="/admin/support/<?= (int)$t['id'] ?>/retry/<?= (int)$m['id'] ?>"><?= \App\Helpers\Csrf::field() ?><button type="submit" class="btn2" data-testid="retry">Повторить</button></form><?php endif; ?>
  <?php endif; ?>
</div>
<?php endforeach; ?>
