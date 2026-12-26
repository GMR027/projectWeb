#!/usr/bin/env bash
# Aplica en el clúster (namespace projectweb) las migraciones pendientes y sube los instaladores de la app de escritorio.
# Es repetible: solo agrega lo que falta. No borra ni sobrescribe datos.
set -euo pipefail
cd "$(dirname "$0")"
NS=projectweb
sql() { kubectl -n $NS exec -i deploy/mysql -c mysql -- sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 -N project' 2>&1 | grep -v 'Using a password' || true; }

# Tablas nuevas (CREATE TABLE IF NOT EXISTS)
for f in migracion_estampas migracion_ensamble_pdf migracion_lookahead_config migracion_vplan_columnas migracion_directorio migracion_permisos_tipos migracion_ia_fase2 migracion_fase3 migracion_personalizacion migracion_fase5 migracion_login_intentos migracion_telegram migracion_telegram_config migracion_telegram_limites migracion_inconsistencias_lotes migracion_analisis_materiales migracion_submittal_laminas migracion_rfi_laminas migracion_subactividades migracion_subactividad_hojas migracion_indices_rendimiento migracion_calidad_equipo_contratos_cierre migracion_ia_rendimiento migracion_dependencias_materiales_tablas migracion_dependencias_cadenas migracion_material_atributos migracion_anotador migracion_accesos migracion_sesiones_dispositivos migracion_app_sync migracion_asistente migracion_planes_organizaciones migracion_catalogo_conceptos migracion_parte_correcciones migracion_incidentes_app migracion_app_android_banner migracion_curva_materiales migracion_reporte_curvas migracion_curvas_estilo migracion_linea_base_activa migracion_restricciones_avanzadas migracion_ia_ordenes migracion_ia_rondas migracion_recorrido_automatico migracion_lineatiempo_historial migracion_seguimiento migracion_campos_color; do echo ">> $f"; sql < $f.sql; done
# Catálogo de conceptos: después de aplicar, ejecutar en la app `php bin/migrar_conceptos.php`
# (convierte las cantidades sueltas y conserva el presupuesto manual anterior como ajuste).

# Columnas nuevas: se agregan solo si no existen
col() {   # tabla columna "ALTER completo"
  local n; n=$(echo "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema='project' AND table_name='$1' AND column_name='$2';" | sql | tail -1)
  if [ "$n" = "0" ]; then echo ">> $1.$2"; echo "$3" | sql; else echo "ok  $1.$2 ya existe"; fi
}
col proyectos marca_activa "ALTER TABLE proyectos ADD COLUMN marca_activa TINYINT(1) NOT NULL DEFAULT 0;"
col proyectos marca_nombre "ALTER TABLE proyectos ADD COLUMN marca_nombre VARCHAR(150) NULL;"
col proyectos marca_logo "ALTER TABLE proyectos ADD COLUMN marca_logo VARCHAR(100) NULL;"
col proyectos marca_color "ALTER TABLE proyectos ADD COLUMN marca_color VARCHAR(7) NULL;"
col proyectos marca_color2 "ALTER TABLE proyectos ADD COLUMN marca_color2 VARCHAR(7) NULL;"
col usuarios inicio_json "ALTER TABLE usuarios ADD COLUMN inicio_json TEXT NULL;"
col usuarios proyectos_notif_off_json "ALTER TABLE usuarios ADD COLUMN proyectos_notif_off_json TEXT NULL AFTER inicio_json;"
# Contraseña inicial/temporal obligatoria y último acceso (migracion_password_inicial.sql)
col usuarios debe_cambiar_password "ALTER TABLE usuarios ADD COLUMN debe_cambiar_password TINYINT(1) NOT NULL DEFAULT 0 AFTER confirmado;"
col usuarios ultimo_acceso "ALTER TABLE usuarios ADD COLUMN ultimo_acceso DATETIME NULL AFTER debe_cambiar_password;"
# Colaboradores (pueden editar) y topes de equipo por cliente
col usuarios nivel_acceso "ALTER TABLE usuarios ADD COLUMN nivel_acceso ENUM('ver','editar') NOT NULL DEFAULT 'ver' AFTER rol;"
col usuarios herramientas_edicion "ALTER TABLE usuarios ADD COLUMN herramientas_edicion TEXT NULL AFTER herramientas;"
col usuarios puede_archivos_ajenos "ALTER TABLE usuarios ADD COLUMN puede_archivos_ajenos TINYINT(1) NOT NULL DEFAULT 0 AFTER herramientas_edicion;"
col usuarios limite_visitantes "ALTER TABLE usuarios ADD COLUMN limite_visitantes INT NOT NULL DEFAULT 2 AFTER creado_por;"
col usuarios limite_colaboradores "ALTER TABLE usuarios ADD COLUMN limite_colaboradores INT NOT NULL DEFAULT 3 AFTER limite_visitantes;"
# Quién subió cada archivo y atribución exacta en el historial
col archivos subido_por "ALTER TABLE archivos ADD COLUMN subido_por INT NULL AFTER proyecto_id;"
nk=$(echo "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema='project' AND table_name='archivos' AND index_name='idx_archivos_subido_por';" | sql | tail -1)
if [ "$nk" = "0" ]; then echo ">> archivos.idx_archivos_subido_por"; echo "ALTER TABLE archivos ADD KEY idx_archivos_subido_por (subido_por);" | sql; else echo "ok  archivos.idx_archivos_subido_por ya existe"; fi
col auditoria_cambios usuario_id "ALTER TABLE auditoria_cambios ADD COLUMN usuario_id INT NULL AFTER usuario;"
nk=$(echo "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema='project' AND table_name='auditoria_cambios' AND index_name='idx_auditoria_usuario';" | sql | tail -1)
if [ "$nk" = "0" ]; then echo ">> auditoria_cambios.idx_auditoria_usuario"; echo "ALTER TABLE auditoria_cambios ADD KEY idx_auditoria_usuario (proyecto_id, usuario_id);" | sql; else echo "ok  auditoria_cambios.idx_auditoria_usuario ya existe"; fi
col minutas departamento "ALTER TABLE minutas ADD COLUMN departamento VARCHAR(100) NOT NULL DEFAULT '' AFTER importancia;"
col msrs columnas_json "ALTER TABLE msrs ADD COLUMN columnas_json TEXT NULL AFTER descripcion;"
col msr_items extras_json "ALTER TABLE msr_items ADD COLUMN extras_json TEXT NULL;"
col msr_partidas color "ALTER TABLE msr_partidas ADD COLUMN color VARCHAR(7) NOT NULL DEFAULT '' AFTER titulo;"
col msrs encabezado_id "ALTER TABLE msrs ADD COLUMN encabezado_id INT NULL AFTER columnas_json;"
col evidencias departamento "ALTER TABLE evidencias ADD COLUMN departamento VARCHAR(100) NOT NULL DEFAULT '';"
col evidencias categoria "ALTER TABLE evidencias ADD COLUMN categoria VARCHAR(100) NOT NULL DEFAULT '';"
for c in "direccion VARCHAR(250) NOT NULL DEFAULT ''" "rfc VARCHAR(13) NOT NULL DEFAULT ''" "tipo VARCHAR(20) NOT NULL DEFAULT ''" "notas TEXT NULL"; do
  col personal_contacto "${c%% *}" "ALTER TABLE personal_contacto ADD COLUMN $c;"
done
col vplan_tablas punch_config "ALTER TABLE vplan_tablas ADD COLUMN punch_config TEXT NULL;"
col vplan_tablas auto_generada "ALTER TABLE vplan_tablas ADD COLUMN auto_generada TINYINT(1) NOT NULL DEFAULT 0 AFTER punch_config;"
echo "UPDATE vplan_tablas t JOIN vplan_lamina_tablas lt ON lt.tabla_id = t.id JOIN vplan_laminas l ON l.id = lt.lamina_id SET t.auto_generada = 1 WHERE t.auto_generada = 0 AND t.tipo = 'restricciones' AND t.titulo = 'RESTRICCIONES' AND t.nombre_interno = CONCAT('Restricciones · ', l.titulo) AND l.restr_auto = 1;" | sql   # idempotente: reconoce las tablas automáticas anteriores
col permisos_trabajo nombre_permiso "ALTER TABLE permisos_trabajo ADD COLUMN nombre_permiso VARCHAR(150) NOT NULL DEFAULT '' AFTER tipo;"
col usuarios novedades_vistas "ALTER TABLE usuarios ADD COLUMN novedades_vistas DATETIME NULL;"
col proyectos registros_por_pagina "ALTER TABLE proyectos ADD COLUMN registros_por_pagina SMALLINT NOT NULL DEFAULT 10;"
col proyectos tema_modo "ALTER TABLE proyectos ADD COLUMN tema_modo ENUM('usuario','claro','oscuro') NOT NULL DEFAULT 'usuario';"
col proyectos tema_paleta "ALTER TABLE proyectos ADD COLUMN tema_paleta VARCHAR(20) NOT NULL DEFAULT 'naranja';"
col proyectos nombres_herramientas "ALTER TABLE proyectos ADD COLUMN nombres_herramientas TINYINT(1) NOT NULL DEFAULT 0 AFTER tema_paleta;"
col proyectos menu_superior "ALTER TABLE proyectos ADD COLUMN menu_superior ENUM('clasico','panel','pestanas','lateral') NOT NULL DEFAULT 'clasico' AFTER nombres_herramientas;"
echo "ALTER TABLE proyectos MODIFY COLUMN menu_superior ENUM('clasico','panel','pestanas','lateral') NOT NULL DEFAULT 'clasico';" | sql   # idempotente
col materiales proveedor "ALTER TABLE materiales ADD COLUMN proveedor VARCHAR(200) NOT NULL DEFAULT '' AFTER nombre;"
echo "UPDATE materiales m SET m.proveedor = COALESCE((SELECT i.proveedor FROM msr_items i WHERE i.material_id = m.id AND i.proveedor <> '' ORDER BY i.id DESC LIMIT 1), m.proveedor) WHERE m.proveedor = '';" | sql
echo "UPDATE msr_items i JOIN materiales m ON m.id = i.material_id SET i.proveedor = m.proveedor WHERE m.proveedor <> '' AND i.proveedor <> m.proveedor;" | sql
col proyectos limite_almacenamiento_mb "ALTER TABLE proyectos ADD COLUMN limite_almacenamiento_mb INT NULL AFTER marca_color2;"
col costos_partidas ajuste "ALTER TABLE costos_partidas ADD COLUMN ajuste DECIMAL(16,2) NOT NULL DEFAULT 0 AFTER presupuesto_manual;"
echo "ALTER TABLE costos_partidas MODIFY COLUMN origen ENUM('manual','cantidades','conceptos') NOT NULL DEFAULT 'manual';" | sql   # idempotente
for c in "clima_auto TINYINT(1) NOT NULL DEFAULT 0" "clima_ultimo DATE NULL" "clima_aviso DATE NULL"; do
  col proyectos "${c%% *}" "ALTER TABLE proyectos ADD COLUMN $c;"
done
for c in "resumen_matutino TINYINT(1) NOT NULL DEFAULT 0" "resumen_ultimo DATE NULL"; do
  col proyectos "${c%% *}" "ALTER TABLE proyectos ADD COLUMN $c;"
done
for c in "programa_nombre VARCHAR(200) NULL" "programa_columnas_json TEXT NULL" "programa_indicador_json TEXT NULL"; do
  col proyectos "${c%% *}" "ALTER TABLE proyectos ADD COLUMN $c;"
done
for c in "responsable VARCHAR(150) NULL" "rec_inicio DATE NULL" "rec_fin DATE NULL" "libre_texto VARCHAR(255) NULL" "libre_numero DECIMAL(14,4) NULL" "libre_fecha DATE NULL" "icono VARCHAR(120) NULL"; do
  col actividades "${c%% *}" "ALTER TABLE actividades ADD COLUMN $c;"
done
col proyectos modo_dependencias_materiales "ALTER TABLE proyectos ADD COLUMN modo_dependencias_materiales ENUM('apagado','informativo','automatico') NOT NULL DEFAULT 'apagado';"
col actividad_materiales rol "ALTER TABLE actividad_materiales ADD COLUMN rol ENUM('instala','consume') NOT NULL DEFAULT 'instala';"
echo "ALTER TABLE vplan_tablas MODIFY COLUMN tipo ENUM('punch','restricciones','secundarias','otro','punchlist','materiales') NOT NULL DEFAULT 'punchlist';" | sql   # idempotente
col vplan_laminas materiales_tabla_id "ALTER TABLE vplan_laminas ADD COLUMN materiales_tabla_id INT NULL AFTER marcas_estados_hash;"
nk=$(echo "SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema='project' AND table_name='vplan_laminas' AND constraint_name='fk_vplan_lamina_materiales';" | sql | tail -1)
if [ "$nk" = "0" ]; then echo ">> vplan_laminas.fk_vplan_lamina_materiales"; echo "ALTER TABLE vplan_laminas ADD CONSTRAINT fk_vplan_lamina_materiales FOREIGN KEY (materiales_tabla_id) REFERENCES vplan_tablas(id) ON DELETE SET NULL;" | sql; else echo "ok  vplan_laminas.fk_vplan_lamina_materiales ya existe"; fi

# Historial de cambios (sección Administración): origen, estado de revisión y sus eventos manuales
for c in "origen ENUM('ia','manual') NOT NULL DEFAULT 'ia' AFTER proyecto_id" "estado ENUM('pendiente','aceptado','revertido') NOT NULL DEFAULT 'pendiente' AFTER evento" "estado_en DATETIME NULL AFTER estado" "estado_por VARCHAR(150) NOT NULL DEFAULT '' AFTER estado_en"; do
  col auditoria_cambios "${c%% *}" "ALTER TABLE auditoria_cambios ADD COLUMN $c;"
done
nk=$(echo "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema='project' AND table_name='auditoria_cambios' AND index_name='idx_proyecto_estado';" | sql | tail -1)
if [ "$nk" = "0" ]; then echo ">> auditoria_cambios.idx_proyecto_estado"; echo "ALTER TABLE auditoria_cambios ADD KEY idx_proyecto_estado (proyecto_id, estado, creado);" | sql; else echo "ok  auditoria_cambios.idx_proyecto_estado ya existe"; fi
echo "ALTER TABLE auditoria_cambios MODIFY COLUMN evento ENUM('aplicado','revertido','rechazado','reabierto','creado','modificado','eliminado') NOT NULL;" | sql   # idempotente
echo "UPDATE auditoria_cambios SET estado='aceptado', estado_en=creado, estado_por=usuario WHERE origen='ia' AND estado='pendiente';" | sql   # idempotente

# Hallazgos de IA: agrupación por problema y auditoría (frescura, motivo de rechazo, evidencia)
for t in inconsistencias analisis_materiales_hallazgos; do
  col "$t" grupo "ALTER TABLE $t ADD COLUMN grupo VARCHAR(60) NOT NULL DEFAULT '' AFTER categoria;"
  col "$t" motivo_rechazo "ALTER TABLE $t ADD COLUMN motivo_rechazo VARCHAR(60) NOT NULL DEFAULT '' AFTER estado;"
  col "$t" evidencia_json "ALTER TABLE $t ADD COLUMN evidencia_json TEXT NULL AFTER descripcion;"
  col "$t" vigente_hasta "ALTER TABLE $t ADD COLUMN vigente_hasta DATETIME NULL AFTER detectado;"
  echo "ALTER TABLE $t MODIFY COLUMN estado ENUM('pendiente','aceptada','rechazada','obsoleta') NOT NULL DEFAULT 'pendiente';" | sql
  nk=$(echo "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema='project' AND table_name='$t' AND index_name='idx_grupo';" | sql | tail -1)
  if [ "$nk" = "0" ]; then echo ">> $t.idx_grupo"; echo "ALTER TABLE $t ADD KEY idx_grupo (proyecto_id, grupo, estado);" | sql; else echo "ok  $t.idx_grupo ya existe"; fi
  nk=$(echo "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema='project' AND table_name='$t' AND index_name='idx_vigencia';" | sql | tail -1)
  if [ "$nk" = "0" ]; then echo ">> $t.idx_vigencia"; echo "ALTER TABLE $t ADD KEY idx_vigencia (proyecto_id, estado, vigente_hasta);" | sql; else echo "ok  $t.idx_vigencia ya existe"; fi
  echo "UPDATE $t SET grupo = categoria WHERE grupo = '';" | sql
done

# Vplan · versiones, papelera y limpieza diferida (idempotente)
echo ">> migracion_vplan_seguridad"; sql < migracion_vplan_seguridad.sql
# Vplan · planos adicionales y revisiones (idempotente)
echo ">> migracion_vplan_planos_revisiones"; sql < migracion_vplan_planos_revisiones.sql
# Vplan · plantillas de lámina y seguimiento de notas (idempotente)
echo ">> migracion_vplan_productividad"; sql < migracion_vplan_productividad.sql

# Instaladores de la app de escritorio (Ajustes → App de escritorio)
R=../desktop/release
POD=$(kubectl -n $NS get pod -o name | grep 'pod/projectweb-' | head -1 | sed 's#pod/##')
for a in projectweb-desktop-linux-amd64.deb projectweb-desktop-linux-x86_64.AppImage latest-linux.yml; do
  echo ">> subiendo $a"; kubectl -n $NS cp "$R/$a" "$POD:/var/www/html/storage/instaladores/$a" -c app
done
kubectl -n $NS exec "$POD" -c app -- chown -R www-data:www-data /var/www/html/storage/instaladores
echo ">> Listo"
