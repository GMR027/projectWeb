/* Elegir el plano de una lámina de Vplan: un archivo del equipo (imagen o PDF) o un documento de Archivo.
   De un PDF con varias páginas se elige cuál, con vista previa (PDF.js se carga solo entonces).
   VplanPlano.elegir({ proyecto, archivo, file }) → Promise<{ file | archivoId, nombre, pagina, w, h } | null> */
(function () {
  'use strict';
  const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let libPdf = null;
  const pdfjs = () => libPdf || (libPdf = new Promise((ok, mal) => {
    if (window.pdfjsLib) return ok(window.pdfjsLib);
    const s = document.createElement('script');
    s.src = '/vendor/pdfjs/pdf.min.js';
    s.onload = () => { window.pdfjsLib.GlobalWorkerOptions.workerSrc = '/vendor/pdfjs/pdf.worker.min.js'; ok(window.pdfjsLib); };
    s.onerror = () => { libPdf = null; mal(new Error('No se pudo cargar el lector de PDF. Revisa tu conexión.')); };
    document.head.appendChild(s);
  }));
  const esPdf = f => f && (f.type === 'application/pdf' || /\.pdf$/i.test(f.name || ''));

  function elegir(op) {
    return new Promise(resolver => {
      const d = document.createElement('dialog');
      d.className = 'vp-elegir';
      d.setAttribute('aria-labelledby', 'vp-el-tit');
      d.innerHTML = '<header><h3 id="vp-el-tit">Elegir plano</h3><button type="button" class="vp-el-x" data-x aria-label="Cerrar"><i class="fa-solid fa-xmark"></i></button></header>' +
        '<div data-paso="origen">' +
        '<button type="button" class="vp-el-drop" data-equipo><i class="fa-solid fa-file-arrow-up" aria-hidden="true"></i><b>Desde este equipo</b><span>Imagen (jpg, png, webp, gif) o PDF. También puedes arrastrarlo aquí.</span></button>' +
        '<input type="file" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" hidden>' +
        (op.archivo ? '<h4>Desde Archivo</h4><input type="search" class="vp-el-busca" placeholder="Buscar documento…" aria-label="Buscar en Archivo"><ul class="vp-el-lista"><li class="text-muted text-sm">Cargando…</li></ul>' : '') + '</div>' +
        '<div data-paso="pagina" hidden><p class="vp-el-nom"></p><div class="vp-el-vista"><canvas></canvas><span class="vp-el-carga">Cargando…</span></div>' +
        '<div class="vp-el-pag"><button type="button" class="btn btn-ghost" data-ant aria-label="Página anterior"><i class="fa-solid fa-chevron-left"></i></button>' +
        '<label>Página <input type="number" min="1" value="1" inputmode="numeric"> <span></span></label>' +
        '<button type="button" class="btn btn-ghost" data-sig aria-label="Página siguiente"><i class="fa-solid fa-chevron-right"></i></button></div></div>' +
        '<p class="vp-el-error" role="alert" hidden></p>' +
        '<footer><button type="button" class="btn btn-ghost" data-x>Cancelar</button><button type="button" class="btn btn-primary" data-ok hidden>Usar esta página</button></footer>';
      document.body.appendChild(d);
      const $ = s => d.querySelector(s), input = $('input[type=file]'), num = $('.vp-el-pag input'), canvas = $('canvas');
      let sel = null, pdf = null, turno = 0, res = null;
      const error = m => { const e = $('.vp-el-error'); e.textContent = m || ''; e.hidden = !m; };
      const fin = r => { res = r; d.close(); };
      d.addEventListener('close', () => { if (pdf) pdf.destroy(); d.remove(); resolver(res); });

      async function pintar(n) {
        const t = ++turno;
        n = Math.max(1, Math.min(pdf.numPages, n || 1));
        num.value = n; sel.pagina = n;
        $('[data-ant]').disabled = n <= 1; $('[data-sig]').disabled = n >= pdf.numPages;
        $('.vp-el-carga').hidden = false;
        const p = await pdf.getPage(n), b = p.getViewport({ scale: 1 });
        if (t !== turno) return;
        const v = p.getViewport({ scale: Math.min(1100 / b.width, 800 / b.height) }), c = document.createElement('canvas');
        c.width = Math.round(v.width); c.height = Math.round(v.height);
        await p.render({ canvasContext: c.getContext('2d'), viewport: v }).promise;
        if (t !== turno) return;
        canvas.width = c.width; canvas.height = c.height; canvas.getContext('2d').drawImage(c, 0, 0);
        sel.w = b.width; sel.h = b.height;
        $('.vp-el-carga').hidden = true;
      }
      async function usar(s, datos) {
        error(''); sel = { pagina: 1, ...s };
        if (!s.pdf) return fin(sel);
        try {
          $('[data-paso=origen]').hidden = true; $('[data-paso=pagina]').hidden = false;
          $('.vp-el-nom').textContent = s.nombre;
          const lib = await pdfjs();
          pdf = await lib.getDocument({ data: new Uint8Array(await datos()) }).promise;
          $('.vp-el-pag').hidden = pdf.numPages < 2;
          $('.vp-el-pag span').textContent = 'de ' + pdf.numPages;
          num.max = pdf.numPages;
          await pintar(1);
          const ok = $('[data-ok]'); ok.hidden = false; ok.textContent = pdf.numPages < 2 ? 'Usar este plano' : 'Usar esta página'; ok.focus();
        } catch (e) {
          $('[data-paso=origen]').hidden = false; $('[data-paso=pagina]').hidden = true;
          error(e && e.name === 'PasswordException' ? 'El PDF tiene contraseña. Quítasela y vuelve a intentarlo.' : 'No se pudo abrir el PDF. ' + (e && e.message ? e.message : ''));
        }
      }
      const deEquipo = f => { if (f) usar({ file: f, nombre: f.name, pdf: esPdf(f) }, () => f.arrayBuffer()); };

      $('[data-equipo]').addEventListener('click', () => input.click());
      input.addEventListener('change', () => { deEquipo(input.files[0]); input.value = ''; });
      d.addEventListener('dragover', e => e.preventDefault());
      d.addEventListener('drop', e => { e.preventDefault(); deEquipo(e.dataTransfer.files && e.dataTransfer.files[0]); });
      d.querySelectorAll('[data-x]').forEach(b => b.addEventListener('click', () => fin(null)));
      d.addEventListener('click', e => { if (e.target === d) fin(null); });
      $('[data-ok]').addEventListener('click', () => fin(sel));
      $('[data-ant]').addEventListener('click', () => pintar(sel.pagina - 1));
      $('[data-sig]').addEventListener('click', () => pintar(sel.pagina + 1));
      num.addEventListener('change', () => pintar(parseInt(num.value, 10)));

      if (op.archivo) {
        const ul = $('.vp-el-lista'), q = $('.vp-el-busca');
        let docs = [];
        const lista = () => {
          const t = q.value.trim().toLowerCase(), v = docs.filter(x => (x.nombre + ' ' + x.categoria).toLowerCase().includes(t));
          ul.innerHTML = v.slice(0, 80).map(x => '<li><button type="button" data-doc="' + x.id + '"><i class="fa-solid ' + (x.ext === 'pdf' ? 'fa-file-pdf' : 'fa-file-image') + '" aria-hidden="true"></i><span>' + esc(x.nombre) + '</span><small>' + esc(x.categoria || x.ext.toUpperCase()) + '</small></button></li>').join('') ||
            '<li class="text-muted text-sm">' + (docs.length ? 'Ningún documento coincide.' : 'Archivo no tiene imágenes ni PDF en este proyecto.') + '</li>';
        };
        q.addEventListener('input', lista);
        ul.addEventListener('click', e => {
          const b = e.target.closest('[data-doc]'); if (!b) return;
          const x = docs.find(y => y.id === +b.dataset.doc);
          usar({ archivoId: x.id, nombre: x.nombre, pdf: x.ext === 'pdf' }, async () => {
            const r = await fetch('/archivos/ver?id=' + x.id);
            if (!r.ok) throw new Error('No se pudo leer el documento de Archivo.');
            return r.arrayBuffer();
          });
        });
        fetch('/api/vplan/archivos?proyecto=' + op.proyecto).then(r => r.json()).then(r => { docs = r.archivos || []; lista(); })
          .catch(() => { ul.innerHTML = '<li class="text-muted text-sm">No se pudo leer Archivo.</li>'; });
      }
      d.showModal();
      if (op.file) deEquipo(op.file);
    });
  }
  window.VplanPlano = { elegir, esPdf };
})();
