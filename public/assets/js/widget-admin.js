/* Super Admin: Desktop / Mobile switch of the two support widget previews. */
document.querySelectorAll('[data-widget-mode]').forEach(function (b) {
  b.addEventListener('click', function () {
    var card = b.closest('[data-widget-card]'), mode = b.dataset.widgetMode, frame = card.querySelector('iframe');
    card.querySelectorAll('[data-widget-mode]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    frame.style.width = mode === 'mobile' ? '368px' : '100%';
    frame.src = frame.dataset.base + '&mode=' + mode;
  });
});
