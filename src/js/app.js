// ============================================================
// App JS principal
// ============================================================

document.addEventListener('DOMContentLoaded', () => {
  // ============ BARRA DE PROGRESO + AVISO FLOTANTE ============
  const barra = document.getElementById('pw-progreso');
  let barraTimer = null;
  const progreso = {
    iniciar() {
      if (!barra) return;
      clearTimeout(barraTimer);
      barra.classList.remove('completa');
      barra.style.width = '8%';
      requestAnimationFrame(() => { barra.classList.add('activa'); barra.style.width = '62%'; });
      barraTimer = setTimeout(() => { if (barra) barra.style.width = '88%'; }, 1800);
    },
    terminar() {
      if (!barra) return;
      clearTimeout(barraTimer);
      barra.classList.add('completa');
      setTimeout(() => { barra.classList.remove('activa', 'completa'); barra.style.width = '0'; }, 500);
    },
  };
  window.PWProgreso = progreso;
  window.addEventListener('pageshow', () => progreso.terminar());
  document.addEventListener('submit', () => progreso.iniciar(), true);
  // En fase de burbuja: si la vista ya llamó preventDefault (modales, pestañas, visores), no se muestra la barra.
  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    const a = e.target.closest('a[href]');
    if (!a) return;
    const href = a.getAttribute('href') || '';
    if (!href || href.startsWith('#') || a.target === '_blank' || a.hasAttribute('download') || /^(mailto|tel|javascript):/i.test(href)) return;
    try {
      const url = new URL(href, location.href);
      if (url.origin !== location.origin) return;
      if (url.pathname === location.pathname && url.search === location.search) return;
    } catch (_) { return; }
    progreso.iniciar();
  });

  // Aviso flotante único (window.avisoToast). Los errores 5xx y de red se muestran solos.
  const toast = (mensaje, tipo = 'error') => {
    let caja = document.getElementById('toast-global');
    if (!caja) {
      caja = document.createElement('div');
      caja.id = 'toast-global';
      caja.className = 'toast-global';
      caja.setAttribute('role', 'alert');
      caja.setAttribute('aria-live', 'assertive');
      document.body.appendChild(caja);
    }
    const icono = tipo === 'ok' ? 'fa-circle-check' : (tipo === 'aviso' ? 'fa-triangle-exclamation' : 'fa-circle-exclamation');
    caja.className = 'toast-global ' + tipo;
    caja.innerHTML = '<i class="fa-solid ' + icono + '" aria-hidden="true"></i><span></span>';
    caja.querySelector('span').textContent = mensaje;
    requestAnimationFrame(() => caja.classList.add('visible'));
    clearTimeout(caja._t);
    caja._t = setTimeout(() => caja.classList.remove('visible'), 6000);
  };
  window.avisoToast = toast;

  // Se envuelve fetch (después del parche de CSRF del layout) para avisar de fallos que nadie muestra.
  if (!window.__pwFetchAvisos) {
    window.__pwFetchAvisos = true;
    const fetchOriginal = window.fetch;
    window.fetch = function () {
      return fetchOriginal.apply(this, arguments).then((r) => {
        if (r.status === 419) toast('La sesión caducó. Recarga la página e inténtalo de nuevo.', 'aviso');
        else if (r.status >= 500) toast('El servidor tuvo un problema (código ' + r.status + '). Inténtalo de nuevo.', 'error');
        return r;
      }).catch((err) => {
        if (!navigator.onLine) toast('Sin conexión. Revisa la red e inténtalo de nuevo.', 'aviso');
        throw err;
      });
    };
  }

  // ============ TOGGLE DE TEMA ============
  // El tema lo elige el usuario con el botón (barra o menú de la cuenta) y se guarda en localStorage.
  // Por defecto: oscuro. Si el proyecto fija el tema, los botones se ocultan.
  const botonesTema = Array.from(document.querySelectorAll('[data-tema-toggle]'));
  const temaFijo = document.documentElement.getAttribute('data-tema-fijo');

  const savedTheme = temaFijo || localStorage.getItem('theme') || 'dark';
  document.documentElement.setAttribute('data-theme', savedTheme);
  if (temaFijo) botonesTema.forEach(b => {
    b.style.display = 'none';
    const fila = b.closest('.appbar-menu-tema');
    if (fila) fila.style.display = 'none';
  });

  // Actualizar icono según tema actual (hay un botón en la barra y otro en el menú de la cuenta)
  const updateThemeIcon = () => {
    const currentTheme = document.documentElement.getAttribute('data-theme');
    botonesTema.forEach(b => {
      const icono = b.querySelector('i');
      if (icono) icono.className = currentTheme === 'light' ? 'fa-solid fa-moon' : 'fa-solid fa-sun';
    });
  };
  updateThemeIcon();

  // Toggle manual
  botonesTema.forEach(btn => btn.addEventListener('click', () => {
    if (temaFijo) return;   // el tema lo fija el proyecto
    const currentTheme = document.documentElement.getAttribute('data-theme');
    const newTheme = currentTheme === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', newTheme);
    localStorage.setItem('theme', newTheme);
    updateThemeIcon();
  }));

  // ============ HERRAMIENTAS RECIENTES ============
  // Las últimas 6 herramientas abiertas, sin configuración: aparece una sección «Recientes» en el menú.
  // Se guarda en este equipo (localStorage): no toca la base ni los permisos.
  const navRec = document.getElementById('nav-recientes');
  if (navRec) {
    const CLAVE_REC = 'pw-recientes';
    let lista = [];
    try { lista = JSON.parse(localStorage.getItem(CLAVE_REC) || '[]'); } catch (e) { lista = []; }
    if (!Array.isArray(lista)) lista = [];
    const activo = document.querySelector('.nav-herramienta[aria-current="page"], .nav-global-item.activa, .sidebar .nav-link.active');
    if (activo) {
      const href = activo.getAttribute('href') || '';
      const icono = activo.querySelector('i');
      if (href && !href.startsWith('#')) {
        const item = {
          href,
          label: activo.getAttribute('aria-label') || (activo.textContent || '').trim(),
          icon: icono ? icono.className.replace(/\bactivo\b|\bactive\b/g, '').trim() : 'fa-solid fa-link',
        };
        lista = [item, ...lista.filter((x) => x && x.href !== href)].slice(0, 6);
        try { localStorage.setItem(CLAVE_REC, JSON.stringify(lista)); } catch (e) {}
      }
    }
    if (lista.length >= 2) {
      const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
      navRec.innerHTML = '<div class="nav-section">' + esc(navRec.dataset.titulo || 'Recientes') + '</div>' +
        lista.map((x) => '<a class="nav-link" href="' + esc(x.href) + '"><i class="' + esc(x.icon) + ' nav-icon" aria-hidden="true"></i><span>' + esc(x.label) + '</span></a>').join('');
    }
  }

  // ============ MENÚ HAMBURGUESA (modo móvil) ============
  const btnMenu = document.getElementById('btn-menu');
  const fondoMenu = document.getElementById('sidebar-fondo');
  const setMenu = (abierto) => {
    document.body.classList.toggle('menu-abierto', abierto);
    btnMenu?.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    const i = btnMenu?.querySelector('i');
    if (i) i.className = abierto ? 'fa-solid fa-xmark' : 'fa-solid fa-bars';
  };
  btnMenu?.addEventListener('click', () => setMenu(!document.body.classList.contains('menu-abierto')));
  fondoMenu?.addEventListener('click', () => setMenu(false));
  document.querySelectorAll('.sidebar .nav-link').forEach(a => a.addEventListener('click', () => setMenu(false)));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setMenu(false); });

  // ============ ACCIONES RÁPIDAS DEL MENÚ (carga diferida) ============
  // Se piden a /api/acciones la primera vez que se abre el menú (o al primer momento libre en «modo panel»).
  // Antes el servidor las calculaba en todas las páginas (~20 consultas) aunque el panel estuviera cerrado.
  const accRapidas = document.getElementById('acc-rapidas');
  if (accRapidas) {
    const cargarAcciones = () => {
      if (accRapidas.dataset.cargada === '1') return;
      accRapidas.dataset.cargada = '1';
      accRapidas.innerHTML = '<p class="acc-vacio acc-cargando"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Cargando…</p>';
      fetch(accRapidas.dataset.url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
        .then((r) => { if (!r.ok) throw new Error(String(r.status)); return r.text(); })
        .then((html) => { accRapidas.innerHTML = html; })
        .catch(() => {
          accRapidas.dataset.cargada = '0';
          accRapidas.innerHTML = '<p class="acc-vacio">No se pudieron cargar las acciones.</p>';
        });
    };
    btnMenu?.addEventListener('click', () => { if (document.body.classList.contains('menu-abierto')) cargarAcciones(); });
    // En «modo panel» el menú está siempre visible: se carga en el primer hueco libre.
    if (document.documentElement.classList.contains('menu-panel')) {
      if ('requestIdleCallback' in window) requestIdleCallback(cargarAcciones, { timeout: 2500 });
      else setTimeout(cargarAcciones, 800);
    }
  }

  // ============ MODAL DE CONFIRMACIÓN ============
  // Un solo modal para toda la aplicación (en lugar de confirm() / alert() del navegador):
  //  - Formularios con data-confirm="titulo|mensaje|texto del botón (opcional)".
  //  - window.confirmarModal({ titulo, mensaje, aceptar, icono, tono: 'peligro'|'aviso'|'info', extra: 'Texto' }) -> Promise<true|false|'extra'>
  //    (con `extra` aparece un tercer botón que resuelve 'extra', p. ej. «Guardar y salir»)
  //  - window.avisoModal(titulo, mensaje) -> Promise (solo botón "Entendido")
  // Cierra cualquier diálogo nativo desde su botón de cabecera
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-cerrar-dialogo]');
    if (!b) return;
    const d = b.closest('dialog');
    if (!d) return;
    e.preventDefault();
    d.close();
  });

  const modal = document.getElementById('modal-confirm');
  const modalTitulo = document.getElementById('modal-confirm-titulo');
  const modalMensaje = document.getElementById('modal-confirm-mensaje');
  const modalCancelar = document.getElementById('modal-confirm-cancelar');
  const modalAceptar = document.getElementById('modal-confirm-aceptar');
  const modalExtra = document.getElementById('modal-confirm-extra');
  const modalIcono = modal?.querySelector('.modal-icono i');
  const aceptarPorDefecto = modalAceptar ? modalAceptar.innerHTML : '';
  let resolverModal = null;
  let focoPrevio = null;

  const cerrarModal = (ok = false) => {
    if (!modal) return;
    modal.classList.remove('abierto');
    modal.setAttribute('aria-hidden', 'true');
    const r = resolverModal;
    resolverModal = null;
    if (r) r(ok);
    if (focoPrevio && document.contains(focoPrevio)) focoPrevio.focus();
    focoPrevio = null;
  };

  // Bloquea el botón mientras se envía (evita guardar dos veces con doble clic)
  const bloquearEnvio = (form, btn) => {
    if (!form || !btn || btn.disabled) return;
    if (btn.tagName === 'INPUT') { btn.dataset.valorOriginal = btn.value; btn.value = 'Procesando…'; }
    else { btn.dataset.htmlOriginal = btn.innerHTML; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Procesando…'; }
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
  };

  window.confirmarModal = (opciones = {}) => new Promise((resolve) => {
    if (!modal) { resolve(true); return; }
    if (resolverModal) cerrarModal(false);   // cierra uno anterior sin resolver en "aceptar"
    modalTitulo.textContent = opciones.titulo || '¿Eliminar registro?';
    // opciones.html: el mensaje llega como HTML (tarjetas de ayuda); si no, texto plano (seguro por defecto)
    if (opciones.html) modalMensaje.innerHTML = opciones.mensaje || '';
    else modalMensaje.textContent = opciones.mensaje || 'Esta acción no se puede deshacer.';
    modalAceptar.innerHTML = opciones.aceptar
      ? '<i class="fa-solid ' + (opciones.iconoBoton || 'fa-check') + '"></i> ' + opciones.aceptar
      : aceptarPorDefecto;
    if (modalIcono) modalIcono.className = 'fa-solid ' + (opciones.icono || (opciones.tipo === 'aviso' ? 'fa-circle-info' : 'fa-triangle-exclamation'));
    const tono = opciones.tono || (opciones.tipo === 'aviso' ? 'info' : 'peligro');
    modal.dataset.tono = tono;
    modalAceptar.className = 'btn ' + (tono === 'peligro' || opciones.extra ? 'btn-danger' : 'btn-primary');
    if (modalExtra) {
      modalExtra.hidden = !opciones.extra;
      modalExtra.innerHTML = opciones.extra ? '<i class="fa-solid ' + (opciones.iconoExtra || 'fa-floppy-disk') + '"></i> ' + opciones.extra : '';
    }
    modalCancelar.innerHTML = '<i class="fa-solid fa-xmark"></i> ' + (opciones.cancelar || 'Cancelar');
    modalCancelar.style.display = opciones.soloAceptar ? 'none' : '';
    focoPrevio = document.activeElement;
    resolverModal = resolve;
    // En una vista ampliada (pantalla completa) solo se pinta lo que cuelga del elemento ampliado.
    if (window.CapaSuperior) CapaSuperior.adoptar(modal);
    modal.classList.add('abierto');
    modal.setAttribute('aria-hidden', 'false');
    modalAceptar.focus();
  });

  // avisoModal(titulo, mensaje, html=false): con html=true el mensaje se interpreta (guías con tarjetas)
  window.avisoModal = (titulo, mensaje, html = false) => window.confirmarModal({
    titulo, mensaje, aceptar: 'Entendido', tipo: 'aviso', soloAceptar: true, html,
  });

  // ============ MODAL PARA PEDIR UN DATO ============
  // Sustituye a prompt(): window.solicitarModal({ titulo, mensaje, etiqueta, tipo, valor, min, max, paso, obligatorio, aceptar, icono })
  // Devuelve el texto escrito o null si se cancela.
  const modalPedir = document.getElementById('modal-pedir');
  const modalPedirTitulo = document.getElementById('modal-pedir-titulo');
  const modalPedirMensaje = document.getElementById('modal-pedir-mensaje');
  const modalPedirEtiqueta = document.getElementById('modal-pedir-etiqueta');
  const modalPedirInput = document.getElementById('modal-pedir-input');
  const modalPedirError = document.getElementById('modal-pedir-error');
  const modalPedirAceptar = document.getElementById('modal-pedir-aceptar');
  const modalPedirCancelar = document.getElementById('modal-pedir-cancelar');
  let resolverPedir = null;
  let focoPedir = null;

  const cerrarPedir = (valor = null) => {
    if (!modalPedir) return;
    modalPedir.classList.remove('abierto');
    modalPedir.setAttribute('aria-hidden', 'true');
    const r = resolverPedir;
    resolverPedir = null;
    if (r) r(valor);
    if (focoPedir && document.contains(focoPedir)) focoPedir.focus();
    focoPedir = null;
  };

  const aceptarPedir = () => {
    if (!modalPedirInput) return;
    const v = String(modalPedirInput.value || '').trim();
    const tipo = modalPedirInput.dataset.tipo || 'text';
    const err = (txt) => {
      if (modalPedirError) { modalPedirError.textContent = txt; modalPedirError.hidden = false; }
      modalPedirInput.focus();
    };
    if (modalPedirInput.required && v === '') { err('Escribe un valor para continuar.'); return; }
    if (tipo === 'number') {
      const n = Number(v);
      if (v === '' || !Number.isFinite(n)) { err('Escribe un número válido.'); return; }
      const min = modalPedirInput.min !== '' ? Number(modalPedirInput.min) : null;
      const max = modalPedirInput.max !== '' ? Number(modalPedirInput.max) : null;
      if (min !== null && n < min) { err('El valor mínimo es ' + min + '.'); return; }
      if (max !== null && n > max) { err('El valor máximo es ' + max + '.'); return; }
    }
    cerrarPedir(v);
  };

  window.solicitarModal = (opciones = {}) => new Promise((resolve) => {
    if (!modalPedir) { resolve(null); return; }
    if (resolverPedir) cerrarPedir(null);
    if (modalPedirTitulo) modalPedirTitulo.textContent = opciones.titulo || 'Escribe un dato';
    if (modalPedirMensaje) {
      modalPedirMensaje.textContent = opciones.mensaje || '';
      modalPedirMensaje.hidden = !opciones.mensaje;
    }
    if (modalPedirEtiqueta) {
      modalPedirEtiqueta.textContent = opciones.etiqueta || '';
      modalPedirEtiqueta.hidden = !opciones.etiqueta;
    }
    if (modalPedirInput) {
      modalPedirInput.type = opciones.tipo === 'number' ? 'number' : 'text';
      modalPedirInput.dataset.tipo = opciones.tipo === 'number' ? 'number' : 'text';
      modalPedirInput.value = opciones.valor == null ? '' : String(opciones.valor);
      modalPedirInput.placeholder = opciones.placeholder || '';
      modalPedirInput.required = !!opciones.obligatorio;
      if (opciones.min != null) modalPedirInput.min = String(opciones.min); else modalPedirInput.removeAttribute('min');
      if (opciones.max != null) modalPedirInput.max = String(opciones.max); else modalPedirInput.removeAttribute('max');
      if (opciones.paso != null) modalPedirInput.step = String(opciones.paso); else modalPedirInput.removeAttribute('step');
    }
    if (modalPedirError) { modalPedirError.textContent = ''; modalPedirError.hidden = true; }
    if (modalPedirAceptar) modalPedirAceptar.innerHTML = '<i class="fa-solid ' + (opciones.icono || 'fa-check') + '"></i> ' + (opciones.aceptar || 'Aceptar');
    if (modalPedirCancelar) modalPedirCancelar.innerHTML = '<i class="fa-solid fa-xmark"></i> ' + (opciones.cancelar || 'Cancelar');
    if (modalPedirAceptar) modalPedirAceptar.className = 'btn ' + (opciones.tono === 'peligro' ? 'btn-danger' : 'btn-primary');
    const icono = modalPedir.querySelector('.modal-icono i');
    if (icono) icono.className = 'fa-solid ' + (opciones.icono || 'fa-keyboard');
    focoPedir = document.activeElement;
    resolverPedir = resolve;
    if (window.CapaSuperior) CapaSuperior.adoptar(modalPedir);
    modalPedir.classList.add('abierto');
    modalPedir.setAttribute('aria-hidden', 'false');
    setTimeout(() => { if (modalPedirInput) { modalPedirInput.focus(); modalPedirInput.select(); } }, 0);
  });

  modalPedirAceptar?.addEventListener('click', aceptarPedir);
  modalPedirCancelar?.addEventListener('click', () => cerrarPedir(null));
  modalPedir?.addEventListener('click', (e) => { if (e.target === modalPedir) cerrarPedir(null); });
  modalPedirInput?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { e.preventDefault(); aceptarPedir(); }
    else if (e.key === 'Escape') { e.preventDefault(); cerrarPedir(null); }
  });
  modalPedir?.addEventListener('keydown', (e) => {
    if (!modalPedir.classList.contains('abierto')) return;
    if (e.key === 'Escape') { e.preventDefault(); cerrarPedir(null); return; }
    if (e.key !== 'Tab') return;
    const focos = Array.from(modalPedir.querySelectorAll('button:not([hidden]):not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')).filter(el => el.offsetParent !== null);
    if (!focos.length) return;
    const primero = focos[0], ultimo = focos[focos.length - 1];
    if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
    else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
  });

  modalCancelar?.addEventListener('click', () => cerrarModal(false));
  modal?.addEventListener('click', (e) => {
    if (e.target === modal) cerrarModal(false);
  });
  document.addEventListener('keydown', (e) => {
    if (!modal?.classList.contains('abierto')) return;
    if (e.key === 'Escape') { cerrarModal(false); return; }
    // El foco no se escapa del modal mientras está abierto
    if (e.key === 'Tab') {
      const focos = Array.from(modal.querySelectorAll('button:not([hidden]):not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter(el => el.offsetParent !== null);
      if (!focos.length) return;
      const primero = focos[0], ultimo = focos[focos.length - 1];
      if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
      else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
    }
  });
  modalAceptar?.addEventListener('click', () => cerrarModal(true));
  modalExtra?.addEventListener('click', () => cerrarModal('extra'));

  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const enviador = e.submitter;
      const partes = (form.dataset.confirm || '').split('|');
      window.confirmarModal({ titulo: partes[0]?.trim(), mensaje: partes[1]?.trim(), aceptar: partes[2]?.trim() }).then((ok) => {
        if (!ok) return;
        bloquearEnvio(form, enviador || form.querySelector('button[type=submit], input[type=submit]'));
        form.submit();
      });
    });
  });

  // Formularios con data-confirmar="mensaje": confirmación con el modal y título genérico.
  document.querySelectorAll('form[data-confirmar]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const enviador = e.submitter;
      window.confirmarModal({ titulo: '¿Continuar?', mensaje: form.dataset.confirmar }).then((ok) => {
        if (!ok) return;
        if (enviador && enviador.name) {
          const h = document.createElement('input');
          h.type = 'hidden'; h.name = enviador.name; h.value = enviador.value;
          form.appendChild(h);
        }
        bloquearEnvio(form, enviador || form.querySelector('button[type=submit], input[type=submit]'));
        form.submit();
      });
    });
  });

  // Envío normal (sin confirmación): se bloquea el botón para que un doble clic no guarde dos veces.
  // Los formularios con confirmación ya bloquean su botón cuando el usuario acepta.
  document.addEventListener('submit', (e) => {
    if (e.defaultPrevented) return;
    const form = e.target;
    if (!form || String(form.method || 'get').toLowerCase() !== 'post') return;
    if (form.dataset.sinBloqueo) return;
    bloquearEnvio(form, e.submitter || form.querySelector('button[type=submit], input[type=submit]'));
  });

  // ============ VISOR DE IMÁGENES ============
  // Las fotos adjuntas (enlaces dentro de .bj-fotos) se amplían sobre la página, con botón X arriba a la derecha.
  let visor = null;
  const cerrarVisor = () => { if (visor) { visor.remove(); visor = null; } };
  document.addEventListener('click', (e) => {
    const enlace = e.target.closest('.bj-fotos a, .rd-fotos a, img[data-visor], a[data-visor]');
    if (!enlace || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
    e.preventDefault();
    cerrarVisor();
    visor = document.createElement('div');
    visor.className = 'visor-img';
    visor.setAttribute('role', 'dialog');
    visor.setAttribute('aria-modal', 'true');
    visor.innerHTML = '<button type="button" class="visor-img-cerrar" aria-label="Cerrar imagen"><i class="fa-solid fa-xmark"></i></button><img alt="">';
    visor.querySelector('img').src = enlace.dataset.visor || enlace.href;
    visor.addEventListener('click', (ev) => { if (ev.target !== visor.querySelector('img')) cerrarVisor(); });
    document.body.appendChild(visor);
    visor.querySelector('button').focus();
  });
  // En fase de captura para que Esc cierre solo la imagen y no el modal que hay debajo
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && visor) { e.stopImmediatePropagation(); cerrarVisor(); }
  }, true);

  // Auto-ocultar alertas después de 5 segundos
  const alertas = document.querySelectorAll('.alerta');
  alertas.forEach(alerta => {
    setTimeout(() => {
      alerta.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
      alerta.style.opacity = '0';
      alerta.style.transform = 'translateY(-1rem)';
      setTimeout(() => alerta.remove(), 400);
    }, 5000);
  });

  // Al elegir una fecha de inicio, la de fin se propone como inicio + 1 día
  // (si está vacía) o conserva la duración que ya tenían (si quedó inválida),
  // para ajustarla a mano con facilidad. La modal de fechas tiene su propio cálculo.
  const sumarDiasISO = (iso, dias) => {
    const d = new Date(iso + 'T00:00:00');
    d.setDate(d.getDate() + dias);
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  };
  const sumarDia = (iso) => sumarDiasISO(iso, 1);
  const diasEntre = (a, b) => {
    if (!a || !b) return 1;
    return Math.max(1, Math.round((new Date(b + 'T00:00:00') - new Date(a + 'T00:00:00')) / 86400000) + 1);
  };
  [['fecha_inicio', 'fecha_fin'], ['p-desde', 'p-hasta'], ['fecha_compra_prog', 'fecha_entrega_prog']].forEach(([a, b]) => {
    const ini = document.getElementById(a), fin = document.getElementById(b);
    if (!ini || !fin) return;
    let inicioAnterior = ini.value;
    const recordar = () => { inicioAnterior = ini.value; };
    ini.addEventListener('focus', recordar);
    ini.addEventListener('pointerdown', recordar);
    ini.addEventListener('keydown', recordar);
    const proponer = () => {
      if (!ini.value) return;
      if (!fin.value) {
        fin.value = sumarDia(ini.value);
        fin.dispatchEvent(new Event('change'));
      } else if (fin.value <= ini.value) {
        const dias = diasEntre(inicioAnterior || ini.defaultValue || ini.value, fin.value);
        fin.value = sumarDiasISO(ini.value, dias - 1);
        fin.dispatchEvent(new Event('change'));
      }
      inicioAnterior = ini.value;
    };
    ini.addEventListener('change', proponer);
    if (!fin.value) proponer();
  });

  // Validación de fechas en formularios de proyecto
  const fechaInicio = document.getElementById('fecha_inicio');
  const fechaFin = document.getElementById('fecha_fin');
  if (fechaInicio && fechaFin) {
    const validarRango = () => {
      if (fechaInicio.value && fechaFin.value && fechaFin.value < fechaInicio.value) {
        fechaFin.setCustomValidity('La fecha de fin no puede ser anterior a la de inicio');
      } else {
        fechaFin.setCustomValidity('');
      }
    };
    fechaInicio.addEventListener('change', validarRango);
    fechaFin.addEventListener('change', validarRango);
  }

  // ============ RECARGA CONSERVANDO LA FILA Y EL SCROLL DEL PROGRAMA ============
  // programa.js define el ayudante; en otras páginas no existe y se recarga normal.
  const prgRecargar = (datos) => {
    if (window.prgContexto && typeof window.prgContexto.recargar === 'function') {
      window.prgContexto.recargar(datos);
      return;
    }
    window.location.reload();
  };

  // ============ EDICIÓN INLINE DE FECHAS EN TABLA DE PROGRAMA ============
  const inputsFecha = document.querySelectorAll('.input-fecha');
  inputsFecha.forEach(input => {
    const valorOriginal = input.value;

    input.addEventListener('change', async (e) => {
      if (e.target.dataset.subactividadId) return; // lo maneja el bloque de subactividades
      const actividadId = e.target.dataset.actividadId;
      const tipo = e.target.dataset.tipo; // 'inicio' o 'fin'
      const nuevaFecha = e.target.value;

      if (tipo !== 'inicio' && tipo !== 'fin') return; // campos personalizados: los maneja programa.js
      if (!nuevaFecha || nuevaFecha === valorOriginal) return;

      // Validar que fecha fin no sea menor a inicio
      const fila = e.target.closest('tr');
      const inputInicio = fila.querySelector('.fecha-inicio-input');
      const inputFin = fila.querySelector('.fecha-fin-input');

      if (inputInicio && inputFin && tipo === 'fin' && inputFin.value < inputInicio.value) {
          window.avisoModal('Fechas no válidas', 'La fecha de fin no puede ser anterior a la fecha de inicio.');
          e.target.value = valorOriginal;
          return;
      }

      // Mostrar indicador de guardando
      e.target.style.opacity = '0.5';
      e.target.disabled = true;

      try {
        const formData = new FormData();
        formData.append('actividad_id', actividadId);
        formData.append('tipo', tipo);
        formData.append('fecha', nuevaFecha);

        const response = await fetch('/api/actividad/actualizar-fecha', {
          method: 'POST',
          body: formData
        });

        const data = await response.json();

        if (data.success) {
          // Actualizar valores en la fila
          if (inputInicio) inputInicio.value = data.fecha_inicio;
          if (inputFin) inputFin.value = data.fecha_fin;

          // Actualizar duración (input en línea o texto de solo lectura)
          const duracionInput = fila.querySelector('.input-duracion');
          if (duracionInput) {
            duracionInput.value = data.duracion_dias;
          } else {
            const duracionValor = fila.querySelector('.duracion-valor');
            const duracionCell = fila.querySelector('.duracion-cell');
            if (duracionValor && (!duracionCell || duracionCell.dataset.hito !== '1')) {
              duracionValor.textContent = parseFloat(data.duracion_dias).toFixed(1) + ' d';
            }
          }

          // Efecto visual de éxito
          e.target.style.borderColor = '#10b981';
          setTimeout(() => {
            e.target.style.borderColor = '';
          }, 2000);

          // Recargar conservando la fila, el campo y el scroll para actualizar el Gantt
          setTimeout(() => {
            prgRecargar({
              foco: 'a' + actividadId,
              cambio: 'fechas',
              campo: { tipo: tipo, id: Number(actividadId), sub: false },
              flash: 'Fechas actualizadas'
            });
          }, 450);
        } else {
          window.avisoModal('No se pudo actualizar', data.error || 'No se pudo actualizar la actividad.');
          e.target.value = valorOriginal;
        }
      } catch (error) {
        console.error('Error:', error);
        window.avisoModal('Error de conexión', 'Intenta de nuevo en unos segundos.');
        e.target.value = valorOriginal;
      } finally {
        e.target.style.opacity = '1';
        e.target.disabled = false;
      }
    });
  });

  // ============ EDICIÓN INLINE DE LA DURACIÓN ============
  document.querySelectorAll('.input-duracion').forEach(input => {
    const original = input.value;
    input.addEventListener('change', async () => {
      const actividadId = input.dataset.actividadId;
      const nueva = Number(input.value);
      if (!actividadId || !Number.isInteger(nueva) || nueva < 1 || nueva > 3650) {
        window.avisoModal('Duración no válida', 'Escribe un número entero de días hábiles entre 1 y 3650.');
        input.value = original;
        return;
      }
      if (String(nueva) === String(original)) return;

      input.disabled = true;
      try {
        const fd = new FormData();
        fd.append('actividad_id', actividadId);
        fd.append('duracion_dias', String(nueva));
        const resp = await fetch('/api/actividad/actualizar-duracion', { method: 'POST', body: fd });
        const data = await resp.json();
        if (!data.success) {
          window.avisoModal('No se pudo actualizar', data.error || 'No se pudo actualizar la duración.');
          input.value = original;
          return;
        }

        const fila = input.closest('tr');
        const inputFin = fila ? fila.querySelector('.fecha-fin-input') : null;
        if (inputFin) inputFin.value = data.fecha_fin;
        input.value = data.duracion_dias;

        input.style.borderColor = '#10b981';
        setTimeout(() => { input.style.borderColor = ''; }, 2000);
        setTimeout(() => {
          prgRecargar({
            foco: 'a' + actividadId,
            cambio: 'duracion',
            campo: { tipo: 'duracion', id: Number(actividadId), sub: false },
            flash: 'Duración actualizada'
          });
        }, 450);
      } catch (error) {
        console.error('Error:', error);
        window.avisoModal('Error de conexión', 'Intenta de nuevo en unos segundos.');
        input.value = original;
      } finally {
        input.disabled = false;
      }
    });
  });

  // ============ EDICIÓN INLINE DEL AVANCE (%) ============
  document.querySelectorAll('.input-progreso').forEach(input => {
    if (input.dataset.subactividadId) return; // lo maneja el bloque de subactividades
    const original = input.value;
    input.addEventListener('change', async () => {
      if (input.value === '' || input.value === original) { input.value = original; return; }
      input.disabled = true;
      try {
        const fd = new FormData();
        fd.append('actividad_id', input.dataset.actividadId);
        fd.append('progreso', input.value);
        const resp = await fetch('/api/actividad/actualizar-progreso', { method: 'POST', body: fd });
        const data = await resp.json();
        if (data.success) {
          prgRecargar({
            foco: 'a' + input.dataset.actividadId,
            cambio: 'avance',
            campo: { tipo: 'progreso', id: Number(input.dataset.actividadId), sub: false },
            flash: 'Avance actualizado'
          });
        } else {
          window.avisoModal('No se pudo actualizar', data.error || 'No se pudo actualizar el avance.');
          input.value = original;
        }
      } catch (error) {
        window.avisoModal('Error de conexión', 'Intenta de nuevo en unos segundos.');
        input.value = original;
      } finally {
        input.disabled = false;
      }
    });
  });

  // ============ EDICIÓN INLINE DE SUBACTIVIDADES ============
  document.querySelectorAll('.input-fecha-sub').forEach(input => {
    const original = input.value;
    input.addEventListener('change', async () => {
      const id = input.dataset.subactividadId;
      const tipo = input.dataset.tipo; // 'inicio' o 'fin'
      const nueva = input.value;
      if (!id || !nueva || nueva === original) return;
      const fila = input.closest('tr');
      const ini = fila && fila.querySelector('.input-fecha-sub[data-tipo="inicio"]');
      const fin = fila && fila.querySelector('.input-fecha-sub[data-tipo="fin"]');
      if (tipo === 'fin' && ini && fin && fin.value < ini.value) {
        window.avisoModal('Fechas no válidas', 'La fecha de fin no puede ser anterior a la fecha de inicio.');
        input.value = original;
        return;
      }
      input.disabled = true;
      try {
        const fd = new FormData();
        fd.append('subactividad_id', id);
        fd.append('tipo', tipo);
        fd.append('fecha', nueva);
        const resp = await fetch('/api/subactividad/actualizar-fecha', { method: 'POST', body: fd });
        const data = await resp.json();
        if (!data.success) {
          window.avisoModal('No se pudo actualizar', data.error || 'No se pudo actualizar la subactividad.');
          input.value = original;
          return;
        }
        prgRecargar({
          foco: 's' + id,
          cambio: 'subactividad',
          campo: { tipo: tipo, id: Number(id), sub: true },
          flash: 'Subactividad actualizada'
        });
      } catch (error) {
        window.avisoModal('Error de conexión', 'Intenta de nuevo en unos segundos.');
        input.value = original;
      } finally {
        input.disabled = false;
      }
    });
  });

  document.querySelectorAll('.input-progreso-sub').forEach(input => {
    const original = input.value;
    input.addEventListener('change', async () => {
      if (input.value === '' || input.value === original) { input.value = original; return; }
      input.disabled = true;
      try {
        const fd = new FormData();
        fd.append('subactividad_id', input.dataset.subactividadId);
        fd.append('progreso', input.value);
        const resp = await fetch('/api/subactividad/actualizar-progreso', { method: 'POST', body: fd });
        const data = await resp.json();
        if (!data.success) {
          window.avisoModal('No se pudo actualizar', data.error || 'No se pudo actualizar el avance.');
          input.value = original;
          return;
        }
        prgRecargar({
          foco: 's' + input.dataset.subactividadId,
          cambio: 'subactividad',
          campo: { tipo: 'progreso', id: Number(input.dataset.subactividadId), sub: true },
          flash: 'Subactividad actualizada'
        });
      } catch (error) {
        window.avisoModal('Error de conexión', 'Intenta de nuevo en unos segundos.');
        input.value = original;
      } finally {
        input.disabled = false;
      }
    });
  });

  // Preview de logo al seleccionar archivo
  const inputLogo = document.getElementById('logo');
  if (inputLogo) {
    inputLogo.addEventListener('change', (e) => {
      const file = e.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (ev) => {
        let preview = document.querySelector('.logo-preview img');
        if (!preview) {
          const cont = document.createElement('div');
          cont.className = 'logo-preview';
          preview = document.createElement('img');
          preview.style.maxWidth = '8rem';
          preview.style.marginTop = '0.5rem';
          cont.appendChild(preview);
          inputLogo.parentElement.appendChild(cont);
        }
        preview.src = ev.target.result;
      };
      reader.readAsDataURL(file);
    });
  }

  // Tooltip nativo mejorado para barras de gantt
  document.querySelectorAll('.gantt-barra').forEach(barra => {
    barra.addEventListener('mouseenter', () => {
      barra.style.zIndex = '10';
    });
    barra.addEventListener('mouseleave', () => {
      barra.style.zIndex = '1';
    });
  });
});


