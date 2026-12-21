<?php
/** Shared pieces of the public lead forms: messages, floating-label fields, submit button, success text. */
$errors = [
  'name' => $t('Укажите имя (не меньше 2 букв).', 'Номро нависед (камаш 2 ҳарф).'),
  'contact' => $t('Укажите телефон, e-mail или @username в Telegram.', 'Телефон, e-mail ё @username-и Telegram-ро нависед.'),
  'consent' => $t('Нужно согласие на обработку данных.', 'Розигӣ барои коркарди маълумот лозим аст.'),
  'rate' => $t('Слишком много заявок. Повторите позже.', 'Дархостҳо зиёданд. Дертар такрор кунед.'),
  'server' => $t('Не удалось сохранить. Повторите позже.', 'Сабт нашуд. Дертар такрор кунед.'),
];
$thanks = $t('Спасибо! Ваше сообщение получено. Мы свяжемся с вами.', 'Ташаккур! Паёми шумо қабул шуд. Мо бо шумо тамос мегирем.');
$formAttrs = 'class="lead-form" data-testid="lead-form" data-e-name="' . $h($errors['name']) . '" data-e-contact="' . $h($errors['contact']) . '" data-e-consent="' . $h($errors['consent']) . '"';
$field = static function (string $name, string $label, string $ico, string $auto, bool $required, int $max, bool $area = false) use ($h, $old, $icon, $error): string {
    $id = 'f_' . $name;
    $bad = $error === $name;
    $attrs = ' id="' . $id . '" name="' . $name . '" maxlength="' . $max . '" placeholder=" " autocomplete="' . $auto . '" aria-describedby="' . $id . '_msg"'
        . ($required ? ' required' : '') . ($bad ? ' aria-invalid="true"' : '');
    $value = $h($old[$name] ?? '');
    $control = $area ? '<textarea' . $attrs . '>' . $value . '</textarea>' : '<input' . $attrs . ' value="' . $value . '">';
    return '<div class="field' . ($area ? ' area' : '') . '">' . $control . '<label for="' . $id . '">' . $h($label) . '</label>' . $icon($ico)
        . '<small class="field-msg" id="' . $id . '_msg"></small></div>';
};
$submit = static fn(string $label): string => '<button class="btn lg" type="submit">' . $icon('send') . '<span class="spin" aria-hidden="true"></span><span>' . $h($label) . '</span></button>';
?>
<?php if ($error): ?><p class="alert" role="alert" data-testid="form-error"><?= $h($errors[$error] ?? $errors['server']) ?></p><?php endif; ?>
