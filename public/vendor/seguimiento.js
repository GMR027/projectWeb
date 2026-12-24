// Seguimiento de pendientes: abre y enfoca el pendiente enlazado desde la campana (?item=clave).
(() => {
  const sel = new URLSearchParams(location.search).get('item');
  if (!sel) return;
  const raiz = Array.from(document.querySelectorAll('[data-seg-clave]')).find(el => el.dataset.segClave === sel);
  if (!raiz) return;
  raiz.classList.add('seg-item--foco');
  const gestion = raiz.querySelector('.seg-gestion');
  if (gestion) gestion.open = true;
  requestAnimationFrame(() => raiz.scrollIntoView({ block: 'center', behavior: 'smooth' }));
})();
