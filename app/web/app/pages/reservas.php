<?php
declare(strict_types=1);

// ============================================================
//  Pantalla «Reuniones reservadas» (ruta `reservas`, módulo 'agenda', con
//  login).
//
//  Lista paginada (25 por página) de agenda_reservas con su tipo y quien la
//  atiende, por defecto sólo las confirmadas de quien entró. Filtros por GET:
//    · estado: confirmada | cancelada | reprogramada | vacío (todas)
//    · q: busca en nombre, correo y empresa del invitado
//    · todos=1: las de todo el equipo. Lo puede marcar cualquier usuario,
//      no sólo un administrador (el CRM no reparte la información por dueño).
//
//  Además arma, por reserva, por dónde llegó (entradas_web) y si cae en un
//  feriado. No escribe nada; las acciones de cada fila van a
//  `reserva-mover` y `reserva-accion`. Vista: views/reservas.php.
// ============================================================

require_login();

$f = [
    'estado' => $_GET['estado'] ?? 'confirmada',
    'q'      => trim((string)($_GET['q'] ?? '')),
    // Al entrar, el administrador ve las de todo el equipo; el resto, las suyas.
    // Con el formulario enviado manda el interruptor.
    'todos'  => $_GET['todos'] ?? ((!$_GET || array_keys($_GET) === ['r']) && auth_is_admin() ? '1' : ''),
    'origen' => (string)($_GET['origen'] ?? ''),
    'page'   => $_GET['page'] ?? 1,
];

$w = ['1 = 1'];
$p = [];
if ($f['todos'] !== '1') { $w[] = 'r.usuario_id = ?'; $p[] = current_user_id(); }
if ($f['estado'])        { $w[] = 'r.estado = ?';     $p[] = $f['estado']; }
if ($f['q']) {
    $w[] = '(r.invitado_nombre LIKE ? OR r.invitado_email LIKE ? OR r.invitado_empresa LIKE ?)';
    $like = '%' . $f['q'] . '%';
    array_push($p, $like, $like, $like);
}
// De dónde vino (reserva_origen en agenda.php): mismo criterio que la columna.
$porOrigen = [
    'email'  => 'r.campana_id IS NOT NULL',
    'web'    => "r.campana_id IS NULL AND r.origen = 'web'",
    'enlace' => "r.campana_id IS NULL AND (r.origen = 'publica' OR r.origen IS NULL)",
    'crm'    => "r.campana_id IS NULL AND r.origen = 'crm'",
];
if (isset($porOrigen[$f['origen']])) { $w[] = $porOrigen[$f['origen']]; } else { $f['origen'] = ''; }
$where = 'WHERE ' . implode(' AND ', $w);

$total = (int) qv("SELECT COUNT(*) FROM agenda_reservas r $where", $p);
$pg    = paginar($total, $f['page'], 25);
$rows  = q("SELECT r.*, t.nombre AS tipo, u.nombre AS usuario, ca.nombre AS campana_nombre
            FROM agenda_reservas r
            JOIN agenda_tipos t ON t.id = r.tipo_id
            JOIN usuarios u     ON u.id = r.usuario_id
            LEFT JOIN campanas ca ON ca.id = r.campana_id
            $where ORDER BY r.inicia_el DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p)->fetchAll();

// Por dónde llegó cada reunión: la entrada de la web apunta a la primera
// reserva, así que para las que se movieron se sigue la cadena hacia atrás
// hasta esa. Si la tabla todavía no existe (falta migrar), la columna queda
// con lo que dice la propia reserva.
$llego = [];
try {
    // raiz: id de la reserva => id de la primera de su cadena. Se sube un
    // salto por vuelta para todas las filas de la página juntas: una consulta
    // por nivel de reprogramación (hasta 20), no una por fila y salto.
    $raiz  = [];
    $prev  = [];
    foreach ($rows as $r) {
        $raiz[(int)$r['id']] = (int)$r['id'];
        $prev[(int)$r['id']] = (int)($r['reprogramada_de'] ?? 0);
    }
    for ($i = 0; $i < 20; $i++) {
        $buscar = array_values(array_unique(array_filter($prev)));
        if (!$buscar) { break; }
        $ph = implode(', ', array_fill(0, count($buscar), '?'));
        $padres = [];
        foreach (q("SELECT id, reprogramada_de FROM agenda_reservas WHERE id IN ($ph)", $buscar)->fetchAll() as $f) {
            $padres[(int)$f['id']] = (int)($f['reprogramada_de'] ?? 0);
        }
        foreach ($prev as $rid => $p) {
            if ($p <= 0) { continue; }
            $raiz[$rid] = $p;
            $prev[$rid] = $padres[$p] ?? 0;
        }
    }
    if ($raiz) {
        $ids = array_values(array_unique($raiz));
        $ph  = implode(', ', array_fill(0, count($ids), '?'));
        $porRaiz = [];
        foreach (q("SELECT reserva_id, canal, origen_pagina, utm_source, utm_medium, utm_campaign, gclid, li_fat_id, referrer
                    FROM entradas_web WHERE reserva_id IN ($ph)", $ids)
                 ->fetchAll() as $ew) {
            $porRaiz[(int)$ew['reserva_id']] = $ew;
        }
        foreach ($raiz as $rid => $root) {
            if (isset($porRaiz[$root])) { $llego[$rid] = $porRaiz[$root]; }
        }
    }
} catch (\Throwable $e) {
    $llego = [];
}

// Las reuniones que caen en un feriado (porque se tomaron antes de que se
// declarara) se marcan, para que quien la atiende coordine con el invitado.
// La fecha es la de la instalación (los primeros 10 caracteres de inicia_el).
$feriados = [];
if ($rows) {
    $fechas   = array_map(static fn(array $r): string => substr((string)$r['inicia_el'], 0, 10), $rows);
    $feriados = feriados_del_rango(min($fechas), max($fechas));
}

render('reservas', ['f' => $f, 'rows' => $rows, 'llego' => $llego, 'feriados' => $feriados,
                    'data' => $pg + ['total' => $total]],
       'Reuniones reservadas');
