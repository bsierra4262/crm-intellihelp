<?php
declare(strict_types=1);

// ============================================================
//  Casos sin base: reuniones hechas, solas (meet.php). Quién del equipo
//  entró al Google Meet según el nombre de su cuenta. Prefijo $j.
// ============================================================

echo "== Agenda · Reuniones hechas por Google Meet ==\n";
eq('saca el código del enlace de Meet', meet_codigo('https://meet.google.com/xev-amuc-wis'), 'xev-amuc-wis');
eq('con parámetros también', meet_codigo('https://meet.google.com/xev-amuc-wis?authuser=0'), 'xev-amuc-wis');
eq('un enlace que no es de Meet no tiene código', meet_codigo('https://zoom.us/j/123'), null);

$jEquipo = [['id' => 71, 'nombre' => 'Carlos Baldelli'], ['id' => 79, 'nombre' => 'Nicolás Baldelli'], ['id' => 4, 'nombre' => 'Brian Sierra']];
$jIds = fn(array $p) => array_map(fn($u) => $u['id'], meet_equipo_presente($p, $jEquipo));
eq('entró Carlos con su cuenta', $jIds([['nombre' => 'Carlos Baldelli', 'con_cuenta' => true], ['nombre' => 'Daniel Sargiotto', 'con_cuenta' => true]]), [71]);
eq('«Nicolas» sin tilde es Nicolás', $jIds([['nombre' => 'Nicolas Baldelli', 'con_cuenta' => true]]), [79]);
eq('con un segundo nombre también', $jIds([['nombre' => 'Brian E. Sierra', 'con_cuenta' => true]]), [4]);
eq('entraron dos del equipo', $jIds([['nombre' => 'Brian Sierra', 'con_cuenta' => true], ['nombre' => 'Carlos Baldelli', 'con_cuenta' => true]]), [4, 71]);
eq('sólo el invitado: nadie del equipo', $jIds([['nombre' => 'Daniel Sargiotto', 'con_cuenta' => true]]), []);
eq('un anónimo que escribió «Carlos Baldelli» no cuenta', $jIds([['nombre' => 'Carlos Baldelli', 'con_cuenta' => false]]), []);
eq('un solo nombre («Carlos») no alcanza', $jIds([['nombre' => 'Carlos', 'con_cuenta' => true]]), []);
eq('otro Carlos no es Carlos Baldelli', $jIds([['nombre' => 'Carlos Pérez', 'con_cuenta' => true]]), []);
eq('nadie entró', $jIds([]), []);
ok('el permiso de Meet se pide al conectar Google', in_array(MEET_SCOPE, GOOGLE_SCOPES, true));
ok('el permiso de Meet faltante no se toma como falla del calendario',
   google_permisos_faltantes('openid https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.events.freebusy') === []);
