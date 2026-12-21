/* Starts the vendored SAVFIN support widget from the JSON config printed by the server. */
(function () {
  var node = document.getElementById('savfin-support-config');
  if (!node || !window.SavfinSupport) { return; }
  var cfg = JSON.parse(node.textContent);
  if (cfg.preview) {
    delete cfg.preview;
    cfg.onSelect = function () { return false; }; // the admin preview never navigates
  }
  window.SavfinSupport.init(cfg);
})();
