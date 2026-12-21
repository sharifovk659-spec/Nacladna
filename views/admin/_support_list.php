<?php
/** Conversation list. Needs $rows, $t, $f. */
use App\Services\SupportService as S;
$h = fn($v) => htmlspecialchars((string)$v);
$qs = http_build_query(array_filter($f));
$preview = static function (?string $last): string {
    [$kind, $body] = array_pad(explode('|', (string)$last, 2), 2, '');
    $label = ['photo' => 'Фото', 'voice' => 'Голосовое', 'video' => 'Видео', 'document' => 'Файл'][$kind] ?? '';
    return trim(($label !== '' ? '[' . $label . '] ' : '') . $body);
};
$when = static fn(string $v): string => date('Y-m-d', strtotime($v)) === date('Y-m-d') ? date('H:i', strtotime($v)) : date('d.m', strtotime($v));
foreach ($rows as $r):
    $name = $r['contact_name'] !== '' ? $r['contact_name'] : (string)$r['company_name'];
    $on = $t && (int)$t['id'] === (int)$r['id'];
?>
<a class="sc-item<?= $on ? ' on' : '' ?><?= $r['unread'] ? ' unread' : '' ?>" href="/admin/support/<?= (int)$r['id'] ?><?= $qs !== '' ? '?' . $h($qs) : '' ?>" data-testid="ticket-row">
  <span class="sc-ava src-<?= $r['source'] ?>" aria-hidden="true"><?= $h(mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1))) ?></span>
  <span class="sc-item-body">
    <span class="sc-line"><b><?= $h($name) ?></b><time><?= $h($when($r['updated_at'])) ?></time></span>
    <span class="sc-line"><span class="sc-prev"><?= $h($r['subject']) ?></span><?php if ($r['unread']): ?><em class="sc-count" data-testid="unread"><?= (int)$r['unread'] ?></em><?php endif; ?></span>
    <span class="sc-line"><span class="sc-prev muted"><?= $h($preview($r['last_message'])) ?></span></span>
    <span class="sc-tags"><i class="src-<?= $r['source'] ?>"><?= S::SOURCES[$r['source']] ?></i><i class="st-<?= $r['status'] ?>"><?= S::STATUS[$r['status']] ?></i><i><?= $h(S::number((int)$r['id'])) ?></i></span>
  </span>
</a>
<?php endforeach; ?>
<?php if (!$rows): ?><p class="sc-empty">Обращений нет.</p><?php endif; ?>
