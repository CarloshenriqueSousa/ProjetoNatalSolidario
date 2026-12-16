// Páginas de impressão sem o app.js (fichas e relatório): botão imprimir, filtros que se enviam sozinhos e
// impressão automática (?auto=1, script com data-auto). Arquivo à parte: a CSP não permite script inline.
document.addEventListener('click', function (e) { if (e.target.closest('[data-print]')) window.print(); });
document.addEventListener('change', function (e) { var f = e.target.closest('form[data-autosubmit]'); if (f) f.submit(); });
if (document.currentScript && document.currentScript.hasAttribute('data-auto')) {
  window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
}