// Menús «Descargar» (details.gr-descargar): el menú se coloca fijo junto al botón para que las tablas con scroll no lo recorten, y se cierra al hacer clic fuera
document.addEventListener('toggle', (e) => {
  const d = e.target;
  if (!(d instanceof HTMLDetailsElement) || !d.classList.contains('gr-descargar') || !d.open) return;
  document.querySelectorAll('details.gr-descargar[open]').forEach((o) => { if (o !== d) o.open = false; });
  const menu = d.querySelector('.gr-descargar-menu'), r = d.querySelector('summary').getBoundingClientRect();
  menu.style.position = 'fixed';
  menu.style.top = (r.bottom + 4) + 'px';
  menu.style.right = Math.max(8, window.innerWidth - r.right) + 'px';
  menu.style.left = 'auto';
}, true);
window.addEventListener('scroll', () => { document.querySelectorAll('details.gr-descargar[open]').forEach((d) => { d.open = false; }); }, true);
document.addEventListener('click', (e) => {
  document.querySelectorAll('details.gr-descargar[open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; });
});


// ============================================================
// Buscador de palabras en las listas
// - Toda tabla .tabla con 5 o más filas recibe su caja de búsqueda (data-sin-buscador la excluye; data-buscable la fuerza con menos filas).
// - Un input con data-filtra="selector" filtra esa tabla mientras se escribe (además de su búsqueda en el servidor, si la tiene).
// - Ignora mayúsculas y acentos; varias palabras = todas deben aparecer. En el programa, la fila de partida se queda si coincide
//   ella (se ven todas sus actividades) o alguna de sus actividades.
// ============================================================
(() => {
  const norm = (t) => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

  const filtrar = (tabla, texto, conteo) => {
    const palabras = norm(texto).split(/\s+/).filter(Boolean);
    const filas = [...tabla.querySelectorAll(':scope > tbody > tr')].filter((tr) => !tr.querySelector(':scope > td[colspan]'));
    const coincide = (tr) => { const t = tr._texto ??= norm(tr.textContent); return palabras.every((p) => t.includes(p)); };
    // Agrupa cada actividad con su partida (en las demás tablas no hay grupos)
    const grupoDe = new Map(), partidas = [];
    let grupo = null;
    filas.forEach((tr) => {
      if (tr.classList.contains('fila-partida')) { grupo = { cab: tr, hijas: [], propia: coincide(tr) }; partidas.push(grupo); }
      else if (grupo && tr.classList.contains('fila-actividad')) { grupo.hijas.push(tr); grupoDe.set(tr, grupo); }
      else grupo = null;
    });
    const hechas = filas.filter((tr) => !tr.classList.contains('fila-partida'));
    hechas.forEach((tr) => { tr.hidden = !(!palabras.length || coincide(tr) || grupoDe.get(tr)?.propia); });
    partidas.forEach((g) => { g.cab.hidden = !(!palabras.length || g.propia || g.hijas.some((h) => !h.hidden)); });
    const total = hechas.length, visibles = hechas.filter((tr) => !tr.hidden).length;
    if (conteo) conteo.textContent = palabras.length ? `${visibles} de ${total}` : '';
    let vacio = tabla._vacio;
    if (palabras.length && !visibles) {
      if (!vacio) {
        vacio = tabla._vacio = document.createElement('tr');
        vacio.className = 'sin-resultados';
        vacio.innerHTML = `<td colspan="${tabla.querySelectorAll('thead th').length || 1}" class="text-center text-muted"></td>`;
        tabla.tBodies[0].append(vacio);
      }
      vacio.firstChild.textContent = `Nada coincide con «${texto.trim()}».`;
      vacio.hidden = false;
    } else if (vacio) vacio.hidden = true;
  };

  const conectar = (input, tabla, conteo) => {
    let t;
    input.addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => filtrar(tabla, input.value, conteo), 80); });
    input.addEventListener('keydown', (e) => { if (e.key === 'Escape' && input.value) { input.value = ''; filtrar(tabla, '', conteo); } });
    if (input.value) filtrar(tabla, input.value, conteo);
  };

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('input[data-filtra]').forEach((input) => {
      const tabla = document.querySelector(input.dataset.filtra);
      if (tabla) conectar(input, tabla, null);
    });
    document.querySelectorAll('.main-content table.tabla').forEach((tabla) => {
      if (tabla.hasAttribute('data-sin-buscador') || tabla.closest('.modal-overlay, .modal-card') || !tabla.tBodies[0]) return;
      if (document.querySelector(`input[data-filtra]`) && [...document.querySelectorAll('input[data-filtra]')].some((i) => document.querySelector(i.dataset.filtra) === tabla)) return;
      const n = [...tabla.tBodies[0].rows].filter((tr) => !tr.querySelector(':scope > td[colspan]')).length;
      if (n < (tabla.hasAttribute('data-buscable') ? 2 : 5)) return;
      const caja = document.createElement('div');
      caja.className = 'buscador-tabla';
      caja.innerHTML = '<i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" placeholder="Buscar en esta lista…" aria-label="Buscar en esta lista" autocomplete="off"><span class="conteo" aria-live="polite"></span>';
      (tabla.parentElement.classList.contains('tabla-wrapper') ? tabla.parentElement : tabla).before(caja);
      conectar(caja.querySelector('input'), tabla, caja.querySelector('.conteo'));
    });
  });
})();

