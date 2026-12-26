<?php
// Contenido del Manual de usuario. Cada sección: id, titulo, icono, roles (quién la ve), herr (clave de herramienta para visitantes) y cuerpo (HTML fijo).
$todos = ['admin', 'cliente', 'visitante'];
$gestion = ['admin', 'cliente'];
$admin = ['admin'];

return [

['id' => 'primeros-pasos', 'titulo' => 'Primeros pasos', 'icono' => 'fa-rocket', 'roles' => $todos, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>ProjectWeb es una plataforma para llevar el <strong>programa de obra</strong> de uno o varios proyectos: planear actividades, darles seguimiento semana a semana, documentar lo que pasa en obra (reportes, bitácora, minutas, fotos), controlar materiales y submittals, y generar los documentos para imprimir o compartir.</p>
<h4>Iniciar sesión</h4>
<ol>
<li>Entra a la página de inicio de sesión y escribe tu <strong>correo</strong> y <strong>contraseña</strong>.</li>
<li>Si olvidaste la contraseña, escribe desde el formulario de <em>Contacto</em> de la página principal para que te la restablezcan.</li>
<li>Para salir usa el botón <strong>Salir</strong> de la esquina superior derecha.</li>
</ol>
<p>La página principal también ofrece una <strong>demostración</strong> de solo lectura, con un proyecto de ejemplo, para conocer la herramienta sin crear nada.</p>
<h4>Los tres roles</h4>
<table class="tabla manual-tabla">
<thead><tr><th>Rol</th><th>Qué puede hacer</th></tr></thead>
<tbody>
<tr><td><strong>Administrador</strong></td><td>Todo: crea proyectos y usuarios, ve todos los proyectos, edita cualquier dato, descarga documentos, responde la bandeja de entrada y administra el sistema (respaldos y almacenamiento).</td></tr>
<tr><td><strong>Cliente</strong></td><td>Ve y <em>gestiona los proyectos que creó y los que el administrador le asigne</em>. Puede descargar documentos, escribir a soporte y crear su propio equipo: <strong>visitantes</strong> (solo lectura) y <strong>colaboradores</strong> (editan donde él los autorice, nunca borran). Cuántos de cada tipo, cuántos proyectos y cuánto espacio tiene por proyecto lo fija el administrador.</td></tr>
<tr><td><strong>Visitante</strong></td><td>Su acceso lo decide el dueño del proyecto: como <strong>visitante</strong> solo ve y descarga; como <strong>colaborador</strong> crea y edita en las herramientas que le marquen (pero no borra). En ambos casos ve solo los proyectos que le asignaron y las herramientas permitidas.</td></tr>
</tbody>
</table>
<h4>Cómo está organizada la pantalla</h4>
<ul>
<li><strong>Menú lateral izquierdo.</strong> Arriba están los accesos generales (Inicio, Proyectos, etc.). Cuando abres un proyecto aparece la sección <em>Proyecto actual</em> con todas sus herramientas, y debajo las <em>Acciones rápidas</em>. Hasta abajo está este Manual.</li>
<li><strong>Encabezado del proyecto.</strong> Muestra el nombre, los días totales, la duración en meses y días, y las fechas de inicio y fin.</li>
<li><strong>Barra de herramientas del proyecto.</strong> Una fila de botones debajo del encabezado para saltar entre herramientas sin usar el menú lateral.</li>
<li><strong>Idioma.</strong> Los botones <strong>ES / EN</strong> de la parte superior cambian la interfaz entre español e inglés.</li>
</ul>
<h4>Convenciones que verás en todas partes</h4>
<ul>
<li>Un asterisco <strong>*</strong> junto a un campo significa que es obligatorio.</li>
<li>Los botones de color llamativo son la acción principal (Guardar, Crear); los de contorno son secundarios; los rojos eliminan y <strong>siempre piden confirmación</strong>.</li>
<li>Las fechas se muestran como <code>dd/mm/aaaa</code>.</li>
<li>Si no ves una herramienta del menú, es porque tu rol no la usa o porque no te la activaron.</li>
</ul>
HTML],

['id' => 'inicio', 'titulo' => 'Inicio y proyectos', 'icono' => 'fa-house', 'roles' => $todos, 'herr' => null, 'cuerpo' => <<<'HTML'
<h4>Inicio (centro de mando)</h4>
<p>Es tu panel de control. Arriba ves el saludo, la fecha, tu organización y plan, y los <strong>indicadores</strong>: proyectos, actividades de hoy, atrasadas y restricciones activas. Debajo, el bloque <strong>Requiere atención</strong> junta en pestañas las actividades de hoy y las atrasadas; <strong>Proyectos recientes</strong> muestra el avance, las fechas, la salud del proyecto, las revisiones y accesos a <em>Abrir</em>, <em>Programa</em> y <em>Ajustes</em>; <strong>Herramientas</strong> abre cualquier herramienta de la obra elegida; y <strong>Novedades</strong> y <strong>Accesos rápidos</strong> completan el día.</p>
<p>Con <strong>Personalizar inicio</strong> eliges qué bloques ves, en qué orden y con qué ancho (completo, medio o tercio), y cuántas obras aparecen en «Proyectos recientes». Solo afecta a tu cuenta. <strong>Herramientas</strong> (o <strong>Ctrl/⌘ + K</strong>) abre el buscador con todas las herramientas, las fijadas y las recientes; el selector de obra cambia el proyecto de destino de los enlaces.</p>
<p>Cada tarjeta de <strong>Proyectos recientes</strong> tiene un interruptor de <strong>Notificaciones del proyecto</strong>. Encendido muestra la lista de avisos del proyecto (actividades atrasadas y de hoy, restricciones, submittals, punch, cambios, RFI, riesgos, seguridad y alertas de portafolio). Si lo apagas, la tarjeta queda atenuada y el proyecto deja de contar en <em>Requiere atención</em>, en los indicadores del inicio, en la campana y en las alertas de portafolio para tu cuenta. La información dentro del proyecto sigue disponible.</p>
<h4>Portafolio de proyectos</h4>
<p>El administrador lo ve como <strong>Portafolio de Proyectos</strong>, el cliente como <strong>Mis Proyectos</strong> y el visitante como <strong>Proyectos Asignados</strong>. La cabecera resume las obras registradas, activas y archivadas, y el cupo del plan. Cada tarjeta muestra el estado (<em>En ejecución</em>, <em>Por iniciar</em>, <em>Finalizada</em> o <em>Archivada</em>), el avance con su anillo, las fechas y, si existe, la carátula. Las acciones permiten <em>Ver Proyecto</em>, <em>Editar</em>, <em>Archivar</em>/<em>Desarchivar</em> o <em>Eliminar</em> según tu rol.</p>
<h4>Crear un proyecto <small>(administrador y cliente con cupo)</small></h4>
<ol>
<li>Pulsa <strong>+ Nuevo Proyecto</strong>. Los clientes solo ven el botón si todavía tienen cupo; el límite lo define el administrador.</li>
<li>Llena los datos: <strong>código*</strong> y <strong>nombre*</strong> (obligatorios), descripción, ubicación, empresa, contratista, número de trabajo (Job No.), logos, color identificador y las <strong>fechas de inicio y fin*</strong>.</li>
<li>Puedes subir el <strong>logo del contratista</strong>, el <strong>logo del proyecto</strong> y una <strong>carátula</strong> (imagen grande que se ve en el portafolio).</li>
<li>El administrador además elige al <em>propietario</em> y marca los clientes y visitantes que podrán ver el proyecto.</li>
<li>Pulsa <strong>Crear Proyecto</strong>. Se crea con la jornada de trabajo predeterminada: lunes a viernes completos, sábado medio día y domingo no laborable (la puedes cambiar en los Ajustes del proyecto).</li>
</ol>
<h4>Salud del proyecto (semáforo)</h4>
<p>Cada tarjeta del Inicio, y la ficha del proyecto (<em>Ver proyecto</em>), muestra un <strong>semáforo</strong> que junta datos de varias herramientas: actividades atrasadas, restricciones abiertas, submittals con envío vencido o rechazados, pendientes graves del punch, órdenes de cambio por aprobar y permisos de trabajo. Verde = todo en orden, amarillo = requiere atención, rojo = hay puntos urgentes. También incluye los <strong>riesgos altos abiertos</strong> del registro de riesgos, con su compromiso. En el Inicio solo ves lo que necesita atención; en la ficha del proyecto ves todos los indicadores con su explicación. A la ficha llegas desde el selector de proyecto (arriba a la izquierda) → <em>Salud del proyecto</em>, o con el botón del mismo nombre en <em>Ajustes del proyecto</em>; al Inicio, con <em>Inicio</em> en el menú lateral. Pulsa un indicador para ir a la herramienta donde se resuelve. No guarda nada: se calcula cada vez que abres la página.</p>
<h4>Buscar en el proyecto</h4>
<p>Dentro de un proyecto, la caja <em>Buscar en el proyecto</em> de la barra superior busca en el programa, materiales, submittals, minutas, bitácora, reportes, archivo, punch, órdenes de cambio, permisos, documentos del Redactor y normativa (solo administrador). Todas las palabras deben aparecer; no importan acentos ni mayúsculas. Los visitantes solo ven resultados de las herramientas que tienen permitidas.</p>
<p class="manual-nota"><strong>Barra de herramientas.</strong> La navegación del proyecto ocupa solo <strong>96 px</strong>: arriba van el proyecto, la búsqueda y la cuenta; abajo, la sección activa y sus herramientas. El selector de sección (<em>Planeación</em>, <em>Campo y ejecución</em>, <em>Materiales y compras</em>, <em>Documentos y diseño</em>, <em>IA</em>, <em>Administración</em> o <em>Proyecto</em>) cambia la fila de herramientas sin recargar la página. El botón de cuadrícula <strong>Todas las herramientas</strong> y el atajo <strong>Ctrl/⌘ + K</strong> abren un panel con buscador, todas las secciones, las herramientas <em>fijadas</em> y las <em>recientes</em>. Cada herramienta se puede fijar con la chincheta. En el celular, la barra inferior tiene <strong>Inicio</strong>, <strong>Programa</strong>, <strong>Reporte diario</strong> y <strong>Más</strong> (la hoja con todas las herramientas).</p>
<p>Desde el listado también puedes <strong>Editar</strong> o <strong>Eliminar</strong> un proyecto (al eliminarlo se borra todo lo que contiene).</p>
<p class="manual-nota"><strong>Espacio de almacenamiento.</strong> Cada proyecto tiene un límite de espacio para sus archivos, fotos, planos, fichas y logos. Si se llena, el sistema avisa y no deja subir más hasta que borres algo. Lo ves en <em>Ajustes del proyecto</em>. El administrador puede ampliar o reducir el espacio de los proyectos que creó: en <em>Ajustes del proyecto → Datos → Almacenamiento</em> escribe los MB que quieras asignarle (con 0 vuelve al límite heredado). Los clientes no pueden cambiarlo.</p>
<p class="manual-nota"><strong>Por dónde empezar.</strong> Al crear un proyecto eliges cómo arrancar: <em>paso a paso</em> (una ventana con un paso a la vez), <em>lista de pasos</em> (todos a la vista) o solo crear el proyecto. Los pasos son: calendario y festivos, primera partida o importación del programa, equipo, materiales, documentos y fechas del contrato; cada uno tiene su captura rápida y un enlace a la herramienta completa. Lo que captures se guarda en esa herramienta. Puedes volver cuando quieras en <em>Ajustes del proyecto → Por dónde empezar</em>. Nada es obligatorio.</p>
<p class="manual-nota"><strong>Apariencia del proyecto.</strong> En <em>Ajustes del proyecto → General → Apariencia del proyecto</em> eliges si el proyecto se abre <em>siempre claro</em>, <em>siempre oscuro</em> o «como cada usuario» (lo que cada quien tenga en su navegador), y su <strong>color de acento</strong> entre 24 tonos. También puedes darle fondo con una <strong>textura</strong> (grano, puntos, vetas, trama, cuadrícula o diagonal) y ajustar su intensidad, y añadir un <strong>halo radial</strong> muy suave con su propio color, intensidad y expansión; la vista previa —con su propio conmutador claro/oscuro— muestra el resultado antes de guardar, y <strong>Restablecer color y fondo</strong> vuelve a la paleta base, sin textura y con el halo por defecto. Se guarda en el proyecto: se mantiene al cambiar de navegador o de equipo y lo ven todos los que abran ese proyecto; el mismo color pinta la carátula en el portafolio. También eliges si la <strong>barra compacta de herramientas</strong> escribe el nombre junto a cada icono (<em>Mostrar nombres de herramientas: Sí / No</em>); con «No» queda solo el icono y el nombre aparece al pasar el puntero. En <em>Apariencia de menú superior</em> escoges entre <strong>Barra compacta</strong> (dos filas finas: proyecto y acciones arriba, herramientas de la sección activa abajo), <strong>Riel lateral</strong> (las secciones en un riel de 64 px y el panel de herramientas sobre el contenido) y <strong>Panel lateral (nombres visibles)</strong> (un panel fijo a la izquierda con todas las secciones y herramientas, cada una con su icono y su nombre completo siempre a la vista, pensado para quien prefiere ver todo el menú sin abrir paneles). No afecta a lo que se exporta (PDF, Excel, XML).</p>
<p class="manual-nota"><strong>Campana de notificaciones.</strong> En la barra superior, la campana reúne las <em>actividades de hoy</em> del proyecto que estés viendo, lo que está pendiente en <em>Acciones rápidas</em> y las <em>alertas de portafolio</em>. Cada quien ve solo lo que le toca: el cliente no recibe avisos de herramientas del administrador. Las novedades de la plataforma no salen en la campana: su historial completo está en <em>Ajustes del proyecto → Novedades</em> y también en <a href="/novedades">Novedades de la plataforma</a>.</p>
<p class="manual-nota"><strong>Respaldo de proyecto.</strong> En <em>Ajustes del proyecto</em>, debajo de Almacenamiento, puedes pulsar <em>Respaldar ahora</em> o dejar activo el respaldo automático de las 23:30 (se conserva uno diario, uno semanal y uno mensual, para que elijas a qué momento volver; más los últimos 5 manuales). <em>Restaurar desde el respaldo anterior</em> devuelve el proyecto a como estaba en el último respaldo (por ejemplo, para recuperar los cambios de ayer); antes se guarda una copia del estado actual por si quieres deshacer. Solo lo usan el administrador y el cliente dueño del proyecto.</p>
HTML],


['id' => 'portafolio', 'titulo' => 'Tablero de portafolio', 'icono' => 'fa-table-columns', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Compara todas tus obras en una sola pantalla. Está en el menú lateral como <strong>Tablero de portafolio</strong> y también en el listado de proyectos con un botón del mismo nombre. El administrador ve todas las obras; el cliente, las suyas y las que le asignaron. El visitante no entra: es una vista de dirección.</p>
<h4>Qué muestra</h4>
<ul>
<li><strong>Avance real y planificado</strong>, tomados de la Curva S.</li>
<li><strong>SPI</strong> (avance real ÷ planificado) y <strong>CPI</strong> (valor ganado ÷ costo real, cuando hay presupuesto y costo capturados).</li>
<li><strong>PPC</strong>: de las actividades que debían terminar la última semana completa, cuántas terminaron.</li>
<li><strong>Actividades atrasadas</strong>, <strong>pendientes graves del punch</strong> y el <strong>semáforo de salud</strong> de cada obra.</li>
<li><strong>Alertas por tendencia</strong>: si el SPI, el CPI o el PPC empeoraron frente a hace 4 semanas (o a las 3 semanas anteriores), aparecen arriba y en la campana de notificaciones.</li>
</ul>
<h4>Cómo se usa</h4>
<ol>
<li>Filtra por texto, cliente (administrador), «solo con alertas» y elige el orden: más alertas, PPC, CPI, SPI, avance o nombre.</li>
<li>Pulsa una obra para abrir su Programa y resolver lo que esté en rojo.</li>
<li>Exporta a <strong>PDF</strong> o <strong>Excel</strong> con los filtros aplicados para la reunión de dirección.</li>
</ol>
<p class="manual-nota">Las alertas se recalculan al abrir el tablero y también con <code>php bin/portafolio_alertas.php</code> (por ejemplo, cada mañana desde una tarea programada). No cambia datos de las obras: solo lee y compara.</p>
HTML],

['id' => 'usuarios', 'titulo' => 'Usuarios y accesos', 'icono' => 'fa-users-gear', 'roles' => $admin, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Solo el administrador gestiona las cuentas. El listado permite <strong>buscar</strong>, <strong>editar</strong> y <strong>eliminar</strong> usuarios, y muestra cuántos proyectos tiene cada uno y su espacio por proyecto.</p>
[[fig:usuarios]]
<h4>Crear un usuario</h4>
<ol>
<li>Pulsa <strong>+ Nuevo Usuario</strong>.</li>
<li>Escribe nombre completo y correo, y elige el <strong>rol</strong> (administrador, cliente o visitante).</li>
<li>Para un <strong>cliente</strong> define: <em>límite de proyectos</em> (0 = no puede crear proyectos; los que tú le asignes no cuentan), <em>espacio por proyecto en MB</em> (1024 MB = 1 GB) y, si quieres, el logo de su empresa.</li>
<li>Marca los <strong>proyectos con acceso</strong>: los clientes marcados podrán <strong>gestionarlos</strong> (además de los que ellos crean) y los visitantes solo verlos. El administrador ve todo.</li>
<li>Escribe y repite la contraseña. Al editar, deja los campos de contraseña vacíos para conservar la actual.</li>
</ol>
<h4>Herramientas de un visitante</h4>
<p>Al crear o editar un visitante puedes marcar <strong>qué herramientas puede ver</strong> (Programa, Vplan, Lookahead, etc.). Si dejas todas marcadas no tiene restricción; si desmarcas alguna, desaparece de su menú. El visitante nunca puede editar ni descargar.</p>
<h4>Colaboradores y topes de equipo</h4>
<p>En la ficha del cliente defines además <strong>cuántos visitantes</strong> y <strong>cuántos colaboradores</strong> puede crear (2 y 3 por defecto). Un colaborador es un visitante con «tipo de acceso: colaborador»: el dueño le marca qué herramientas puede <em>ver</em> y en cuáles puede <em>editar</em>. Nunca puede borrar ni entrar a Ajustes, Compartir, Integraciones, Marca, Directorio o al Centro de IA. Todo lo que cambia queda en el <em>Historial de cambios</em> con su nombre.</p>
HTML],

['id' => 'mi-equipo', 'titulo' => 'Mi equipo y colaboradores', 'icono' => 'fa-user-group', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>En el menú lateral, <strong>Mi equipo</strong> reúne a las personas que entran a tus proyectos. Hay dos tipos de cuenta:</p>
<ul>
<li><strong>Visitante:</strong> solo lee y descarga lo que le asignes.</li>
<li><strong>Colaborador:</strong> crea y edita en las herramientas que le marques, pero <strong>no puede borrar</strong> (eliminar sigue siendo tuyo).</li>
</ul>
<p>El administrador fija cuántos puedes tener de cada tipo; el contador aparece arriba de cada lista. Si llegaste al tope, elimina una cuenta o pide al administrador que lo amplíe.</p>
<h4>Crear una cuenta</h4>
<ol>
<li>Pulsa <strong>+ Nuevo visitante</strong> o <strong>+ Nuevo colaborador</strong>.</li>
<li>Escribe nombre, correo y contraseña (el colaborador entra con esas credenciales; no hay invitación por correo).</li>
<li>Marca los <strong>proyectos</strong>: aparecen los que creaste y los que el administrador te asignó.</li>
<li>Marca lo que <strong>puede ver</strong> y, si es colaborador, lo que además <strong>puede editar</strong>. La casilla <em>archivos del dueño</em> permite reemplazar o mover archivos que subiste tú; si no, solo toca los suyos.</li>
</ol>
<h4>Historial de cambios</h4>
<p>Cada cambio hecho con las herramientas queda registrado con la fecha, la persona y qué valores cambiaron. Tú ves los de todo tu equipo; el colaborador ve únicamente los suyos. Desde <a href="/historial">Historial de cambios</a> puedes aceptar el cambio o cancelarlo (volver a como estaba).</p>
<h4>Accesos de un proyecto</h4>
<p>Dentro de cada proyecto, en <em>Ajustes del proyecto → Accesos</em>, decides qué miembros de tu equipo entran a esa obra en concreto. Los permisos (ver o editar y en qué herramientas) se cambian aquí, en <em>Mi equipo</em>, una sola vez para todos sus proyectos.</p>
HTML],


['id' => 'sesiones', 'titulo' => 'Sesiones y dispositivos', 'icono' => 'fa-shield-halved', 'roles' => $todos, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>En <strong>Ajustes → Cuenta</strong> o en el menú de la cuenta (arriba a la derecha, sobre tu avatar) → <strong>Sesiones y dispositivos</strong> puedes ver <strong>dónde iniciaste sesión</strong> y cuántos dispositivos tienen la sesión abierta.</p>
<ul>
<li>Cada fila muestra el dispositivo, el navegador o la app, la IP, la fecha de inicio y el último acceso.</li>
<li>La sesión actual aparece marcada como <strong>Esta sesión</strong>.</li>
<li>Puedes <strong>cerrar</strong> una sesión concreta o <strong>cerrar todas las demás</strong>. El dispositivo cerrado vuelve al login en la siguiente petición.</li>
<li>Si cambias la contraseña, las demás sesiones se cierran automáticamente.</li>
<li>El <strong>administrador</strong> ve las sesiones de todos en <strong>Sistema → Sesiones</strong> y puede cerrar cualquiera.</li>
</ul>
<p class="manual-nota">Los tokens se guardan solo como huella SHA-256. Si pierdes un teléfono, cierra su sesión desde otro equipo; la app borrará sus datos locales en el siguiente sync.</p>
HTML],

['id' => 'asistente', 'titulo' => 'Asistente (historial y borradores)', 'icono' => 'fa-robot', 'roles' => $gestion, 'herr' => 'asistente', 'cuerpo' => <<<'HTML'
<p>La conversación con el asistente se hace en la <strong>app Android</strong>; la web es para <strong>consultar el historial</strong>, buscar y revisar borradores. No hay chat en la web.</p>
<ul>
<li>Elige una obra o busca por texto.</li>
<li>El administrador ve las conversaciones de todos; el cliente solo las suyas.</li>
<li><strong>Borradores:</strong> el asistente propone un punch, RFI o nota de bitácora. Revísalo y pulsa <em>Aplicar</em> para crear el registro real, o <em>Descartar</em>.</li>
<li>Los borradores de reporte diario o minuta se completan en su formulario; no se aplican solos.</li>
<li>Retención: conversaciones 6 meses desde su creación; borradores 30 días.</li>
</ul>
<p class="manual-nota">Lo que se aplica queda registrado con el usuario y la fecha. El historial no se comparte por enlace público.</p>
HTML],

['id' => 'android', 'titulo' => 'App Android', 'icono' => 'fa-mobile-screen', 'roles' => $todos, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>La app Android se descarga desde <strong>Ajustes → App Android</strong>. No está en Google Play: el administrador publica el APK desde <strong>Sistema → App Android</strong> y tú lo instalas directamente.</p>
<h4>Instalar o actualizar</h4>
<ol>
<li>Descarga el APK y ábrelo.</li>
<li>Android pedirá permitir instalar apps de esta fuente; actívalo solo para el navegador o el archivo que estás usando.</li>
<li>Para actualizar, descarga la versión nueva <strong>encima</strong> de la anterior: no desinstales.</li>
</ol>
<h4>Qué incluye esta versión</h4>
<p>La <strong>versión 0.2.15</strong> conecta tu cuenta, descarga tus obras y permite actualizar el avance y guardar notas <strong>sin conexión</strong>; al volver la señal se sincroniza. El <strong>asistente digital</strong> funciona en el teléfono: la primera vez descarga sus datos por Wi-Fi y después responde sin conexión. El historial queda en la web.</p>
<p>En <strong>Obras</strong>, toca una obra para ver su resumen y abrir sus herramientas (programa, línea de tiempo, parte diario, punch, archivo, costos, etc.). Al abrir la app sin sesión se muestra directamente el <strong>login</strong>, sin vista previa. El campo <strong>Servidor</strong> está oculto para los clientes; solo el admin conectado o el modo desarrollo (7 toques en el logo o Ajustes → Modo desarrollo) pueden verlo. El <strong>Parte diario</strong> se captura en la app: actividades y avance, personal y horas, equipo, materiales, <strong>tiempos muertos</strong>, fotos y firma; se guarda sin conexión y se envía al sincronizar. Puedes guardarlo como borrador o guardarlo y cerrarlo, consultar los <strong>partes recientes</strong> y <strong>corregir un parte cerrado</strong> con un motivo (solo quien lo creó y el admin). Desde el hub de Obras, <strong>Evidencias</strong> permite subir fotos sueltas por actividad sin conexión; <strong>Punch</strong> y <strong>RFI</strong> permiten crear pendientes y consultas y cambiar su estado desde el teléfono; <strong>Incidentes</strong> permite registrar un incidente con personas, causas, acciones y fotos; <strong>Archivo</strong> guarda el documento y lo abre en un <strong>visor propio</strong> (PDF con zoom, imágenes y texto), por lo que después funciona sin conexión. Las herramientas que no son de campo se abren en la web <strong>ya con tu sesión</strong> (un código de un solo uso evita volver a escribir la contraseña). En el chat puedes abrir el menú del asistente para empezar un <strong>Nuevo chat</strong> o detener una respuesta. Si la respuesta contradice un dato de la obra, la app muestra la respuesta verificada con los datos reales. También puedes pedirle que <strong>busque</strong> en toda la obra, que <strong>simule</strong> un atraso («si atraso SUB.0.2 5 días»), que arme la <strong>minuta del día</strong> para guardarla en la bitácora o que prepare un <strong>borrador de punch/RFI</strong>; cada respuesta se puede escuchar o copiar. Los avisos se muestran al abrir o sincronizar la app; no hay push con la app cerrada. El botón del micrófono dicta la pregunta si el teléfono lo permite; también hay un glosario de obra.</p>
<p class="manual-nota">El icono de la app es el casco; el robot con casco es la cara del asistente. El APK se sirve solo con sesión iniciada y se verifica su SHA-256.</p>
HTML],

['id' => 'bandeja', 'titulo' => 'Bandeja de entrada', 'icono' => 'fa-inbox', 'roles' => $admin, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Reúne en un solo lugar los <strong>mensajes del formulario de contacto</strong> de la página principal y los <strong>mensajes de soporte</strong> que escriben tus clientes. El menú lateral muestra el número de mensajes sin leer.</p>
[[fig:bandeja]]
<ul>
<li><strong>Filtros:</strong> Todos, Contacto o Soporte.</li>
<li><strong>Abrir</strong> un mensaje lo marca como leído; puedes volver a marcarlo como <em>no leído</em>.</li>
<li><strong>Responder por correo</strong> abre tu programa de correo con el asunto ya escrito.</li>
<li>Los mensajes de <strong>soporte</strong> se responden dentro del sistema: escribe un <em>título</em> y una <em>descripción</em> y, si hace falta, adjunta hasta <strong>5 fotos</strong> (jpg, png, webp o gif, de hasta 8 MB cada una). El cliente ve la respuesta en su pantalla de Soporte. Puedes editar tus respuestas y ves el historial de <em>Respuestas enviadas</em>.</li>
<li><strong>Eliminar</strong> borra el mensaje.</li>
</ul>
<p class="manual-nota">El formulario de contacto de la página principal tiene protecciones contra correo basura y limita a 5 mensajes por hora por dirección.</p>
HTML],

['id' => 'soporte', 'titulo' => 'Soporte', 'icono' => 'fa-headset', 'roles' => ['cliente'], 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Si tienes una duda o necesitas algo, escríbela aquí: el administrador la recibe en su bandeja de entrada.</p>
<ol>
<li>Entra a <strong>Soporte</strong>.</li>
<li>En <em>Nuevo mensaje</em> confirma tu nombre, escribe el <strong>tema</strong> y la <strong>información</strong> (lo que necesitas o el problema que ves) y pulsa <strong>Enviar</strong>.</li>
<li>En <strong>Mis mensajes</strong> ves el estado de cada uno y, cuando el administrador responde, aparece su <strong>respuesta</strong>. Un contador en el menú te avisa de respuestas nuevas.</li>
<li>Puedes <strong>editar</strong> o <strong>eliminar</strong> tus propios mensajes.</li>
</ol>
HTML],

['id' => 'sistema', 'titulo' => 'Ajustes del sistema', 'icono' => 'fa-gear', 'roles' => $admin, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>El <strong>Ajustes</strong> del menú general (distinto de los Ajustes de cada proyecto) administra el servidor completo.</p>
[[fig:respaldos]]
<h4>Almacenamiento del servidor</h4>
<p>Muestra el espacio usado y, cada día, guarda una foto del uso para dibujar la gráfica <em>Evolución del espacio usado</em> (aparece cuando hay al menos dos días registrados). Sirve para estimar cuándo se llenará un volumen. Recuerda que los volúmenes no reservan espacio: comparten el disco con otras aplicaciones.</p>
<h4>Respaldos</h4>
<ul>
<li>Cada respaldo es un <strong>.zip</strong> con la base de datos completa (incluye usuarios y contraseñas) y todo el volumen de archivos. Puedes ponerle un <em>nombre</em> opcional.</li>
<li><strong>Respaldo diario automático:</strong> activa la programación y elige cuántos respaldos conservar (de 1 a 30); los más viejos se borran solos.</li>
<li>Puedes <strong>descargar</strong> un respaldo o <strong>restaurar</strong> desde un .zip de tu equipo. Restaurar sustituye los datos actuales por los del respaldo: úsalo con cuidado.</li>
</ul>
<h4>Idioma</h4>
<p>Cambia entre Español e English para la interfaz.</p>
HTML],

['id' => 'programa', 'titulo' => 'Programa de obra', 'icono' => 'fa-list-check', 'roles' => $todos, 'herr' => 'programa', 'cuerpo' => <<<'HTML'
<h4>Actividades en riesgo</h4>
<p>Junto al nombre de una actividad pendiente que <strong>inicia en los próximos 30 días</strong> (o ya debió iniciar) puede aparecer la marca <strong>⚠ En riesgo</strong>. Significa que alguno de estos puntos está sin resolver: un <em>material vinculado sin submittal aprobado</em> (ni en un submittal aprobado ni con status A/AN en el MSR), un <em>pendiente grave del punch</em> (severidad alta o crítica, abierto) o un <em>permiso de trabajo que falta</em>. Pasa el cursor para ver el motivo y pulsa la marca para ir a donde se resuelve. Las actividades marcadas «sin material» no se evalúan por material. Con el filtro <em>Riesgo → Solo en riesgo</em> ves únicamente esas actividades. También aparece en el Lookahead y en el Last Planner.</p>
<p>Es el corazón del sistema: el programa de obra organizado en <strong>partidas</strong> (capítulos o frentes, con su código WBS) y <strong>actividades</strong> dentro de cada partida. Arriba ves la ficha del proyecto, el <strong>avance ponderado</strong>, los indicadores de actividades, riesgos, restricciones y días restantes; debajo, una barra de búsqueda y filtros, la tabla <em>Desglose WBS</em> y el <em>Cronograma semanal</em>. La vista <strong>Tabla · Gantt · Ambos</strong> permite ocultar una de las dos partes.</p>
[[fig:programa]]
<h4>Tipo de obra y base de partidas</h4>
<p>En <em>Planeación → Tipo de obra</em> puedes elegir el tipo de obra del proyecto. Además de dar contexto a las herramientas de IA, el sistema ofrece una <strong>base de partidas y actividades</strong> para arrancar más rápido. Las plantillas de construcción incluyen: <strong>vivienda unifamiliar</strong>, <strong>edificio multifamiliar o comercial</strong>, <strong>nave industrial</strong>, <strong>remodelación y adecuación</strong>, <strong>urbanización y obra civil</strong> y la <strong>edificación</strong> general. La base solo se crea si el proyecto todavía no tiene partidas; después puedes renombrar, mover o eliminar lo que necesites.</p>
<h4>Crear una partida</h4>
<ol>
<li>Pulsa <strong>+ Nueva Partida</strong> (se abre en una ventana, sin salir del programa).</li>
<li>Escribe el <strong>código WBS*</strong> (por ejemplo 4.0) y el <strong>nombre*</strong>. Opcionalmente descripción, un color de fondo (se usa en el Gantt) y el orden.</li>
</ol>
<h4>Crear una actividad</h4>
<p>La actividad se puede capturar de dos formas. La <strong>ventana de actividad</strong> (la que se abre desde el Programa o el Calendario) tiene seis pestañas: <strong>General</strong>, <strong>Materiales</strong>, <strong>Conceptos</strong>, <strong>Restricciones</strong>, <strong>Subactividades</strong> y <strong>Normativa</strong>; al guardar vuelve a la página desde donde la abriste. La <strong>ficha completa</strong> sigue disponible como respaldo y agrupa todo en un índice lateral: <strong>Edición</strong> (Identificación, Programación y avance), <strong>Recursos</strong> (Materiales, Conceptos), <strong>Control</strong> (Restricciones de obra, Subactividades) y <strong>Documentos</strong> (Normativa). Arriba, el resumen muestra el avance, las fechas, la duración y las restricciones activas. En el celular, las pestañas se desplazan en una fila.</p>
<ol>
<li>Pulsa <strong>+ Nueva Actividad</strong> (o el botón <em>+</em> de la fila de una partida, que ya elige esa partida). Completa lo esencial en <strong>General</strong> y <strong>Materiales</strong>; después cambia a <strong>Conceptos</strong>, <strong>Restricciones</strong> o <strong>Subactividades</strong> dentro de la misma ventana. El botón <strong>Ventana completa</strong> maximiza el diálogo sin abrir otra pestaña. Si creas desde la ficha completa, al guardar te quedas en ella para seguir capturando.</li>
<li>Completa: <strong>partida*</strong>, <strong>código*</strong>, <strong>nombre*</strong>, descripción, <strong>fecha de inicio*</strong>, <strong>duración en días hábiles*</strong> y <strong>progreso (%)*</strong>; la prioridad y el orden están en la misma tarjeta.</li>
<li>La <strong>fecha de fin se calcula sola</strong> usando el calendario del proyecto: salta los días no laborables y los festivos. El campo «Fin calculado» es solo de lectura.</li>
<li>Marca <strong>Es un hito</strong> si es un punto de control: dura 0 días y empieza y termina el mismo día.</li>
<li>En <strong>Opciones avanzadas</strong> están el <strong>límite de fechas</strong> (no iniciar antes de, no terminar después de…), el orden y el icono. El límite de fechas no es una restricción de obra: solo acota cuándo puede ejecutarse la actividad. Las restricciones de obra (RFI, material, permiso, etc.) están en <strong>Control → Restricciones de obra</strong>.</li>
<li><strong>Icono de la actividad</strong> (opcional): sube una imagen pequeña o pulsa <strong>Elegir de materiales</strong> para usar la foto de un material del catálogo. Se muestra en forma circular sobre la barra de la actividad en la <a href="#lineatiempo">Línea de tiempo activa</a> (con la casilla «Icono de actividad») y en el programa si activas la columna <strong>Icono</strong> en <em>Diseñar programa</em>. La foto del material se copia como icono propio de la actividad (si después cambias o eliminas ese material, el icono se conserva). Al editar puedes reemplazarla o quitarla.</li>
<li>En <em>Materiales</em> puedes indicar qué materiales del catálogo necesita la actividad, o marcar <strong>Actividad sin material</strong> si no requiere (así deja de aparecer en las Acciones rápidas). Los materiales se guardan con <strong>Guardar cambios</strong>.</li>
<li>En las pestañas <strong>Conceptos</strong>, <strong>Restricciones</strong> y <strong>Subactividades</strong> ligas cantidades del catálogo, registras bloqueos y divides la actividad en partes con avance propio, sin salir de la ventana. Si necesitas crear un concepto nuevo, usa <strong>«¿No está en el catálogo? Crear concepto»</strong> dentro de la misma pestaña. Si hay subactividades, el progreso y las fechas de la actividad se calculan de ellas.</li>
</ol>
<h4>Cosas que el sistema hace por ti</h4>
<ul>
<li><strong>Estatus automático:</strong> 0 % = No iniciada, 100 % = Completada, cualquier valor intermedio = En proceso.</li>
<li><strong>Fechas de la partida:</strong> se recalculan solas con las de sus actividades cada vez que creas, editas o eliminas una.</li>
</ul>
<h4>Agregar y reordenar actividades</h4>
<ul>
<li><strong>Alta rápida:</strong> al final de cada partida hay una fila para escribir solo el nombre y pulsar Enter. El código sigue al de la partida (2.1, 2.2…) y, si no pones fecha, empieza el día hábil siguiente a la última actividad.</li>
<li><strong>Subir y bajar:</strong> las flechas de cada actividad la mueven dentro de su partida y la partida <strong>renumera</strong> sus actividades automáticamente. El cambio queda en el historial de «Ordenar y renumerar» y se puede deshacer.</li>
<li><strong>Duración en el Programa:</strong> en la columna <em>Duración</em> puedes escribir los días hábiles directamente. Al cambiarla, la fecha de fin se recalcula con el calendario y se actualizan la partida y el Gantt. En hitos y actividades con subactividades queda bloqueada; usa la ficha o las subactividades.</li>
<li><strong>Prioridad en el Programa:</strong> en escritorio, la insignia de <em>Prioridad</em> es un selector: elige Baja, Media, Alta o Crítica y se guarda al instante, sin abrir la modal. Funciona en actividades y subactividades; en tablet y móvil la prioridad se cambia desde la ficha.</li>
<li><strong>Eliminar una partida</strong> elimina también todas sus actividades (con sus restricciones, dependencias y materiales vinculados).</li>
</ul>
<h4>Cambiar las fechas rápidamente</h4>
<p>En el celular, el icono de <em>Cambiar fechas</em> de una actividad abre una ventana con las fechas de inicio y fin, la duración en días hábiles y atajos <em>Hoy</em>, <em>+1 día</em> y <em>+1 semana</em>. En escritorio puedes editar las fechas directamente en la tabla; si mueves el inicio, el fin se corre con la misma duración.</p>
<p><strong>No pierdes el lugar:</strong> al cambiar una fecha, la duración o el avance, el Programa vuelve a la misma vista, conserva la búsqueda y los filtros, restaura el desplazamiento de la tabla y del Gantt y deja el cursor en el campo que estabas editando. Debajo de los filtros aparece la barra <strong>Estás en</strong> con la partida, el código y el nombre de la actividad, el cambio realizado y los botones <em>Ver fila</em>, <em>Abrir</em> y <em>Cerrar</em>. Si el cambio hizo que la actividad ya no cumpla los filtros, la barra lo avisa y ofrece <strong>Mostrar</strong> para limpiar los filtros y llevarte a su fila. Lo mismo ocurre al guardar en la ventana rápida o en la ficha completa: al volver se conservan los filtros, la vista y la posición.</p>
<h4>Copiar y pegar fechas</h4>
<p>Haz clic sobre cualquier fecha visible (en el programa, en tablas, en el Vplan o en el Gantt) y pulsa <strong>Ctrl + C</strong>; se copia el día completo como <span class="mono">AAAA-MM-DD</span>, aunque solo hayas seleccionado una parte del texto. Después entra al campo de fecha de destino y pulsa <strong>Ctrl + V</strong>. Acepta fechas escritas como <span class="mono">AAAA-MM-DD</span>, <span class="mono">DD/MM/AAAA</span>, <span class="mono">20 oct 2026</span> o <span class="mono">20 de octubre de 2026</span>. Al pegar en una fecha editable se guarda igual que si la escribieras; el campo se marca en verde un instante para confirmar.</p>
<h4>Restricciones</h4>
<p>Una <strong>restricción</strong> es algo que impide o pone en riesgo una actividad (un RFI, un material pendiente, un permiso…).</p>
<ol>
<li>Desde una actividad pulsa el triángulo de <em>Agregar restricción</em> (o entra a la actividad completa).</li>
<li>Elige el <strong>tipo*</strong>, un código opcional (ej. RFI-04), la fecha y una <strong>descripción*</strong>.</li>
<li>Cuando se resuelva, pulsa <strong>Resolver</strong>. Las restricciones activas aparecen en el Gantt, en el Lookahead (columna de limitaciones), en Vplan y en las Acciones rápidas.</li>
</ol>
<h4>Subactividades</h4>
<p>Una actividad se puede dividir en <strong>subactividades</strong> con su propio nombre, fechas y avance (0–100 %). Se agregan, editan y eliminan desde la actividad completa o desde su ficha en el Programa.</p>
<ul>
<li>Mientras la actividad tenga subactividades, su <strong>Progreso (%)</strong> es el <strong>promedio</strong> de ellas y el campo queda bloqueado; en la tabla del programa se muestra con un candado.</li>
<li>Si eliminas la última subactividad, se conserva el último promedio como avance manual de la actividad.</li>
<li>Con el check <strong>«Mostrar subactividades»</strong> del programa (y el ajuste por defecto en Ajustes → General) aparecen como filas indentadas bajo su actividad. Se editan sus fechas y su avance en línea, o todos sus campos en su ficha.</li>
<li>La actividad es el resumen: su inicio es el mínimo de las subactividades y su fin el máximo. Al mover el inicio de la actividad se desplazan todas sus hijas; el fin y la duración de la actividad no se escriben a mano mientras tenga subactividades.</li>
</ul>
<p>Con el botón <strong>Generar tabla en SheetFlow</strong> se crea una tabla vinculada con una fila por subactividad: las columnas base <em>Nombre, Inicio, Fin y Avance (%)</em> y los campos nuevos (descripción, prioridad, responsable, recuperación, libres, fechas reales, duración restante, restricción, PTA, hito y fecha fija). La tabla se abre en <a href="#sheetflow">SheetFlow</a> y se edita en los dos sentidos: lo que cambies en la tabla se guarda en la subactividad (y en el avance de la actividad) y lo que cambies en la actividad se refleja en la tabla. Las columnas adicionales que agregues se quedan solo en SheetFlow y en Vplan. Si eliminas un renglón de la tabla, se elimina su subactividad (el editor lo pide confirmar). <strong>Desvincular</strong> conserva la tabla como una tabla normal y no borra las subactividades.</p>
<h4>Buscar, filtrar y cambiar de vista</h4>
<p>La barra superior busca por <strong>código, nombre de actividad o responsable</strong> y filtra con un clic por <strong>estatus</strong> o desde <strong>Filtros</strong> por partida, prioridad, restricción, riesgo y campos personalizados. Los filtros activos aparecen como chips que se pueden quitar uno a uno. <strong>Tabla · Gantt · Ambos</strong> cambia la vista, y «Mostrar subactividades» y «Contraer» controlan el detalle de la tabla.</p>
<h4>Importar desde otro programa</h4>
<ol>
<li>Pulsa <strong>Importar XML / POD</strong>.</li>
<li>Sube un archivo <strong>.xml</strong> (MS Project, formato MSPDI) o un <strong>.pod</strong> exportado en XML.</li>
<li>Pulsa <strong>Analizar archivo</strong>: verás una <em>vista previa</em> con código, nombre, inicio y avance, y los avisos que encontró.</li>
<li>Si es lo que esperabas, <strong>Confirmar importación</strong>; si no, <em>Cancelar</em>.</li>
</ol>
<p class="manual-nota">Solo se importan nombres, fechas, avance, hitos, prioridad, notas y niveles. <strong>No</strong> se traen predecesoras, recursos ni calendarios.</p>
<h4>Importar desde Primavera P6</h4>
<ol>
<li>Pulsa <strong>Importar P6</strong> (o entra a <em>Programa → Importar → Primavera P6</em>).</li>
<li>Sube el <strong>XML de P6</strong> o el <strong>XER</strong> y elige si las fechas se recalculan con el calendario del proyecto o se conservan, y qué hacer si un código ya existe (actualizar, saltar o crear otro).</li>
<li>Revisa la vista previa: partidas (WBS), actividades, dependencias, hitos y avisos.</li>
<li>Confirma. Se importan también las <strong>relaciones</strong> (FS, SS, FF, SF con su espera) y el <strong>% de avance</strong>. Las tareas de resumen WBS se omiten.</li>
</ol>
<h4>Cronograma semanal</h4>
<p>Debajo de la tabla, cada fila tiene su barra distribuida por semana: color según el estatus, relleno según el avance y un punto en las actividades con restricción. La cabecera agrupa los meses y resalta la semana actual; <strong>Hoy</strong> centra el cronograma en esa semana y <strong>Línea de tiempo</strong> abre la versión diaria. Si activaste las <strong>Dependencias de obra</strong> en modo Informativo o Automático, el interruptor <em>Dependencias</em> muestra u oculta las flechas (rojas en la ruta crítica, naranjas con conflicto). En el celular el cronograma se desplaza en horizontal y las barras se pueden tocar para editar la actividad.</p>
<h4>Fechas reales, calendarios y restricciones</h4>
<p>En <strong>Editar actividad</strong> puedes capturar el <strong>inicio real</strong>, el <strong>fin real</strong> y la <strong>duración restante</strong>. Si la actividad tiene parte diario, el sistema sugiere la primera y la última fecha trabajada. Con eso el Programa calcula el <strong>fin proyectado</strong> y muestra <em>Tarde</em> si se pasa de la fecha planeada.</p>
<p>El <strong>calendario</strong> de la actividad puede ser el general del proyecto o uno propio (por cuadrilla o subcontratista), con su jornada y sus días no laborables. Se crean en <em>Ajustes → Calendarios por cuadrilla o subcontratista</em>.</p>
<p>Las <strong>restricciones de fecha</strong> son tres: <em>no antes de</em>, <em>no después de</em> y <em>debe terminar antes de</em>, con su motivo. Si se incumplen, la actividad muestra un aviso y Salud la cuenta.</p>
<h4>Monitoreo automático de actividades vencidas</h4>
<p>En la <strong>tabla del Programa</strong>, en la columna <strong>Monitoreo</strong> (a la izquierda del WBS, junto a la casilla de selección), cada actividad tiene un interruptor que viene <strong>apagado</strong> y se activa o desactiva con un clic sin salir de la tabla. Si lo activas y la fecha de inicio ya pasó sin que la actividad haya empezado, el sistema la mueve al <strong>primer día hábil desde hoy</strong> según su calendario, conservando su duración. También la recorre si su predecesora se mueve y la dependencia lo exige, aunque la actividad no esté vencida. Se repite cada día mientras siga sin iniciar. No se mueven las actividades con avance, inicio real, estado en proceso o completadas, las de fecha fija ni las que superarían un límite de fechas. Las filas de subactividad muestran «—» porque heredan el interruptor de su actividad.</p>
<ul>
<li><strong>Con subactividades:</strong> el interruptor de la actividad también aplica a sus hijas. Las que siguen sin iniciar y ya vencieron se recorren; las que ya empezaron se quedan y la actividad recalcula su envolvente.</li>
<li><strong>Dependencias:</strong> si una sucesora tiene <strong>Monitoreo activo</strong>, sigue a su predecesora cuando esta se mueve aunque el proyecto esté en modo Informativo o Apagado; solo se desplazan nodos monitoreados, sin iniciar y sin fecha fija. En modo <strong>Automático</strong> se propagan todas las sucesoras, tengan o no monitoreo. Si una sucesora ya empezó o tiene fecha fija, conserva su fecha y aparece como aviso.</li>
<li><strong>Aviso y deshacer:</strong> en Programa, Línea de tiempo y Dependencias se muestra un aviso con las fechas anteriores y nuevas y el motivo. Desde ahí puedes <strong>Deshacer</strong> los últimos cambios del monitoreo; si una fecha se cambió después, no se pisa y se indica.</li>
</ul>
<p>La comprobación corre automáticamente una vez al día por proyecto (<code>bin/recorrido_programado.php</code> si hay cron, o en la primera visita del día) y también al guardar una actividad con el interruptor activado. La tarjeta <strong>Con monitoreo</strong> de la cabecera cuenta las actividades que tienen el interruptor activo y, al pulsarla, filtra el Programa para mostrar solo esas actividades.</p>
<h4>Cerrar una partida</h4>
<p>El botón del candado en cada partida la marca como <strong>cerrada</strong>. Si tiene pendientes de severidad <strong>alta o crítica</strong> en el Punch list, el cierre se bloquea: primero hay que resolverlos. El <strong>administrador o el dueño</strong> pueden cerrarla con una <strong>excepción firmada</strong> (motivo obligatorio). Desde la misma fila se puede <strong>reabrir</strong>.</p>
HTML],

['id' => 'dependencias', 'titulo' => 'Dependencias de obra', 'icono' => 'fa-diagram-project', 'roles' => $todos, 'herr' => 'dependencias', 'cuerpo' => <<<'HTML'
<p>Aquí defines <strong>qué actividad o subactividad debe terminar (o empezar) antes de que otra pueda empezar (o terminar)</strong>. Con eso el sistema calcula la <em>ruta crítica</em>, las holguras y los conflictos, y los dibuja en un diagrama de barras.</p>
<p class="manual-nota">Las subactividades aparecen como nodos hijos indentados bajo su actividad. Se pueden enlazar entre sí o con actividades; una subactividad no puede depender de su propia actividad padre. Si una relación empuja a una actividad con hijas, se desplazan todas sus hijas.</p>
<h4>1. Elige el modo</h4>
<ul>
<li><strong>Apagado:</strong> las fechas se escriben a mano, como siempre. Las relaciones se guardan pero no se calcula nada.</li>
<li><strong>Informativo:</strong> calcula la ruta crítica y las holguras y las dibuja. <em>Nunca mueve fechas.</em></li>
<li><strong>Automático:</strong> si una actividad se atrasa, sus sucesoras se recorren solas con tu calendario (solo cuando la relación se incumple; para actividades en paralelo usa SS o FF). Es el modo de los proyectos nuevos. Siempre con vista previa y con opción de deshacer.</li>
</ul>
<p>Los chips de arriba resumen: relaciones, actividades en ruta crítica, con conflicto, fin actual y fin calculado.</p>
<h4>2. Crea relaciones</h4>
<p>Hay dos maneras:</p>
<ul>
<li><strong>Botón Enlazar:</strong> pulsa <em>Enlazar</em>, haz clic en la actividad <strong>predecesora</strong> y luego en la <strong>sucesora</strong>. Esc cancela.</li>
<li><strong>Arrastrando:</strong> pasa el cursor por una barra, aparece un círculo en su extremo; arrástralo hasta otra barra.</li>
</ul>
<p>También puedes agregarlas desde el panel derecho con el selector <em>Agregar</em> en predecesoras o sucesoras.</p>
<h4>3. Tipos de relación y retraso</h4>
<table class="tabla manual-tabla">
<thead><tr><th>Tipo</th><th>Significa</th></tr></thead>
<tbody>
<tr><td><strong>FS</strong> Fin → inicio</td><td>La sucesora empieza cuando termina la predecesora (el caso más común).</td></tr>
<tr><td><strong>SS</strong> Inicio → inicio</td><td>Las dos empiezan juntas.</td></tr>
<tr><td><strong>FF</strong> Fin → fin</td><td>Las dos terminan juntas.</td></tr>
<tr><td><strong>SF</strong> Inicio → fin</td><td>La sucesora termina cuando empieza la predecesora.</td></tr>
</tbody>
</table>
<p>El <strong>retraso</strong> son días hábiles de espera (un número negativo es un adelanto). Se cambia en el panel derecho.</p>
<h4>4. El panel de la actividad</h4>
<p>Haz clic en una barra para ver sus datos, su holgura y sus relaciones. Ahí cambias tipo y retraso, quitas una relación con la ✕ o marcas <strong>📌 Fecha fija</strong>: una actividad con fecha fija no se mueve en modo automático; solo se avisa si choca con sus predecesoras.</p>
<p>Desde el mismo panel puedes corregir el <strong>inicio y fin</strong> de la actividad y pulsar <em>Guardar fechas</em>, o <strong>arrastrar la barra</strong> horizontalmente en el diagrama: el movimiento se ajusta al día hábil y, en modo Automático, también se recorren las actividades conectadas que lo necesiten. En una actividad con subactividades, al mover el inicio se desplazan sus hijas.</p>
<h4>5. Leer el diagrama</h4>
<ul>
<li><strong>Rojo:</strong> ruta crítica. <strong>Borde punteado:</strong> la fecha calculada. Las fechas que ya acomodaste en el proyecto se respetan: si una relación necesita traslape o el mismo día, el sistema la ajusta sola sin marcarla como error.</li>
<li>La línea naranja vertical es <em>hoy</em>.</li>
<li>Cada flecha lleva su <strong>tipo y retraso</strong> (<code>FS</code>, <code>SS+2</code>, <code>FF</code>…). Al seleccionar una actividad se resalta toda su cadena conectada. El botón <strong>Lista de relaciones</strong> muestra lo mismo en tabla: predecesora → sucesora, tipo y estado.</li>
<li>Si hay un <strong>ciclo</strong> (A depende de B y B de A) se avisa con las actividades involucradas; quita una relación para poder calcular.</li>
</ul>
<h4>6. Moverte por el diagrama</h4>
<ul>
<li><strong>Zoom:</strong> botones lupa − y +, el botón <em>Ajustar</em> (encaja todo el programa) o <strong>Ctrl + rueda del mouse</strong>.</li>
<li><strong>Desplazarte:</strong> rueda del mouse (vertical), o mantén presionada la <strong>rueda (botón central)</strong> y arrastra para moverte en horizontal y vertical a la vez.</li>
<li><strong>Filtros:</strong> por partida, <em>Solo actividades con relaciones</em> y un buscador de actividades.</li>
</ul>
<h4>7. Reprogramar (modo automático)</h4>
<ol>
<li>Si hay actividades que deben moverse, aparece el botón <strong>Revisar y reprogramar</strong>.</li>
<li>Verás una tabla con cada actividad, su inicio y fin actuales y los nuevos, y cuántos días se mueve.</li>
<li><strong>Aplicar</strong> las reprograma; las de fecha fija no se tocan. <strong>Deshacer la última reprogramación</strong> las regresa a como estaban.</li>
</ol>
HTML],

['id' => 'lineatiempo', 'titulo' => 'Línea de tiempo activa', 'icono' => 'fa-chart-gantt', 'roles' => $todos, 'herr' => 'lineatiempo', 'cuerpo' => <<<'HTML'
<p>Es el <strong>Gantt diario de todos los meses del proyecto, hecho para mover fechas con el mouse</strong>. A diferencia del Gantt del Programa (que es de solo lectura y por semanas), aquí ves los días y <em>arrastras las barras</em> para reprogramar; los cambios se guardan al instante, sin recargar.</p>
<h4>1. Qué muestra</h4>
<ul>
<li><strong>Todos los meses del proyecto y de sus actividades</strong> en una sola barra de tiempo: la banda superior trae el nombre de cada mes. El eje sigue las fechas del proyecto, aunque en esos meses no haya actividades visibles, y también incluye las actividades que queden antes o después de esas fechas; al abrir, la vista se coloca en <em>hoy</em> o, si hoy cae fuera del proyecto, en su borde más cercano. Las actividades que empezaron antes o terminan después de lo que se ve se recortan al borde con una flechita ◀ ▶ que indica que continúan.</li>
<li>Las actividades se agrupan por <strong>partida, con el color de la partida</strong> en cada barra; en el centro de cada barra está el <strong>número de la actividad y, entre paréntesis, los días que dura</strong> (por ejemplo <code>1.4 (5 d)</code>).</li>
<li>Por defecto se ven las <strong>no iniciadas y en proceso</strong> (lo que se está ejecutando). En <em>Estado</em> puedes ver todas o solo las completadas.</li>
<li>Con <em>Solo con restricción</em> te quedas únicamente con las actividades (y partidas) que tienen una restricción activa; la marca⚠ queda <strong>fuera de la barra, a la derecha y en rojo</strong> y <strong>al acercar el puntero se abre una ventana flotante</strong> (con retardo, igual que las burbujas de ayuda de arriba) con el detalle de cada restricción y un botón <strong>Resolver</strong> que la marca como resuelta sin recargar.</li>
<li>Cada barra lleva, <strong>fuera de ella y a la derecha</strong> (justo antes de la restricción), el estado en un circulito <strong>relleno con la marca en blanco</strong>: <strong style="color:var(--text-muted)">gris con ✕</strong> si está <em>no iniciada</em>, <strong style="color:var(--warning-ink)">ámbar con reloj</strong> si está <em>en proceso</em> y <strong style="color:var(--success-ink)">verde con paloma</strong> si está <em>completada</em> (los tres están explicados en la leyenda de arriba). El color exacto puede cambiar con la paleta del proyecto en Ajustes → Colores de avance.</li>
<li>Con la casilla <strong>Icono de actividad</strong> cada actividad muestra, en forma <strong>circular y sobre su barra</strong>, la imagen que se le cargó al crearla o editarla (el disco mide 48 px y las filas se hacen más altas para no tapar la barra).</li>
<li>Con el check <strong>«Mostrar subactividades»</strong> aparecen como barras hijas indentadas bajo su actividad; se arrastran y redimensionan igual. Al mover una hija se recalcula el envolvente del padre y al mover el padre se desplazan todas.</li>
<li>Los <strong>días no hábiles</strong> (según la jornada del proyecto y sus festivos) aparecen sombreados y la línea naranja es <em>hoy</em>.</li>
</ul>
<h4>2. Cómo se mueven las fechas</h4>
<ul>
<li><strong>Arrastra el cuerpo de la barra</strong> para cambiar inicio y fin juntos (la actividad conserva su largo).</li>
<li><strong>Arrastra la flecha ◀ del extremo izquierdo</strong> para cambiar solo el inicio, o <strong>la flecha ▶ del extremo derecho</strong> para cambiar solo el fin. Mientras arrastras ves las fechas en una etiqueta junto al cursor.</li>
<li>Al soltar, la fecha se <strong>ajusta al día hábil más cercano</strong> y se guarda sola. Si el movimiento no se puede guardar, la barra regresa a su lugar y se avisa.</li>
<li>Un <strong>hito</strong> (◆) no tiene duración: solo se mueve completo.</li>
</ul>
<p class="manual-nota">Las fechas se guardan con las mismas reglas del Programa: la duración se recalcula en días hábiles con el calendario del proyecto, se actualizan las fechas de la partida y, si las <a href="#dependencias">Dependencias de obra</a> están en modo automático, las actividades sucesoras se recorren solas (lo avisa un mensaje).</p>
<h4>3. Cómo moverte en el tiempo</h4>
<ul>
<li><strong>La rueda del ratón sobre el diagrama</strong> amplía o reduce los días visibles (se ancla en el día donde está el cursor; en el celular usa dos dedos).</li>
<li><strong>Con la rueda presionada (botón central) puedes arrastrar el diagrama</strong> a los lados o hacia arriba y abajo, para ver otros meses u otras actividades sin cambiar el zoom.</li>
<li>Los botones <strong>‹</strong> y <strong>›</strong> saltan al mes anterior o siguiente, y <strong>Hoy</strong> regresa a la fecha de hoy: todo en la misma ventana y sin recargar.</li>
<li>Los filtros quedan en la dirección de la página: puedes recargar, marcar la página como favorita o compartirla con la misma partida.</li>
<li>El cliente y los visitantes ven la línea de tiempo <strong>en solo lectura</strong>.</li>
</ul>
<h4>4. Exportar la vista</h4>
<p>Con <strong>Exportar</strong> (arriba, junto al botón <em>Programa</em>) descargas <strong>exactamente lo que estás viendo, con los filtros elegidos</strong> (partida, estado, «solo con restricción» e icono de actividad):</p>
<ul>
<li><strong>PDF (una sola hoja):</strong> el papel mide el tamaño que haga falta para caber todo en una hoja (el ancho según los días del rango y el alto según las actividades), así que nunca sale partido en varias páginas.</li>
<li><strong>LibreOffice Calc (.ods):</strong> la misma línea de tiempo como tabla editable: a la izquierda el código, la actividad, el estado, el % de avance, fechas, duración y restricción; a la derecha, una columna por día con la barra de cada actividad (parte completada en color aclarado) y los días no hábiles sombreados.</li>
</ul>
<p class="manual-nota">Los dos formatos se generan al instante con los datos actuales del programa: si moviste fechas o cambiaste avances, vuelve a exportar y tendrás lo último. El nombre del archivo sigue la <a href="#exportar">nomenclatura de exportación</a> que hayas configurado. Lo mismo puedes hacer desde <em>Exportar</em> (Centro de Exportación), donde además combinas los estados por casillas (no iniciadas, en proceso, completadas) y puedes marcar <strong>varios meses</strong> a la vez: cada mes sale como archivo propio dentro de un ZIP.</p>
<h4>5. Historial de cambios</h4>
<p>Con <strong>Grabar historial</strong> (arriba, junto a <em>Exportar</em>) el proyecto guarda una <strong>captura inicial</strong> de todas sus actividades y subactividades (fechas, duración, avance, estado, partida y restricciones) y registra cada movimiento de barras que hagas desde esta pantalla. El interruptor es <strong>por proyecto</strong>: si lo activa alguien con permiso de edición, sigue activo para todos hasta que se pause, y el historial se conserva aunque se pause o se reactive.</p>
<ul>
<li>Al soltar una barra movida o redimensionada con la grabación activa se abre una <strong>ventana de motivo</strong>: <em>Ajuste propio del programador</em>, <em>Solicitud del cliente</em>, <em>Restricción o cambio de alcance</em>, <em>Reprogramación por fecha vencida (atraso)</em> u <em>Otro motivo</em> (con texto obligatorio). Todas admiten una nota opcional.</li>
<li>Si cierras la ventana (X, Esc) o eliges <strong>Guardar sin motivo</strong>, el movimiento se guarda igual y queda en el historial como «Sin motivo».</li>
<li>Un solo motivo cubre todo el gesto: las subactividades, el padre y las sucesoras que se muevan por dependencias automáticas o recorrido se registran como <strong>afectados</strong> del mismo cambio.</li>
<li>El botón <strong>Historial</strong> abre un panel lateral con el resumen por motivo y la lista de cambios (fecha, usuario, actividad, antes → después, efecto, motivo, nota y afectados). Se puede filtrar por motivo, usuario, rango de fechas y texto de la actividad; todo es de solo lectura.</li>
<li>En <strong>Exportar</strong> elige <em>Historial de cambios (PDF)</em> para descargar el reporte desde la Línea de tiempo, o usa la tarjeta <strong>Historial de la Línea de tiempo</strong> del Centro de Exportación (permite elegir la captura y filtrar por motivo, usuario y fechas). El PDF incluye resumen por motivo, actividades más movidas, usuarios, comparación de la captura contra las fechas actuales, cronología y anexo de impacto en cascada.</li>
</ul>
<p class="manual-nota">Los movimientos hechos desde el Programa, Dependencias o la ficha de actividad no piden motivo ni se registran en este historial; Dependencias sigue funcionando igual que antes. Si falta aplicar la migración del historial, el interruptor y el botón Historial no aparecen y la Línea de tiempo trabaja como siempre.</p>
HTML],

['id' => 'planificador', 'titulo' => 'Planificador', 'icono' => 'fa-diagram-next', 'roles' => $todos, 'herr' => 'planificador', 'cuerpo' => <<<'HTML'
<p>Está en la segunda pestaña de <strong>Lookahead</strong> (<em>Planeación › Lookahead › Planificador</em>). Te ayuda a decidir <strong>qué hacer según el material disponible</strong>. Cruza las actividades pendientes del programa con los materiales que les asignaste en el catálogo.</p>
<ul>
<li><strong>Ventana:</strong> elige el periodo que quieres revisar.</li>
<li><strong>Filtros:</strong> por partida y <em>Solo actividades con materiales vinculados</em>.</li>
<li>El apartado <strong>«Tengo estos materiales comprados: ¿qué puedo adelantar?»</strong> lista las actividades que ya podrían ejecutarse porque su material está comprado. Si no aparece nada, es porque ningún material comprado está vinculado todavía a actividades pendientes.</li>
</ul>
<p class="manual-nota">Para que funcione, vincula materiales a las actividades (en la actividad, sección <em>Materiales</em>) y registra las fechas de compra y entrega en el <a href="#materiales">Catálogo de materiales</a>.</p>
HTML],

['id' => 'lookahead', 'titulo' => 'Lookahead', 'icono' => 'fa-binoculars', 'roles' => $todos, 'herr' => 'lookahead', 'cuerpo' => <<<'HTML'
<p>El <strong>Lookahead</strong> es la mirada a las próximas semanas (por defecto la actual y las cuatro siguientes): qué actividades tocan, en qué días y qué limitaciones tienen.</p>
<ul>
<li>Con las flechas <strong>◀ ▶</strong> cambias de semana y con <strong>Hoy</strong> regresas a la actual.</li>
<li>El check <strong>«Mostrar subactividades»</strong> agrega sus filas indentadas al Lookahead.</li>
<li>La tabla lista cada actividad con su <strong>ID (EDT)</strong>, nombre, semana y <strong>% completo</strong>, y marca con <strong>X</strong> los días en que se trabaja.</li>
<li>Con <strong>−</strong> y <strong>+</strong> (junto al selector de mes) quitas o agregas semanas visibles, de 1 a 8 después de la actual. Esos botones no salen en el PDF.</li>
<li>En <strong>Ajustes</strong> cambias el nombre de la herramienta, el de la columna PTA, el título del banner (con {semanas}, {proyecto}, {codigo}) y eliges una <strong>plantilla de encabezado</strong> (cajetín con logos hecho en Estampas inteligentes). El administrador también agrega, renombra o quita ahí las <strong>limitaciones</strong>; son las mismas del programa de obra y Last Planner, así que el cambio vale en todos los proyectos. Una limitación con restricciones registradas no se puede quitar hasta resolverlas.</li>
<li>Con el check <strong>«Mostrar subactividades»</strong> cada actividad muestra sus hijas como filas indentadas, con su PTA y sus limitaciones propias.</li>
<li>La columna <strong>PTA</strong> (o el nombre que le pongas) es un botón: haz clic para alternar entre <strong>OK</strong> y <strong>!</strong> y así marcar el estado de esa actividad o subactividad.</li>
<li>El bloque <strong>Limitaciones</strong> muestra las restricciones activas de cada actividad, una columna por tipo de restricción; las celdas con punto son clicables y llevan a la lista filtrada. Junto al nombre de la actividad, el botón <strong>⚠</strong> abre la ficha para <strong>crear o ver restricciones</strong> sin salir del Lookahead.</li>
</ul>
<p>Los datos salen del programa de obra: si cambias fechas o avances, el Lookahead se ajusta solo. Para imprimirlo o editarlo usa <em>Exportar</em> → <strong>Lookahead</strong> (PDF tabloide, o .xlsx / .ods editable).</p>
HTML],

['id' => 'restricciones', 'titulo' => 'Restricciones', 'icono' => 'fa-ban', 'roles' => $todos, 'herr' => 'restricciones', 'cuerpo' => <<<'HTML'
<p><strong>Restricciones</strong> (sección Planeación) reúne todas las restricciones de obra del proyecto: las que impiden o ponen en riesgo una actividad. Se crean desde el Programa de obra, desde la ficha de la actividad o subactividad, y desde el botón <strong>⚠</strong> de cada fila del Lookahead.</p>
<ul>
<li><strong>Tablero:</strong> resume activas, vencidas, próximas, resueltas y eliminadas, con el conteo por tipo y por responsable y los recordatorios de hoy o vencidos.</li>
<li><strong>Lista:</strong> filtra por texto, tipo, estado y responsable. Cada fila abre su ficha con la descripción, datos del tipo, anexos, clima, recordatorios y acciones para editar, resolver o eliminar.</li>
<li><strong>Historial:</strong> conserva las resueltas y las eliminadas. Al eliminar una restricción se quitan sus avisos y anexos propios, pero el registro histórico con su línea de tiempo queda guardado.</li>
<li><strong>Reporte:</strong> calcula el tiempo transcurrido en resolver cada restricción, los días de atraso contra la fecha límite, quién fue el responsable y quién la resolvió o eliminó, y el desfase de la fecha de término de cada actividad contra la línea base original (y el desfase general del programa). Se puede elegir la línea base de referencia y exportar el reporte ejecutivo en PDF tabloide con gráficos e indicadores.</li>
<li><strong>Exportar PDF:</strong> descarga la lista, el historial o el reporte filtrado como un reporte ejecutivo en PDF tabloide horizontal, con resumen de tiempos, atrasos, responsables, gráficos e impacto por actividad.</li>
</ul>
<h4>Tipos y campos especiales</h4>
<p>Cada tipo pide lo que necesita: <strong>Clima</strong> solicita la ubicación (detección automática del navegador, ubicación del proyecto o captura manual) y guarda el clima de las 24 horas previas, actualizándolo cada día mientras la restricción siga activa; <strong>Contrato</strong> pide número de contrato (o elegirlo de Contratos), motivo, si depende del usuario o del cliente y fecha de recordatorio; <strong>Ingeniería</strong> pide fecha de aviso y documentos de referencia; <strong>RFI</strong> pide fechas de emisión y respuesta esperada y documento (o vincular un RFI registrado); <strong>Material</strong> elige del catálogo mostrando su estado y marca un icono de restricción en Dependencias de materiales; <strong>Equipo</strong> elige del equipo registrado o permite darlo de alta en una ventana contextual; <strong>Mano de obra</strong> pide la fecha esperada de respuesta; <strong>Acceso</strong> pide de quién depende y recordatorio; <strong>Otro</strong> y los tipos nuevos funcionan como restricción general con recordatorios.</p>
<p>Los tipos se administran en Lookahead → Ajustes → Limitaciones (solo administrador). Los tipos especiales conservan su formulario aunque se renombren; los nuevos usan el formulario general.</p>
<h4>Recordatorios, campana y Telegram</h4>
<p>Las fechas de recordatorio se muestran en la campana de notificaciones y se envían por Telegram a los destinos del proyecto que tengan activado <em>Recordatorio de una restricción</em>. El proceso diario se ejecuta con <code>bin/restricciones_programado.php</code> (o al entrar un administrador si no hay cron). En Telegram, el botón <strong>Posponer 1 día</strong> retrasa el aviso. Al resolver una restricción se cancelan sus recordatorios pendientes; al eliminarla se quitan avisos y anexos, y el mensaje queda en el historial. Los mensajes ya enviados a Telegram no se pueden borrar del chat.</p>
<p>Los anexos aceptan PDF, imágenes y documentos de Office; se descargan con permiso del proyecto y se guardan con el respaldo del proyecto. Si se enlaza un archivo existente de Archivo, el original no se borra al eliminar la restricción.</p>
HTML],

['id' => 'vplan', 'titulo' => 'Vplan (láminas)', 'icono' => 'fa-sheet-plastic', 'roles' => $todos, 'herr' => 'vplan', 'cuerpo' => <<<'HTML'
<p>El Vplan es una <strong>lámina libre</strong>: un plano sobre el que marcas visualmente el avance, acompañado de las tablas del programa (de una o varias partidas), el recovery y otras tablas. Cada elemento es un <strong>bloque</strong> que colocas donde quieras, en la hoja del tamaño que elijas.</p>
<p class="manual-nota">Una lámina se trabaja en <strong>tres modos</strong>, sin salir de la página: <strong>Ver</strong> (zoom, buscar, tareas y notas), <strong>Acomodar</strong> (mover y estirar bloques) y <strong>Dibujar</strong> (el editor de marcas sobre el plano). Cambiar de modo no recarga ni pierde el zoom, y al salir de Acomodar tus cambios se <strong>guardan solos</strong>. Guardar el diseño, insertar una tabla o agregar recovery tampoco recarga la página.</p>
<h4>Vplans y áreas</h4>
<p>Puedes tener <strong>varios Vplan por proyecto</strong> (por ejemplo, uno por disciplina o por fase). Dentro de cada Vplan hay <strong>una lámina por área</strong>, cada una con su plano, tablas, título, simbología y distribución. En el gestor del Vplan usa el <strong>ojo</strong> para mostrar u ocultar láminas (lo oculto no se ve ni se exporta, pero se conserva), las flechas para ordenarlas, el campo <strong>Grupo</strong> para reunirlas por disciplina o nivel, y <strong>Duplicar</strong> para crear otra área con el mismo diseño y tablas (solo subes el plano nuevo). Dentro de una lámina, la lista <strong>Capas</strong> del modo diseño oculta o muestra cada bloque.</p>
<p>Es la primera vez que usas estas herramientas: el botón <strong>Guía rápida</strong> (o <em>abrir con <code>?tour=1</code></em>) recorre la pantalla paso a paso; se muestra sola la primera vez y se puede repetir cuando quieras. En el gestor del Vplan hay dos vistas: <strong>Galería</strong> (tarjetas con miniatura que se reordenan arrastrando) y <strong>Lista</strong> (detallada, con orden y grupos). El orden va por grupos: dentro de cada grupo puedes mover o arrastrar la lámina, pero no se sale de su grupo; al cambiar el grupo, pasa al final del grupo nuevo. Ese mismo orden siguen el navegador de láminas y el PDF.</p>
<h4>Crear una lámina</h4>
<p>Al crearla se abre un <strong>asistente de tres pasos</strong> (qué lleva · tamaño de hoja · datos y plano) y, al terminar, la lámina entra directa a <strong>Acomodar bloques</strong> con la guía encima: ahí colocas el plano y las tablas.</p>
<ol>
<li>En <strong>Vplan</strong> pulsa para crear una lámina. La <strong>partida inicial</strong> es opcional: solo arma el primer bloque de tareas.</li>
<li>Elige el <strong>tamaño de la hoja</strong> con las tarjetas de proporción (tabloide ★ es la más usada, carta, A4, A3, A2, A1, Arch D u otra medida en mm, cm o pulgadas) y su orientación.</li>
<li>Escribe el <strong>título</strong> y el <strong>supervisor</strong>.</li>
<li>Sube el <strong>plano</strong> (imagen) y, si quieres, la <strong>simbología</strong> (imagen con la leyenda). También puedes dejarlo para después y <strong>arrastrar la imagen</strong> hasta el bloque Plano vacío de la lámina.</li>
<li>Si elegiste partida, marca qué actividades muestra. Si no marcas ninguna, muestra toda la partida.</li>
<li>Agrega las columnas de <strong>recovery</strong> que necesites (una o más) en el modo diseño, pestaña «Hoja».</li>
</ol>
<h4>Acomodar: poner cada cosa donde quieras</h4>
<p>En la lámina pulsa <strong>Acomodar</strong>. Cada elemento es un bloque que arrastras para moverlo y redimensionas con las esquinas o los bordes (flechas para afinar, Supr para quitarlo; «Rejilla» alinea a 0.5 %). Las herramientas están en el panel de la derecha, en cuatro pestañas: <strong>Propiedades</strong>, <strong>Capas</strong>, <strong>Insertar</strong> y <strong>Hoja</strong>; con la flecha de la cabecera ocultas el panel para ver más hoja, y con <strong>↶ ↷</strong> deshaces o rehaces (igual que con Ctrl+Z y Ctrl+Y) y con <strong>?</strong> ves todos los atajos. A la izquierda de la lámina, el panel de <strong>láminas</strong> (con miniaturas, agrupadas) te deja cambiar de área con un clic. En tablet o celular el panel se abre como <strong>hoja inferior</strong> al tocar un bloque (con sus pestañas y arrastre para agrandarlo), las asas son más grandes y, al seleccionar, aparece una <strong>barra contextual</strong> con las acciones de siempre: al frente, al fondo, duplicar, ocultar, bloquear y quitar. En escritorio, el <strong>divisor</strong> entre la hoja y el panel se arrastra para dar más espacio a uno u otro (el ancho se recuerda), y al mover o estirar un bloque aparecen <strong>guías inteligentes</strong> rosas cuando queda alineado con otro bloque (bordes o centro); <kbd>Ctrl</kbd> + <kbd>[</kbd> / <kbd>]</kbd> lo envían un paso al fondo o al frente.</p>
<ul>
<li><strong>Título, supervisor, fecha y texto libre:</strong> se escriben a mano (o quedan automáticos), con tamaño de letra, alineación, negrita y color.</li>
<li><strong>Logos, plano, simbología y simbología del schedule:</strong> se ajustan al bloque sin deformarse. Puedes agregar más logos o textos desde «Insertar».</li>
<li><strong>Tareas (partidas):</strong> un bloque puede mostrar <strong>varias partidas</strong>, completas o solo algunas actividades, con su propio título y color. La numeración (SEQ) es <strong>continua 1..n</strong> o <strong>la de cada partida</strong>, con un subtítulo por partida. En modo diseño puedes marcar <strong>«Incluir subactividades»</strong>: se agregan debajo de su actividad con su propio inicio, fin, avance y restricciones. Puedes tener varios bloques de tareas en la misma lámina.</li>
<li><strong>Tablas adicionales:</strong> cada una es un bloque; en «Insertar» aparecen todas las tablas del proyecto de todos los tipos, con buscador y la opción de insertar una copia independiente. Su letra se ajusta sola al espacio del bloque: se reduce si falta lugar y <strong>crece</strong> si sobra, para que nunca quede un texto diminuto. Las tablas vinculadas a SheetFlow se <strong>actualizan en tiempo real</strong> cuando alguien cambia sus datos. En «Insertar» hay dos apartados: <strong>Tablas adicionales</strong> (las creadas en Vplan; llevan la etiqueta «SheetFlow» si están enlazadas a una hoja) y <strong>Tablas SheetFlow</strong> (las hojas de SheetFlow que todavía no están en el Vplan: al insertarlas se crea la tabla y quedan enlazadas).</li>
<li><strong>Insertar:</strong> el buscador de arriba filtra <em>todo</em> a la vez (bloques, símbolos, cajetines, estampas y tablas) y los chips (Bloques, Símbolos, Cajetines, Estampas, Tablas, Todo) muestran una categoría a la vez; lo último que insertaste queda en «Recientes». Un clic pone el bloque en el centro de la hoja y <strong>arrastrarlo hasta la hoja</strong> lo deja exactamente donde lo sueltes (se pega a las guías como los demás bloques).</li>
<li><strong>Colores:</strong> donde hay un selector de color aparece también el botón <strong>Paleta</strong> con los colores básicos, la maestra Pantone y tus colores guardados.</li>
<li><strong>Capas:</strong> lista de todos los objetos; arrástralos para cambiar el orden (arriba = al frente), ocúltalos con el ojo, bloquéalos con el candado para no moverlos por error y renómbralos con doble clic.</li>
<li><strong>Guías (como en Inkscape):</strong> arrastra desde las <strong>reglas</strong> (la de arriba da guías horizontales; la de la izquierda, verticales) y suelta dentro de la hoja. Los bloques se <strong>imantan</strong> a las guías, a los bordes y al centro de la hoja. Las guías también están en «Capas»: puedes ocultarlas, bloquearlas, escribir su posición en cm o quitarlas (o arrastrarlas fuera de la hoja). No se imprimen ni se exportan.</li>
<li><strong>Recovery:</strong> en «Hoja» agregas tantas columnas de recovery como necesites (Recovery, Recovery 02, 03…) y quitas la última; las fechas capturadas se conservan.</li>
<li><strong>Hoja:</strong> cambia el tamaño u orientación en cualquier momento con las tarjetas de tamaños (tabloide, carta, oficio, A4…A1, Arch D o una medida tuya); los bloques conservan su lugar en proporción. «Restablecer diseño estándar» vuelve a la disposición clásica.</li>
</ul>
<p class="manual-nota">Las restricciones se numeran en toda la lámina (en el orden en que se leen los bloques de tareas), así que un rombo con el mismo número es siempre la misma restricción.</p>
<h4>La lámina (vista de lectura)</h4>
<ul>
<li>El <strong>plano con sus marcas</strong> y las tablas del programa: SEQ, tarea, inicio, fin, recovery, % y restricciones, según el diseño de la lámina.</li>
<li>Las fechas de <strong>recovery</strong> se editan directamente en la tabla (con permiso de edición).</li>
<li>Puedes agregar <strong>tablas adicionales</strong> (punch list, restricciones, secundarias u otras) desde el catálogo de tablas; el catálogo se administra en <em>Vplan → Tablas</em>.</li>
<li><strong>Tabla en base a documento:</strong> en <em>Vplan › Tablas adicionales</em>, el botón «Tabla en base a documento» (a la izquierda de «+ Nueva tabla») lee un Excel, CSV, Word o PDF con texto y arma la tabla sola, detectando las columnas. Antes de crearla ves una vista previa que puedes corregir (quitar renglones o columnas, editar celdas). Las imágenes y los PDF escaneados no se pueden leer en la web sin OCR: el administrador los procesa con IA desde la app de escritorio (<em>Herramientas IA › Tabla desde documento</em>), que además puede corregir la lectura de cualquier archivo.</li>
<li><strong>Buscar en la lámina:</strong> en el modo <strong>Ver</strong>, el buscador filtra por el texto de las tareas, tablas y bloques; al elegir un resultado la vista se desplaza hasta ese bloque y lo resalta un momento.</li>
<li><strong>Tareas:</strong> muestra las tareas del programa como una lista legible (nombre, fechas y avance); tocar una abre su ficha. Es la forma más cómoda de consultar en el celular.</li>
<li><strong>Ficha de tarea (tablet y celular):</strong> toca una fila de la lámina y se abre una hoja inferior con sus datos en tamaño normal (inicio, fin, avance, recovery, responsable, columnas de texto…). Se guardan al instante y puedes pasar a la tarea <em>anterior</em> o <em>siguiente</em>. En el lienzo esos campos ya no se editan directamente en táctil.</li>
<li><strong>Navegación táctil:</strong> las láminas aparecen en una franja horizontal de miniaturas; con la hoja ajustada, desliza a izquierda o derecha para cambiar de lámina. Los botones flotantes de la esquina permiten alejar, acercar, ajustar y centrar.</li>
<li><strong>Ampliar</strong> muestra la lámina a pantalla completa; Esc o el botón de cerrar la regresan.</li>
<li><strong>Zoom de la lámina:</strong> el control junto a «Ampliar» cambia el tamaño en pantalla. <strong>100 %</strong> es el tamaño real de la hoja (1 mm = 1 mm), que es exactamente como se ve en el PDF; <strong>Ajustar</strong> la mete en el ancho disponible y los botones <strong>−</strong> y <strong>+</strong> la acercan o la alejan. En <strong>Ver</strong> y en <strong>Acomodar</strong>, la <strong>rueda del ratón</strong> sobre la lámina acerca o aleja hacia donde apunta el cursor, y manteniendo presionado el <strong>botón central</strong> (la rueda) arrastras para moverte por la hoja; en Acomodar las reglas siguen al zoom. <kbd>Mayús</kbd> + rueda desplaza a los lados. En tablet y celular, <strong>pellizca con dos dedos</strong> para acercar o alejar, arrastra con dos dedos para moverte por la hoja y <strong>toca dos veces</strong> para acercar o volver a ajustar. La letra de las tablas nunca baja de lo que se puede leer: si la tabla tiene mucha información, la lámina se muestra más grande para que el texto se lea igual que en el PDF.</li>
<li>Si el avance del programa cambió desde que dibujaste las marcas, aparece un aviso y el botón <strong>Actualizar plano</strong>.</li>
</ul>
<h4>Editar las marcas</h4>
<p>El modo <strong>Dibujar</strong> (antes <em>Editar marcas</em>) abre el mismo <a href="#editor">editor de canvas</a> que usa la sección Editor: dibujas líneas, formas, texto, <strong>cajas de texto</strong> (el texto baja a la siguiente línea dentro del ancho de la caja, sin desbordarse), tablas, hipervínculos, imágenes, etc. sobre el plano. Las imágenes y símbolos se pueden <strong>espejar</strong> (horizontal/vertical, por marca o por conjunto) y la barra «Texto y marcadores» incluye <strong>Más marcadores</strong> (nubes de revisión, notas con puntero, globos de detalle/sección/eje, sellos de estado, cota de área, norte, barra de escala y marcadores vivos de restricciones, actividades, punch o RFI). Pulsa <strong>Guardar</strong> (o Ctrl + S) para generar la imagen final de la lámina. El panel de la izquierda (<em>Propiedades</em>, <em>Alinear</em>, <em>Capas</em>, <em>Láminas</em>, <em>Materiales</em> y <em>Símbolos</em>) se puede ocultar con la flecha de su cabecera para dibujar con más espacio. En tablet y celular, <strong>pellizca con dos dedos</strong> para acercar el plano y <strong>arrastra con dos dedos</strong> para desplazarte sin cambiar de herramienta; el doble toque acerca al punto que tocaste y, si ya estaba cerca, vuelve a encuadrar.</p>
<h4>Notas de la lámina</h4>
<h4>Cambiar el plano sin perder lo dibujado</h4>
<p>En <strong>Datos</strong> de la lámina sube la imagen nueva y elige <em>Conservar las marcas</em>: se ajustan solas al tamaño nuevo, igual que la escala con la que mides. Si la imagen tiene otra proporción, las marcas quedan centradas y quizá tengas que moverlas.</p>
<h4>Mostrar solo algunas tareas</h4>
<p>En <strong>Acomodar</strong>, elige la tabla de tareas y abre <em>Mostrar solo…</em>: por estado, por periodo (esta semana, la próxima, las próximas semanas o el mes, con lo atrasado si quieres), con restricción activa, en ruta crítica o por responsable. La tabla se actualiza sola con el tiempo; en el PDF el periodo se cuenta desde la fecha de emisión. El dibujo del plano no cambia.</p>
<h4>Línea base, variación y ruta crítica</h4>
<p>En <em>Agregar campo del programa</em> están <em>LB inicio</em>, <em>LB fin</em>, <em>Variación</em> (días hábiles de atraso o adelanto), <em>Crítica</em> y <em>Holgura</em>. Necesitan una línea base y dependencias entre actividades; el panel te avisa si faltan.</p>
<h4>Del plano a la tabla y de la tabla al plano</h4>
<p>Al señalar un renglón se resaltan las marcas ligadas a esa tarea, y al tocar una marca se resalta su renglón.</p>
<h4>Reportar desde el plano</h4>
<p>Pulsa <strong>Reportar</strong>, toca el lugar en el plano y registra un punch, un RFI, una restricción o una foto. Queda en su herramienta y con un marcador en ese punto. Solo aparecen las opciones que tu permiso te deja crear.</p>
<h4>Código QR en la lámina</h4>
<p>En <strong>Acomodar</strong>, inserta el bloque <em>Código QR</em> y déjalo de 2.5 cm o más. Quien lo escanea en obra entra con su cuenta y ve la lámina, con un aviso: si su hoja es la revisión vigente, si ya salió otra o si la lámina cambió después de imprimirse.</p>
<h4>Presentar a pantalla completa</h4>
<p><strong>Presentar</strong> muestra las láminas visibles del Vplan una tras otra, sin campos de captura. Avanza con las flechas del teclado, tocando los lados o deslizando; <kbd>Esc</kbd> sale.</p>
<p>Con <strong>+</strong> y <strong>−</strong> acercas la lámina; en el celular, pellizca o toca dos veces.</p>
<h4>Ver láminas sin conexión</h4>
<p>En la página de un Vplan pulsa <strong>Guardar para usar sin conexión</strong>. Sus láminas visibles quedan en ese equipo y se abren en <em>Ver guardadas</em> (<code>/vplan/sin-conexion</code>), aunque no haya señal; guarda esa página en tus favoritos. Es una copia de solo lectura con su fecha a la vista: pulsa <em>Actualizar la copia</em> para traer los cambios. Se borra sola a los 15 días y al cerrar sesión.</p>
<p>En la app Android están en <strong>Obras → Láminas</strong>, como PDF. Pulsa <em>Guardar todas</em> antes de salir a campo.</p>
<h4>Compartir láminas con el cliente</h4>
<p>En <strong>Compartir</strong>, marca <em>Láminas de Vplan</em> al crear el enlace. Se ven solo las visibles, sin cuenta, y con el PDF de la revisión vigente si hay una emitida. Todo lo que esté en esas láminas queda a la vista: revisa nombres y notas antes.</p>
<h4>Descargar como imagen o en Excel</h4>
<p>El botón de descarga junto a <strong>PDF</strong> entrega la lámina en PNG, o sus tablas en Excel u ODS (una por hoja). En el Centro de Exportación haces lo mismo con varias láminas.</p>
<h4>Crear varias láminas a la vez</h4>
<p>En la página de un Vplan abre <strong>Crear varias láminas</strong>, elige el diseño, marca las partidas o escribe un nombre por renglón (niveles, áreas) y pulsa <em>Crear láminas</em>. Cada una queda con su propia copia de las tablas; el plano se sube después.</p>
<h4>Plantillas y un mismo diseño para varias láminas</h4>
<p>En <strong>Plantillas</strong> guardas el diseño de una lámina para usarlo en todo el proyecto. Con <strong>Aplicar un diseño a varias láminas</strong> cambias el acomodo de las que marques: sus planos, tareas, tablas y textos se conservan, y el diseño anterior queda en <em>Revisiones</em>.</p>
<h4>Mover, alinear y copiar varios bloques</h4>
<p>En <strong>Acomodar</strong>, <kbd>Mayús</kbd>+clic suma bloques, o arrastra un recuadro en la hoja vacía. En el celular usa <em>Elegir varios</em>. El panel los alinea, distribuye o iguala. <kbd>Ctrl</kbd>+<kbd>C</kbd> y <kbd>Ctrl</kbd>+<kbd>V</kbd> los copian también a otra lámina del proyecto, y en <strong>Dibujar</strong> hacen lo mismo con las marcas. Los planos no se copian.</p>
<h4>Notas con responsable y fecha</h4>
<p>Una nota puede ser <em>Solo nota</em> o quedar <em>Pendiente</em> con responsable y fecha límite. Con <em>Señalar en el plano</em> le pones un pin. Si vence, aparece en <strong>Seguimiento</strong> hasta que pulses <em>Resolver</em>. Los pines no salen en el PDF.</p>
<h4>Columnas de recovery por tabla</h4>
<p>Cada tabla de tareas usa las columnas de recovery de la lámina, o las que elijas en sus propiedades en <strong>Acomodar</strong>.</p>
<h4>Materiales: número, longitud y área</h4>
<p>En <strong>Acomodar</strong>, elige la tabla de materiales para numerar las marcas en el plano (M-01, M-02…), mostrar longitud y área según la escala, y ocultar columnas. El botón <strong>Materiales</strong> del Vplan suma lo de todas sus láminas y lo descarga en Excel u ODS. Las medidas salen del dibujo: calibra antes la escala y úsalas como referencia.</p>
<h4>Usar un PDF o un documento de Archivo como plano</h4>
<p>Toca el hueco del plano (o <em>Cambiar la imagen</em> en las propiedades del bloque) y elige un archivo de tu equipo o un documento de <strong>Archivo</strong>. Si es un PDF con varias páginas, avanza con las flechas hasta la que quieres y pulsa <em>Usar esta página</em>.</p>
<h4>Varios planos en una lámina</h4>
<p>En <strong>Acomodar</strong> inserta otro bloque <em>Plano</em>, guarda y sube su imagen. Cada plano tiene su propio dibujo: con el botón <em>Dibujar en el plano</em> de cada uno, o con el selector de la barra, eliges sobre cuál trabajar. Las restricciones automáticas y la tabla de materiales usan el plano principal.</p>
<h4>Revisiones</h4>
<p>Con <strong>Revisiones</strong> emites la Rev. A, B, C… con su motivo. Se guarda el diseño y el dibujo de ese momento y se conserva el PDF tal como se entregó. Si la lámina cambia después, verás el aviso <em>Con cambios después de la revisión</em>. <em>Restaurar</em> devuelve el diseño y el dibujo de una revisión y antes guarda una copia automática de lo actual; las tareas, sus fechas y el contenido de las tablas no cambian. En el cajetín y las estampas puedes poner <code>{revision}</code>, <code>{revision_fecha}</code>, <code>{revision_motivo}</code> y <code>{revision_autor}</code>.</p>
<h4>Si dos personas editan la misma lámina</h4>
<p>Quien guarda después recibe un aviso antes de reemplazar el trabajo de la otra persona. El autoguardado se pone en pausa hasta que decidas.</p>
<h4>Papelera</h4>
<p>Las láminas y los Vplan eliminados se conservan <strong>30 días</strong>. Al final de la lista de Vplan abre <em>Papelera</em> para restaurarlos o borrarlos para siempre. Mientras están ahí siguen ocupando almacenamiento. Solo quien puede eliminar ve la papelera.</p>
<h4>Datos al día</h4>
<p>Con la lámina abierta en <em>Ver</em>, la hoja se actualiza sola cuando cambian las tareas, las restricciones o el dibujo. Los marcadores vivos (punch, RFI, actividad y restricción) muestran siempre el estado de hoy, también en el PDF. Si el dibujo usa <em>colores de avance</em> y quedó atrasado, la lámina y el Centro de Exportación te lo avisan.</p>
<h4>Notas</h4>
<p>En la barra de la lámina pulsa <strong>Nota</strong>: escribe una descripción y se guarda con la fecha del día. Puedes editar o borrar notas; la más reciente queda arriba.</p>
<p class="manual-nota">Las fechas visibles en la lámina se copian con un clic + <strong>Ctrl + C</strong> y se pegan en cualquier fecha editable con <strong>Ctrl + V</strong>, igual que en el programa.</p>
<p class="manual-nota">El botón <strong>PDF</strong> de la cabecera de la lámina descarga esa lámina en un clic. Para varias láminas o más opciones usa <em>Exportar → Vplan</em>: una lámina por página, con el tamaño de hoja de cada lámina (si mezclas tamaños, el PDF las une en orden).</p>
HTML],

['id' => 'materiales', 'titulo' => 'Materiales en el plano', 'icono' => 'fa-cubes', 'roles' => $todos, 'herr' => 'vplan', 'cuerpo' => <<<'HTML'
<p>En el editor de marcas de Vplan, la pestaña <strong>Materiales</strong> sirve para marcar en el plano <em>dónde</em> se instala cada material y <em>cuándo</em>. Sustituye a la liga simple de una actividad por una relación múltiple.</p>
<h4>Dibujar y asignar</h4>
<ol>
<li>Abre la lámina, entra en el modo <strong>Dibujar</strong> y elige la pestaña <strong>Materiales</strong>. Si prefieres otra herramienta (polígono, flecha, rectángulo…), activa el interruptor <strong>Material</strong> de la barra: lo que dibujes nacerá como marca de material.</li>
<li>Dibuja una <strong>línea de materiales</strong> o una <strong>forma de materiales</strong>. La marca nace preparada para recibir actividades.</li>
<li>Con la marca seleccionada, en <strong>Propiedades → Materiales de esta marca</strong> pulsa <strong>Agregar actividad</strong>. También puedes hacerlo desde el panel <strong>Materiales → Asignar a la marca seleccionada</strong>, sin cambiar de pestaña. Busca por partida, código o nombre y marca una o varias actividades; si una actividad tiene subactividades, despliégalas y marca las que correspondan. Se asignan actividades: los materiales y sus fotos salen del catálogo de cada una.</li>
<li>Repite con todas las líneas y formas. Una misma actividad puede estar en varias marcas; la tabla la muestra una sola vez y cuenta sus ubicaciones.</li>
<li>Elige el <strong>color</strong> de cada línea o forma con el selector y la paleta. Las marcas de material conservan tu color; solo cambian al estado del programa si activas «Colorear la marca según el estado».</li>
</ol>
<h4>Fotos de los materiales</h4>
<p>Si las actividades tienen materiales con foto en el catálogo, sobre la marca aparece un <strong>botón redondo</strong> con la primera foto. Al pulsarlo se muestra la galería de fotos; en <strong>Propiedades</strong> puedes activar o desactivar la galería, cambiar su <strong>tamaño en px</strong> con el deslizador (se ve al instante) y elegir si aparece <strong>en el centro de la forma</strong> o <strong>repartida por su borde</strong>. En las líneas siempre se coloca arriba y centrada. El botón solo se ve mientras editas; las fotos sí salen en el PNG y en el PDF.</p>
<h4>Tabla de instalación</h4>
<ol>
<li>En el panel <strong>Materiales</strong> pulsa <strong>Crear tabla de materiales</strong>. Se crea en SheetFlow con una fila por actividad o subactividad y tres columnas: <strong>Material</strong>, <strong>Fecha de material</strong> (la fecha fin del programa) y <strong>Status</strong>.</li>
<li>La tabla se agrega como bloque a la lámina; en <strong>Modo diseño</strong> la mueves y redimensionas como cualquier otra.</li>
<li>Al <strong>guardar las marcas</strong> la tabla se sincroniza sola: añade las filas nuevas y no toca las columnas extra (el botón <strong>Sincronizar</strong> sigue disponible). Si cambió el programa y quieres actualizar nombre, fecha y status, usa <strong>Traer fechas y estado del programa</strong>.</li>
<li>En <strong>SheetFlow</strong> puedes agregar todas las columnas que quieras (observaciones, fecha real, proveedor…). Aparecen en el panel del editor y en la tabla de la lámina.</li>
<li>En el panel, haz clic en una fila para seleccionar en el plano todas sus líneas y formas. Los renglones cuya actividad ya no está en el plano se marcan como «sin ubicación» para no perder lo capturado.</li>
</ol>
<p class="manual-nota">La tabla de materiales es una tabla de SheetFlow normal: también puedes abrirla, editarla y exportarla desde SheetFlow.</p>
HTML],

['id' => 'lastplanner', 'titulo' => 'Last Planner', 'icono' => 'fa-note-sticky', 'roles' => $todos, 'herr' => 'lastplanner', 'cuerpo' => <<<'HTML'
<p>Genera los <strong>post-its de planeación</strong> a partir del programa de obra: una tarjeta por actividad y día.</p>
<ul>
<li>Elige la <strong>partida</strong> (o <em>Mostrar todas</em>).</li>
<li>Con el check <strong>«Mostrar subactividades»</strong> cada subactividad entra como un ítem más del día, marcada con la flecha de subactividad y con su propio avance y restricción.</li>
<li>El rombo de cada tarjeta indica el estado: <strong>verde</strong> actividad finalizada, <strong>amarillo</strong> en proceso, <strong>rojo</strong> con restricción activa.</li>
<li>El triángulo <strong>naranja</strong> ▲ marca una actividad <em>en riesgo</em> (ver «Actividades en riesgo» en Programa de obra); pasa el cursor para ver el motivo. Solo se muestra en pantalla, no en el PDF.</li>
<li>Los post-its se calculan solos: si cambian las fechas del programa, se ajustan.</li>
<li>Con <strong>Filtro</strong> puedes ver solo los post-its con restricción, y con <strong>Período</strong> solo los de un rango de fechas o de un mes. Los mismos filtros se aplican al exportar.</li>
<li>En <strong>Plantilla del post-it</strong> puedes elegir el diseño clásico o una estampa propia. En <strong>Plantillas de obra</strong> hay diseños listos de 7×7 cm: <em>Cuadrilla</em>, <em>Restricciones</em>, <em>Calidad</em> y <em>Seguridad</em>. Al pulsar <strong>Cargar y usar</strong> se copia la plantilla al proyecto y queda seleccionada; después puedes ajustarla en el editor de estampas.</li>
</ul>
<p>Para imprimirlos usa <em>Exportar → Last Planner</em>: tarjetas de 7×7 cm en hojas carta con marcas de corte; puedes elegir la partida, el filtro, el período y cuántas tarjetas van por fila.</p>
HTML],

['id' => 'reportes', 'titulo' => 'Reporte diario (parte de campo)', 'icono' => 'fa-clipboard-list', 'roles' => $todos, 'herr' => 'reportes', 'cuerpo' => <<<'HTML'
<p>El parte diario reúne <strong>todo lo del día en una sola pantalla</strong>: personal y horas, equipo, materiales, actividades con su avance, tiempos muertos, seguridad, fotos y firma. Está pensado para el celular y funciona sin conexión.</p>
<h4>Capturar el parte</h4>
<ol>
<li>Pulsa <strong>+ Nuevo reporte</strong>.</li>
<li>En <strong>Resumen</strong> elige fecha y turno, escribe área, supervisor y visitas. El clima se precarga solo; corrígelo si hace falta.</li>
<li>En <strong>Personal y horas</strong> agrega a cada persona con sus horas normales y extra, la actividad a la que se imputa y su cuadrilla.</li>
<li>En <strong>Equipo</strong> registra las horas de cada máquina y su operador.</li>
<li>En <strong>Materiales</strong> anota lo recibido, consumido o devuelto, con proveedor y remisión. Al marcar <em>Recibido</em> se actualiza la fecha de entrega real del material.</li>
<li>En <strong>Curvas de productividad</strong> aparecen las curvas vigentes para la fecha del parte: escribe la <em>cantidad instalada</em> de cada una. Se suma a la semana que le corresponde en <a href="#curvas">Curvas de productividad</a>. Si cambias la fecha del parte, la lista se ajusta sola; una captura guardada fuera de vigencia se marca y no suma.</li>
<li>En <strong>Actividades</strong> marca las que se trabajaron y ajusta su <em>% de avance</em>. Los hitos y las actividades con subactividades se calculan solos.</li>
<li>En <strong>Tiempos muertos</strong> registra las horas perdidas y su causa (lluvia, falta de material, espera, falla de equipo…).</li>
<li>En <strong>Seguridad</strong> anota la charla de 5 minutos, los asistentes y el EPP. Si hubo un incidente, ábrelo y descríbelo: queda ligado al parte.</li>
<li>En <strong>Fotos</strong> agrega las imágenes con su leyenda y actividad; en <strong>Firma</strong> firma con el dedo o el ratón.</li>
<li>Pulsa <strong>Guardar borrador</strong> o <strong>Guardar y cerrar</strong>.</li>
</ol>
<p>Si el proyecto tiene <a href="#personalizacion">campos personalizados</a> de Reporte diario, aparecen en <strong>Resumen</strong> como «Datos adicionales»; lo capturado se ve en el detalle y se imprime en el PDF del parte.</p>
<h4>Qué pasa al cerrar</h4>
<ul>
<li>Se actualiza el avance de las actividades <strong>con la fecha del parte</strong> (Curva S real).</li>
<li>Se registran las horas de equipo en <a href="#equipo">Equipo</a>.</li>
<li>Se agrega un resumen a la <a href="#bitacora">Bitácora</a>.</li>
<li>El parte queda <strong>bloqueado</strong>; solo el dueño del proyecto o el administrador pueden reabrirlo.</li>
<li>El botón <strong>PDF</strong> genera el parte completo con firma para imprimir o enviar.</li>
</ul>
<h4>Sin conexión</h4>
<p>Con el modo sin conexión activo en Ajustes, el parte se guarda en el teléfono y se sube solo al recuperar la red. Las fotos requieren conexión: agrégalas al volver.</p>
<h4>Avance detenido por calidad</h4>
<p>Si una actividad tiene su plan de inspección pendiente o una no conformidad abierta, su campo de avance aparece con un candado: los puntos pendientes la topan en <strong>99 %</strong> y la no conformidad la congela. El parte <strong>sí se guarda</strong>; solo se recorta el avance y se avisa en el detalle. Se libera desde <a href="#calidad">Calidad e inspecciones</a>.</p>
<h4>Costo del día</h4>
<p>El pie muestra el costo de personal (horas × tarifa), equipo (horas × tarifa) y material consumido (cantidad × costo unitario). La tarifa se captura en <em>Personal</em> y el costo unitario en <em>Materiales</em>.</p>
<h4>Personal</h4>
<p>Es el catálogo de personas del proyecto: <strong>nombre*</strong>, departamento, <strong>tarifa por hora</strong> y una imagen opcional. Se administra desde el botón <em>Personal</em> y alimenta los reportes diarios y las minutas.</p>
<p class="manual-nota">Las fotos de cada parte aparecen solas en <a href="#evidencias">Evidencias</a>.</p>
HTML],

['id' => 'bitacora', 'titulo' => 'Bitácora de obra', 'icono' => 'fa-book', 'roles' => $todos, 'herr' => 'bitacora', 'cuerpo' => <<<'HTML'
<p>El diario de eventos relevantes del proyecto, clasificado por <strong>importancia</strong> y <strong>departamento</strong>.</p>
<ol>
<li>Pulsa <strong>+ Nuevo registro</strong>.</li>
<li>Elige la <strong>fecha*</strong> y el <strong>departamento</strong>.</li>
<li>Define el <strong>nivel de importancia*</strong>: Baja, Media, Alta o Crítica.</li>
<li>Escribe la <strong>descripción*</strong> y guarda.</li>
</ol>
<ul>
<li>El listado se puede filtrar; <em>Limpiar</em> quita los filtros.</li>
<li>Los registros de importancia <strong>Alta y Crítica</strong> aparecen en las Acciones rápidas del menú lateral.</li>
<li><strong>Departamentos:</strong> en el botón <em>Departamentos</em> creas, renombras o eliminas los departamentos. Al renombrar uno, se actualizan también los registros que lo usan.</li>
</ul>
HTML],

['id' => 'minutas', 'titulo' => 'Minutas', 'icono' => 'fa-handshake', 'roles' => $todos, 'herr' => 'minutas', 'cuerpo' => <<<'HTML'
<p>Las minutas de reunión: quiénes asistieron, qué temas se vieron y qué compromisos quedaron. Se ordenan en <strong>carpetas</strong> (por departamento): renómbralas con el lápiz y mueve cada minuta con «Mover a…». Lo mismo aplica al Redactor y a SheetFlow.</p>
<ol>
<li>Pulsa <strong>+ Nueva minuta</strong>.</li>
<li>Escribe la <strong>fecha*</strong>, la <strong>importancia*</strong> y el <strong>nombre de la minuta*</strong>.</li>
<li>Marca a los asistentes: <strong>personal del contratista</strong> y <strong>personal del proyecto</strong>. Si falta alguien, agrégalo con los botones <em>Personal del contratista</em> / <em>Personal del proyecto</em> (el contratista lleva nombre, puesto y empresa).</li>
<li>Agrega los <strong>temas</strong> vistos con <strong>+ Agregar</strong>: cada tema lleva su responsable y departamento (los departamentos salen de la bitácora).</li>
<li>Agrega los <strong>compromisos</strong>.</li>
<li>Guarda.</li>
</ol>
<p>En el listado puedes <strong>Ver</strong> la minuta, descargarla en <strong>PDF</strong>, editarla o eliminarla. Las últimas minutas aparecen también en las Acciones rápidas.</p>
HTML],

['id' => 'evidencias', 'titulo' => 'Evidencias', 'icono' => 'fa-camera-retro', 'roles' => $todos, 'herr' => 'evidencias', 'cuerpo' => <<<'HTML'
<p>Una <strong>línea de tiempo con fotos</strong> del avance. Reúne automáticamente las fotos de los reportes diarios y las que subas directamente a una actividad.</p>
<h4>Subir una evidencia</h4>
<ol>
<li>En <strong>Nueva evidencia</strong> elige la <strong>actividad*</strong>.</li>
<li>Selecciona las <strong>fotos*</strong> (hasta 10, de 15 MB cada una).</li>
<li>Opcionalmente escribe una descripción (se aplica a todas las fotos) y pulsa <strong>Subir</strong>.</li>
</ol>
<ul>
<li>Las fotos se agrupan por día; el resumen indica cuántas fotos hay en cuántos días.</li>
<li>Puedes <strong>filtrar</strong> por partida o por actividad y moverte con <em>Más recientes</em> / <em>Más antiguas</em>.</li>
<li>Haz clic en una foto para verla en grande.</li>
</ul>
HTML],

['id' => 'archivos', 'titulo' => 'Archivo', 'icono' => 'fa-folder-open', 'roles' => $todos, 'herr' => 'archivos', 'cuerpo' => <<<'HTML'
<p>El repositorio de documentos del proyecto: planos, especificaciones, contratos, hojas de cálculo, etc. Arriba tiene tres pestañas: <strong>Archivo</strong> (el explorador), <strong>Visor</strong> (abre los archivos sin salir de la ventana) y <strong>Envíos</strong>.</p>
<h4>Explorar el archivo</h4>
<ul>
<li><strong>Archivero:</strong> el panel izquierdo reúne <em>Todos los archivos</em>, <em>Sin carpeta</em>, <em>Recientes</em> (los últimos 30 archivos subidos, ordenados por subida) y tus carpetas. Al elegir una vista, la lista y los contadores se actualizan.</li>
<li><strong>Buscar y ordenar:</strong> el buscador filtra al escribir por nombre, archivo original, categoría, autor, carpeta o revisión. Los selectores permiten filtrar por categoría y ordenar por fecha, nombre, tamaño o subida.</li>
<li><strong>Cuadrícula o lista:</strong> el conmutador de la derecha cambia la presentación; el navegador recuerda la última que usaste.</li>
<li><strong>Tarjetas de archivo:</strong> muestran una <strong>miniatura</strong> cuando el archivo es una imagen, PDF, documento de Redactor/ofimática, CSV o tabla de SheetFlow (primera página o primeras filas); si no hay vista previa se queda el icono del tipo. Los PDF de más de 100 KB guardan su primera miniatura como base estable para no regenerarla al recargar; en el panel de detalles se puede actualizar con <strong>Actualizar miniatura</strong>. También muestran la categoría, la revisión, la fecha, el tamaño y quién lo subió. El nombre abre el <strong>Visor</strong> cuando el archivo se puede ver. El botón de información abre el <strong>panel de detalles</strong> con la miniatura, los metadatos, las otras revisiones del mismo documento, las acciones y el cambio de carpeta.</li>
<li><strong>Mover archivos:</strong> arrastra una tarjeta a una carpeta del archivero o de la sección «Carpetas». También puedes marcar varias tarjetas y usar la barra inferior <em>Mover</em>, o «Seleccionar todos».</li>
<li><strong>Permisos:</strong> el visitante solo consulta el listado y los detalles; el colaborador edita o mueve sus archivos según lo que le haya marcado el dueño; borrar es del dueño o del administrador.</li>
</ul>
<h4>Subir un archivo</h4>
<ol>
<li>Pulsa <strong>+ Subir archivo</strong>.</li>
<li>Elige la <strong>fecha*</strong>, la <strong>categoría</strong>, el <strong>nombre del archivo*</strong> y, si aplica, el <strong>número de revisión</strong>.</li>
<li>Selecciona el archivo (máximo <strong>100 MB</strong>). Se aceptan PDF, Word, Excel, PowerPoint, XML, LibreOffice, imágenes, DWG/DXF, ZIP y similares.</li>
<li>Guarda.</li>
</ol>
<ul>
<li><strong>Descargar</strong> está disponible para administradores y clientes; los visitantes solo ven el listado.</li>
<li><strong>Categorías:</strong> el botón <em>Categorías</em> permite crear, renombrar y eliminar categorías. Una categoría en uso no se puede eliminar.</li>
</ul>
<h4>Subir varios archivos a la vez</h4>
<ol>
<li>Pulsa <strong>Subir varios</strong> (también aparece en la pantalla de <em>+ Subir archivo</em>).</li>
<li>Elige varios archivos. Aparecen en una tabla con un renglón por archivo; puedes quitar los que no quieras con la <strong>×</strong>.</li>
<li>En <strong>Aplicar a todos</strong> marca <em>Misma fecha</em>, <em>Misma categoría</em>, <em>Misma carpeta</em> y <em>Mismo número de revisión</em> para usar el mismo valor en todo el lote. Desmarca una casilla si prefieres ajustar ese dato en cada renglón.</li>
<li><strong>Nombrar como el archivo original</strong> usa el nombre de cada archivo sin la extensión. Si lo desmarcas, escribe un nombre por archivo.</li>
<li>Pulsa <strong>Subir N archivos</strong>. El sistema sube todo de una vez y te dice cuántos entraron y cuáles fallaron (por tipo, tamaño, espacio o revisión de seguridad).</li>
</ol>
<p class="manual-nota">Máximo <strong>20 archivos</strong> por lote, <strong>100 MB</strong> por archivo y <strong>200 MB</strong> en total. Si al subir un lote grande el servidor lo rechaza, el administrador debe aumentar <code>upload_max_filesize</code> y <code>post_max_size</code>.</p>
HTML],

['id' => 'visor', 'titulo' => 'Visor', 'icono' => 'fa-eye', 'roles' => $todos, 'herr' => 'visor', 'cuerpo' => <<<'HTML'
<p>El <strong>Visor</strong> es la segunda pestaña de <strong>Archivo</strong> (<em>Documentos y diseño › Archivo › Visor</em>). Muestra los archivos del <strong>Archivo</strong> del proyecto <strong>en la misma ventana</strong>: eliges un archivo de la lista de la izquierda y se abre en el panel derecho, sin abrir pestañas nuevas ni descargarlo.</p>
<ul>
<li><strong>Buscar y filtrar:</strong> por nombre, por categoría o por carpeta (como el Archivero).</li>
<li><strong>Navegar:</strong> usa los botones <i class="fa-solid fa-chevron-left"></i> / <i class="fa-solid fa-chevron-right"></i> o las flechas del teclado para pasar al archivo anterior o siguiente.</li>
<li>Se pueden ver <strong>PDF</strong>, <strong>imágenes</strong>, <strong>texto y CSV</strong> y, si el servidor tiene LibreOffice, <strong>Word, Excel y PowerPoint</strong> (se convierten a PDF).</li>
<li>Los archivos que no se pueden mostrar (por ejemplo un .zip o un plano .dwg) solo se pueden descargar.</li>
<li>Ver archivos requiere permiso de descarga: <strong>administrador</strong> o <strong>cliente</strong>. Los visitantes solo ven el listado.</li>
</ul>
HTML],

['id' => 'curvas', 'titulo' => 'Curvas de productividad', 'icono' => 'fa-chart-line', 'roles' => $todos, 'herr' => 'curvas', 'cuerpo' => <<<'HTML'
<p>Miden el <strong>avance real contra lo planeado</strong> de un trabajo concreto (por ejemplo, metros de cableado o de tubería).</p>
<h4>Crear una curva</h4>
<ol>
<li>Pulsa <strong>+ Nueva curva</strong>.</li>
<li>Escribe el <strong>nombre*</strong>, los <strong>materiales a medir</strong> (opcional; puedes marcar uno o varios del catálogo, con búsqueda e imagen), la <strong>cantidad*</strong> total y la unidad.</li>
<li>Define <strong>fecha de inicio*</strong> y <strong>fin*</strong>. Por defecto se usan las del programa de obra; las semanas se recalculan solas si cambian.</li>
<li>Elige el <strong>tipo de curva</strong> (cómo se reparte lo planeado en el tiempo). El planeado siempre suma la cantidad total.</li>
</ol>
<p>Al abrir una curva ves la tabla por semana con <em>Planned</em>, <em>Actual</em> y sus acumulados, junto a la gráfica. Las cantidades capturadas en el <a href="#reportes">parte diario</a> se suman solas por semana (periodos de 7 días desde el inicio de la curva) y alimentan la columna <em>Actual</em>. Si tienes permiso de edición, puedes escribir un valor en una semana: ese valor manual reemplaza a la suma de partes; si lo dejas vacío, vuelve la suma de los partes. Las celdas con borde punteado son las que vienen de los partes.</p>
<h4>Curva S del programa</h4>
<p>Compara el avance acumulado <strong>programado</strong> contra el <strong>real</strong>, semana por semana, usando la duración de cada actividad como su peso. Puedes capturar el real a mano y pulsar <strong>Guardar capturas a mano</strong>. Necesita actividades con duración en el programa.</p>
<h4>Gráfica maestra</h4>
<p>Junta todas las curvas en una sola gráfica de avance acumulado (%): línea continua = planeado, discontinua = real. Haz clic en la leyenda para ocultar o mostrar una curva.</p>
<p class="manual-nota">Para imprimir una curva usa <em>Exportar → Curvas de productividad</em> (PDF carta horizontal o .xlsx / .ods con tabla y gráfica).</p>
HTML],

['id' => 'msr', 'titulo' => 'MSR · Materiales', 'icono' => 'fa-truck-ramp-box', 'roles' => $todos, 'herr' => 'msr', 'cuerpo' => <<<'HTML'
<p>El <strong>MSR (Material Status Report)</strong> es el reporte que sigue cada material desde el envío del submittal hasta su entrega e instalación.</p>
<h4>Mis MSR</h4>
<p>El listado muestra tus reportes con su número de submittals y renglones. Crea uno con <strong>+ Nuevo MSR</strong> (nombre, descripción y las partidas que cubre).</p>
<h4>La tabla del MSR</h4>
<p>Cada renglón es un material. Las columnas incluyen: ítem, número de submittal del subcontratista, spec, descripción, fecha requerida de envío, número de submittal, fecha real y de respuesta, <strong>status</strong>, tiempo de entrega, fechas programadas de compra, instalación y entrega, fechas reales, datos del proveedor y observaciones.</p>
<ul>
<li>El <strong>status</strong> es un botón: cada clic lo cambia en el orden <strong>P → A → AN → RA</strong>, que equivalen a los estatus de submittal: <strong>P</strong> en revisión, <strong>A</strong> aprobado, <strong>AN</strong> aprobado A/AN y <strong>RA</strong> resubmitar.</li>
<li><strong>Crítico desde (días):</strong> escribe un número y pulsa <em>Aplicar</em>: los materiales cuyo <em>tiempo de entrega</em> es de ese número de días o más se resaltan como material crítico. También puedes filtrar la tabla por <em>Entrega crítica</em> y por atrasos.</li>
<li>Los renglones se generan solos desde los <a href="#submittals">Submittals</a> y se alimentan de las fechas y del <strong>proveedor</strong> del <a href="#materiales">Catálogo de materiales</a>. El campo <em>Datos del proveedor</em> se actualiza en los dos sentidos con el campo Proveedor de la ficha del material (Logística y entrega).</li>
<li>El <strong>Spec Number</strong> (referencia) se edita directamente en la tabla del MSR: el cambio se guarda en el <a href="#materiales">Catálogo de materiales</a> y se aplica a todos los MSR del proyecto. Si lo cambias desde la ficha del material, también se actualiza aquí.</li>
</ul>
<h4>Importar desde Excel</h4>
<ol>
<li>Pulsa <strong>Importar Excel</strong> y sube un archivo <strong>.xlsx</strong>.</li>
<li>Revisa la <em>vista previa</em> (sección, submittal, spec, descripción, compra, entrega, proveedor y foto) y los avisos.</li>
<li><strong>Confirmar importación</strong>.</li>
</ol>
<h4>Partidas y grupos</h4>
<p>En <strong>Ajustes del MSR</strong> puedes agrupar los materiales en <strong>partidas</strong> y cambiar su orden con las flechas ↑/↓ o arrastrando la tarjeta. El orden se respeta en la tabla, el PDF y el Excel. Los <strong>grupos de columnas</strong> (por ejemplo, «STATUS DEL SUBMITTAL» y «STATUS DE ENTREGA DEL MATERIAL O EQUIPO») también se mueven con ↑/↓: se desplaza el bloque completo de columnas de ese grupo.</p>
<p>Un material que ya viene de un submittal se <strong>mueve a la partida sin crear otro renglón</strong>: conserva su número de submittal, status y fechas. Un material solo puede estar en una partida; si lo marcas en otra, el sistema lo mueve y te avisa.</p>
<h4>Columnas a tu medida</h4>
<p>Al crear o editar un MSR eliges <strong>qué columnas</strong> lleva, su <strong>nombre</strong> y su <strong>orden</strong>, y puedes agregar columnas de texto propias. En la tabla arrastra un encabezado para moverlo; con doble clic cambias su título, color y grupo. Cada partida del MSR puede tener su propio color de título.</p>
<p class="manual-nota">Para imprimirlo usa <em>Exportar → MSR</em>: PDF en A4 horizontal con fotos, o .xlsx / .ods editables.</p>
HTML],

['id' => 'submittals', 'titulo' => 'Submittals', 'icono' => 'fa-boxes-packing', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Un <strong>submittal</strong> es el paquete de materiales que se envía a aprobación. Aquí armas cada paquete tomando materiales del catálogo.</p>
<ol>
<li>Pulsa <strong>+ Nuevo paquete</strong>.</li>
<li>Escribe la <strong>fecha*</strong> y el <strong>número de submittal*</strong>; opcionalmente el número de trabajo, departamento, a quién va («Para»), especialidad y el MSR al que pertenece.</li>
<li>Marca los <strong>materiales del paquete</strong> en el selector con buscador: puedes escribir nombre, marca, modelo o referencia y filtrar por <em>especialidad</em> o por estado (<em>Todos</em>, <em>Seleccionados</em>, <em>Sin seleccionar</em> o <em>No aprobados</em>). Cada tarjeta muestra el icono o foto, el nombre, la referencia, la marca/modelo y su especialidad; las marcadas se resaltan y se reúnen en el panel <em>Seleccionados</em> de la derecha, donde puedes quitar una o todas. Usa <em>Marcar visibles</em> / <em>Quitar visibles</em> para operar sobre lo que coincide con el filtro actual. Cada material marcado genera su renglón en el MSR. Si no está, agrégalo antes al catálogo.</li>
<li>Opcionalmente elige <strong>láminas del Editor</strong> (las vistas de <a href="#editor">/graficos</a>) para adjuntarlas al paquete. Puedes filtrar la lista por categoría y seleccionar varias con Ctrl/Cmd + clic. Salen en el PDF debajo de la lista de materiales.</li>
<li>Guarda.</li>
</ol>
<h4>Estatus</h4>
<p>En el listado, el estatus es un grupo de botones: <strong>En revisión</strong>, <strong>Resubmitar</strong>, <strong>Aprobado</strong> y <strong>A/AN</strong>. Al cambiarlo, el sistema actualiza los renglones del MSR (status equivalente y fecha de respuesta al aprobar).</p>
<p>Con <strong>Ver</strong> abres el paquete (imagen, material y especialidad de cada uno) y con <strong>Exportar PDF</strong> lo descargas. Los submittals pendientes aparecen en las Acciones rápidas.</p>
<p>En la vista del paquete, <strong>Generar tabla de materiales</strong> crea en <a href="#sheetflow">SheetFlow</a> una tabla con la imagen, el nombre, la marca, el modelo o tipo, la referencia y la especialidad de cada material, dentro del departamento <em>Materiales</em> (si no existe, se crea solo). La tabla se puede editar como cualquier otra de SheetFlow. Si vuelves a pulsar el botón y la tabla ya existe, el sistema te pregunta si quieres <strong>reescribirla</strong> con los materiales actuales o <strong>ir a verla</strong>; al reescribir se pierden los cambios hechos en la tabla.</p>
HTML],

['id' => 'materiales', 'titulo' => 'Catálogo de materiales', 'icono' => 'fa-cubes', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>La lista maestra de materiales del proyecto. Se usa en submittals, MSR, Planificador y curvas.</p>
<h4>Dar de alta un material</h4>
<p>Al pulsar <strong>+ Nuevo material</strong> se abre una <strong>ventana rápida</strong> con lo esencial: nombre, marca, modelo, especialidad, cantidad, unidad, costo, compra y fechas. Puedes <strong>Crear material</strong> y volver al catálogo, o <strong>Crear y completar ficha</strong> para seguir en la ficha completa con documentos, especificaciones y normativa. La ficha completa también se abre desde el enlace «Abrir ficha completa».</p>
<ol>
<li>Escribe el <strong>nombre base*</strong>, la marca, el modelo o tipo y un valor extra (dimensiones, capacidad…). El <strong>nombre completo</strong> se arma solo uniendo esas partes; las que dejes vacías se omiten.</li>
<li>Indica la <strong>referencia (Spec Number)</strong>, la <strong>especialidad</strong>, certificado de calidad, link web, cantidad y unidad.</li>
<li>Sube una <strong>imagen</strong> (se guarda a 640 px para que también sirva como símbolo en planos) y la <strong>ficha técnica</strong> en PDF.</li>
<li>En <strong>Normas, certificaciones y especificaciones</strong> agrega los códigos y valores que identifican el material (NOM, UL, calibre, voltaje, temperatura…). La búsqueda de normativa los usa, junto con marca, modelo, referencia y certificado.</li>
<li>En <strong>Logística y entrega</strong> captura el <strong>proveedor</strong>, el estado de compra y las fechas de compra y entrega programadas y reales. El proveedor se comparte en los dos sentidos con la columna <em>Datos del proveedor</em> del MSR: si lo cambias aquí o en el renglón del MSR, se actualiza en el otro lado. Las fechas también se reflejan solas en el MSR.</li>
</ol>
<p>La ficha completa se organiza en secciones: <strong>Identificación</strong>, <strong>Documentos y cumplimiento</strong>, <strong>Inventario y costo</strong>, <strong>Logística y entrega</strong>, <strong>Normas, certificaciones y especificaciones</strong> y <strong>Normativa y especificaciones</strong>. A la derecha, la <strong>vista previa</strong> y el <strong>checklist de captura</strong> se actualizan mientras escribes. En especificaciones puedes usar <strong>Agregar especificación</strong> para crear más filas.</p>
<ul>
<li>En el listado, los botones de <strong>Compra</strong> y <strong>Entregado</strong> registran esos eventos con un clic.</li>
<li>Puedes importar materiales desde el MSR.</li>
<li><strong>Exportar</strong> (junto a «+ Nuevo material») descarga el catálogo con los filtros actuales en PDF A4 horizontal o en LibreOffice Calc (.ods), agrupado por especialidad y con imagen, referencia, material, status de compra y fechas.</li>
<li>Las imágenes de los materiales aparecen solas en <a href="#simbolos">Símbolos → Materiales</a>, con la especialidad como categoría; se pueden insertar en Vplan y Editor.</li>
</ul>
<h4>Especialidades</h4>
<p>Con el botón <strong>Especialidades</strong> administras las categorías técnicas del proyecto (eléctrica, hidráulica, etc.). Son propias de cada proyecto y no las ven otros. Muestra cuántos materiales y submittals usa cada una.</p>
HTML],

['id' => 'dependencias-materiales', 'titulo' => 'Dependencias de materiales', 'icono' => 'fa-link', 'roles' => $gestion, 'herr' => 'materiales', 'cuerpo' => <<<'HTML'
<p>Sirve para responder una pregunta de obra: <strong>¿este material puede usarse ya?</strong> Conectas un material con los que necesita y el sistema calcula cuándo está realmente disponible. Un material puede requerir <strong>varios</strong> a la vez: por ejemplo, una cámara bullet puede necesitar caja, base y cámara.</p>
<h4>Conectar materiales</h4>
<ol>
<li>Entra a <strong>Materiales → Dependencias de materiales</strong> (o a la pestaña «Dependencias» del Catálogo).</li>
<li>Pulsa <strong>Conectar materiales</strong> y haz clic primero en el material que debe estar disponible antes y luego en el que lo necesita. También puedes abrir un material y usar <strong>Agregar prerrequisito</strong>.</li>
<li>Marca todos los materiales que hagan falta y elige para cada uno si debe estar <strong>entregado en obra</strong> o <strong>instalado</strong>, con los días hábiles de retraso que quieras sumar.</li>
<li>Guarda. Cada cadena se dibuja en su propio carril del <strong>Mapa de cadenas</strong>, con una etiqueta sobre cada línea que dice si el material debe estar entregado o instalado y cuántos días de retraso suma. En cadenas grandes la densidad <strong>Nodos</strong> resume cada material en una tarjeta compacta con sus grados de conexión; pasa el cursor por una relación o material para seguir sus líneas resaltadas, elige <strong>Etiquetas</strong> y <strong>Foco</strong> para ajustar el detalle, usa <strong>Ocultar</strong> con un material seleccionado para esconder los que quedan fuera de su foco, sus dependientes o todos los no seleccionados y dependientes (dejando solo el material y sus prerrequisitos), pulsa <strong>Aislar cadena</strong> para ver solo una y abre un material para ver su <strong>Ruta del material</strong> (Necesita antes → Este material → Lo necesitan después). Los materiales sin relaciones quedan en «Sin conexiones».</li>
<li>Con el botón <strong>Exportar PDF</strong> obtienes el reporte tabloide con índice de materiales finales, hojas de trazabilidad con tarjetas, fotos, estado, grados, conectores de color con etiquetas Entregado/Instalado, ruta principal resaltada y anexos de relaciones y materiales sin conexiones. Respeta los filtros y la cadena aislada. En el mismo menú, <strong>Solo el material seleccionado + sus dependencias</strong> reproduce la <strong>vista actual del mapa</strong> (mismas columnas, materiales visibles, Foco y Ocultar, con el material seleccionado resaltado y sus conexiones visibles). También puedes generar el reporte completo desde <strong>Ajustes/Exportación → Centro de Exportación → Dependencias de materiales</strong> o incluirlo en <strong>Exportar todo</strong>.</li>
<li>Si quieres identificar una cadena, pulsa el botón con el lápiz (<strong>Título</strong>) en su carril o en la barra de cadena seleccionada y escribe un nombre (por ejemplo «Sistema de videovigilancia perimetral»). Déjalo vacío para volver al resumen automático.</li>
</ol>
<h4>Qué calcula</h4>
<ul>
<li>La <strong>disponibilidad</strong> de un material es la más tardía entre su propia entrega y la de todos sus prerrequisitos. Si falta una fecha, el material queda <strong>bloqueado</strong> y no se inventa nada.</li>
<li>Una actividad puede empezar cuando <strong>todos</strong> sus materiales están disponibles. Si alguno no tiene fecha, la actividad se marca como bloqueada.</li>
<li>Los materiales de una actividad pueden ser <strong>Instala</strong> (la actividad los coloca) o <strong>Consume</strong> (solo los usa). Se elige en el formulario de la actividad.</li>
</ul>
<h4>Programar y sugerir</h4>
<ul>
<li><strong>Revisar y reprogramar</strong>: muestra qué actividades se moverían y por qué. Solo aplica en modo <strong>Automático</strong> y siempre se puede <strong>Deshacer</strong>.</li>
<li><strong>Sugerir actividades</strong>: propone relaciones entre actividades que ya existen y actividades nuevas para los materiales de las cadenas que todavía no tienen ninguna. Puedes editar nombre, partida, duración y fecha antes de aceptar. Si una actividad existente recibe un prerrequisito nuevo, se mueve para respetarlo. Nada se guarda sin tu confirmación.</li>
<li>El <a href="#programador-ia">Programador de actividades</a> recibe estas cadenas como referencia: usa la disponibilidad efectiva como piso de fecha y las reporta como obstáculos.</li>
</ul>
<p class="manual-nota">Los modos son: <strong>Apagado</strong> (se guardan y se ven las relaciones, pero no se mueve nada), <strong>Informativo</strong> (avisa de bloqueos y atrasos, sin mover fechas) y <strong>Automático</strong> (reprograma con vista previa y deshacer).</p>
HTML],

['id' => 'directorio', 'titulo' => 'Directorio', 'icono' => 'fa-address-book', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Un solo lugar (en <strong>Administración</strong>) para capturar lo que varias herramientas comparten. Lo que captures aquí aparece en las listas de las demás.</p>
<ul>
<li><strong>Personal del proyecto</strong> y <strong>Personal del contratista</strong> (cliente o contratista): se eligen en Reporte diario y Minutas. Cada persona del proyecto tiene tipo (directivo, administrativo u operativo), cargo, empresa, teléfono, correo, dirección, RFC y notas generales; el RFC se valida (ej. XAXX010101000). Se editan con los mismos formularios de siempre y vuelves al Directorio al guardar.</li>
<li><strong>Departamentos</strong>: carpeta en Minutas, Redactor y SheetFlow; filtro en Bitácora, Submittals, Evidencias y Personal. Muestra dónde se usa cada uno. <em>Renombrar</em> un departamento lo cambia en todas las herramientas; si escribes el nombre de otro que ya existe, se unen. No se puede eliminar uno en uso.</li>
<li><strong>Categorías</strong>: las de <em>Archivo</em>, las del <em>Punch list</em> (incluye las de las plantillas de inspección) y las de <em>Evidencias</em>. Funcionan igual que los departamentos.</li>
<li><strong>Especialidades</strong>: las de Materiales y Submittals.</li>
</ul>
<p>En <strong>Evidencias</strong> puedes asignar departamento y categoría a cada foto subida y filtrar por ellos (las fotos de los reportes diarios no los llevan).</p>
HTML],

['id' => 'recursos', 'titulo' => 'Recursos y cuadrillas', 'icono' => 'fa-people-group', 'roles' => $todos, 'herr' => 'recursos', 'cuerpo' => <<<'HTML'
<p>Reparte <strong>personas y cuadrillas</strong> en las actividades y ve, semana por semana, cuánto trabajo cae sobre cada una. Si alguien queda por encima de su jornada, la herramienta avisa.</p>
<h4>Cómo se usa</h4>
<ol>
<li>En <strong>Personas y cuadrillas</strong> da de alta cada recurso: una <em>persona</em> (puedes tomarla del Directorio) o una <em>cuadrilla</em> con su número de integrantes y las horas por día.</li>
<li>En <strong>Asignaciones</strong> elige la actividad, el recurso y su <strong>dedicación (%)</strong>: qué parte de su jornada dedica a esa actividad mientras dure. Si lo asignas de nuevo, se actualiza el porcentaje.</li>
<li>En <strong>Carga semanal</strong> ves una tabla de calor: verde (hasta 85 %), amarillo (85–100 %) y rojo (más de 100 %, sobrecarga). Pasa el cursor sobre una celda para ver las actividades y las horas. Los botones de arriba mueven la ventana de 4 en 4 semanas.</li>
</ol>
<h4>Nivelar sobrecargas</h4>
<p>Cuando hay una sobrecarga, la pestaña <strong>Carga semanal</strong> muestra <strong>Propuestas para nivelar</strong>: actividades no críticas con holgura, cuántos días moverlas y la carga estimada después del movimiento. Revisa la simulación, marca las que quieras y pulsa <strong>Aplicar seleccionadas</strong>. Si no hay holgura suficiente, el sistema avisa y sugiere reforzar la cuadrilla o mover manualmente.</p>
<p>La carga de una semana es la suma de las dedicaciones de las actividades que caen en ella, ponderadas por sus <strong>días hábiles</strong> (con el calendario y los festivos del proyecto). Las actividades al 100 % de avance ya no cargan al recurso. Una sobrecarga en las próximas 4 semanas aparece en la <a href="#inicio">Salud del proyecto</a>.</p>
<p class="manual-nota">Solo el administrador y el cliente que gestiona el proyecto crean recursos y asignaciones; los visitantes solo consultan.</p>
HTML],

['id' => 'rfi', 'titulo' => 'RFI (solicitudes de información)', 'icono' => 'fa-circle-question', 'roles' => $todos, 'herr' => 'rfi', 'cuerpo' => <<<'HTML'
<p>Un <strong>RFI</strong> es una pregunta formal que la obra no puede resolver sola (un detalle de plano, una especificación, una decisión del cliente). Aquí llevas su registro y sabes qué trabajo está detenido por no tener respuesta.</p>
<ol>
<li>Pulsa <strong>+ Nuevo RFI</strong>. El número (RFI-001, RFI-002…) se sugiere solo.</li>
<li>Escribe el <strong>asunto*</strong>, la pregunta, el <strong>responsable</strong> de contestar, la <strong>fecha límite</strong> y la prioridad.</li>
<li>Elige la <strong>actividad que bloquea</strong>, si hay una. Mientras el RFI esté abierto, esa actividad aparece <em>en riesgo</em> en el Programa, el Lookahead y el Last Planner.</li>
<li>Cuando llegue la respuesta, cambia el estado a <strong>Respondido</strong> (se anota la fecha) y después a <strong>Cerrado</strong>.</li>
<li>Si el RFI necesita planos o esquemas, adjunta <strong>láminas del Editor</strong> (<a href="#editor">/graficos</a>): elige una o varias con Ctrl/Cmd + clic y filtra por categoría. El botón <strong>PDF</strong> de cada RFI (o la tarjeta <em>RFI</em> del <a href="#exportar">Centro de Exportación</a>) entrega el RFI con sus láminas debajo.</li>
</ol>
<p>Los RFI abiertos con la fecha límite pasada salen como <strong>vencidos</strong>, cuentan en la <a href="#inicio">Salud del proyecto</a> y su fecha límite viaja al calendario del celular (<a href="#compartir">Compartir</a>). El administrador marca cada RFI con el chip de Revisiones (✅ correcto, ⚠ por revisar, ❌ no cumple); si el RFI cambia después de revisarse, el chip avisa.</p>
HTML],

['id' => 'costos', 'titulo' => 'Costos y presupuesto', 'icono' => 'fa-sack-dollar', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Compara <strong>lo presupuestado, lo avanzado y lo gastado</strong>. Lo ven el administrador y el cliente que gestiona el proyecto (los visitantes no).</p>
<h4>Qué capturas</h4>
<ul>
<li><strong>Catálogo de conceptos:</strong> la lista del presupuesto (clave, descripción, unidad, cantidad contractual y precio unitario). Se captura en <strong>Catálogo de conceptos</strong> (<code>/conceptos</code>) o se importa de Excel/CSV. Cada concepto pertenece a una partida o queda como general.</li>
<li><strong>Reparto en el programa:</strong> en <em>Editar actividad → Conceptos de la actividad</em> indicas cuánto de cada concepto ejecuta esa actividad. Un concepto puede repartirse entre varias actividades y una actividad tener varios. Si te pasas de la cantidad del catálogo, el sistema avisa y pide un motivo.</li>
<li><strong>Presupuesto por partida:</strong> en <em>Resumen</em> se calcula solo con el catálogo y solo agregas un <strong>ajuste</strong> si necesitas un monto global. <em>Guardar montos</em> conserva ese ajuste.</li>
<li><strong>Costo real:</strong> cada gasto (factura, nómina, renta…) con fecha, monto y, si quieres, su partida y la orden de cambio que lo originó.</li>
<li><strong>Estimaciones:</strong> lo que cobras al cliente. Las de estado <em>borrador</em> no cuentan hasta aprobarse.</li>
</ul>
<h4>Catálogo de conceptos</h4>
<p>El presupuesto se arma con conceptos: <strong>cantidad × precio unitario = importe</strong>. Cada concepto tiene su cantidad <em>contractual</em> (lo que se vendió) y se reparte entre las actividades que lo ejecutan. La pantalla muestra por concepto cuánto está <strong>programado</strong>, cuánto queda <strong>pendiente</strong> y si se excedió.</p>
<ul>
<li><strong>Importar:</strong> CSV, Excel (.xlsx) u ODS con encabezados (<code>Partida</code>, <code>Clave</code>, <code>Descripción</code>, <code>Unidad</code>, <code>Cantidad</code>, <code>Precio unitario</code>, <code>Importe</code>). Se revisa el mapeo y una vista previa antes de aplicar; las partidas que falten se crean y las claves repetidas se actualizan.</li>
<li><strong>Repartir:</strong> el botón de la fila reparte lo pendiente entre las actividades de la partida por duración. <strong>Crear actividad</strong> genera una actividad nueva con lo que falte.</li>
<li><strong>Exportar:</strong> PDF con la marca del cliente u hoja de cálculo, desde el catálogo o desde el Centro de Exportación.</li>
</ul>
<p>El <strong>presupuesto vigente</strong> es el subtotal del catálogo + ajustes + cambios autorizados + <strong>cargos del proyecto</strong> (indirectos, financiamiento y utilidad; el IVA se muestra aparte y solo entra si lo marcas). El precio es costo directo. El botón <strong>Recalcular desde el catálogo</strong> vuelve a sumar todas las partidas.</p>
<h4>Dinero comprometido</h4>
<p>La pestaña <strong>Compromisos</strong> guarda lo que ya prometiste pagar aunque la factura no haya llegado: órdenes de compra, subcontratos y órdenes de servicio. Al guardarlos como <em>vigentes</em> reservan presupuesto y el <strong>Disponible</strong> de la partida baja en ese momento.</p>
<ol>
<li><strong>Nuevo compromiso:</strong> tipo, proveedor, número, concepto, monto, partida, actividad opcional, fecha de entrega y documento del Archivo.</li>
<li><strong>Aplicar factura:</strong> cuando llega, se indica el número y el monto. Se crea el costo real y el saldo comprometido baja; el disponible no cambia porque el dinero pasa de «comprometido» a «gastado». Se puede aplicar en varias facturas.</li>
<li><strong>Cerrar:</strong> libera el saldo que ya no se va a facturar. Si no tenía facturas queda <em>cancelado</em>; si tenía, queda <em>cerrado</em>.</li>
</ol>
<p>Si un compromiso supera el disponible de su partida, el sistema <strong>avisa</strong> y pide un <strong>motivo</strong> (mínimo 10 caracteres); no lo bloquea. La fila queda marcada <em>Sobregiro autorizado</em> y la partida se pinta en rojo. El <strong>borrador</strong> no reserva dinero hasta que pasa a vigente.</p>
<h4>Estimaciones completas</h4>
<p>En la pestaña <strong>Estimaciones</strong> se captura primero el <strong>contrato</strong>: monto, anticipo recibido, retención e IVA. Después, cada estimación lleva el <strong>detalle por partida</strong> (importe anterior, de esta estimación y acumulado).</p>
<p>El sistema calcula:</p>
<ul>
<li><strong>Subtotal</strong> = suma de las partidas de esta estimación.</li>
<li><strong>Base</strong> = subtotal + ajuste de precios.</li>
<li><strong>IVA</strong> sobre la base; <strong>retención</strong> sobre la base; <strong>amortización del anticipo</strong> sobre la base.</li>
<li><strong>Neto a cobrar</strong> = base + IVA − retención − amortización.</li>
</ul>
<p>Al aprobar la estimación se descuenta el <strong>saldo del contrato</strong>, se acumula el <strong>fondo retenido</strong> y baja el <strong>anticipo pendiente</strong>. El borrador no descuenta nada. El botón <strong>PDF</strong> genera la hoja para presentarla al cliente, con deducciones, acumulados y firmas. La <em>captura rápida</em> queda plegada para registros antiguos o cobros sueltos.</p>
<h4>Flujo de caja y costo final</h4>
<p>La pestaña <strong>Flujo de caja</strong> proyecta 12 semanas (puedes cambiar el inicio y el número de semanas):</p>
<ul>
<li><strong>Cobros:</strong> neto de las estimaciones, en su fecha real, estimada o fecha + días de cobro del contrato.</li>
<li><strong>Pagos:</strong> saldo pendiente de compromisos y costo real ya registrado.</li>
<li><strong>Recurrentes:</strong> nómina, renta, seguros y servicios; se capturan una vez con su frecuencia.</li>
</ul>
<p>La tabla muestra el neto y el <strong>acumulado</strong> por semana; si baja de cero se pinta en rojo y aparece un aviso de hueco de caja. El <strong>costo final estimado</strong> suma costo real + comprometido + trabajo restante no cubierto, y lo compara con el presupuesto vigente.</p>
<h4>Qué calcula</h4>
<table class="tabla manual-tabla">
<thead><tr><th>Sigla</th><th>Significa</th></tr></thead>
<tbody>
<tr><td><strong>Presupuesto vigente</strong></td><td>El presupuesto de la partida más el costo de las órdenes de cambio aprobadas, ejecutadas o cerradas de sus actividades.</td></tr>
<tr><td><strong>PV</strong></td><td>Valor programado: presupuesto × avance que el programa dice que debería llevarse hoy.</td></tr>
<tr><td><strong>EV</strong></td><td>Valor ganado: presupuesto × avance real de las actividades.</td></tr>
<tr><td><strong>AC</strong></td><td>Costo real capturado.</td></tr>
<tr><td><strong>CPI</strong></td><td>EV ÷ AC. Menor a 1 = se gasta más de lo que se avanza.</td></tr>
<tr><td><strong>SPI</strong></td><td>EV ÷ PV. Menor a 1 = atraso.</td></tr>
<tr><td><strong>EAC</strong></td><td>Costo final estimado = presupuesto ÷ CPI.</td></tr>
</tbody>
</table>
<p>El avance de cada partida se pesa por la duración de sus actividades, igual que la <a href="#curvas">Curva S</a>, y la <strong>curva de costos</strong> de la pestaña Resumen sale de esa misma Curva S (PV y EV por semana contra el costo real y lo estimado acumulados). Si el CPI baja de 1 se enciende un aviso en la <a href="#inicio">Salud del proyecto</a>.</p>
HTML],

['id' => 'compartir', 'titulo' => 'Compartir en solo lectura', 'icono' => 'fa-share-nodes', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Dos formas de enseñar el proyecto a alguien <strong>sin crearle usuario</strong>. En ambas cualquiera que tenga el enlace lo ve, así que compártelo solo con quien debe verlo; puedes <strong>revocarlo</strong> cuando quieras.</p>
<h4>Enlace para el cliente</h4>
<ol>
<li>En <em>Proyecto → Compartir en solo lectura</em> escribe para quién es (una nota tuya), elige cuánto dura (7 a 90 días) y qué secciones ve: <strong>avance</strong> (con Curva S, avance por partida y las próximas tres semanas), <strong>fotos</strong> y <strong>reportes diarios</strong>.</li>
<li>Pulsa <em>Crear enlace</em> y <em>Copiar</em>. Mándalo por correo o mensaje.</li>
</ol>
<p>La página no muestra costos, nombres del personal ni documentos. La tabla indica cuántas veces se abrió y cuándo fue la última. Al vencer o revocarse, el enlace deja de funcionar.</p>
<h4>Calendario en el celular (.ics)</h4>
<p>Crea una <em>suscripción</em> y úsala en <em>Agregar calendario desde URL</em> (Google Calendar), <em>Añadir calendario con suscripción</em> (iPhone) u Outlook; en el celular también puedes pulsar <em>Suscribir</em>. Trae las actividades pendientes de la semana pasada a las próximas 4 semanas, <strong>todos los hitos</strong> y la fecha límite de los <a href="#rfi">RFI</a> abiertos, y se actualiza solo (cada pocas horas, según tu calendario). No caduca; se corta revocándola. También hay un atajo en el <a href="#calendario">Calendario</a>.</p>
HTML],

['id' => 'calendario', 'titulo' => 'Calendario', 'icono' => 'fa-calendar-days', 'roles' => $todos, 'herr' => 'calendario', 'cuerpo' => <<<'HTML'
<p>Vista mensual de las actividades del programa.</p>
<ul>
<li>Usa <strong>Anterior</strong>, <strong>Hoy</strong> y <strong>Siguiente</strong> para cambiar de mes.</li>
<li>Cada día muestra las actividades que caen en él, con su porcentaje y el color de su estatus.</li>
<li>Debajo, <em>Actividades del Mes</em> lista código, nombre, partida, progreso, estatus y cuántos días caen en el mes. Desde ahí puedes <strong>Editar</strong> una actividad sin salir del calendario.</li>
<li>El botón <strong>Crear Actividad</strong> abre el formulario en una ventana.</li>
</ul>
<p>El calendario respeta la <strong>jornada semanal y los festivos</strong> de los Ajustes del proyecto.</p>
HTML],

['id' => 'editor', 'titulo' => 'Editor (gráficos)', 'icono' => 'fa-pen-ruler', 'roles' => $todos, 'herr' => 'graficos', 'cuerpo' => <<<'HTML'
<p>Un lienzo libre para hacer <strong>diagramas, croquis, esquemas y láminas</strong> con las mismas herramientas de dibujo del Vplan. Cada gráfico puede tener varias <strong>láminas</strong>, como una presentación.</p>
<h4>El listado</h4>
<p>Tiene dos vistas: <strong>Galería</strong> (tarjetas con la portada y las acciones en el menú <em>⋮</em>: descargar, duplicar, guardar como simbología, eliminar) y <strong>Lista</strong> (tabla detallada). La vista se recuerda para la próxima vez.</p>
<h4>Categorías</h4>
<p>El botón <strong>Categorías</strong> abre un pequeño CRUD para clasificar tus gráficos: crear, renombrar y eliminar (no se puede eliminar una categoría que algún gráfico use; los nombres no se repiten). El selector <em>Categoría</em> aparece al crear un gráfico (con la opción <strong>+ Nueva categoría…</strong> para crearla ahí mismo sin perder lo escrito) y en <em>Tamaño y fondo</em>. En el listado, los <strong>chips de categoría</strong> filtran los gráficos y se recuerdan por proyecto.</p>
<h4>Crear un gráfico</h4>
<ol>
<li>Pulsa <strong>Nuevo gráfico</strong>. La fecha se pone sola.</li>
<li>Escribe el <strong>nombre*</strong> y elige la <strong>categoría</strong> (opcional).</li>
<li><strong>Tamaño:</strong> elige la tarjeta con la proporción del papel (pantalla, papel a 300 dpi, redes) u <em>Personalizado</em>, la orientación y el ancho × alto en píxeles.</li>
<li><strong>Fondo:</strong> una plantilla (liso, retícula, milimetrado, papel de ingeniería, texturas, fondos oscuros…) o <em>Imagen propia</em>, que puedes ajustar (modo, zoom, posición, repeticiones, opacidad).</li>
<li>Se abre el editor. Puedes cambiar tamaño y fondo después con <strong>Tamaño y fondo</strong> (menú ⋯ del editor: se abre encima del lienzo, guarda antes lo pendiente y al aplicar vuelves a la misma lámina); el contenido se centra o se queda en la esquina, tú eliges.</li>
</ol>
<h4>La barra de herramientas</h4>
<table class="tabla manual-tabla">
<thead><tr><th>Grupo</th><th>Herramientas</th></tr></thead>
<tbody>
<tr><td><strong>Selección</strong></td><td>Seleccionar y mover (Esc), y selección múltiple con recuadro. Con Mayús o Ctrl + clic sumas marcas.</td></tr>
<tr><td><strong>Líneas</strong></td><td>Continua, discontinua, trazo y punto, punteada, polilínea (clic por punto, doble clic o Enter para terminar), lápiz libre, flecha y flecha doble. Mantén <strong>Mayús, Ctrl o ⌘</strong> para trazar en horizontal o vertical; el interruptor <strong>Ortogonal</strong> (F8) lo deja fijo.</td></tr>
<tr><td><strong>Formas</strong></td><td>Rectángulo, redondeado, elipse, triángulo, rombo, <strong>polígono</strong> (clic en cada vértice; doble clic, Enter o clic en el primer punto para cerrar), pentágono, hexágono, estrella, cruz, equis, palomita, flecha de bloque, chevron, trapecio y zona translúcida, más 22 formas extra (octágono, corazón, rayo, gota, globo de texto, bandera, flechas de bloque en cuatro direcciones, estrellas, etc.). Las líneas recuerdan el último color, grosor y opacidad usados.</td></tr>
<tr><td><strong>Texto y marcadores</strong></td><td>Texto, <strong>caja de texto</strong> (haz clic y escribe: el texto baja a la siguiente línea dentro del ancho de la caja y no se desborda a la derecha; el ancho se cambia con las asas laterales o en Propiedades, donde también puedes convertir un texto normal en caja), tabla (arrastra para dibujarla; doble clic en una celda para escribir; Tab pasa a la siguiente; al escalarla con las asas la letra crece o se reduce junto con ella y las filas se reajustan), rombo de restricción numerado (puede vincularse a una restricción real en Propiedades), círculo numerado, imagen, hipervínculo, vista 360 y símbolos. Las <strong>imágenes y símbolos</strong> se pueden <strong>espejar</strong> en horizontal o vertical desde Propiedades, con el menú contextual o con <kbd>Mayús</kbd> + <kbd>H</kbd> / <kbd>V</kbd>; también puedes cruzar un asa de esquina al lado opuesto. Con varias imágenes elegidas se refleja el conjunto completo (posiciones y giro) desde el panel Alinear.</td></tr>
<tr><td><strong>Más marcadores</strong></td><td>Desplegable junto a Símbolos: <strong>nube de revisión</strong> (arrastra para rodear una zona; etiqueta de revisión opcional), <strong>nota con puntero</strong> (arrastra desde el punto señalado hasta el texto; la flecha queda unida), <strong>globo de detalle</strong> (detalle y lámina), <strong>marca de sección</strong>, <strong>globo de eje</strong>, <strong>sello de estado</strong> (aprobado, rechazado, pendiente, en revisión, as-built o para construcción, con fecha opcional), <strong>cota de área y perímetro</strong> (clic en cada vértice y doble clic para cerrar; usa la escala calibrada), <strong>flecha de norte</strong>, <strong>barra de escala</strong> (largo y divisiones en Propiedades) y <strong>marcador vivo</strong> (restricción, actividad, punch o RFI del proyecto con su estado real y doble clic para abrirlo).</td></tr>
<tr><td><strong>Medir</strong></td><td>Traza dos puntos; la primera vez indicas cuánto mide en la realidad y esa será la escala de las demás medidas. Eliges la unidad (mm, cm, m, pulgadas), el <strong>tamaño de la cota</strong> y si las líneas y flechas nuevas muestran su longitud. Con <strong>Poner a las líneas</strong> se la aplicas a las ya dibujadas y con <strong>Aplicar tamaño</strong> igualas todas las cotas de la lámina. Mantén <strong>Mayús, Ctrl o ⌘</strong> (o activa «Ortogonal» con F8) para trazar en horizontal o vertical.</td></tr>
</tbody>
</table>
<h4>Panel derecho</h4>
<ul>
<li><strong>Propiedades:</strong> color de línea y de relleno, grosor, estilo de trazo, opacidad, tipo de letra, número, capa, comentario, etc. Cambian según la marca elegida. En imágenes y símbolos aparece <strong>Espejo</strong> (horizontal / vertical); en el rombo de restricción, la restricción vinculada; y en los marcadores nuevos, su texto, preset, área/perímetro o elemento vivo.</li>
<li><strong>Capas:</strong> organiza el dibujo; puedes ocultar o bloquear capas.</li>
<li><strong>Láminas:</strong> agrega y navega entre láminas (Av Pág / Re Pág).</li>
<li><strong>Símbolos:</strong> inserta imágenes de la biblioteca de símbolos y cajetines (cuadros de datos).</li>
<li><strong>Alinear:</strong> con varias marcas elegidas aparecen los botones para alinearlas y distribuirlas; también puedes <strong>agrupar</strong> (Ctrl + G) y desagrupar.</li>
<li><strong>Comentarios:</strong> el campo Comentario de una marca crea una insignia amarilla en el editor; no sale en las imágenes exportadas.</li>
<li><strong>Navegar:</strong> rueda o pellizco para el zoom; <kbd>Espacio</kbd> + arrastrar desplaza el plano con cualquier herramienta activa; <kbd>Mayús</kbd> + <kbd>2</kbd> (o el botón de la diana) enfoca la selección, y sin selección encuadra todo. En escritorio, el divisor entre el lienzo y el panel se arrastra para cambiar su ancho.</li>
</ul>
<h4>En tablet y celular</h4>
<ul>
<li>El editor ya se puede usar en el teléfono: la barra de herramientas y sus pestañas se abren con el botón <strong>Más</strong> de la barra inferior, y las propiedades con <strong>Panel</strong> (hoja inferior que se arrastra y se cierra con su asa o con ×).</li>
<li>La barra inferior trae Seleccionar, Línea, Forma, Texto, Guardar, Panel y Más.</li>
<li><strong>Pellizca con dos dedos</strong> para acercar; <strong>arrastra con dos dedos</strong> para moverte, aunque haya una herramienta activa. El doble toque acerca al punto o vuelve a encuadrar.</li>
<li>Las asas de las marcas son más grandes. Mantén pulsada una marca para abrir sus <strong>acciones</strong> (duplicar, orden, texto, comentario, borrar); en escritorio es el clic derecho.</li>
<li>Al editar un texto o una celda de tabla se abre una hoja con un campo de tamaño normal, así el teclado no tapa lo que escribes.</li>
<li><strong>Ampliar</strong> pone el lienzo a pantalla completa: la barra, el dock, los menús, la paleta de colores y las hojas siguen visibles encima del plano (antes desaparecían). Se sale con Esc o con el botón de cerrar de abajo a la izquierda.</li>
</ul>
<h4>Tablas vinculadas y símbolos que se actualizan solos</h4>
<ul>
<li>Las <strong>tablas de SheetFlow</strong> y del <strong>Punch list</strong> que insertes siguen conectadas a su origen: el gráfico las vuelve a leer al abrirse, al regresar a la ventana y cada 15 segundos, conservando posición, giro, opacidad y el tamaño que les diste.</li>
<li>Los <strong>símbolos y simbologías</strong> colocados se actualizan solos cuando editas su origen en la biblioteca.</li>
<li><strong>Líneas y polígonos:</strong> además de grosor y color, puedes ajustar el <strong>largo y la separación del trazo</strong> (discontinuas y punteadas) y <strong>editar los nodos</strong> de una línea, una polilínea o un polígono: moverlos, agregar uno nuevo sobre el segmento o quitarlo.</li>
</ul>
<h4>Hipervínculos</h4>
<ol>
<li>Elige la herramienta <strong>Hipervínculo</strong> y dibuja un área sobre el plano.</li>
<li>En Propiedades elige el tipo: <strong>enlace externo</strong> (Google Maps, una web, un correo) o <strong>sección del proyecto</strong> (Programa, una lámina de Vplan, un submittal, etc.).</li>
<li>Elige un <strong>icono</strong> (enlace, ubicación, documento, foto, video, bandera, información, estrella, número o sin icono), su color y tamaño (con deslizador o escribiendo el valor), y una etiqueta.</li>
<li>El área es invisible al exportar; el icono se ve en las páginas de lectura y <strong>no sale en el PDF</strong>. Si marcas <em>Incluir el icono al exportar</em>, sí sale en PNG, JPG y WebP. En el PDF solo viajan los enlaces externos (como área clicable).</li>
</ol>
<h4>Vista 360</h4>
<ol>
<li>Elige la herramienta <strong>Vista 360</strong> (junto al hipervínculo) y selecciona una <strong>foto 360</strong>: debe ser equirectangular (proporción 2:1), JPG, PNG o WebP, de al menos 1024 px de ancho y hasta 40 MB.</li>
<li>Dibuja el área sobre el plano. En Propiedades puedes ponerle etiqueta, icono y cambiar la foto con <em>Cambiar foto 360</em>.</li>
<li>La vista se abre desde la sección <a href="#view360">View360</a>.</li>
</ol>
<h4>Guardar y exportar</h4>
<ul>
<li><strong>Guardar:</strong> botón Guardar o Ctrl + S. También hay <em>autoguardado</em> (casilla en la barra). Si otra sesión modificó la lámina, el sistema te avisa antes de reemplazarla.</li>
<li><strong>Exportar</strong> (menú de la cabecera, junto al nombre): a PNG, JPG, WebP, PDF u ODP en un clic, o con <em>Con opciones…</em> el tamaño y calidad que elijas (el contenido se ajusta sin deformarse) y fondo transparente opcional en PNG/WebP. Con varias láminas, puedes exportar todas.</li>
</ul>
<h4>Atajos de teclado</h4>
<table class="tabla manual-tabla">
<thead><tr><th>Tecla</th><th>Acción</th></tr></thead>
<tbody>
<tr><td>Ctrl + Z / Ctrl + Y</td><td>Deshacer / rehacer</td></tr>
<tr><td>Ctrl + C / V / D</td><td>Copiar / pegar / duplicar</td></tr>
<tr><td>Ctrl + A</td><td>Seleccionar todo</td></tr>
<tr><td>Ctrl + G / Ctrl + Mayús + G</td><td>Agrupar / desagrupar</td></tr>
<tr><td>Ctrl + S</td><td>Guardar</td></tr>
<tr><td>Supr o Retroceso</td><td>Borrar lo seleccionado</td></tr>
<tr><td>Flechas (Mayús = 10 px)</td><td>Mover con precisión</td></tr>
<tr><td>F8</td><td>Activar o desactivar el modo ortogonal</td></tr>
<tr><td>Esc</td><td>Volver a Seleccionar</td></tr>
<tr><td>Rueda del mouse</td><td>Zoom sobre el lienzo</td></tr>
<tr><td>Ctrl + B / I / U</td><td>Negrita / cursiva / subrayado en texto</td></tr>
<tr><td>Mayús + H / Mayús + V</td><td>Espejar horizontalmente / verticalmente las imágenes y símbolos elegidos</td></tr>
</tbody>
</table>
HTML],

['id' => 'redactor', 'titulo' => 'Redactor (documentos)', 'icono' => 'fa-file-pen', 'roles' => $todos, 'herr' => 'redactor', 'cuerpo' => <<<'HTML'
<p>Escribe documentos como en Word o LibreOffice sin salir de la plataforma: informes, memorias, actas, oficios.</p>
<p>Primera vez: el botón <strong>Guía rápida</strong> (lista y editor) recorre la herramienta paso a paso; se muestra solo la primera vez y se repite cuando quieras. Al pasar el cursor por los términos con línea punteada (departamento, plantilla…) aparece su definición del glosario.</p>
<h4>Crear un documento</h4>
<ol>
<li>Pulsa <strong>Nuevo documento</strong> y captura el <strong>nombre*</strong>, la <strong>fecha*</strong> y el <strong>departamento</strong> (elige uno de la lista o escribe uno nuevo). La lista se agrupa por departamento.</li>
<li>Elige el <strong>corrector</strong> (Español, English o ambos), la <strong>hoja</strong> (Carta, A4, Oficio, Tabloide) y su orientación.</li>
<li>Si quieres, elige una <strong>plantilla</strong>. Además de oficio, minuta, informe de avance, memoria, RFI, orden de cambio, acta, incidente y lista de verificación, hay documentos de obra: <strong>bitácora de obra</strong>, <strong>reporte semanal</strong>, <strong>estimación de obra</strong>, <strong>control de submittals</strong>, <strong>reporte de no conformidad</strong> y <strong>procedimiento constructivo</strong>.</li>
</ol>
<h4>Herramientas</h4>
<ul>
<li><strong>Texto:</strong> fuente, tamaño, negrita, cursiva, subrayado, tachado, sub/superíndice, color, resaltado, alineación, viñetas, numeración, sangría, interlineado y estilos (títulos, cita, código).</li>
<li><strong>Cortar, copiar y pegar</strong> (también pegado sin formato; lo pegado desde Word o LibreOffice se limpia).</li>
<li><strong>Tablas:</strong> inserta con filas y columnas; con el cursor dentro aparecen agregar/quitar fila o columna, color de celda y eliminar tabla. <kbd>Tab</kbd> pasa a la siguiente celda.</li>
<li><strong>Imágenes</strong> (desde tu equipo, pegadas o gráficos del Editor; clic en la imagen para cambiar su tamaño y alineación) y <strong>figuras</strong> (rectángulo, círculo, triángulo, rombo, estrella, flecha, línea).</li>
<li><strong>Cuadro de texto</strong> (pestaña <em>Insertar</em>): una caja con ancho propio, fondo y borde, a la izquierda, a la derecha o centrada. El texto baja solo a la siguiente línea dentro de su ancho (no se desborda) y la caja crece en alto conforme escribes. Sale igual en PDF, Word y LibreOffice.</li>
<li><strong>Hipervínculos:</strong> a una página web, a un correo o a <em>cualquier sección o documento de la plataforma</em> (programa, láminas, gráficos, otros documentos…). <kbd>Ctrl</kbd>+clic abre el enlace al editar.</li>
<li><strong>Página:</strong> márgenes en cm (normal, estrecho, amplio, encuadernado o personalizados), numeración de páginas («Página N de M»), encabezado con nombre · departamento · fecha y <strong>salto de página</strong>.</li>
<li><strong>Buscar y reemplazar</strong> (<kbd>Ctrl</kbd>+<kbd>F</kbd>).</li>
</ul>
<h4>Ortografía</h4>
<p>Las palabras mal escritas se subrayan en rojo. <strong>Clic derecho</strong> sobre una de ellas para ver sugerencias, <em>Ignorar</em> o <em>Agregar al diccionario</em> (la palabra queda para todos los documentos del proyecto). Los diccionarios de español (México) e inglés van incluidos y funcionan sin internet.</p>
<h4>En tablet y celular</h4>
<p>El documento se edita igual que en escritorio. En <strong>tablet</strong> la barra se ve como una <strong>cinta compacta</strong>: las pestañas y una sola fila de herramientas que se desliza en horizontal (nada de varias filas ocupando media pantalla); el botón <strong>⌃</strong> a la derecha de las pestañas <strong>pliega la cinta</strong> para dejar solo las pestañas y recuperar el espacio, y el navegador recuerda cómo la dejaste. Los datos del documento (nombre, fecha, departamento) también van en una sola fila. El panel de <strong>páginas en miniatura</strong> (que en escritorio está a la izquierda) se sustituye por una <strong>barra debajo de la hoja</strong> con «Página X de Y» y las flechas para subir y bajar de página; se queda a la vista mientras escribes y el botón <strong>+</strong> agrega una página en blanco al final (para mover o eliminar páginas usa el panel de miniaturas en escritorio). En el <strong>celular</strong>, además, aparece abajo una <strong>barra fija</strong> con deshacer, rehacer, negrita, cursiva, viñetas, <em>Herramientas</em> y Guardar; <em>Herramientas</em> abre una <strong>hoja inferior</strong> con las pestañas, la cinta y los paneles, de modo que la hoja sigue a la vista. <strong>Pellizca con dos dedos</strong> sobre el texto para acercar o alejar y <strong>toca dos veces</strong> para ajustar la hoja al ancho. El botón <strong>Enfoque</strong> (pestaña <em>Diseño</em>) deja la hoja sola a pantalla completa; se sale con Esc o con el botón flotante de la esquina.</p>
<h4>Guardar y exportar</h4>
<p>Se guarda solo cada 30 segundos y con <kbd>Ctrl</kbd>+<kbd>S</kbd>. <strong>Exportar</strong> descarga Word (.docx), LibreOffice (.odt) o PDF con el nombre <code>Año_mes_día_Nombre</code>, y <strong>Imprimir</strong> abre el PDF listo para imprimir con la hoja, márgenes y numeración elegidos. La línea de corte de página en pantalla es aproximada; el PDF muestra la paginación exacta.</p>
HTML],

['id' => 'ensamblador-documentos', 'titulo' => 'Unir documentos (PDF)', 'icono' => 'fa-object-group', 'roles' => $todos, 'herr' => 'ensamble', 'cuerpo' => <<<'HTML'
<p>Une en <strong>un solo PDF no editable</strong> documentos del <strong>Redactor</strong> y PDF que subiste al <strong>Archivo</strong>: por ejemplo una memoria de cálculo más sus planos en PDF.</p>
<h4>Crear un ensamble</h4>
<p><em>Documentos y diseño › Unir documentos (PDF) › Nuevo ensamble</em>. Escribe el nombre, pulsa <strong>Agregar</strong> en cada documento y ordénalos con ▲ ▼. El PDF sale en ese orden.</p>
<h4>Que se actualice solo</h4>
<p>Con <strong>Guardar en Archivo</strong> el PDF queda en el Archivo del proyecto (puedes elegir carpeta). Si después cambias un documento original del Redactor o reemplazas un PDF fuente, ese archivo se <strong>regenera solo</strong> la próxima vez que se abra o descargue. Por ejemplo, si el título era verde y lo cambias a azul en el Redactor, el PDF del Archivo lo mostrará azul.</p>
<p class="manual-nota">Lo que descargas es un PDF común: ya no se actualiza ni conserva el vínculo. Si eliminas el ensamble, el PDF del Archivo se queda como está pero deja de actualizarse.</p>
HTML],

['id' => 'sheetflow', 'titulo' => 'SheetFlow (tablas)', 'icono' => 'fa-table-cells', 'roles' => $todos, 'herr' => 'sheetflow', 'cuerpo' => <<<'HTML'
<p>Crea <strong>tablas</strong> como en una hoja de cálculo (materiales, presupuestos, asistencias, registros) y úsalas en el <strong>Vplan</strong>, el <strong>Editor</strong> y el <strong>Redactor</strong> sin volver a capturarlas.</p>
<p>Primera vez: el botón <strong>Guía rápida</strong> (lista y editor) recorre la herramienta paso a paso, y los términos con línea punteada (SheetFlow, fórmulas, departamento…) muestran su definición al pasar el cursor.</p>
<h4>Crear una tabla</h4>
<ol>
<li>Pulsa <strong>Nueva tabla</strong> y captura el <strong>nombre*</strong>, la <strong>fecha*</strong> y el <strong>departamento</strong>; la lista se agrupa por departamento.</li>
<li>Elige el punto de partida: <strong>en blanco</strong>, una <strong>plantilla</strong> (control de materiales, presupuesto, restricciones, asistencia semanal, el programa de obra, estimación de obra, control de submittals, bitácora de obra, control de almacén, inspección de calidad o control de equipo) o <strong>importa</strong> un archivo <code>.xlsx</code>, <code>.ods</code> o <code>.csv</code> (primera hoja; la primera fila son los encabezados).</li>
</ol>
<h4>El editor</h4>
<ul>
<li><strong>Celdas:</strong> clic para elegir, arrastra o <kbd>Mayús</kbd>+flechas para varias; <kbd>Enter</kbd> o doble clic para editar; <kbd>Supr</kbd> borra. <kbd>Ctrl</kbd>+<kbd>C</kbd> / <kbd>V</kbd> copian y pegan, también desde Excel o LibreOffice. <kbd>Ctrl</kbd>+<kbd>Z</kbd> / <kbd>Y</kbd> deshacen y rehacen.</li>
<li><strong>Suma de la selección:</strong> al elegir varias celdas, la barra de abajo de la tabla muestra la <strong>suma</strong>, el promedio, la cuenta, el mínimo y el máximo de los números elegidos. Puedes combinar el rango con <strong>Ctrl/⌘+clic</strong> para añadir o quitar celdas sueltas (por ejemplo, sumar dos importes que no están juntos). En <strong>pantalla táctil</strong>, mantén pulsada una celda y arrastra para elegir el rango.</li>
<li><strong>Renglones y columnas:</strong> inserta arriba/abajo o a los lados, elimina, y ordena por la columna elegida. Hasta 30 columnas y 1 000 renglones.</li>
<li><strong>Tipo de columna:</strong> texto, número, moneda, porcentaje o fecha (da formato y alineación). Cada columna numérica puede tener un <strong>total</strong> al pie (suma, promedio, mínimo, máximo) y cualquier columna puede <strong>contar</strong>.</li>
<li><strong>Copiar, pegar y rellenar:</strong> al copiar y pegar dentro de la tabla las <strong>fórmulas ajustan sus referencias</strong> (si copias <code>=B2*C2</code> y pegas una fila abajo queda <code>=B3*C3</code>; el <code>$</code> fija fila o columna). Arrastra el <strong>cuadradito de la esquina</strong> de la selección para rellenar hacia abajo, arriba o a los lados: repite el contenido y, si eliges dos o más números o fechas, <strong>extiende la serie</strong>. <kbd>Ctrl</kbd>+<kbd>D</kbd> rellena hacia abajo y <kbd>Ctrl</kbd>+<kbd>R</kbd> hacia la derecha.</li>
<li><strong>Pegar solo valores o solo formato:</strong> en <em>Inicio › Pegar</em>; «Valores» pega el resultado sin fórmula y «Formato» pega colores, letra, bordes y formato de número sin tocar el contenido.</li>
<li><strong>Buscar y reemplazar:</strong> <kbd>Ctrl</kbd>+<kbd>F</kbd> abre el buscador; recorre las coincidencias, reemplaza una o todas (marca «En fórmulas» si quieres entrar en el texto de la fórmula).</li>
<li><strong>Filtrar e inmovilizar:</strong> el <strong>embudo</strong> de cada letra de columna abre la lista de valores para mostrar solo los que elijas (la barra inferior dice cuántos renglones se ven y permite quitar el filtro). En <em>Vista › Inmovilizar</em> congela los renglones de arriba y las columnas de la izquierda de la celda elegida, como en Excel.</li>
<li><strong>Formato de número y condicional:</strong> en <em>Inicio › Número</em> eliges decimales, miles, moneda, porcentaje o fecha para las celdas elegidas. En <em>Inicio › Condicional</em> defines reglas por rango (mayor, menor, igual, entre, contiene, duplicados, <strong>escala de color</strong> o <strong>barra de datos</strong>) que se ven también en el PDF, Excel y Vplan.</li>
<li><strong>Gráficos:</strong> elige un rango (primera columna = etiquetas, siguientes = series) y usa <em>Insertar › Gráfico › Crear</em>; se dibuja debajo de la tabla y sale en el PDF. La <strong>×</strong> del gráfico lo quita.</li>
<li><strong>Historial:</strong> el botón <em>Historial</em> guarda una copia al editar (como mucho una por minuto) y permite <strong>restaurar</strong> cualquier versión; la versión actual se conserva antes de volver atrás.</li>
<li><strong>Fórmulas:</strong> empieza con <code>=</code>. Operadores <code>+ − * / ^</code>, referencias como <code>C2</code> o <code>C2:C10</code> (el encabezado es la fila 1) y funciones de matemáticas, estadística, condicionales, texto, búsqueda, fechas y finanzas (en <em>Datos › Insertar función</em> hay ejemplos; el glosario de fórmulas de la tabla las lista). Con la fórmula abierta, <strong>haz clic en las celdas para insertar sus referencias</strong> (arrastra para un rango; un clic en la letra de la columna toma toda la columna). Al insertar o eliminar renglones y columnas las referencias se ajustan solas. Al elegir una función de <em>Datos › Insertar función</em>, sus referencias se adaptan a la <strong>columna y el renglón</strong> donde estás: si eliges <code>SUMA</code> en la columna B, suma los datos de B y no los de A.</li>
<li><strong>Ayudas de fórmula y edición como Excel:</strong> al escribir después de <code>=</code> aparecen <strong>sugerencias</strong> de funciones (nombre, argumentos y qué hacen); <kbd>Enter</kbd> o <kbd>Tab</kbd> las aceptan y <kbd>Esc</kbd> cierra. Junto a la barra se ve el <strong>resultado en vivo</strong> de la fórmula y, si hay error, su explicación. <kbd>F4</kbd> fija la referencia bajo el cursor (<code>A1 → $A$1 → A$1 → $A1</code>) y <em>Datos › Funciones…</em> abre un buscador con todas las funciones y su sintaxis. El cuadro de la izquierda de la barra acepta <code>C5</code> o <code>A1:C10</code> para saltar. Arrastra el borde del <strong>número de fila</strong> para cambiar el alto (doble clic: automático), usa <strong>Ajustar texto</strong> y <kbd>Alt</kbd>+<kbd>Enter</kbd> para varias líneas, y el <strong>clic derecho</strong> abre el menú de insertar, eliminar, combinar y formato. <kbd>Ctrl</kbd>+flechas salta al borde de los datos.</li>
<li><strong>Fórmulas del proyecto:</strong> la tabla puede leer el programa de obra sin copiar datos: <code>=AVANCE("1.2.3")</code> (avance de la partida o actividad), <code>=INICIO("1.2.3")</code>, <code>=FIN("1.2.3")</code>, <code>=DIAS.REST("1.2.3")</code> (días naturales que faltan para su fin, negativos si ya pasó), <code>=PARTIDA("1.2.3")</code> (nombre) y <code>=TIPO("1.2.3")</code> (partida o actividad). Se busca por código o por nombre.</li>
<li><strong>Celdas combinadas:</strong> elige varias celdas y usa <em>Inicio › Combinar</em> (une el rectángulo, conserva el valor de la esquina superior izquierda y centra) o <em>Separar</em> para deshacerlo. Se ven igual en la tabla, el PDF, el Redactor y Excel; en Vplan y CSV solo queda el valor de la esquina. No se pueden ordenar tablas con celdas combinadas.</li>
<li><strong>Formato de celdas</strong> (pestaña <em>Inicio</em>): tamaño de letra, negrita, cursiva, subrayado, color de letra y de relleno, alineación y <strong>bordes</strong> (todos, exterior, arriba, abajo, izquierda, derecha o ninguno, con color, grosor y estilo: continuo, guiones, puntos o doble). El ancho de cada columna se cambia arrastrando el borde de su letra.</li>
<li><strong>Imagen en una celda:</strong> pestaña <em>Insertar › Insertar en celda…</em> (logotipos, fotos). La imagen se ve también en el PDF, Excel y las tablas del Redactor.</li>
<li><strong>Funciones condicionales:</strong> <code>SI, Y, O, NO, SI.ERROR, SUMAR.SI, CONTAR.SI, PROMEDIO.SI</code>; en <em>Datos › Insertar función</em> hay un ejemplo de cada una. Por ejemplo <code>=SI(E2&gt;=D2;"Completo";"Pendiente")</code> o <code>=SUMAR.SI(B2:B9;"Estructura";E2:E9)</code>.</li>
<li><strong>Estilo de la tabla</strong> (pestaña <em>Vista</em>): color del encabezado y de su texto, renglones alternos, líneas de cuadrícula y zoom.</li>
<li>Se guarda solo unos segundos después de cada cambio y con <kbd>Ctrl</kbd>+<kbd>S</kbd>. <strong>Exportar</strong> descarga Excel (.xlsx), CSV o PDF, o abre el PDF para imprimir. También puedes descargar el archivo propio <strong>.sheetflow</strong> (con su icono rosa en la sección Archivo) y volver a importarlo con <em>Nueva tabla</em>.</li>
</ul>
<h4>Tabla inteligente y tipos de captura</h4>
<ul>
<li>En <em>Nueva tabla › Tabla inteligente</em> un constructor guiado te deja nombrar la tabla, elegir el <strong>tipo y el color de encabezado de cada columna</strong>, reordenarlas y definir cuántos renglones vacíos trae.</li>
<li>Además de texto, número, moneda, porcentaje y fecha, una columna puede ser <strong>lista</strong> (menú desplegable con hasta 20 opciones que defines en <em>Datos › Columna</em>), <strong>casilla</strong> (✔ o vacío) o <strong>semáforo</strong> (Verde, Amarillo, Rojo con su color).</li>
<li>Esos controles funcionan también cuando la tabla se edita desde una lámina del Vplan: la lista solo acepta sus opciones, la casilla se marca con un clic y el semáforo se pinta del color elegido.</li>
</ul>
<h4>En tablet y celular</h4>
<p>La tabla se edita también desde el celular. En <strong>tablet</strong> las pestañas y la barra de herramientas van en una <strong>cinta compacta de una sola fila</strong> que se desliza en horizontal, con el botón <strong>⌃</strong> a la derecha para plegarla y dejar solo las pestañas (se recuerda en el navegador). En <strong>tablet</strong>, toca una celda para elegirla y tócala otra vez para <strong>escribir en ella misma</strong> (como en Excel), con el campo agrandado para el dedo. En <strong>celular</strong>, al tocarla por segunda vez se abre una <strong>hoja inferior</strong> con la referencia (por ejemplo <code>C5</code>) y un campo grande, así el teclado no tapa la tabla; <kbd>Enter</kbd> guarda y baja de renglón. <strong>Pellizca con dos dedos</strong> sobre la tabla para el zoom (el mismo del control de <em>Vista</em>).</p>
<h4>Que se adapte a cualquier tamaño</h4>
<ul>
<li><strong>Vplan:</strong> la letra de la tabla se calcula para llenar el bloque. Si el bloque es pequeño, la letra se reduce hasta que todo quepa; si lo agrandas, <strong>crece</strong> (hasta 48 pt) en lugar de dejar un texto diminuto en un cuadro enorme. Lo mismo ocurre en el PDF de la lámina.</li>
<li><strong>Editor:</strong> al escalar una tabla con las asas de la esquina, la <strong>letra se escala con ella</strong> y los renglones se reajustan para que el texto siempre quepa. Si solo estiras un lado, la letra cambia a la mitad del camino.</li>
<li><strong>Vista de la tabla:</strong> el tamaño de la letra sigue el ancho disponible de la pantalla, así que se lee bien en un monitor grande y no se desborda en el celular.</li>
</ul>
<h4>Siempre al día: cambios en tiempo real</h4>
<ul>
<li>Cuando alguien modifica una tabla vinculada (en SheetFlow o desde una lámina del Vplan), las demás vistas <strong>se actualizan solas</strong> sin que tengas que recargar: la lámina del Vplan y la vista de la tabla consultan los cambios cada pocos segundos y se refrescan (conservan tu posición en la página). Si estás escribiendo en un campo o tienes un diálogo abierto, esperan a que termines para no interrumpirte.</li>
<li>El <strong>Editor</strong> vuelve a leer las tablas vinculadas al regresar a su ventana y cada 15 segundos; respeta el tamaño y la letra que les diste, y deja el gráfico marcado como «sin guardar» para que conserves el cambio con <kbd>Ctrl</kbd>+<kbd>S</kbd>.</li>
<li>El <strong>Redactor</strong> las actualiza al abrir, ver y exportar el documento (no se recarga solo para no hacerte perder lo que estás escribiendo).</li>
</ul>
<h4>Usar la tabla en otras herramientas (vínculos vivos)</h4>
<ul>
<li><strong>Vplan:</strong> en SheetFlow (<em>A Vplan</em>) o en <em>Vplan › Tablas adicionales › Crear desde SheetFlow</em> se crea una tabla vinculada (hasta 8 columnas y 200 renglones) que luego agregas a las láminas. Lo que cambies en SheetFlow se ve en la lámina, y lo que edites en la lámina se escribe en SheetFlow (no se pueden editar celdas con fórmula ni el renglón de totales desde la lámina).</li>
<li><strong>Redactor:</strong> <em>Insertar › Tabla › Origen › Tablas de SheetFlow</em>. La tabla se actualiza sola al abrir, ver y exportar el documento; para cambiarla, edítala en SheetFlow.</li>
<li><strong>Editor:</strong> panel <em>Símbolos › Tablas de SheetFlow</em>. Se actualiza al abrir el gráfico (guarda para conservar el cambio) y la puedes mover y cambiar de tamaño.</li>
</ul>
<p class="manual-nota">Si borras la tabla de SheetFlow, la de Vplan se queda con sus últimos datos y las del Redactor y el Editor con lo último que se guardó.</p>
HTML],

['id' => 'simbolos', 'titulo' => 'Símbolos', 'icono' => 'fa-shapes', 'roles' => $todos, 'herr' => 'graficos', 'cuerpo' => <<<'HTML'
<p>Está en la segunda pestaña del <strong>Editor</strong> (<em>Documentos y diseño › Editor › Símbolos, estampas y cajetines</em>). La <strong>biblioteca de símbolos</strong> del proyecto: imágenes reutilizables que insertas en el Vplan y en el Editor (cámaras, extintores, tableros, señales…).</p>
<ul>
<li><strong>Nuevo símbolo:</strong> escribe el <em>nombre*</em>, una categoría y sube la imagen (PNG con fondo transparente o SVG funcionan mejor). Pulsa <strong>Agregar símbolo</strong>.</li>
<li><strong>Importar símbolos:</strong> sube un <strong>.zip</strong> de biblioteca o varias imágenes de una vez. <strong>Exportar biblioteca</strong> descarga la tuya para reusarla en otro proyecto.</li>
<li>Puedes <strong>cambiar la imagen</strong> o eliminar un símbolo propio. Los <em>incluidos con la aplicación</em> sirven para todos los proyectos y no se editan.</li>
<li>La pestaña <strong>Materiales</strong> se genera sola con las imágenes del catálogo: muestra el nombre del material y su especialidad como categoría. Se actualiza al crear, editar o eliminar un material; no se edita desde aquí (usa «Editar material»).</li>
<li>El botón <strong>Guía rápida</strong> de la cabecera recorre la biblioteca paso a paso (pestañas, importación, estampas); el número azul de cada tarjeta dice en cuántas láminas se usa el símbolo.</li>
</ul>
<h4>Cajetines</h4>
<p>Un <strong>cajetín</strong> es el cuadro de datos de un plano (proyecto, título, fecha, revisión…) que insertas de un clic. Cada <strong>renglón</strong> tiene un <em>título</em> (a la izquierda) y un <em>dato</em> (a la derecha). El dato puede ser un texto fijo o un <strong>dato del proyecto</strong> que se llena solo: elígelo con el selector <em>＋ Dato del proyecto…</em> (nombre del proyecto, días restantes, fecha, avance, SPI, restricciones activas…) y aparecerá como una ficha; no hace falta escribir llaves ni códigos. Puedes añadir, quitar y mover renglones, empezar con una <em>plantilla</em> y ver abajo la <strong>vista previa con datos reales</strong>.</p>
<h4>Estampas inteligentes</h4>
<p>Una <strong>estampa</strong> es un bloque que colocas en una lámina del Vplan y que <strong>se actualiza solo</strong>. Está hecha de <em>etiquetas</em>, y cada etiqueta junta un texto antes (<em>prefijo</em>), un <em>dato</em> del proyecto (la fecha, el avance, una actividad, las restricciones…) y un texto después (<em>sufijo</em>). Por ejemplo: «Avance: » + <em>avance de la actividad</em> + « %».</p>
<ul>
<li><strong>Nueva estampa</strong> o <strong>empieza con un ejemplo</strong>: cajetín de plano, sello de estatus de actividad, etiqueta de restricción, pie de reporte con corte y SPI, semáforo de avance y <strong>Last Planner · Post-its del día</strong>.</li>
<li><strong>Tipos de etiqueta:</strong> <em>Campo inteligente</em>, <em>Texto</em>, <em>Semáforo</em> (verde, amarillo o rojo según dos umbrales que tú eliges) y <em>Actividades del día</em>.</li>
<li><strong>Texto con fichas:</strong> escribe el texto normal y usa los selectores <em>＋ Dato del proyecto…</em> (fecha, días restantes, avance, SPI…) y <em>＋ Atributo editable…</em>. Cada dato o atributo se muestra como una ficha dentro del texto; no hay que escribir <code>{…}</code> ni sintaxis de programación.</li>
<li><strong>Atributos editables:</strong> crea los tuyos con <em>+ Texto</em>, <em>+ Número</em> o <em>+ Fecha</em> (por ejemplo Contratista, Número de contrato o Fecha de entrega), con su valor por defecto y formato de fecha. Incluye los ya conocidos Revisión y Escala. Al insertar la estampa en una lámina del Vplan puedes cambiar sus valores <strong>solo para ese bloque</strong> desde <em>Propiedades</em>.</li>
<li><strong>Actividades del día (post-its):</strong> una tarjeta por cada actividad que cae en la fecha de hoy (o en una fecha fija). Eliges las partidas o el responsable, cuántas tarjetas, cuántas columnas, el color y qué datos muestra cada una. Cambia sola cada día; en fin de semana o festivo muestra el siguiente día hábil.</li>
<li>La <strong>vista previa</strong> a la derecha usa los datos reales del proyecto y te deja probar con otra actividad o fecha de corte.</li>
<li>En el <strong>lienzo de la estampa</strong> (estampas hechas con formas y textos) puedes <strong>pellizcar con dos dedos</strong> para acercar o alejar y <strong>tocar dos veces</strong> para volver a ajustar a la ventana; con un dedo arrastras y mueves los elementos como con el ratón.</li>
<li><strong>En el Vplan:</strong> abre una lámina → <em>Modo diseño</em> → pestaña <em>Insertar</em> → <em>Estampas inteligentes</em>. En <em>Propiedades</em> eliges la estampa, la fecha, la actividad de las etiquetas «de la actividad» y, si la estampa tiene, los valores de sus atributos editables para ese bloque. También sale en el PDF de la lámina.</li>
</ul>
HTML],

['id' => 'view360', 'titulo' => 'View360', 'icono' => 'fa-street-view', 'roles' => $todos, 'herr' => 'view360', 'cuerpo' => <<<'HTML'
<p>Crea <strong>gráficos interactivos</strong>: un plano con zonas que abren <strong>vistas 360</strong> del proyecto.</p>
<h4>Crear un gráfico interactivo</h4>
<ol>
<li>Pulsa <strong>Crear gráfico interactivo</strong>.</li>
<li>Escribe la <strong>fecha*</strong>, el <strong>nombre del gráfico*</strong> y la <strong>versión</strong> (por ejemplo v1.0).</li>
<li>Elige el <strong>fondo*</strong>: un <strong>PDF</strong> (se usa la primera página) o una <strong>imagen</strong>, de hasta 30 MB. Se carga como fondo del lienzo.</li>
<li>Se abre el <a href="#editor">editor</a> con el fondo puesto. Ahí dibujas lo que necesites y, con la herramienta <strong>Vista 360</strong>, marcas las zonas que abrirán una foto 360. Guarda al terminar.</li>
</ol>
<h4>El listado</h4>
<p>Cada fila tiene fecha, nombre y versión, y los botones <strong>Ver</strong> (abre el gráfico sin herramientas de edición), <strong>Editor</strong> (reabre el lienzo), <strong>Editar</strong> (cambia fecha, nombre y versión) y <strong>Eliminar</strong> (borra también el lienzo y sus archivos).</p>
<h4>La vista de lectura</h4>
<ul>
<li>El plano se muestra a todo el ancho con sus <strong>hipervínculos activos</strong>: las zonas se iluminan al pasar el cursor, con su icono y etiqueta.</li>
<li>Al hacer clic en una <strong>vista 360</strong>, aparece una tarjeta en el <strong>panel derecho</strong> con un visor vivo: <strong>arrastra</strong> para mirar alrededor (en celular, con dos dedos). Para acercar usa los botones + / − o <strong>Ctrl + rueda</strong>.</li>
<li>El botón <strong>Ver</strong> de la tarjeta abre el visor 360 a <strong>pantalla completa</strong> (se cierra con Esc o con el botón Cerrar). <strong>Cerrar</strong> quita la tarjeta del panel.</li>
<li>Puedes tener varias tarjetas abiertas a la vez; si abres la misma otra vez, te lleva a su tarjeta.</li>
</ul>
<h4>Acciones → Crear nota</h4>
<p>Debajo del gráfico, la sección <strong>Acciones</strong> permite <strong>Crear nota</strong>: escribe una descripción y se guarda con la fecha del día. Puedes editarla o borrarla (con confirmación); la más reciente queda arriba. Los visitantes pueden leer las notas, no escribirlas.</p>
<p class="manual-nota">El visor 360 necesita un navegador con WebGL (cualquier navegador moderno). Para convertir un PDF a imagen, el servidor debe tener instalado <code>pdftoppm</code> o Ghostscript.</p>
HTML],

['id' => 'comparador', 'titulo' => 'Comparador de documentos', 'icono' => 'fa-code-compare', 'roles' => $todos, 'herr' => 'comparador', 'cuerpo' => <<<'HTML'
<p>Pone <strong>dos imágenes o PDF</strong> uno sobre otro para ver qué cambió entre dos revisiones de un plano o documento.</p>
<h4>Elegir los documentos</h4>
<ul>
<li><strong>Documento A</strong> es la base (el fondo) y <strong>Documento B</strong> es el que se superpone y se mueve.</li>
<li>El selector <strong>Del proyecto</strong> reúne lo que ya vive en la obra: archivos de <a href="#archivos">Archivo</a>, <strong>láminas de Vplan</strong>, <strong>gráficos y símbolos del Editor</strong> y <strong>documentos del Redactor</strong> (se convierten a PDF al abrirlos). Así puedes comparar dos revisiones de un plano, una lámina con su versión anterior o dos versiones de un informe.</li>
<li>También puedes usar un archivo <strong>externo</strong> de tu equipo. Los externos se quedan en tu navegador mientras comparas; solo se suben si guardas la comparación.</li>
<li>En un PDF elige la <strong>página</strong> que quieres comparar. Las flechas ‹ › cambian de hoja sin perder las anotaciones: cada una pertenece a su página.</li>
<li>Si el documento A es de <strong>Archivo</strong> y tiene otra revisión, aparece <strong>Usar la revisión anterior en B</strong> para comparar las dos versiones con un clic.</li>
</ul>
<h4>Modos de comparación</h4>
<ul>
<li><strong>Deslizador:</strong> A a un lado y B al otro de una línea que arrastras (vertical u horizontal).</li>
<li><strong>Fundido:</strong> mezcla A y B con una barra de porcentaje.</li>
<li><strong>Diferencias:</strong> lo igual se apaga y lo distinto se ilumina. Ajusta la <strong>tolerancia</strong> para ignorar variaciones de escaneo, mira el <strong>porcentaje de área cambiada</strong> y salta entre zonas con ‹ ›.</li>
</ul>
<h4>Emparejar B con A</h4>
<p>Con <strong>Mover B</strong> arrastras el documento B (flechas del teclado para afinar), <strong>Ajustar B a A</strong> lo escala al tamaño de A, <strong>Restablecer B</strong> quita traslado, escala y giro, y el botón de flechas intercambia A y B. Rueda del ratón o pellizco = zoom; arrastrar o dos dedos = desplazar. En tablet y teléfono también funciona el doble toque para acercar.</p>
<h4>Anotar la comparación</h4>
<p>Activa <strong>Anotar</strong> y elige una herramienta:</p>
<ul>
<li><strong>Globo numerado:</strong> una marca con número y texto, unida al punto observado con una línea guía.</li>
<li><strong>Texto libre</strong>, <strong>flecha</strong>, <strong>línea</strong>, <strong>rectángulo</strong>, <strong>elipse</strong> y <strong>nube de revisión</strong>.</li>
<li><strong>Resaltador</strong> a mano alzada y <strong>rectángulo resaltado</strong> semitransparente.</li>
<li><strong>Medir</strong> una distancia y <strong>Área</strong> de un rectángulo. Pulsa <strong>Calibrar</strong>, dibuja una cota conocida del plano y escribe cuántos metros mide; desde ahí todas las medidas salen en m/cm y las áreas en m²/cm².</li>
<li><strong>Mano</strong> para mover la vista sin salir de Anotar.</li>
</ul>
<p>Elige color y grosor, activa <strong>Relleno</strong> si lo necesitas y usa <strong>Deshacer</strong>/<strong>Rehacer</strong> (Ctrl+Z / Ctrl+Shift+Z). Con la herramienta de selección puedes mover, redimensionar y borrar (Supr); <strong>Mayús+clic</strong> selecciona varias y se mueven juntas. <strong>Ctrl+C</strong>, <strong>Ctrl+V</strong> y <strong>Ctrl+D</strong> copian, pegan y duplican. Las anotaciones quedan fijas al documento A y a su página, y siguen el zoom.</p>
<h4>Revisión y seguimiento</h4>
<p>La <strong>lista</strong> de anotaciones se filtra por todas, abiertas o resueltas y puede mostrar las de todas las páginas. Al seleccionar un globo o texto se abre su <strong>detalle</strong>: autor, fecha, estado, respuestas y botones para <strong>Resolver/Reabrir</strong>, <strong>mover a otra página</strong>, <strong>duplicar</strong>, <strong>crear un pendiente de Punch list</strong> o <strong>abrir un RFI</strong> con el texto ya cargado. El modo <strong>presentación</strong> (icono de pantalla) oculta las barras y salta entre anotaciones con ← →.</p>
<h4>Páginas e informe</h4>
<p><strong>Páginas</strong> analiza hasta 80 hojas de A contra la misma hoja de B, marca el porcentaje de cambio de cada una y salta a ella al pulsar. <strong>PDF de cambios</strong> descarga una hoja por cada página que cambió. <strong>Informe</strong> resume los cambios, las anotaciones abiertas/resueltas, las medidas y las páginas analizadas.</p>
<h4>Guardar, historial y compartir</h4>
<p>Pulsa <strong>Guardar</strong>, escribe un nombre y una nota opcional. La comparación queda en <strong>Comparaciones guardadas</strong> con una miniatura; desde ahí puedes <strong>Abrirla</strong>, ver su <strong>Historial</strong>, <strong>Duplicarla</strong> o <strong>Eliminarla</strong>. Cada vez que vuelves a guardar se conserva la versión anterior y puedes restaurarla. Si usaste archivos externos de tu equipo, al guardar se sube una copia al proyecto (con revisión de seguridad y consumo de almacenamiento). Ven y edita quien la creó y el administrador; los demás pueden verla, exportarla y duplicarla.</p>
<p>Con <strong>Compartir</strong> se crea un <strong>enlace de solo lectura</strong> que abre la comparación sin iniciar sesión (con los documentos y las anotaciones, pero sin poder editarla). Puedes copiarlo, revocarlo o enviarlo por <strong>Telegram</strong> junto con el PDF a los destinos del proyecto.</p>
<h4>Descargar PDF</h4>
<p>Al final puedes exportar la comparación a PDF eligiendo tamaño de hoja, orientación, qué incluir (A y B como se ven, solo A o solo B) y el área (vista actual o documento A completo). Marca <strong>Incluir anotaciones, medidas y leyenda</strong> para que salgan los dibujos, las medidas y el texto/estado de los globos debajo de la imagen.</p>
HTML],

['id' => 'anotador', 'titulo' => 'Anotador de planos', 'icono' => 'fa-pen-nib', 'roles' => $todos, 'herr' => 'anotador', 'cuerpo' => <<<'HTML'
<p>Trabaja <strong>encima de un plano o documento PDF</strong>: anota, mide, marca áreas y volúmenes, inserta imágenes, estampas y firmas, y descarga el PDF anotado. Es distinto del <a href="#editor">Editor</a> (que crea dibujos desde cero) y del <a href="#comparador">Comparador</a> (que enfrenta dos revisiones).</p>
<h4>Abrir un documento</h4>
<ul>
<li>Elige <strong>Del proyecto</strong>: Archivo, láminas de Vplan, gráficos del Editor o documentos del Redactor (se convierten a PDF).</li>
<li>O sube un <strong>archivo externo</strong> (PDF, PNG, JPG, GIF o WEBP). La copia se guarda en el proyecto solo al guardar.</li>
<li>Si el PDF tiene varias hojas, usa las <strong>miniaturas</strong> o las flechas del pie para cambiar de página. Cada anotación pertenece a su página.</li>
</ul>
<h4>Anotar</h4>
<p>La barra superior reúne las herramientas: <strong>seleccionar</strong>, <strong>mano</strong> para mover la vista, <strong>globo numerado</strong>, <strong>texto</strong>, <strong>resaltador</strong>, <strong>rectángulo resaltado</strong>, <strong>flecha</strong>, <strong>línea</strong>, <strong>polilínea</strong> (tecla Y), <strong>rectángulo</strong>, <strong>elipse</strong>, <strong>nube de revisión</strong>, <strong>medir</strong>, <strong>área</strong>, <strong>polígono</strong>, <strong>volumen</strong>, <strong>imagen</strong>, <strong>símbolo</strong>, <strong>estampa</strong> y <strong>firma</strong>. Con la selección puedes mover, redimensionar, copiar (Ctrl+C), pegar (Ctrl+V), duplicar (Ctrl+D) y borrar (Supr). <strong>Mayús+clic</strong> selecciona varias. Al trazar líneas, flechas, medidas o polilíneas, mantén <strong>Mayús, Ctrl o ⌘</strong> para el tramo salga horizontal o vertical; el interruptor <strong>Ortogonal</strong> de la barra deja el modo fijo (útil en tabletas).</p>
<h4>Estilo de línea</h4>
<p>Antes de dibujar elige en la barra el <strong>color</strong>, el <strong>grosor</strong> (1–24), la <strong>opacidad</strong> y el <strong>tipo de línea</strong> (continua, punteada, guiones o guion y punto). Se aplica a lo nuevo y a la anotación seleccionada. La polilínea se cierra con doble clic o Enter; Retroceso quita el último vértice.</p>
<h4>Capas</h4>
<p>La pestaña <strong>Capas</strong> permite crear, renombrar, ordenar, ocultar, bloquear y atenuar capas. La capa activa recibe las anotaciones nuevas. Ocultar una capa también la excluye del PDF y de las medidas; bloquearla la deja visible pero sin poder seleccionarla.</p>
<h4>Símbolos</h4>
<p>En <strong>Insertar → Símbolos</strong> están los del proyecto, los de las imágenes de materiales (con su especialidad) y los predeterminados. Al elegir uno se copia al documento y se coloca con un clic; se mueve, escala y exporta como una imagen.</p>
<h4>Medir áreas y volúmenes</h4>
<ol>
<li>En <strong>Medidas</strong> pulsa <strong>Calibrar página</strong> y dibuja una cota conocida; escribe cuántos metros mide. La escala se guarda por página.</li>
<li>Con la página calibrada, las <strong>líneas y flechas nuevas</strong> muestran su longitud centrada en la línea. Puedes quitarla o ponerla por línea en <strong>Propiedades</strong> y aplicar la cota a las líneas ya dibujadas de esa página.</li>
<li><strong>Tamaño de las etiquetas</strong>: el deslizador del panel Medidas cambia todas las etiquetas del documento y, en Propiedades, cada etiqueta se ajusta de forma individual (30–300 %). Se aplica también a la miniatura y al PDF.</li>
<li><strong>Polígono</strong>: haz clic en cada vértice y cierra con doble clic o Enter. La etiqueta muestra el área y, si lo eliges en Propiedades, también el perímetro.</li>
<li><strong>Volumen</strong>: dibuja el polígono y escribe la <strong>profundidad</strong> en metros. El resultado es área × profundidad en m³. Puedes cambiarla en Propiedades.</li>
<li>La tabla de <strong>Medidas</strong> resume distancias (incluidas las líneas con cota), áreas y volúmenes, y suma áreas y volúmenes; <strong>CSV</strong> y <strong>Copiar</strong> llevan el cuadro a otros documentos.</li>
</ol>
<h4>Insertar imágenes, estampas y firmas</h4>
<ul>
<li><strong>Imagen</strong>: súbela desde el panel Insertar y haz clic en la página para colocarla. Se copia al proyecto y cuenta para el almacenamiento.</li>
<li><strong>Estampa inteligente</strong>: se elige de las creadas en Símbolos. Se genera una imagen con los datos del proyecto y se coloca sobre la hoja; si los datos cambian, vuelve a insertarla para refrescarla.</li>
<li><strong>Firma</strong>: dibújala o escríbela, guárdala en tu biblioteca (también sirve para el Redactor) y colócala. Lleva nombre, cargo y fecha. <strong>Finalizar firma</strong> guarda el documento, lo bloquea y descarga el PDF con la leyenda de firma y la huella del estado firmado. No es un certificado digital; es una firma visible con trazabilidad. Solo el administrador puede reabrir un documento firmado.</li>
<li><strong>Resaltar texto</strong>: en PDF con texto seleccionable elige la herramienta y selecciona el texto con el ratón; se resalta, subraya o tacha. En planos escaneados usa el resaltador rectangular.</li>
</ul>
<h4>Guardar, versiones y PDF</h4>
<p><strong>Guardar</strong> pide nombre y descripción. Cada vez que vuelves a guardar se conserva una versión anterior (máximo 20) que puedes restaurar desde <strong>Historial</strong>. <strong>PDF</strong> descarga el documento con todas las anotaciones aplanadas y, si hay medidas o firma, una hoja de leyenda. Quien creó el documento y el administrador pueden modificarlo; los demás pueden verlo y duplicarlo.</p>
HTML],

['id' => 'traductor', 'titulo' => 'Traductor', 'icono' => 'fa-language', 'roles' => $todos, 'herr' => 'traductor', 'cuerpo' => <<<'HTML'
<p>Traduce de <strong>español a inglés</strong> o de <strong>inglés a español</strong> un texto que escribas o un documento completo.</p>
<h4>Texto</h4>
<ol>
<li>Elige el idioma de origen y el de destino (el botón de flechas los intercambia; si ya hay traducción, la pasa al cuadro de origen).</li>
<li>Escribe o pega el texto (hasta 20,000 caracteres) y pulsa <strong>Traducir</strong>.</li>
<li>Con <strong>Copiar</strong> llevas el resultado al portapapeles. Se conservan los saltos de línea y las listas.</li>
<li>Con <strong>Exportar</strong> descargas ese mismo texto como documento: Word (.docx), PDF o texto (.txt), según el formato elegido al lado del botón. El archivo se llama <code>traduccion-EN-fecha</code> o <code>traduccion-ES-fecha</code>.</li>
</ol>
<h4>Documento</h4>
<p>En la pestaña <strong>Documento</strong> sube un archivo de hasta 20 MB y pulsa <strong>Traducir y descargar</strong>. El resultado se descarga con el mismo nombre más <code>_EN</code> o <code>_ES</code>; no se guarda en el servidor.</p>
<ul>
<li><strong>Word</strong> (.docx, .doc), <strong>Writer</strong> (.odt) y RTF: se traduce cada párrafo, también en tablas, encabezados y pies. Se conserva el estilo del párrafo; el formato interno (una palabra en negritas) puede perderse.</li>
<li><strong>Excel</strong> (.xlsx, .xls), <strong>Calc</strong> (.ods) y CSV: se traducen las celdas de texto; fórmulas, números y fechas no cambian.</li>
<li><strong>PowerPoint</strong> (.pptx, .ppt) e <strong>Impress</strong> (.odp): se traduce el texto de cada diapositiva y sus notas.</li>
<li><strong>PDF</strong>: se entrega un PDF nuevo con el texto traducido (sin el diseño original). Un PDF escaneado, sin texto seleccionable, no se puede traducir.</li>
<li><strong>TXT</strong> y Markdown: se traducen línea por línea.</li>
</ul>
<h4>Plano en el lugar</h4>
<p>La pestaña <strong>Plano en el lugar</strong> conserva el diseño del PDF y escribe la traducción <strong>encima de cada texto, en su misma posición</strong>, incluidos los rótulos rotados. El PDF no se sube al servidor: solo se envían los textos al motor. Elige el fondo (blanco, color automático del plano o sin fondo), el rango de páginas y pulsa <strong>Traducir plano</strong>; revisa la vista previa y descarga el PDF.</p>
<ul>
<li>Funciona con PDF que tengan <strong>texto seleccionable</strong>; un plano escaneado o con el texto convertido a curvas no se puede traducir en el lugar.</li>
<li>Las páginas traducidas quedan como imagen: no conservan texto seleccionable, pero mantienen el tamaño y la posición original.</li>
<li>Si el texto traducido no cabe, se reduce la letra; las etiquetas muy largas pueden invadir el espacio vecino.</li>
</ul>
<p class="manual-nota">La traducción es automática: revísala antes de usarla en contratos, especificaciones o documentos oficiales. Los formatos .doc, .xls, .ppt y .rtf se entregan convertidos a .docx, .xlsx y .pptx. Traducir documentos requiere permiso de descarga.</p>
HTML],

['id' => 'ajustes', 'titulo' => 'Ajustes del proyecto', 'icono' => 'fa-gear', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Configuración propia de cada proyecto. Se abre desde <em>Ajustes</em> en el menú del proyecto.</p>
<h4>Jornada semanal</h4>
<p>Define cuánto se trabaja cada día de la semana con un factor de <strong>0 a 1</strong> (1 = día completo, 0.5 = medio día, 0 = no laborable). El valor inicial es lunes a viernes = 1, sábado = 0.5 y domingo = 0. Con esto el sistema calcula las fechas de fin de las actividades. Pulsa <strong>Guardar Jornada</strong>. Solo el administrador puede modificarla.</p>
<h4>Festivos y paros</h4>
<p>Registra <strong>festivos</strong>, <strong>paros técnicos</strong> y <strong>suspensiones por clima</strong>: agrega la fecha y el tipo. Una actividad que cruza una de esas fechas la salta al calcular su fin.</p>
<h4>Almacenamiento</h4>
<p>Muestra cuánto del espacio del proyecto está usado y en qué (archivos, fotos, planos, fichas, logos). No cuenta lo que se genera al exportar.</p>
<h4>Idioma</h4>
<p>Cambia la interfaz entre Español e English.</p>
HTML],

['id' => 'exportar', 'titulo' => 'Exportar', 'icono' => 'fa-file-export', 'roles' => $gestion, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>El <strong>Centro de Exportación</strong> genera los documentos del proyecto. Los archivos se nombran solos como <code>AAAA_MM_DD_NombreUsuario.ext</code>.</p>
<p>Si necesitas emitir el documento con otra fecha (por ejemplo, el lunes siguiente), ajusta <strong>Fecha de emisión</strong> en «Nombre de los archivos». Esa fecha se usa en el nombre del archivo, la semana del 4WLA, el <code>UPDATED</code> de Vplan, el marcador <em>Hoy</em> de la Línea de tiempo, la línea <em>HOY</em> de las curvas y la fecha de MSR y presupuesto. No cambia las fechas del programa ni el avance capturado.</p>
<p>El check <strong>Mostrar «Corte» en el documento</strong> agrega la leyenda <code>Corte: 30/11/2026</code> a los PDF y hojas de cálculo; si no lo marcas, la etiqueta no aparece.</p>
<table class="tabla manual-tabla">
<thead><tr><th>Documento</th><th>Qué genera</th></tr></thead>
<tbody>
<tr><td><strong>Programa de obra</strong></td><td>Eliges el formato: <em>PDF ejecutivo</em> (Gantt + tabla en tabloide 11×17" horizontal, paginado según la duración), <em>Microsoft Project (.xml)</em> en formato MSPDI (ábrelo en Project y guárdalo como .mpp; no es un .mpp binario) o <em>ProjectLibre (.pod)</em>.</td></tr>
<tr><td><strong>4WLA</strong></td><td>Lookahead de 4 semanas: semana actual + 4 con X por día, PTA y limitaciones. Tabloide horizontal; en .xlsx / .ods queda editable. Eliges el formato y la <em>semana de referencia</em>.</td></tr>
<tr><td><strong>Vplan</strong></td><td>Plano con la tabla del programa, recovery y tablas adicionales; una lámina por página, al tamaño de hoja de cada lámina. Eliges la lámina.</td></tr>
<tr><td><strong>Last Planner</strong></td><td>Post-its de 7×7 cm por día y partida, en hojas carta con marcas de corte. Eliges la partida y las tarjetas por fila.</td></tr>
<tr><td><strong>Curvas de productividad</strong></td><td>Una curva con su tabla y gráfica, o la gráfica maestra con todas. PDF carta horizontal; .xlsx / .ods con tabla y gráfica.</td></tr>
<tr><td><strong>MSR</strong></td><td>Status de submittals y entrega de materiales con fotos. PDF en A4 horizontal; .xlsx / .ods editables.</td></tr>
<tr><td><strong>Línea de tiempo activa</strong></td><td>El Gantt diario agrupado por partida con casillas de <em>estado</em> (no iniciadas, en proceso, completadas —cualquier combinación—), «solo con restricción», icono de actividad y partida; y casillas de <em>meses</em>: sin marcar ninguno sale el rango completo del proyecto y con varios marcados un archivo por mes en un ZIP. PDF en una sola hoja del tamaño que haga falta, o .ods editable.</td></tr>
<tr><td><strong>Reportes de obra (PDF)</strong></td><td>Reporte diario (un día o un mes), Bitácora (por día, mes, departamento o importancia), Minutas (por importancia, día o mes), Submittals (uno, varios o todos), RFI (uno o varios, con sus láminas del Editor), Materiales (por especialidad, estatus de compra o entrega) y Evidencias (por día, semana, mes o actividad). Carta vertical; los filtros se combinan y los vacíos no filtran.</td></tr>
</tbody>
</table>
<p class="manual-nota">Solo administradores y clientes pueden exportar; los visitantes no.</p>
HTML],

['id' => 'acciones', 'titulo' => 'Acciones rápidas', 'icono' => 'fa-bolt', 'roles' => $todos, 'herr' => 'acciones', 'cuerpo' => <<<'HTML'
<p>En la parte baja del menú lateral, cuando estás dentro de un proyecto, las <strong>Acciones rápidas</strong> te muestran de un vistazo lo que requiere atención. Cada sección se despliega y muestra un contador con la cantidad pendiente; al pulsar un elemento vas directo a él.</p>
<ul>
<li><strong>Actividades de hoy</strong> y <strong>de la semana</strong>, con su avance.</li>
<li><strong>Restricciones activas</strong>.</li>
<li><strong>Bitácora · alta y crítica</strong>: los registros importantes.</li>
<li><strong>Últimas minutas</strong>.</li>
<li><strong>Submittals por aprobar</strong>.</li>
<li><strong>Materiales pendientes</strong>, <strong>actividades sin materiales</strong> y <strong>materiales sin asignar</strong> (los tres solo para quien gestiona el proyecto).</li>
</ul>
<p>El enlace <strong>Ver todas en otra pestaña</strong> abre la lista completa con todos los pendientes, y en cada sección <em>Ver todas (n) →</em> abre esa sección completa. Una sección sin pendientes indica «Nada pendiente».</p>
HTML],

['id' => 'seguimiento', 'titulo' => 'Seguimiento de pendientes', 'icono' => 'fa-list-check', 'roles' => $todos, 'herr' => 'seguimiento', 'cuerpo' => <<<'HTML'
<p>En <strong>Seguimiento</strong> (sección <em>Administración</em>, también se llega desde la campana de notificaciones) están todos los pendientes vencidos o por atender de la obra, reunidos de todos los módulos:</p>
<ul>
<li><strong>Actividades atrasadas</strong>: su fecha de fin ya pasó y no están al 100 %, y actividades que pasaron su fecha límite (<em>no después de</em> / <em>terminar antes de</em>).</li>
<li><strong>Restricciones</strong> activas con fecha límite vencida o con un recordatorio vencido o de hoy.</li>
<li><strong>Materiales</strong> con compra o entrega programada vencida (del catálogo y del MSR, sin duplicarse) y <strong>envíos de MSR</strong> pendientes o vencidos (materiales en revisión o por resubmitir).</li>
<li><strong>Submittals rechazados</strong> por resubmitir.</li>
<li><strong>Punch</strong> abierto o en proceso de severidad alta o crítica, o con fecha límite vencida.</li>
<li><strong>RFI</strong> abiertos con fecha límite vencida o que bloquean una actividad pendiente.</li>
<li><strong>Órdenes de cambio</strong> en estado <em>solicitada</em>, esperando aprobación.</li>
</ul>
<h4>Cómo se le da seguimiento</h4>
<ul>
<li><strong>Tomar</strong>: el pendiente pasa a <em>En atención</em> y queda asignado a ti.</li>
<li><strong>Asignar</strong>: elige a una persona con acceso al proyecto como responsable. Con «Sin responsable» vuelve a <em>Pendiente</em>.</li>
<li><strong>Posponer</strong>: 1, 3 o 7 días, o una fecha concreta. Sale de la campana y de «Por atender» hasta que vence la posposición; entonces vuelve solo.</li>
<li><strong>Nota interna</strong>: deja escrito qué se hizo o a quién se pidió; se ve en la tarjeta y en el historial.</li>
<li><strong>Descartar</strong>: con motivo (no aplica, duplicado, falso positivo u otro). Deja de contar y no se reabre solo; se puede reactivar desde la pestaña <em>Descartados</em>.</li>
<li><strong>Abrir módulo</strong>: va directo a la actividad, material, restricción o documento de origen para resolverlo ahí.</li>
</ul>
<p><strong>El origen manda:</strong> cuando el problema desaparece en su módulo (se completa la actividad, se entrega el material, se resuelve la restricción) el pendiente se <strong>cierra automáticamente</strong> y pasa a <em>Resueltos</em> con su fecha e historial. Si vuelve a aparecer, se reabre solo. Todas las acciones quedan registradas en el <strong>Historial</strong> de cada pendiente (quién, qué y cuándo).</p>
<p>Las pestañas <strong>Por atender</strong>, <strong>Vencidos</strong>, <strong>Míos</strong>, <strong>Pospuestos</strong>, <strong>Descartados</strong>, <strong>Resueltos</strong> y <strong>Todos</strong> se combinan con los filtros de tipo, severidad, responsable y búsqueda de texto. Solo quien gestiona el proyecto puede tomar, asignar, posponer, anotar, descartar o reactivar; el resto (y los visitantes con la herramienta permitida) consulta la lista en solo lectura.</p>
<p class="manual-nota"><strong>Notificaciones de la campana.</strong> La campana muestra los primeros pendientes activos del proyecto con su severidad y enlace directo a su tarjeta; los días de trabajo programado para hoy siguen en «Actividades de hoy» y las tendencias en «Alertas de portafolio». El proceso <code>bin/seguimiento_programado.php</code> sincroniza todos los proyectos una vez al día; sin cron lo hace la primera visita de un administrador.</p>
HTML],

['id' => 'historial', 'titulo' => 'Historial de cambios', 'icono' => 'fa-clock-rotate-left', 'roles' => $todos, 'herr' => 'historial', 'cuerpo' => <<<'HTML'
<p>En <strong>Historial de cambios</strong> (sección <em>Administración</em> de la barra del proyecto) queda registrado todo lo que se modifica en el proyecto: quién lo hizo, cuándo, qué cambió exactamente y en qué herramienta. El registro <strong>no se puede editar ni borrar</strong>.</p>
<p class="manual-nota"><strong>Solo cambios hechos a mano.</strong> Aquí aparece lo que el usuario cambia con las herramientas. Lo que calcula el sistema por sí solo —las fechas que se recalculan en las partidas, las actualizaciones automáticas al abrir una lámina o un documento, las tareas programadas y el bot de Telegram— no se registra ni ensucia la lista.</p>
<h4>Las tres pestañas</h4>
<ul>
<li><strong>Cambios pendientes</strong> (la que se abre): todo lo nuevo, esperando revisión.</li>
<li><strong>Cambios aceptados</strong>: lo que el administrador o el cliente ya validaron, con quién y cuándo lo aceptaron. Aquí también quedan los cambios que hace la IA, porque la IA nunca toca los datos sin que alguien la acepte.</li>
<li><strong>Cambios revertidos</strong>: los que se cancelaron, junto con el registro de lo que se revirtió.</li>
</ul>
<h4>Cada renglón muestra</h4>
<ul>
<li><strong>Fecha</strong> en que se hizo el cambio.</li>
<li><strong>Descripción del cambio</strong>: qué se creó, qué se modificó (con su valor anterior → nuevo) o qué se eliminó, quién lo hizo y a qué elemento afectó. Debajo, <em>Antes / después</em> despliega los valores completos.</li>
<li><strong>Herramienta</strong> donde ocurrió (Programa, Materiales, Archivo…) y el tipo de evento.</li>
<li><strong>Acciones</strong>: <em>Ver detalle</em> abre la herramienta justo en ese elemento; <em>Aceptar</em> lo pasa a «Cambios aceptados»; <em>Cancelar</em> devuelve los datos a como estaban antes de ese cambio.</li>
</ul>
<p class="manual-nota">Aceptar o cancelar solo lo hacen el administrador y el cliente que gestiona el proyecto; el visitante solo consulta.</p>
<h4>Filtros y descarga</h4>
<ul>
<li>Filtra por herramienta, evento, quién lo hizo, rango de fechas y texto libre.</li>
<li><strong>Aceptar todo</strong> (en la pestaña de pendientes) mueve de una vez todo lo que coincide con el filtro.</li>
<li><strong>Excel</strong> y <strong>PDF</strong> descargan la lista con esos mismos filtros, para administradores y clientes.</li>
</ul>
<h4>Cuándo no se puede cancelar</h4>
<p>Si el registro no conserva los valores antiguos, el botón lo explica y el cambio queda únicamente como registro. Al cancelar un borrado se recupera la fila, pero lo que colgaba de ella con borrado en cascada (fotos, relaciones, partidas hijas) no vuelve.</p>
<h4>Visibilidad para los visitantes</h4>
<p>Quien gestiona el proyecto decide si un visitante ve esta herramienta: en <em>Mi equipo</em>, marca <em>Historial de cambios</em> dentro de «Herramientas». Si no está marcada, la entrada desaparece de su menú y tampoco puede entrar por enlace directo.</p>
HTML],

['id' => 'integraciones', 'titulo' => 'Integraciones: API, Telegram y clima', 'icono' => 'fa-plug', 'roles' => ['admin', 'cliente'], 'herr' => null, 'cuerpo' => <<<'HTML'
<p>En <strong>Integraciones</strong> (menú Proyecto) conectas ProjectWeb con otras herramientas (Power BI, Excel, Zapier, Slack, un sistema propio…). Para recibir avisos y reportar avance desde el celular, mira la sección <a href="#telegram">Telegram</a>.</p>
<h4>API REST</h4>
<ul>
<li>Crea un <strong>token</strong> con un nombre que diga para qué es. Se muestra <em>una sola vez</em>: cópialo. Actúa como tú: ve y cambia lo mismo que tú en la web. Hazlo <strong>de solo lectura</strong> si la otra herramienta solo consulta, y ligado a un <strong>proyecto</strong> si no debe ver los demás. Puedes ponerle vigencia y revocarlo cuando quieras.</li>
<li>Se usa con la cabecera <code>Authorization: Bearer pw_…</code> en <code>/api/v1/…</code>. Puedes leer proyectos, partidas, actividades, restricciones, bitácora, punch, RFI, submittals, reportes y la Curva S; y escribir (con un token de escritura) el avance de una actividad, registros de bitácora, pendientes del punch y RFI.</li>
<li>La descripción completa (OpenAPI 3) está en <code>/api/v1/openapi</code> y se puede importar en Postman o Swagger. Límite: 120 peticiones por minuto por token.</li>
</ul>
HTML],

['id' => 'telegram', 'titulo' => 'Telegram: avisos, avance y fotos desde el celular', 'icono' => 'fa-paper-plane', 'roles' => ['admin', 'cliente'], 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Con el bot de Telegram trabajas desde el celular sin abrir la plataforma: recibes avisos de la obra, reportas avance, mandas fotos y anotas en la bitácora. Es gratis y no necesitas saber nada técnico.</p>
<h4>Conectar tu Telegram (1 minuto)</h4>
<ol>
<li>Entra a <strong>Integraciones</strong> (menú Proyecto) y pulsa <strong>Conectar mi Telegram</strong>.</li>
<li>Se abre Telegram con el bot de la plataforma: pulsa <strong>Iniciar</strong>. Listo, el bot te saluda con tu nombre.</li>
</ol>
<p>Si no hay botón porque Telegram no está activado en tu servidor, pídele al administrador que lo active una vez (se explica en la misma pantalla). Al abrir el chat verás el <strong>menú de comandos</strong> con lo que el bot sabe hacer.</p>
<h4>Recibir avisos</h4>
<ul>
<li><strong>En tu chat:</strong> en <em>Avisos de un proyecto</em> pulsa «Recibir avisos de este proyecto en mi chat».</li>
<li><strong>En el grupo de la obra:</strong> pulsa «Agregar a un grupo de la obra», elige el grupo en Telegram y confirma. Todos los del grupo verán los avisos.</li>
<li>Con <strong>Qué avisos recibe</strong> eliges cuáles llegan: nuevo RFI, cambio de estado, nuevo pendiente del punch list, nueva restricción, cambio de submittal, bitácora importante, alerta de clima y <strong>resumen de la obra cada mañana</strong>. Con <strong>Probar</strong> mandas un mensaje de prueba.</li>
<li><strong>Desde el aviso mismo puedes actuar</strong> (solo en tu chat, no en el grupo): en un pendiente del punch, los botones <em>Corregido</em> o <em>En proceso</em>; en un RFI, <em>Responder</em> (escribes la respuesta y pasa a Respondido); en un submittal, <em>Aprobado</em>, <em>A/AN</em> o <em>Resubmitar</em>. Todos llevan también <em>Ver en la web</em>. Quien no sea administrador ni gestiones el proyecto ve los botones pero no puede usarlos.</li>
</ul>
<h4>Reportar avance</h4>
<ol>
<li>En el chat con el bot escribe <code>/avance</code>. Te muestra las actividades de hoy y las atrasadas como botones (o busca una con <code>/avance muro</code>).</li>
<li>Toca la actividad y luego un porcentaje (0, 25, 50, 75, 90, 100) o <strong>escribe el número</strong> (por ejemplo <code>65</code>).</li>
</ol>
<p>El avance cambia igual que en el programa: 0 % queda sin iniciar, 100 % completada y lo demás en proceso. Con <code>/hoy</code> ves qué toca hoy.</p>
<h4>Mandar fotos</h4>
<p>Manda la foto al bot. Si ya elegiste una actividad con <code>/avance</code>, se guarda en ella; si no, el bot te pregunta a cuál pertenece con botones. La foto queda como <strong>evidencia</strong> (sección Evidencias) y lo que escribas como pie de foto será su descripción. Puedes mandar varias a la vez.</p>
<h4>Consultas: reporte ejecutivo, salud y PDF</h4>
<ul>
<li><code>/reporte</code> — reporte ejecutivo del día: actividades de hoy, atrasadas, restricciones activas con su detalle, recordatorios, materiales (envíos de submittal vencidos, submittals rechazados y entregas vencidas), punch list, órdenes de cambio por decidir, RFI, riesgos altos, contratos y equipo por vencer, clima guardado y semáforo. Trae botones para descargar el <strong>PDF ejecutivo</strong> o abrir la web. Con <code>/reporte pdf</code> lo manda directo en PDF.</li>
<li><code>/salud</code> — semáforo del proyecto: actividades atrasadas, restricciones, submittals con problema, punch, RFI, recursos, costos, seguridad y actividades en riesgo, solo los que no están en verde.</li>
<li><code>/pdf</code> — manda al chat el <strong>PDF del programa</strong> (Gantt) o del <strong>punch list</strong> para descargarlo o compartirlo desde el celular.</li>
<li><code>/clima</code> — pronóstico de hoy y mañana. <code>/proyecto</code> cambia de proyecto si tienes varios.</li>
</ul>
<h4>Notas</h4>
<ul>
<li><code>/nota</code> seguido del texto lo anota en la bitácora; puedes poner la importancia al inicio: <code>/nota alta: falta concreto</code>.</li>
</ul>
<p><strong>Quién puede qué:</strong> ver y consultar, cualquier persona con acceso al proyecto (menos visitantes). Reportar avance, mandar fotos y notas, y usar los botones de acción, solo el administrador o quien gestiona el proyecto, igual que en la web. Si cambias de teléfono, pulsa <em>Desconectar</em> y vuelve a conectar.</p>
<h4>Clima automático</h4>
<p>En Integraciones, <strong>Clima automático</strong> → <em>Activar</em>. El proyecto necesita su <em>ubicación</em> (ciudad o «lat,lon») en Ajustes del proyecto. Cada tarde (después de las 6 pm) se anota en la bitácora el clima del día (temperaturas, lluvia y viento) y, si mañana habrá lluvia o viento fuerte, el bot avisa con las actividades de exterior que caen ese día para reprogramarlas. <em>Probar ahora</em> lo ejecuta en el momento. Los datos vienen de Open-Meteo (gratis); solo se envía el nombre del lugar.</p>
<h4>Resumen de la obra cada mañana</h4>
<p>En Integraciones, <strong>Resumen de la obra</strong> → <em>Activar</em>. Después de las 6 am (o la hora configurada en el servidor) el bot manda a tus chats el reporte ejecutivo del día: clima, actividades de hoy, atrasadas, restricciones activas, materiales (envíos vencidos y submittals rechazados), punch list, órdenes de cambio, RFI, riesgos, contratos/equipo por vencer y el semáforo. Es el mismo contenido de <code>/reporte</code>. Si no hay nada relevante, no se manda nada; cada proyecto lo manda una vez al día. Para elegir quién lo recibe, marca la casilla <em>«Resumen de la obra cada mañana»</em> en los avisos de cada destino. <em>Probar ahora</em> lo manda en el momento.</p>
HTML],

['id' => 'personalizacion', 'titulo' => 'Personalizar el proyecto', 'icono' => 'fa-sliders', 'roles' => $todos, 'herr' => null, 'cuerpo' => <<<'HTML'
<p>Todo esto se ajusta a tu forma de trabajar. Lo de cada <em>proyecto</em> lo cambia quien lo gestiona; el <em>inicio</em> es de cada persona.</p>
<h4>Diseñar las listas (columnas, nombres y orden)</h4>
<p>En <strong>Submittals</strong>, <strong>Bitácora</strong>, <strong>Reporte diario</strong>, <strong>Punch list</strong> y <strong>Lookahead</strong> el botón <strong>Diseñar</strong> abre la lista de columnas: marca las que quieres ver, ponles el nombre que prefieras y ordénalas con ☰ o las flechas. <em>Restablecer</em> devuelve el diseño de siempre. En el Punch cada pendiente es una tarjeta, así que el diseño elige qué datos lleva. En el <strong>Lookahead</strong>, ID, Actividad, Limitaciones y los campos personalizados se acomodan antes o después de la rejilla fija de semanas (la fila «Semanas y días» del diseñador); también puedes arrastrar los encabezados en la tabla. <strong>% Comp</strong> y <strong>PTA</strong> se muestran, ocultan y renombran, pero siguen fijas dentro de la rejilla. El PDF y el Excel/ODS del Lookahead respetan ese diseño y llevan los campos personalizados visibles.</p>
<h4>Campos personalizados</h4>
<p>En <strong>Campos personalizados</strong> (menú Proyecto) la sección <strong>«Actividades del programa y Lookahead»</strong> reúne los campos que se comparten entre el Programa y el Lookahead; también puedes crear campos para punch, submittals, bitácora o reportes. Pueden ser texto, número, fecha o una lista de opciones. Cada campo puede llevar un <strong>color de título</strong> elegido con la paleta de colores de la app (Básicos, Maestra Pantone, Mis colores y gotero) o quedarse «Sin color»: se usa como fondo del encabezado de ese campo en Programa, Lookahead, Submittals, Bitácora y Reporte diario, en el título del chip del Punch y en los encabezados de Programa y Lookahead en PDF/Excel/ODS, con el texto en color de contraste automático. Salen como una columna más (se editan ahí mismo) y también en las fichas: actividad, punch (alta rápida y detalle), submittal, bitácora y parte diario. Se pueden <strong>filtrar</strong> y, en las listas, <strong>agrupar</strong>. En el programa y en el Lookahead filtran; la agrupación del programa ya son las partidas. Los campos de actividad también salen como columnas del Lookahead (acomodables alrededor de la rejilla) y en su PDF y Excel/ODS. También salen en el PDF del programa y en el del parte diario si tienen valor. Desde la tarjeta de esa sección puedes abrir el diseño de columnas del Programa y el del Lookahead aunque todavía no haya campos. El color del título de un campo también se puede cambiar directamente en <strong>Diseñar</strong> (por ejemplo, <em>Diseñar lookahead</em>) con el mismo selector de paleta y la casilla «Sin color».</p>
<p>Los campos nuevos se agregan solos a los diseños de columnas ya guardados. Si tienes campos creados antes y no los ves en una lista, pulsa <strong>Aplicar a las listas</strong> en la pantalla de Campos personalizados (o pide que se ejecute <code>php bin/reparar_campos.php</code>).</p>
<h4>Plantillas de proyecto</h4>
<p>Desde <strong>Plantillas de proyecto</strong> guardas la estructura de un proyecto terminado: partidas, actividades, dependencias, jornada, diseños, campos, catálogos y materiales (sin avance, reportes, fotos ni costos). Al crear un proyecto nuevo eliges la plantilla y las fechas se cuentan desde su inicio. Una plantilla también se puede aplicar a un proyecto vacío. El administrador puede compartirlas con todos.</p>
<p>También puedes crear una plantilla sin abrir un proyecto: en <strong>Empezar desde un tipo de obra</strong> eliges un proceso (videovigilancia, control de acceso, cableado, edificación, vivienda, nave industrial, remodelación o urbanización) y ajustas nombres y duraciones antes de guardarla. En <strong>Leer un proceso constructivo</strong> subes el pliego, la memoria o el procedimiento en PDF, Word, PowerPoint, OpenDocument o texto: el sistema detecta el tipo de obra y propone la plantilla. Esa lectura es local, sin IA ni internet; un PDF escaneado sin texto no se puede leer. Para procesos que no están en el catálogo, el administrador puede usar la app de escritorio: en el <strong>Ensamblador</strong> elige <em>Plantilla de proyecto</em>, revisa y aplica la propuesta y pulsa <em>Guardar como plantilla</em>.</p>
<h4>Marca del cliente</h4>
<p>En <strong>Marca del cliente</strong> subes el logo y eliges el nombre y dos colores. Al activarla, la marca se aplica en los PDF y hojas de cálculo de las herramientas que marques; también puedes elegir si aplica en PDF, en hojas (.xlsx/.ods) o en ambos. Si no marcas ninguna herramienta, no se pone en ningún archivo. Las herramientas con diseño propio (Vplan, Editor, Redactor, SheetFlow, Anotador) muestran un sello discreto. Las exportaciones XML/POD, CSV y Word/LibreOffice Writer del Redactor no llevan marca.</p>
<h4>Mi inicio</h4>
<p>En el inicio, <strong>Personalizar inicio</strong> te deja elegir qué bloques ves (resumen, actividades de hoy, atrasadas, proyectos recientes, novedades, accesos rápidos) y su orden. Solo afecta tu cuenta.</p>
HTML],

['id' => 'ayuda', 'titulo' => 'Consejos y solución de problemas', 'icono' => 'fa-life-ring', 'roles' => $todos, 'herr' => null, 'cuerpo' => <<<'HTML'
<h4>Buenas prácticas</h4>
<ul>
<li>Empieza siempre por el <strong>programa de obra</strong> (partidas y actividades): casi todas las demás herramientas se alimentan de él.</li>
<li>Configura primero la <strong>jornada y los festivos</strong> para que las fechas de fin salgan bien.</li>
<li>Vincula los <strong>materiales</strong> a las actividades para aprovechar el Planificador, el MSR y las Acciones rápidas.</li>
<li>Guarda a menudo en el editor (Ctrl + S) y usa Ctrl + Z si te equivocas.</li>
</ul>
<h4>Si algo no funciona</h4>
<ul>
<li><strong>No veo una herramienta:</strong> tu rol puede no usarla o quien administra tu cuenta no la activó. Pídeselo.</li>
<li><strong>No me deja subir un archivo:</strong> revisa el límite de tamaño de esa sección y el espacio libre del proyecto (Ajustes del proyecto).</li>
<li><strong>La sesión caducó:</strong> recarga la página e inicia sesión de nuevo.</li>
<li><strong>Un visor 360 queda en blanco:</strong> abre la página en un navegador actualizado con WebGL activado.</li>
<li><strong>Cualquier otra duda:</strong> los clientes pueden escribir desde <em>Soporte</em>, y los demás, a quien administra su cuenta.</li>
</ul>
HTML],

];
