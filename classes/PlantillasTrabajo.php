<?php

namespace Classes;

/**
 * Qué revisar, qué riesgos hay y qué protección usar en cada tipo de trabajo de obra, según las palabras del nombre de la actividad.
 * Es la base de los planes de inspección (ITP) y de «Seguridad de la semana»: la IA solo la adapta. No lleva valores numéricos ni cita
 * normas: el criterio remite al proyecto, a la ficha técnica o a la normativa que el usuario haya vinculado.
 */
class PlantillasTrabajo
{
    /** clave => [nombre, patrón (sin acentos), puntos [[qué revisar, criterio], …], riesgos, medidas, EPP]. Gana la primera que coincide: van de lo específico a lo general */
    private const TIPOS = [
        'pruebas' => ['Pruebas y puesta en marcha', '/\b(prueba|comisionamiento|puesta en marcha|balanceo|arranque|certificacion)/', [
            ['Verificar que la instalación esté terminada y sin pendientes que impidan probar', 'Lista de pendientes previos cerrada'],
            ['Revisar que los instrumentos de medición estén calibrados', 'Certificado de calibración vigente'],
            ['Ejecutar la prueba siguiendo el protocolo aprobado', 'Todos los pasos realizados y anotados'],
            ['Comparar los resultados con los valores de diseño', 'Dentro de la tolerancia del proyecto o del fabricante'],
            ['Entregar el reporte firmado con las correcciones hechas', 'Reporte firmado por ejecutor y supervisión']],
            ['Arranque inesperado de equipos', 'Contacto con partes energizadas o en movimiento', 'Presión liberada de golpe'],
            ['Avisar y despejar el área antes de arrancar', 'Bloqueo y etiquetado de lo que no se prueba', 'Una sola persona da la orden de arranque'], ['Lentes de seguridad', 'Protección auditiva', 'Guantes según el equipo']],
        'limpieza' => ['Limpieza y detalles', '/\b(limpieza|detallado|detalles|punch)/', [
            ['Recorrer el área y anotar los detalles pendientes', 'Lista completa con ubicación y responsable'],
            ['Revisar acabados, vidrios y muebles', 'Sin manchas, rayones ni golpes visibles'],
            ['Confirmar que se retiraron protecciones, sobrantes y escombro', 'Área libre y lista para entregar'],
            ['Verificar que cada detalle quedó corregido', 'Todos los puntos de la lista cerrados']],
            ['Resbalones por piso mojado', 'Contacto con productos químicos', 'Caídas de escalera al limpiar en alto'],
            ['Señalizar pisos mojados', 'Usar cada producto según su hoja de seguridad, sin mezclarlos', 'Escaleras estables y con ayudante'], ['Guantes de hule', 'Lentes de seguridad', 'Calzado antiderrapante']],
        'incendio' => ['Protección contra incendio', '/\b(rociador|agente limpio|contra incendio|hidrante|deteccion de incendio|detector)/', [
            ['Revisar tubería, válvulas, rociadores y detectores contra la ficha aprobada', 'Material nuevo, aprobado y sin daños'],
            ['Verificar trazo, soportes y separación contra el plano', 'Conforme al plano aprobado'],
            ['Comprobar que ductos, charolas o plafones no obstruyan la descarga ni la detección', 'Sin obstrucciones'],
            ['Presenciar la prueba de presión o de funcionamiento', 'Sin fugas ni fallas durante el tiempo del protocolo'],
            ['Revisar identificación de válvulas y zonas', 'Rotulado completo y legible']],
            ['Caída al trabajar en alto', 'Golpes al mover tubería', 'Agua o presión liberada en la prueba'],
            ['Plataforma o andamio revisado', 'Mover la tubería entre dos personas', 'Despejar el área durante la prueba de presión'], ['Casco con barboquejo', 'Guantes contra cortes', 'Arnés en altura']],
        'impermeabilizacion' => ['Impermeabilización', '/\bimpermeabiliza/', [
            ['Revisar que la superficie esté limpia, seca y con pendiente a las bajadas', 'Sin polvo, humedad ni charcos'],
            ['Verificar el sellado de bajadas, pasos de tubería y esquinas', 'Refuerzos colocados antes de la capa general'],
            ['Comprobar traslapes, espesor o número de capas', 'Según la ficha técnica del fabricante'],
            ['Presenciar la prueba de inundación o de riego', 'Sin filtraciones en el nivel inferior']],
            ['Caída desde la orilla de la cubierta', 'Quemaduras con soplete o material caliente', 'Vapores de solventes'],
            ['Línea de vida o barandal en las orillas', 'Extintor junto al trabajo con flama', 'No aplicar con lluvia ni viento fuerte'], ['Arnés', 'Guantes resistentes al calor', 'Respirador para vapores', 'Calzado antiderrapante']],
        'fachada' => ['Fachada, cancelería y cristal', '/\b(fachada|canceleria|cristal|muro cortina|vidrio|domo|puertas? )/', [
            ['Revisar perfiles, cristales, herrajes y sellos contra la muestra o ficha aprobada', 'Mismo material, color y espesor aprobados, sin daños'],
            ['Comprobar anclajes, plomo y nivel de los marcos', 'Dentro de la tolerancia del proyecto'],
            ['Revisar la colocación del cristal, calzas y holguras', 'Sin contacto directo con el metal ni despostilladuras'],
            ['Verificar la continuidad de sellos y empaques', 'Sin huecos, burbujas ni desprendimientos'],
            ['Probar apertura, cierre y paso de agua', 'Operación suave y sin filtraciones']],
            ['Caída de altura', 'Caída de cristales u objetos', 'Cortes con cristal o aluminio'],
            ['Andamio o plataforma revisada antes de subir', 'Delimitar el área debajo del trabajo', 'Mover cristales con ventosas y entre dos personas', 'Suspender con viento fuerte'], ['Arnés con doble línea', 'Guantes contra cortes', 'Casco con barboquejo', 'Lentes de seguridad']],
        'acero' => ['Estructura metálica y soldadura', '/\b(estructura metalica|acero estructural|soldadura|soldar|dunnage|perfil estructural|herreria|trabes? metalica|armadura)/', [
            ['Revisar perfiles, placas y tornillos contra planos de taller y certificados', 'Perfil, grado y marca corresponden al plano'],
            ['Comprobar ejes, niveles y plomo del montaje', 'Dentro de la tolerancia del proyecto'],
            ['Verificar que los soldadores estén calificados y usen el procedimiento aprobado', 'Calificación vigente en el expediente'],
            ['Inspeccionar las soldaduras y registrar los ensayos pedidos', 'Sin grietas, poros ni socavación; reporte de laboratorio aceptado'],
            ['Revisar el apriete de tornillos y la pintura de protección', 'Apriete marcado y pintura sin zonas descubiertas']],
            ['Caída de altura', 'Carga suspendida', 'Quemaduras y chispas de soldadura'],
            ['Línea de vida instalada antes de montar', 'Nadie debajo de la carga; un solo señalero', 'Extintor y vigía de fuego al soldar', 'Suspender maniobras con viento fuerte'], ['Arnés con doble línea', 'Careta y guantes de soldador', 'Casco con barboquejo', 'Ropa de algodón']],
        'excavacion' => ['Excavación y cimentación', '/\b(excavacion|zanja|cimentacion|zapata|pilote|relleno|compactacion|terraceria|cepa)/', [
            ['Verificar trazo, ejes y profundidad contra el plano', 'Dentro de la tolerancia del proyecto'],
            ['Revisar taludes, ademes y presencia de agua', 'Estables y sin agua en el fondo'],
            ['Inspeccionar el fondo antes de colocar plantilla o armado', 'Firme, limpio y aceptado por la supervisión'],
            ['Registrar las pruebas de compactación de cada capa', 'Reporte de laboratorio con el grado pedido en el proyecto']],
            ['Derrumbe de paredes', 'Caída a la excavación', 'Golpe con maquinaria', 'Contacto con instalaciones enterradas'],
            ['Localizar instalaciones enterradas antes de excavar', 'Ademe o talud según la profundidad', 'Barreras y acceso con escalera', 'Material excavado lejos del borde'], ['Casco', 'Chaleco reflejante', 'Botas con casquillo', 'Guantes']],
        'concreto' => ['Concreto y losas', '/\b(concreto|losa|colado|columnas?|trabes?|firme|muros? de contencion|cimbra|armado)/', [
            ['Revisar armado, traslapes y recubrimiento antes de colar', 'Conforme al plano estructural'],
            ['Verificar cimbra, niveles e instalaciones ahogadas', 'Firme, limpia y con pasos colocados'],
            ['Comprobar la remisión del concreto y tomar muestras', 'Resistencia pedida y muestras registradas'],
            ['Supervisar colocación, vibrado y juntas', 'Sin huecos ni juntas fuera de lo previsto'],
            ['Verificar el curado y registrar los resultados de laboratorio', 'Curado según proyecto y resistencia aceptada']],
            ['Caída al colar en bordes', 'Falla de cimbra', 'Irritación de piel por cemento', 'Golpe con la manguera de la bomba'],
            ['Revisar cimbra y puntales antes del colado', 'Barandal en bordes y huecos', 'Guiar la manguera entre dos personas', 'Lavar la piel de inmediato'], ['Botas de hule', 'Guantes de hule', 'Lentes de seguridad', 'Casco']],
        'equipos_hvac' => ['Equipos de aire acondicionado', '/\b(chiller|torres? de enfriamiento|crac|crah|manejadora|condensador|unidad(?:es)? de precision)/', [
            ['Revisar modelo, capacidad y estado del equipo al recibirlo', 'Corresponde a la ficha aprobada y llega sin golpes'],
            ['Verificar base, nivel y antivibradores', 'Según el plano de montaje del fabricante'],
            ['Comprobar conexiones de agua, refrigerante, electricidad y control', 'Conforme al diagrama y sin fugas'],
            ['Revisar espacios para mantenimiento y descarga de aire', 'Libres según el manual del fabricante'],
            ['Registrar datos de arranque', 'Valores dentro del rango del fabricante']],
            ['Carga suspendida', 'Aplastamiento al colocar el equipo', 'Fuga de refrigerante', 'Contacto eléctrico'],
            ['Revisar peso, grúa y eslingas antes de izar', 'Nadie debajo de la carga', 'Bloqueo eléctrico durante la conexión', 'Ventilar al cargar refrigerante'], ['Casco con barboquejo', 'Guantes', 'Botas con casquillo', 'Lentes de seguridad']],
        'ductos' => ['Ductería', '/\b(ducteria|ductos?|difusor|rejilla)/', [
            ['Revisar calibre, medidas y limpieza del ducto', 'Según plano y sin golpes ni polvo'],
            ['Verificar trazo y separación de soportes', 'Conforme al plano y firmes'],
            ['Comprobar sellado de juntas y conexiones', 'Sin fugas visibles en la prueba'],
            ['Revisar aislamiento, compuertas y accesos', 'Completo, sin roturas y con acceso libre']],
            ['Cortes con lámina', 'Caída al trabajar en alto', 'Golpes al levantar tramos'],
            ['Proteger los cantos de la lámina', 'Plataforma o andamio revisado', 'Levantar los tramos con elevador o entre varias personas'], ['Guantes contra cortes', 'Arnés en altura', 'Lentes de seguridad']],
        'generadores' => ['Generadores, UPS y tableros', '/\b(generador|planta de emergencia|ups|tableros?|subestacion|transformador|gabinetes? electrico)/', [
            ['Revisar equipo, capacidad y placa de datos contra la ficha aprobada', 'Corresponde al diagrama y sin daños'],
            ['Verificar fijación, nivel y espacio de trabajo al frente', 'Firme y libre de obstáculos'],
            ['Comprobar conexiones, apriete y puesta a tierra', 'Apriete marcado y tierra continua'],
            ['Registrar pruebas de aislamiento y continuidad antes de energizar', 'Valores aceptados por el responsable eléctrico'],
            ['Revisar rotulado de circuitos y diagrama en puerta', 'Coincide con lo instalado']],
            ['Descarga eléctrica', 'Arco eléctrico', 'Aplastamiento al mover el equipo'],
            ['Bloqueo y etiquetado (LOTO)', 'Comprobar que no hay tensión antes de tocar', 'Solo personal eléctrico autorizado', 'Mover el equipo con montacargas o grúa'], ['Guantes dieléctricos', 'Careta contra arco', 'Calzado dieléctrico']],
        'datos' => ['Cableado estructurado y sala de cómputo', '/\b(cableado estructurado|fibra|cat ?6|telecomunicaciones|mdf|idf|racks?|pdus?|voz y datos)/', [
            ['Revisar cable, conectores y gabinetes contra la ficha aprobada', 'Categoría y tipo aprobados'],
            ['Verificar trayectoria, radios de curvatura y separación de la fuerza', 'Sin dobleces forzados ni cruces con cable eléctrico'],
            ['Comprobar remates, peinado e identificación en ambos extremos', 'Etiquetas iguales a la memoria de enlaces'],
            ['Certificar los enlaces con equipo de campo', 'Todos los enlaces aprobados y con reporte'],
            ['Revisar fijación y puesta a tierra de gabinetes', 'Firmes y con tierra conectada']],
            ['Caída de escalera', 'Astillas de fibra óptica', 'Sobreesfuerzo al mover gabinetes'],
            ['Escalera estable y con ayudante', 'Recoger los restos de fibra en recipiente cerrado', 'Mover gabinetes entre dos o más personas'], ['Lentes de seguridad', 'Guantes', 'Calzado de seguridad']],
        'seguridad_electronica' => ['Videovigilancia, accesos y monitoreo', '/\b(videovigilancia|camaras?|control de acceso|cctv|bms|dcim|monitoreo|intrusion)/', [
            ['Revisar equipos contra la ficha aprobada', 'Modelo aprobado y sin daños'],
            ['Verificar ubicación, altura y campo de visión', 'Conforme al plano y sin obstrucciones'],
            ['Comprobar alimentación, red e identificación de cada punto', 'En línea y con nombre igual al plano'],
            ['Probar grabación, alarmas y apertura en emergencia', 'Funciona según el protocolo']],
            ['Caída de escalera o plataforma', 'Contacto eléctrico', 'Caída de herramienta'],
            ['Escalera o plataforma revisada', 'Trabajar sin energía mientras se conecta', 'Delimitar el área debajo'], ['Casco', 'Lentes de seguridad', 'Guantes', 'Arnés en altura']],
        'canalizacion' => ['Canalización, cableado y alumbrado', '/\b(canalizacion|charolas?|tuberia conduit|cableado|luminarias?|contactos|alumbrado|electrica|electrico|acometida)/', [
            ['Revisar tubería, charola, cable y accesorios contra la ficha aprobada', 'Tipo y calibre aprobados, sin daños'],
            ['Verificar trayectoria, soportes y llenado de la canalización', 'Conforme al plano y sin exceso de cables'],
            ['Comprobar conexiones, identificación y puesta a tierra', 'Firmes, rotuladas y con tierra continua'],
            ['Registrar pruebas de continuidad y aislamiento', 'Valores aceptados por el responsable eléctrico'],
            ['Probar el funcionamiento de cada circuito', 'Opera según el diagrama']],
            ['Descarga eléctrica', 'Caída al trabajar en alto', 'Cortes con charola o tubería'],
            ['Bloqueo y etiquetado (LOTO)', 'Escalera o plataforma revisada', 'Quitar filos antes de meter cable'], ['Guantes', 'Lentes de seguridad', 'Calzado dieléctrico', 'Arnés en altura']],
        'hidrosanitaria' => ['Instalación hidráulica y sanitaria', '/\b(hidraulic|sanitari|tuberia|bombeo|cisterna|drenaje|agua potable|pluvial|bomba)/', [
            ['Revisar tubería, conexiones y equipos contra la ficha aprobada', 'Material aprobado y sin daños'],
            ['Verificar trazo, pendiente y soportes', 'Conforme al plano'],
            ['Presenciar la prueba de presión o de estanqueidad', 'Sin fugas durante el tiempo del protocolo'],
            ['Comprobar válvulas, registros y accesos', 'Operan y se pueden alcanzar'],
            ['Revisar limpieza y funcionamiento final', 'Sin obstrucciones ni goteos']],
            ['Falta de oxígeno en cisternas y registros', 'Resbalones', 'Presión liberada en la prueba', 'Contacto eléctrico con bombas'],
            ['Medir el aire y ventilar antes de entrar a la cisterna', 'Vigía afuera mientras haya alguien dentro', 'Despejar el área durante la prueba', 'Bloqueo eléctrico de las bombas'], ['Botas de hule', 'Guantes', 'Lentes de seguridad']],
        'pisos' => ['Pisos y recubrimientos', '/\b(pisos?|porcelanato|loseta|recubrimiento|azulejo|marmol)/', [
            ['Revisar nivel, limpieza y humedad de la base', 'Seca, limpia y a nivel'],
            ['Verificar material, tono y despiece contra la muestra aprobada', 'Mismo lote y despiece del plano'],
            ['Comprobar alineación, juntas y firmeza de las piezas', 'Sin piezas flojas, huecas ni desniveladas'],
            ['Revisar cortes, remates y limpieza final', 'Sin despostilladuras ni manchas']],
            ['Polvo al cortar', 'Cortes con disco', 'Lesión de rodillas y espalda', 'Vapores de adhesivos o resinas'],
            ['Cortar en húmedo o con extracción', 'Esmeril con guarda', 'Ventilar al aplicar adhesivos', 'Alternar posturas'], ['Rodilleras', 'Respirador', 'Lentes de seguridad', 'Protección auditiva', 'Guantes']],
        'plafones' => ['Plafones y muros ligeros', '/\b(plafon|tablaroca|muros? ligero|falso techo|tabique|block|albanileria)/', [
            ['Confirmar que las instalaciones ocultas ya se probaron', 'Liberación firmada antes de cerrar'],
            ['Verificar trazo, nivel y separación de la estructura', 'Conforme al plano'],
            ['Revisar fijación de placas o piezas y juntas', 'Firmes, sin fisuras ni bordes levantados'],
            ['Comprobar registros, luminarias y acabado final', 'Alineados y sin manchas ni golpes']],
            ['Caída de andamio o escalera', 'Polvo en ojos y vías respiratorias', 'Caída de placas'],
            ['Andamio con ruedas frenadas', 'Levantar placas con elevador o entre dos personas', 'Delimitar el área debajo'], ['Casco', 'Lentes de seguridad', 'Respirador para polvo', 'Guantes']],
        'pintura' => ['Aplanados y pintura', '/\b(aplanado|pintura|yeso|pasta|estuco)/', [
            ['Revisar que la superficie esté limpia, seca y resanada', 'Sin polvo, grasa ni fisuras'],
            ['Verificar producto, color y lote contra la muestra aprobada', 'Corresponde a la muestra'],
            ['Comprobar plomo y textura del aplanado', 'Uniforme y dentro de la tolerancia del proyecto'],
            ['Revisar número de manos, tiempos de secado y uniformidad', 'Según ficha técnica; sin escurridos ni transparencias']],
            ['Vapores de solventes', 'Caída de andamio', 'Contacto con ojos y piel'],
            ['Ventilar el área', 'Sin flamas ni chispas cerca de solventes', 'Andamio revisado', 'Tener a la mano la hoja de seguridad'], ['Respirador para vapores', 'Lentes de seguridad', 'Guantes']],
        'muebles' => ['Muebles y accesorios', '/\b(muebles?|mobiliario|accesorios)/', [
            ['Revisar modelo, color y estado de cada pieza', 'Corresponde a la ficha aprobada y sin daños'],
            ['Verificar ubicación, altura y nivel', 'Conforme al plano'],
            ['Comprobar fijación, conexiones y sellos', 'Firme y sin fugas'],
            ['Probar el funcionamiento', 'Opera sin ruidos ni goteos']],
            ['Sobreesfuerzo al cargar', 'Golpes y machucones', 'Cortes con piezas rotas'],
            ['Cargar entre dos personas o con diablo', 'Despejar la ruta', 'Desechar las piezas rotas de inmediato'], ['Guantes', 'Calzado de seguridad', 'Lentes de seguridad']],
    ];
    private const GENERAL = ['Trabajo general', '', [
        ['Revisar materiales, ubicación y condiciones previas', 'Sin faltantes ni defectos visibles'],
        ['Verificar la ejecución contra el plano y el alcance de la actividad', 'Terminado conforme al proyecto'],
        ['Comprobar acabado, limpieza y pruebas finales', 'Sin observaciones abiertas']],
        ['Golpes y caídas al mismo nivel', 'Manejo de herramienta'], ['Área limpia y señalizada', 'Herramienta revisada antes de usarla'], ['Casco', 'Lentes de seguridad', 'Calzado de seguridad', 'Guantes']];

    /** @return array{clave: string, nombre: string, puntos: list<array{0: string, 1: string}>, riesgos: list<string>, medidas: list<string>, epp: list<string>} */
    public static function para(string $nombre): array
    {
        $t = Voz::sinAcentos($nombre);
        foreach (self::TIPOS as $k => $d) if (preg_match($d[1], $t)) return self::armar($k, $d);
        return self::armar('general', self::GENERAL);
    }

    private static function armar(string $k, array $d): array
    {
        return ['clave' => $k, 'nombre' => $d[0], 'puntos' => $d[2], 'riesgos' => $d[3], 'medidas' => $d[4], 'epp' => $d[5]];
    }

    /** Requisitos de seguridad (altura, arnés, permisos…): van en los permisos de trabajo, no en una inspección de calidad */
    public static function esDeSeguridad(string $t): bool
    {
        return (bool)preg_match('/permiso de trabajo|permisos? .{0,20}altura|\barnes|andamio|linea de vida|\bepp\b|equipo de proteccion|trabajos? en altura|barandal|bloqueo y etiquetado/', Voz::sinAcentos($t));
    }
}