// ============ MOSTRAR / OCULTAR CONTRASEÑA ============
// Agrega el botón del ojo a los campos de contraseña de los formularios.
// Funciona aunque el campo se cree después (login, usuarios y cuenta).
(() => {
  const mejorar = (input) => {
    if (input.dataset.verClave || input.type !== 'password') return;
    input.dataset.verClave = '1';

    const caja = document.createElement('div');
    caja.className = 'campo-clave';
    input.parentNode.insertBefore(caja, input);
    caja.appendChild(input);

    const boton = document.createElement('button');
    boton.type = 'button';
    boton.className = 'btn-ver-clave';
    boton.setAttribute('aria-pressed', 'false');
    const fijarEstado = (visible) => {
      input.type = visible ? 'text' : 'password';
      boton.setAttribute('aria-pressed', visible ? 'true' : 'false');
      const texto = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
      boton.setAttribute('aria-label', texto);
      boton.setAttribute('title', texto);
      boton.querySelector('i').className = visible ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    };
    boton.innerHTML = '<i class="fa-solid fa-eye" aria-hidden="true"></i>';
    fijarEstado(false);
    boton.addEventListener('click', () => fijarEstado(input.type === 'password'));
    caja.appendChild(boton);
  };

  const iniciar = () => document.querySelectorAll('.formulario input[type="password"]').forEach(mejorar);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
  else iniciar();
})();

