<?php
declare(strict_types=1);

// ============================================================
//  Reuniones hechas, solas: ¿entró alguien del equipo al Meet?
//
//  Cada reunión de la agenda crea su actividad «Reunión de …» y su Google
//  Meet. Cuando la reunión termina, el cron le pregunta a Google Meet (Meet
//  REST API, con la cuenta de quien organiza la reunión) quiénes entraron.
//  Si entró alguien del equipo de esa reunión —el anfitrión o uno de los
//  invitados fijos de Ajustes (hoy Nicolás y Brian)—, la actividad se marca
//  como completada con el resultado «Reunión hecha: entró … por Meet».
//
//  Si no entró nadie del equipo, la actividad queda como estaba (vencida),
//  así alguien la mira: puede ser que la hicieron por teléfono o que el
//  invitado no vino.
//
//  Necesita el permiso `meetings.space.readonly` de la cuenta de Google del
//  anfitrión (GOOGLE_SCOPES). Las cuentas conectadas antes de ese permiso
//  tienen que volver a conectar Google una vez desde la Agenda; mientras
//  tanto, esas reuniones se saltean sin error.
// ============================================================

const MEET_API = 'https://meet.googleapis.com/v2';
const MEET_SCOPE = 'https://www.googleapis.com/auth/meetings.space.readonly';

/** El código de la reunión («abc-defg-hij») de un enlace de Meet, o null. */
function meet_codigo(string $url): ?string
{
    return preg_match('#meet\.google\.com/([a-z]{3}-[a-z]{4}-[a-z]{3})\b#i', $url, $m) ? strtolower($m[1]) : null;
}

/** ¿La cuenta de Google de este usuario dio permiso para leer las reuniones de Meet? */
function meet_tiene_permiso(int $usuarioId): bool
{
    $s = (string) qv('SELECT scopes FROM google_tokens WHERE usuario_id = ?', [$usuarioId]);
    return in_array(MEET_SCOPE, preg_split('/\s+/', trim($s), -1, PREG_SPLIT_NO_EMPTY) ?: [], true);
}

/** Nombre comparable: minúsculas, sin tildes ni signos, espacios simples. Pura. */
function meet_nombre_normal(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
}

/**
 * ¿Quién del equipo aparece entre los que entraron? Pura, para probarla.
 *
 * Google Meet no da el correo de cada participante, sí el nombre de su
 * cuenta de Google (el del directorio de la empresa, el mismo que el CRM
 * copia en `usuarios.nombre`). Coincide si el nombre es igual, o si todas
 * las palabras de uno están en el otro («Nicolas Baldelli» ↔ «Nicolás
 * Baldelli», «Carlos Baldelli» ↔ «Carlos A. Baldelli»), con al menos dos
 * palabras para no confundir a dos «Carlos».
 *
 * Los participantes anónimos o por teléfono no cuentan: no se sabe quiénes son.
 *
 * @param array $participantes [['nombre' => string, 'con_cuenta' => bool], …]
 * @param array $equipo        [['nombre' => string, …], …]
 * @return array los del equipo que entraron (las filas de $equipo)
 */
function meet_equipo_presente(array $participantes, array $equipo): array
{
    $vistos = [];
    foreach ($participantes as $p) {
        if (empty($p['con_cuenta'])) { continue; }
        $pp = array_filter(explode(' ', meet_nombre_normal((string)($p['nombre'] ?? ''))));
        if (!$pp) { continue; }
        foreach ($equipo as $i => $u) {
            $uu = array_filter(explode(' ', meet_nombre_normal((string)($u['nombre'] ?? ''))));
            if (count($uu) < 2 || count($pp) < 2) { continue; }
            $corto = count($uu) <= count($pp) ? $uu : $pp;
            $largo = count($uu) <= count($pp) ? $pp : $uu;
            if (!array_diff($corto, $largo)) { $vistos[$i] = $u; }
        }
    }
    return array_values($vistos);
}

/**
 * GET a la API de Meet con el token del usuario.
 *
 * @return array{0:int,1:array} [código HTTP (0 = sin conexión o sin token), cuerpo]
 */
function meet_api(int $usuarioId, string $ruta, int $timeout = 15): array
{
    $tok = google_access_token($usuarioId, $timeout);
    if (!$tok) { return [0, ['error' => ['message' => 'Sin cuenta de Google conectada']]]; }
    $ch = curl_init(MEET_API . $ruta);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tok],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $res    = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$codigo, json_decode((string)$res, true) ?: []];
}

/**
 * Los que entraron a la reunión de Meet (todas las veces que se abrió esa sala).
 *
 * @return array|null [['nombre', 'con_cuenta'], …]; null si Google no contestó bien ($err dice por qué)
 */
