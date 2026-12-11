/* Ficha de actividad: pestañas de la modal, índice de la página completa,
   cálculo visual del fin, sugerencias, progreso y aviso de cambios sin guardar. */
(function () {
  'use strict';

  const iniciar = () => {
    const datosEl = document.getElementById('act-datos');
    let datos = {};
    try { datos = datosEl ? JSON.parse(datosEl.textContent || '{}') : {}; } catch (e) { datos = {}; }

    const form = document.getElementById('form-actividad');
    if (!form) return;

    const reducido = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ---------------------------------------------------------
    // Pestañas de la modal
    // ---------------------------------------------------------
    const tabs = Array.from(document.querySelectorAll('[data-act-tab]'));
    const paneles = Array.from(document.querySelectorAll('[data-act-panel]'));

    const activarTab = (nombre, enfocar) => {
      if (!tabs.length) return;
      const boton = tabs.find((b) => b.dataset.actTab === nombre);
      if (!boton) return;
      tabs.forEach((b) => {
        const activo = b === boton;
        b.classList.toggle('activo', activo);
        b.setAttribute('aria-selected', activo ? 'true' : 'false');
        b.setAttribute('tabindex', activo ? '0' : '-1');
      });
      paneles.forEach((p) => {
        const activo = p.dataset.actPanel === nombre;
        if (activo) p.removeAttribute('hidden');
        else p.setAttribute('hidden', '');
      });
      const scroll = document.querySelector('.act-modal-scroll');
      if (scroll) scroll.scrollTop = 0;
      if (datos.esModal && window.history && history.replaceState) {
        try { history.replaceState(null, '', '#' + nombre); } catch (e) { /* sin historial */ }
      }
      if (enfocar) boton.focus();
    };

    if (tabs.length) {
      tabs.forEach((b) => b.addEventListener('click', () => activarTab(b.dataset.actTab, true)));
      const contenedor = document.querySelector('[data-act-tabs]');
      if (contenedor) {
        contenedor.addEventListener('keydown', (e) => {
          const actual = tabs.indexOf(document.activeElement);
          if (actual < 0) return;
          let destino = -1;
          if (e.key === 'ArrowRight' || e.key === 'ArrowDown') destino = (actual + 1) % tabs.length;
          else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') destino = (actual - 1 + tabs.length) % tabs.length;
          else if (e.key === 'Home') destino = 0;
          else if (e.key === 'End') destino = tabs.length - 1;
          if (destino < 0) return;
          e.preventDefault();
          activarTab(tabs[destino].dataset.actTab, true);
        });
      }

      // Enlaces del encabezado («3 conceptos», «1 restricción»…) que cambian de pestaña.
      document.querySelectorAll('[data-act-tab-ir]').forEach((enlace) => {
        enlace.addEventListener('click', (e) => {
          const nombre = enlace.dataset.actTabIr;
          if (!nombre) return;
          e.preventDefault();
          activarTab(nombre, true);
        });
      });
    }

    // ---------------------------------------------------------
    // Utilidad para localizar campos por nombre o id
    // ---------------------------------------------------------
    const escapar = (texto) => (window.CSS && CSS.escape) ? CSS.escape(String(texto)) : String(texto).replace(/"/g, '\\"');
    const buscarCampo = (nombre) => document.querySelector(
      '[name="' + escapar(nombre) + '"], [name="' + escapar(nombre) + '[]"], #' + escapar(nombre)
    );

    const abrirCampo = (nombre, enfocar) => {
      const campo = buscarCampo(nombre);
      if (!campo) return;
      const panel = campo.closest('[data-act-panel]');
      if (panel && tabs.length) activarTab(panel.dataset.actPanel, false);
      const detalle = campo.closest('details');
      if (detalle) detalle.open = true;
      if (enfocar) {
        window.setTimeout(() => {
          try {
            campo.focus({ preventScroll: true });
            campo.scrollIntoView({ block: 'center', behavior: reducido ? 'auto' : 'smooth' });
          } catch (e) { campo.focus(); }
        }, 40);
      }
    };

    // ---------------------------------------------------------
    // Hito, fin calculado y duración
    // ---------------------------------------------------------
    const hito = document.getElementById('hito');
    const duracion = document.getElementById('duracion_dias');
    const inicio = document.getElementById('fecha_inicio');
    const fin = document.getElementById('act-fin');
    const finTexto = fin ? fin.querySelector('[data-act-fin-texto]') : null;
    const hitoTexto = document.getElementById('act-hito-texto');
    const inicioInicial = inicio ? inicio.value : '';
    const duracionInicial = duracion ? duracion.value : '';
    const finInicial = fin ? (fin.dataset.inicial || (finTexto ? finTexto.textContent : '—')) : '—';

    const fechaCorta = (valor) => {
      const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(valor || ''));
      return m ? (m[3] + '/' + m[2] + '/' + m[1]) : '';
    };

    const actualizarFin = (forzar) => {
      if (!finTexto || !hito) return;
      if (duracion && duracion.dataset.actBloqueada === '1') {
        finTexto.textContent = finInicial || '—';
        return;
      }
      if (hito.checked) {
        finTexto.textContent = fechaCorta(inicio ? inicio.value : '') || '—';
        return;
      }
      const cambio = (inicio && inicio.value !== inicioInicial) || (duracion && duracion.value !== duracionInicial);
      finTexto.textContent = (forzar || cambio) ? 'Se recalcula al guardar' : (finInicial || '—');
    };

    if (hito && duracion) {
      const duracionBloqueada = duracion.dataset.actBloqueada === '1';
      const alternar = (inicial) => {
        if (!duracionBloqueada) {
          duracion.disabled = hito.checked;
          duracion.required = !hito.checked;
          if (hito.checked) duracion.value = 0;
          else if (!duracion.value || Number(duracion.value) < 1) duracion.value = duracion.dataset.min || 1;
        }
        if (hitoTexto) hitoTexto.textContent = hito.checked ? (hitoTexto.dataset.si || 'Sí') : (hitoTexto.dataset.no || 'No');
        actualizarFin(inicial ? false : true);
      };
      hito.addEventListener('change', () => alternar(false));
      alternar(true);
    }

    if (inicio) {
      inicio.addEventListener('input', () => actualizarFin(false));
      inicio.addEventListener('change', () => actualizarFin(false));
    }
    if (duracion) {
      duracion.addEventListener('input', () => actualizarFin(false));
      duracion.addEventListener('change', () => actualizarFin(false));
    }

    // ---------------------------------------------------------
    // Fecha sugerida al cambiar de partida (alta)
    // ---------------------------------------------------------
    const partida = document.getElementById('partida_id');
    if (partida && inicio && datos.sugeridas && Object.keys(datos.sugeridas).length) {
      let fechaTocada = false;
      inicio.addEventListener('input', () => { fechaTocada = true; });
      partida.addEventListener('change', () => {
        if (fechaTocada) return;
        const sugerida = datos.sugeridas[partida.value];
        if (!sugerida) return;
        inicio.value = sugerida;
        inicio.dispatchEvent(new Event('input', { bubbles: true }));
        inicio.dispatchEvent(new Event('change', { bubbles: true }));
      });
    }

    // ---------------------------------------------------------
    // Duración sugerida por actividades parecidas
    // ---------------------------------------------------------
    const nombre = document.getElementById('nombre');
    if (nombre && duracion && datos.proyecto) {
      const aviso = document.createElement('small');
      aviso.className = 'text-muted';
      aviso.id = 'dur-sugerida';
      aviso.style.display = 'block';
      duracion.parentNode.appendChild(aviso);
      let temporizador = null;

      const consultar = () => {
        if (duracion.disabled || nombre.value.trim().length < 6) {
          aviso.textContent = '';
          return;
        }
        fetch('/api/duracion-sugerida?proyecto=' + encodeURIComponent(datos.proyecto) + '&excluir=' + encodeURIComponent(datos.actividad || 0) + '&nombre=' + encodeURIComponent(nombre.value), { credentials: 'same-origin' })
          .then((r) => r.json())
          .then((j) => {
            const s = j.sugerencia;
            aviso.replaceChildren();
            if (!s) return;
            aviso.append('Actividades parecidas duran entre ' + s.min + ' y ' + s.max + ' d (mediana ' + s.p50 + ' d, ' + s.n + ' comparables). ');
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn btn-xs btn-ghost';
            boton.textContent = 'Usar ' + s.p50 + ' d';
            boton.addEventListener('click', () => {
              duracion.value = s.p50;
              duracion.dispatchEvent(new Event('input', { bubbles: true }));
              duracion.dispatchEvent(new Event('change', { bubbles: true }));
            });
            aviso.append(boton);
            if (s.ejemplos && s.ejemplos.length) aviso.append(' Ej.: ' + s.ejemplos.join('; '));
          })
          .catch(() => {});
      };

      nombre.addEventListener('input', () => {
        window.clearTimeout(temporizador);
        temporizador = window.setTimeout(consultar, 600);
      });
      consultar();
    }

    // ---------------------------------------------------------
    // Progreso: slider y número sincronizados
    // ---------------------------------------------------------
    const rango = document.getElementById('progreso-rango');
    const numero = document.getElementById('progreso');
    if (rango && numero && !numero.readOnly) {
      rango.addEventListener('input', () => { numero.value = rango.value; });
      numero.addEventListener('input', () => {
        const v = Math.max(0, Math.min(100, Number(numero.value) || 0));
        rango.value = v;
      });
    }

    // ---------------------------------------------------------
    // Índice, apertura de secciones y scrollspy (página completa)
    // ---------------------------------------------------------
    const nav = document.querySelector('[data-act-nav]');
    const enlaces = nav ? Array.from(nav.querySelectorAll('[data-act-nav-link]')) : [];
    const disparadores = Array.from(document.querySelectorAll('[data-act-nav-link]'));
    const secciones = Array.from(document.querySelectorAll('[data-act-seccion]'))
      .filter((el) => !el.matches('[data-act-nav-link]'));

    const seccionDe = (id) => secciones.find((s) => s.dataset.actSeccion === id || s.id === id);
    const mapaHash = {
      identificacion: 'identificacion',
      programacion: 'programacion',
      materiales: 'materiales',
      'seccion-materiales': 'materiales',
      conceptos: 'conceptos',
      restricciones: 'restricciones',
      subactividades: 'subactividades',
      normativa: 'normativa',
      'normativa-seccion': 'normativa',
    };

    const marcarNav = (id) => {
      if (!enlaces.length) return;
      enlaces.forEach((a) => {
        const activo = a.dataset.actSeccion === id;
        a.classList.toggle('activo', activo);
        if (activo) a.setAttribute('aria-current', 'true');
        else a.removeAttribute('aria-current');
      });
      if (nav && nav.scrollWidth > nav.clientWidth) {
        const activo = enlaces.find((a) => a.dataset.actSeccion === id);
        if (activo) {
          const destino = activo.offsetLeft - (nav.clientWidth / 2) + (activo.offsetWidth / 2);
          nav.scrollTo({ left: Math.max(0, destino), behavior: reducido ? 'auto' : 'smooth' });
        }
      }
    };

    const abrirSeccion = (id, desplazar) => {
      const destino = seccionDe(id);
      if (!destino) return;
      const panel = destino.closest('[data-act-panel]');
      if (panel && tabs.length) activarTab(panel.dataset.actPanel, false);
      if (destino.tagName === 'DETAILS' && !destino.open) destino.open = true;
      marcarNav(destino.dataset.actSeccion || destino.id);
      if (desplazar !== false) {
        destino.scrollIntoView({ block: 'start', behavior: reducido ? 'auto' : 'smooth' });
      }
    };

    if (disparadores.length) {
      disparadores.forEach((a) => {
        a.addEventListener('click', (e) => {
          const id = a.dataset.actSeccion;
          if (!id) return;
          e.preventDefault();
          abrirSeccion(id, true);
          if (window.history && history.replaceState) {
            try { history.replaceState(null, '', '#' + id); } catch (e2) { /* sin historial */ }
          }
        });
      });
    }

    if (enlaces.length) {
      let tick = false;
      const actualizarActivo = () => {
        tick = false;
        if (!secciones.length) return;
        const limite = 150;
        let actual = secciones[0];
        secciones.forEach((s) => {
          if (s.getBoundingClientRect().top <= limite) actual = s;
        });
        if (actual) marcarNav(actual.dataset.actSeccion || actual.id);
      };
      secciones.forEach((s) => {
        if (s.tagName === 'DETAILS') {
          s.addEventListener('toggle', () => window.setTimeout(actualizarActivo, 60));
        }
      });
      window.addEventListener('scroll', () => {
        if (tick) return;
        tick = true;
        window.requestAnimationFrame(actualizarActivo);
      }, { passive: true });
      window.setTimeout(actualizarActivo, 120);
    }

    // ---------------------------------------------------------
    // Abrir la sección/pestaña con un error o con el foco de una acción
    // ---------------------------------------------------------
    const errores = Array.isArray(datos.errorCampos) ? datos.errorCampos : [];
    if (errores.length) abrirCampo(errores[0], true);

    form.addEventListener('invalid', (e) => {
      const campo = e.target;
      const panel = campo.closest('[data-act-panel]');
      if (panel && tabs.length) activarTab(panel.dataset.actPanel, false);
      const detalle = campo.closest('details');
      if (detalle) detalle.open = true;
    }, true);

    if (datos.foco) {
      window.setTimeout(() => abrirSeccion(datos.foco, true), 80);
    } else if (window.location.hash) {
      const clave = window.location.hash.replace('#', '');
      const destino = mapaHash[clave] || clave;
      if (seccionDe(destino)) window.setTimeout(() => abrirSeccion(destino, true), 80);
      else if (tabs.length && ['general', 'materiales', 'normativa'].indexOf(destino) >= 0) {
        window.setTimeout(() => activarTab(destino, false), 80);
      }
    }

    if (tabs.length) {
      let inicial = datos.tabInicial || 'general';
      const claveHash = window.location.hash.replace('#', '');
      if (!errores.length && claveHash) {
        const mapaTab = { general: 'general', identificacion: 'general', programacion: 'general', materiales: 'materiales', 'seccion-materiales': 'materiales', conceptos: 'conceptos', restricciones: 'restricciones', subactividades: 'subactividades', normativa: 'normativa', 'normativa-seccion': 'normativa' };
        if (mapaTab[claveHash]) inicial = mapaTab[claveHash];
      }
      if (errores.length) inicial = 'general';
      activarTab(inicial, false);
    }

    // ---------------------------------------------------------
    // Cambios sin guardar
    // ---------------------------------------------------------
    const indicador = document.querySelector('[data-act-dirty]');
    let sucio = false;
    let enviado = false;
    const marcarSucio = () => {
      if (enviado || sucio) return;
      sucio = true;
      if (indicador) indicador.hidden = false;
    };
    document.addEventListener('input', (e) => {
      const t = e.target;
      if (!t || !t.name || t.type === 'search') return;
      if (t.form === form || t.getAttribute('form') === form.id) marcarSucio();
    }, true);
    document.addEventListener('change', (e) => {
      const t = e.target;
      if (!t || !t.name || t.type === 'search') return;
      if (t.form === form || t.getAttribute('form') === form.id) marcarSucio();
    }, true);
    form.addEventListener('submit', () => { enviado = true; });

    // ---------------------------------------------------------
    // Aviso antes de salir a una sección que recarga el modal
    // ---------------------------------------------------------
    const panelesSeccion = ['conceptos', 'restricciones', 'subactividades'];
    const confirmarSalida = (continuar) => {
      if (!sucio) { continuar(); return; }
      if (!window.confirmarModal) {
        if (window.confirm('Hay cambios sin guardar en General o Materiales. ¿Descartarlos y continuar?')) continuar();
        return;
      }
      window.confirmarModal({
        titulo: 'Cambios sin guardar',
        mensaje: 'Hay cambios sin guardar en General o Materiales. Si continúas, se perderán. Guarda la actividad primero si quieres conservarlos.',
        aceptar: 'Descartar y continuar',
        tono: 'aviso'
      }).then((ok) => { if (ok) continuar(); });
    };

    document.addEventListener('submit', (e) => {
      const f = e.target;
      if (!f || f === form) return;
      const panel = f.closest('[data-act-panel]');
      if (!panel || panelesSeccion.indexOf(panel.dataset.actPanel) < 0) return;
      if (!sucio || f.dataset.avisoOk === '1') return;
      e.preventDefault();
      confirmarSalida(() => {
        f.dataset.avisoOk = '1';
        f.requestSubmit();
        window.setTimeout(() => { delete f.dataset.avisoOk; }, 0);
      });
    }, true);

    document.addEventListener('click', (e) => {
      const a = e.target.closest('[data-act-panel] a[href]');
      if (!a) return;
      const href = a.getAttribute('href') || '';
      if (href === '' || href.charAt(0) === '#' || a.target === '_blank') return;
      const panel = a.closest('[data-act-panel]');
      if (!panel || panelesSeccion.indexOf(panel.dataset.actPanel) < 0) return;
      if (!sucio) return;
      e.preventDefault();
      confirmarSalida(() => { window.location.href = a.href; });
    }, true);

    if (!datos.esModal) {
      window.addEventListener('beforeunload', (e) => {
        if (!sucio || enviado) return;
        e.preventDefault();
        e.returnValue = '';
      });
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciar);
  } else {
    iniciar();
  }
})();
