<?php
/** PHASE 14 — shared components of the public site. Needs $t, $h from SiteController::render(). */
$icon = static function (string $n): string {
    $p = [
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>', 'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'x' => '<path d="M7 7l10 10M17 7L7 17"/>', 'shield' => '<path d="M12 3l7 3v5c0 5-3.5 8.5-7 10-3.5-1.5-7-5-7-10V6zM9 12l2.2 2.2L15.5 10"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 4.5-5.5 8-5.5s6.500 1.500 8 5.500"/>',
        'at' => '<circle cx="12" cy="12" r="4"/><path d="M16 8v5a2.5 2.5 0 0 0 5 0v-1a9 9 0 1 0-4 7.5"/>',
        'chat' => '<path d="M4 5h16v11H10l-5 4v-4H4zM8 9h8M8 12h5"/>', 'mail' => '<path d="M3 6h18v12H3zM3.5 7l8.5 6 8.5-6"/>',
        'phone' => '<path d="M6 3h4l1.500 5-2.500 1.5a12 12 0 0 0 5.500 5.5l1.5-2.500 5 1.500v4a2 2 0 0 1-2 2A16 16 0 0 1 4 5a2 2 0 0 1 2-2z"/>',
        'whatsapp' => '<path d="M4 20l1.3-4A8.500 8.500 0 1 1 8.5 19zM9 8.500c0 3.500 3 6.500 6.500 6.500l1-1.500-2.200-1-1 1c-1.200-.500-2.300-1.600-2.800-2.800l1-1-1-2.200z"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.500a2.500 2.500 0 1 1 3.500 2.300c-.700.300-1 .900-1 1.700M12 17h.01"/>',
        'send' => '<path d="M21 4L3 11.5l6 2.2L11.5 20l3-4 4.5 3.5zM9 13.7L21 4"/>', 'doc' => '<path d="M7 3h7l4 4v14H7zM14 3v4h4M10 12h5M10 16h5"/>',
    ];
    return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true">' . ($p[$n] ?? $p['check']) . '</svg>';
};
/** Responsive, size-stable picture from public/assets/images/site. */
$img = static function (string $name, string $alt, bool $eager = false, string $sizes = '(max-width:900px) 92vw, 540px', string $class = '') use ($h): string {
    $dir = ROOT_DIR . '/public/assets/images/site/';
    $size = @getimagesize($dir . $name . '.webp');
    if (!$size) { return ''; }
    [$w, $hh] = $size;
    $v = '?v=' . (int)@filemtime($dir . $name . '.webp');
    $set = is_file($dir . $name . '-s.webp')
        ? ' srcset="/assets/images/site/' . $name . '-s.webp' . $v . ' ' . intdiv($w, 2) . 'w, /assets/images/site/' . $name . '.webp' . $v . ' ' . $w . 'w" sizes="' . $sizes . '"' : '';
    return '<img src="/assets/images/site/' . $name . '.webp' . $v . '"' . $set . ' width="' . $w . '" height="' . $hh . '" alt="' . $h($alt) . '"'
        . ($eager ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async"' . ($class !== '' ? ' class="' . $class . '"' : '') . '>';
};
$list = static function (array $items) use ($h, $icon): string {
    return '<ul class="ticks">' . implode('', array_map(static fn($x) => '<li>' . $icon('check') . '<span>' . $h($x) . '</span></li>', $items)) . '</ul>';
};
$faqItem = static fn(string $q, string $a): string => '<details class="faq"><summary><span>' . $h($q) . '</span></summary><p>' . $h($a) . '</p></details>';
$head = static function (string $kicker, string $title, string $text = '') use ($h): string {
    return '<header class="sec-head reveal"><p class="kicker">' . $h($kicker) . '</p><h2>' . $h($title) . '</h2>' . ($text !== '' ? '<p>' . $h($text) . '</p>' : '') . '</header>';
};
/** Inner-page hero with the page's only h1. */
$hero = static function (string $kicker, string $title, string $lead, string $art = '', string $actions = '') use ($h): string {
    return '<section class="page-hero' . ($art === '' ? ' solo' : '') . '"><div class="wrap ph-grid"><div class="ph-text"><p class="kicker">' . $h($kicker) . '</p><h1>' . $h($title) . '</h1><p class="lead">' . $h($lead) . '</p>'
        . ($actions !== '' ? '<div class="actions">' . $actions . '</div>' : '') . '</div>' . ($art !== '' ? '<div class="ph-art">' . $art . '</div>' : '') . '</div></section>';
};
$btn = static fn(string $href, string $label, string $class = ''): string => '<a class="btn ' . $class . '" href="' . $h($href) . '">' . $h($label) . '</a>';
$sample = '<span class="sample">' . $h($t('Пример данных', 'Маълумоти намунавӣ')) . '</span>';