function meet_participantes(int $usuarioId, string $codigo, ?string &$err = null): ?array
{
    [$c, $b] = meet_api($usuarioId, '/conferenceRecords?filter=' . rawurlencode('space.meeting_code="' . $codigo . '"'));
    if ($c !== 200) { $err = 'Meet contestó ' . $c . ': ' . recortar((string)($b['error']['message'] ?? ''), 160); return null; }
    $lista = [];
    foreach ($b['conferenceRecords'] ?? [] as $rec) {
        $pagina = '';
        for ($i = 0; $i < 5; $i++) {   // 5 páginas de 100: de sobra para una reunión
            [$c, $p] = meet_api($usuarioId, '/' . $rec['name'] . '/participants?pageSize=100'
                                 . ($pagina !== '' ? '&pageToken=' . rawurlencode($pagina) : ''));
            if ($c !== 200) { $err = 'Meet contestó ' . $c . ' al pedir los participantes'; return null; }
            foreach ($p['participants'] ?? [] as $x) {
                if (isset($x['signedinUser'])) {
                    $lista[] = ['nombre' => (string)($x['signedinUser']['displayName'] ?? ''), 'con_cuenta' => true];
                } else {
                    $lista[] = ['nombre' => (string)($x['anonymousUser']['displayName'] ?? $x['phoneUser']['displayName'] ?? ''),
                                'con_cuenta' => false];
                }
            }
            $pagina = (string)($p['nextPageToken'] ?? '');
            if ($pagina === '') { break; }
        }
    }
    return $lista;
}

/** El equipo de una reunión: el anfitrión y los invitados fijos que son usuarios del CRM. */
function meet_equipo_de(array $r): array
{
    $equipo = q('SELECT id, nombre, email FROM usuarios WHERE id = ?', [(int)$r['usuario_id']])->fetchAll();
    $fijos  = agenda_invitados_fijos();
    if ($fijos) {
        $marcas = implode(',', array_fill(0, count($fijos), '?'));
        foreach (q("SELECT id, nombre, email FROM usuarios WHERE LOWER(email) IN ($marcas)", $fijos)->fetchAll() as $u) {
            if ((int)$u['id'] !== (int)$r['usuario_id']) { $equipo[] = $u; }
        }
    }
    return $equipo;
}

/**
 * Paso del cron: marca como hechas las reuniones terminadas en las que entró
 * alguien del equipo. Mira las que terminaron hace entre 10 minutos y 7 días,
 * con la actividad todavía abierta; cada una se vuelve a mirar cada 30
 * minutos como mucho (Meet tarda unos minutos en publicar los participantes).
 *
 * @return int cuántas se marcaron como hechas
 */
function agenda_marcar_realizadas(): int
{
    try {
        $filas = q("SELECT r.* FROM agenda_reservas r
                    JOIN actividades a ON a.id = r.actividad_id
                    WHERE r.estado = 'confirmada' AND r.meet_url IS NOT NULL AND r.meet_url <> ''
                      AND a.completada_en IS NULL AND a.eliminado_en IS NULL
                      AND r.termina_el < NOW() - INTERVAL 10 MINUTE
                      AND r.termina_el > NOW() - INTERVAL 7 DAY
                      AND (r.meet_revisado_en IS NULL OR r.meet_revisado_en < NOW() - INTERVAL 30 MINUTE)
                    ORDER BY r.termina_el LIMIT 10")->fetchAll();
    } catch (\Throwable $e) {
        return 0;   // sin la columna meet_revisado_en (falta la migración 023)
    }
    $n = 0;
    foreach ($filas as $r) {
        $id = (int)$r['id'];
        // `actualizado_en = actualizado_en`: mirar el Meet no es un cambio de la reunión.
        q('UPDATE agenda_reservas SET meet_revisado_en = NOW(), actualizado_en = actualizado_en WHERE id = ?', [$id]);
        $codigo = meet_codigo((string)$r['meet_url']);
        if (!$codigo || !meet_tiene_permiso((int)$r['usuario_id'])) { continue; }
        $err = null;
        $participantes = meet_participantes((int)$r['usuario_id'], $codigo, $err);
        if ($participantes === null) {
            log_app('agenda.meet_error', ['tipo' => 'error', 'entidad' => 'reserva', 'entidad_id' => $id,
                'detalle' => 'No se pudo ver quién entró al Meet: ' . $err]);
            continue;
        }
        $presentes = meet_equipo_presente($participantes, meet_equipo_de($r));
        if (!$presentes) { continue; }
        $nombres = implode(', ', array_map(fn($u) => (string)$u['nombre'], $presentes));
        if (actividad_completar((int)$r['actividad_id'], true, 'Reunión hecha: entró ' . $nombres . ' por Google Meet (marcada sola).')) {
            $n++;
        }
    }
    return $n;
}
