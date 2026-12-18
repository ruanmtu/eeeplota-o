<?php /* v122: se uma foto falhar (servidor ocupado por um instante), o navegador tenta de novo até 3 vezes */ ?>
<script>
(function () {
  function tentar(img) {
    var n = +(img.dataset.tentativa || 0), orig = img.dataset.srcOrig || img.getAttribute('src');
    if (n >= 3 || !orig || orig.indexOf('data:') === 0) return;
    img.dataset.tentativa = n + 1; img.dataset.srcOrig = orig;
    setTimeout(function () { img.src = orig + (orig.indexOf('?') >= 0 ? '&' : '?') + 't=' + (n + 1); }, 800 * (n + 1));
  }
  document.addEventListener('error', function (e) { if (e.target && e.target.tagName === 'IMG') tentar(e.target); }, true);
  /* fotos que falharam antes deste aviso existir */
  window.addEventListener('load', function () {
    Array.prototype.forEach.call(document.images, function (img) { if (img.complete && img.naturalWidth === 0 && img.getAttribute('src') && !img.dataset.tentativa) tentar(img); });
  });
})();
</script>
