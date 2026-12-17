/* Normativa y especificaciones: visor de PDF con pdf.js y sincronización con las cláusulas indexadas */
(function () {
  'use strict';

  var CFG = window.NORM_VISOR || {};
  var $ = function (id) { return document.getElementById(id); };
  var marco = $('norm-marco');
  var canvas = $('norm-canvas');
  var cargando = $('norm-cargando');
  var errorBox = $('norm-error');
  var errorTxt = $('norm-error-txt');
  var ant = $('norm-ant');
  var sig = $('norm-sig');
  var inp = $('norm-pagina');
  var totalEl = $('norm-total');
  var menos = $('norm-menos');
  var mas = $('norm-mas');
  var zoomTxt = $('norm-zoom-txt');
  var ajustar = $('norm-ajustar');
  var abrir = $('norm-abrir');
  var buscaPag = $('norm-busca-pagina');
  var clausulas = Array.prototype.slice.call(document.querySelectorAll('.norm-clausula'));
  var pagina = Math.max(1, parseInt(CFG.pagina, 10) || 1);
  var total = Math.max(1, parseInt(CFG.total, 10) || 1);
  var zoom = 1, ZOOM_MIN = 0.5, ZOOM_MAX = 3, ZOOM_PASO = 0.25;
  var pdf = null, dibujando = false, pendiente = false, tarea = null;

  function mostrarError(msg) {
    if (cargando) cargando.hidden = true;
    if (canvas) canvas.hidden = true;
    if (errorBox) {
      errorBox.hidden = false;
      if (errorTxt) errorTxt.textContent = msg || 'No se pudo mostrar el documento.';
    }
  }

  function actualizarUrl() {
    if (buscaPag) buscaPag.value = pagina;
    if (abrir) {
      try {
        var u = new URL(abrir.getAttribute('href'), window.location.href);
        u.hash = 'page=' + pagina;
        abrir.setAttribute('href', u.pathname + u.search + u.hash);
      } catch (e) {}
    }
    try {
      var loc = new URL(window.location.href);
      loc.searchParams.set('pagina', pagina);
      window.history.replaceState(null, '', loc.pathname + loc.search + loc.hash);
    } catch (e) {}
  }

  function marcarPagina(n, tocarUrl) {
    pagina = Math.max(1, Math.min(total, n || 1));
    if (inp) inp.value = pagina;
    if (ant) ant.disabled = pagina <= 1;
    if (sig) sig.disabled = pagina >= total;
    clausulas.forEach(function (li) {
      var p = parseInt(li.getAttribute('data-pagina'), 10);
      li.classList.toggle('en-pagina', p === pagina);
    });
    if (tocarUrl) actualizarUrl();
  }

  function verClausulaDePagina() {
    var lista = document.getElementById('norm-clausulas-lista');
    if (!lista) return;
    var activa = lista.querySelector('.norm-clausula.en-pagina');
    if (!activa) return;
    var r = activa.getBoundingClientRect(), lr = lista.getBoundingClientRect();
    if (r.top < lr.top || r.bottom > lr.bottom) lista.scrollTop += (r.top - lr.top) - 8;
  }

  function pintarZoom() {
    if (zoomTxt) zoomTxt.textContent = Math.round(zoom * 100) + '%';
  }

  function dibujar(n, sinUrl) {
    if (!pdf || !canvas) return;
    marcarPagina(n, !sinUrl);
    if (dibujando) { pendiente = true; return; }
    dibujando = true;
    if (tarea) { try { tarea.cancel(); } catch (e) {} tarea = null; }
    var actual = pagina;
    pdf.getPage(actual).then(function (page) {
      var base = page.getViewport({ scale: 1 });
      var cs = marco ? window.getComputedStyle(marco) : null;
      var pad = cs ? (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0) : 28;
      var ancho = Math.max(220, (marco ? marco.clientWidth : 820) - pad - 18);
      var escala = (ancho / base.width) * zoom;
      var vp = page.getViewport({ scale: escala });
      var dpr = Math.min(2, window.devicePixelRatio || 1);
      canvas.width = Math.max(1, Math.floor(vp.width * dpr));
      canvas.height = Math.max(1, Math.floor(vp.height * dpr));
      canvas.style.width = Math.floor(vp.width) + 'px';
      canvas.style.height = Math.floor(vp.height) + 'px';
      var ctx = canvas.getContext('2d');
      if (!ctx) throw new Error('Canvas no disponible');
      ctx.setTransform(1, 0, 0, 1, 0, 0);
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      canvas.hidden = false;
      if (cargando) cargando.hidden = true;
      if (errorBox) errorBox.hidden = true;
      tarea = page.render({ canvasContext: ctx, viewport: vp, transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : null });
      return tarea.promise;
    }).then(function () {
      tarea = null;
      dibujando = false;
      if (pendiente) { pendiente = false; dibujar(pagina); }
    }).catch(function (err) {
      tarea = null;
      dibujando = false;
      if (err && err.name === 'RenderingCancelledException') {
        if (pendiente) { pendiente = false; dibujar(pagina); }
        return;
      }
      if (window.console) console.error('Normativa visor:', err);
      mostrarError('No se pudo dibujar la página del documento. Puedes abrirlo en otra pestaña o descargarlo.');
    });
  }

  function irA(n, desplazar) {
    if (!pdf) return false;
    dibujar(n);
    verClausulaDePagina();
    if (desplazar && window.matchMedia && window.matchMedia('(max-width: 48rem)').matches) {
      var destino = document.getElementById('norm-visor');
      if (destino) destino.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    return true;
  }

  clausulas.forEach(function (li) {
    var enlace = li.querySelector('.norm-clausula-ir');
    if (!enlace) return;
    enlace.addEventListener('click', function (e) {
      var p = parseInt(enlace.getAttribute('data-pagina'), 10) || 1;
      if (irA(p, true)) e.preventDefault();
    });
  });

  if (ant) ant.addEventListener('click', function () { if (pdf) irA(pagina - 1, false); });
  if (sig) sig.addEventListener('click', function () { if (pdf) irA(pagina + 1, false); });
  if (inp) {
    inp.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      if (pdf) irA(parseInt(inp.value, 10) || pagina, false); else inp.value = pagina;
    });
    inp.addEventListener('change', function () {
      if (pdf) irA(parseInt(inp.value, 10) || pagina, false); else inp.value = pagina;
    });
  }

  function cambiarZoom(delta) {
    if (!pdf) return;
    zoom = Math.max(ZOOM_MIN, Math.min(ZOOM_MAX, Math.round((zoom + delta) * 100) / 100));
    pintarZoom();
    dibujar(pagina);
  }
  if (menos) menos.addEventListener('click', function () { cambiarZoom(-ZOOM_PASO); });
  if (mas) mas.addEventListener('click', function () { cambiarZoom(ZOOM_PASO); });
  if (ajustar) ajustar.addEventListener('click', function () {
    if (!pdf) return;
    zoom = 1;
    pintarZoom();
    dibujar(pagina);
  });

  var resizeTimer = 0;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      if (!pdf) return;
      if (dibujando) pendiente = true; else dibujar(pagina, true);
    }, 160);
  });

  function iniciar() {
    marcarPagina(pagina, false);
    pintarZoom();
    if (pagina > 1) verClausulaDePagina();
    if (CFG.modo !== 'pdf' || !canvas || !CFG.url) return;
    if (!window.pdfjsLib) {
      mostrarError('No se pudo cargar el lector de PDF. Abre el documento en otra pestaña o descárgalo.');
      return;
    }
    try { window.pdfjsLib.GlobalWorkerOptions.workerSrc = CFG.worker || '/vendor/pdfjs/pdf.worker.min.js'; } catch (e) {}
    window.pdfjsLib.getDocument({ url: CFG.url, withCredentials: true }).promise.then(function (doc) {
      pdf = doc;
      total = Math.max(1, doc.numPages || total);
      if (totalEl) totalEl.textContent = total;
      if (inp) inp.max = total;
      if (cargando) cargando.hidden = true;
      dibujar(Math.min(pagina, total), true);
    }).catch(function (err) {
      if (window.console) console.error('Normativa PDF:', err);
      mostrarError('No se pudo abrir el documento para visualizarlo. Puedes abrirlo en otra pestaña o descargarlo.');
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
  else iniciar();
})();
