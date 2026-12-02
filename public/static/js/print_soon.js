// Opens the print dialog shortly after a document page loads (old inline window.onload script).
(function () {
  var delay = Number((document.currentScript && document.currentScript.dataset.delay) || 400);
  window.addEventListener('load', function () { setTimeout(function () { window.print(); }, delay); });
})();