// ============ BOTONES FLOTANTES QUE NO TAPAN EL CONTENIDO ============
// El divisor de ventanas se aparta al bajar por la página y vuelve al subir,
// al llegar arriba o al acercarse al final. Así no cubre tablas largas.
// (El menú ya vive en la barra de aplicación y no flota sobre el contenido).
(() => {
  const CLASE = 'flotantes-ocultas';
  const UMBRAL = 180;   // px de recorrido antes de apartarlos
  let ultimo = window.scrollY;
  let ocultos = false;
  let espera = null;

  const fijar = (ocultar) => {
    if (ocultar === ocultos) return;
    ocultos = ocultar;
    document.body.classList.toggle(CLASE, ocultar);
  };

  const alScroll = () => {
    const y = window.scrollY;
    const dy = y - ultimo;
    if (Math.abs(dy) < 8) return;   // ignora el temblor del scroll
    const alFinal = window.innerHeight + y >= document.documentElement.scrollHeight - 80;
    if (dy > 0 && y > UMBRAL && !alFinal) fijar(true);
    else if (dy < 0 || y <= UMBRAL || alFinal) fijar(false);
    ultimo = y;
    clearTimeout(espera);
    espera = setTimeout(() => { if (window.scrollY <= UMBRAL) fijar(false); }, 250);
  };
  window.addEventListener('scroll', alScroll, { passive: true });

  // Con el menú abierto su botón (la X) siempre debe verse y poder pulsarse.
  const menu = document.getElementById('btn-menu');
  if (menu) {
    menu.addEventListener('focus', () => fijar(false));
    menu.addEventListener('click', () => {
      if (document.body.classList.contains('menu-abierto')) setTimeout(() => fijar(false), 0);
    });
  }
  window.addEventListener('beforeprint', () => fijar(false));
})();
