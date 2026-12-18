// Campana de notificaciones de la barra superior (actividades de hoy, acciones rápidas y alertas de portafolio).
// El contenido lo pinta el servidor (views/templates/appbar.php); aquí solo se abre y se cierra.
(() => {
  const raiz = document.getElementById('notif');
  const btn = document.getElementById('notif-btn');
  const panel = document.getElementById('notif-panel');
  if (!raiz || !btn || !panel) return;

  const abrir = () => {
    panel.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
  };
  const cerrar = () => {
    panel.hidden = true;
    btn.setAttribute('aria-expanded', 'false');
  };
  const alternar = () => (panel.hidden ? abrir() : cerrar());

  btn.addEventListener('click', (e) => { e.stopPropagation(); alternar(); });
  panel.addEventListener('click', (e) => e.stopPropagation());
  document.addEventListener('click', () => { if (!panel.hidden) cerrar(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !panel.hidden) { cerrar(); btn.focus(); } });
})();
