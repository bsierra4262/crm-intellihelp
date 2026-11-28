<?php
declare(strict_types=1);

// ============================================================
//  Casos sin base: campañas en texto plano (como Pulsemail) y la lectura
//  automática de las respuestas (respuesta_clasificar). Los textos de
//  ejemplo son respuestas reales recibidas, con los nombres cambiados.
//  Las variables llevan el prefijo $i.
// ============================================================

echo "== Campañas · Texto plano ==\n";
eq('@nombre de Pulsemail pasa a {{nombre}}', plantilla_texto_normalizar("¡Hola @nombre!\r\nTexto  \r\n\r\n"), "¡Hola {{nombre}}!\nTexto");
eq('sin nombre, «¡Hola {{nombre}}!» queda «¡Hola!»', render_plantilla('¡Hola {{nombre}}!', ['nombre' => '']), '¡Hola!');
eq('con nombre, queda el nombre', render_plantilla('¡Hola {{nombre}}!', ['nombre' => 'Ana']), '¡Hola Ana!');
eq('al principio de un renglón, sin nombre sigue siendo «Hola»', render_plantilla('{{nombre}}, ¿cómo estás?', ['nombre' => '']), 'Hola, ¿cómo estás?');

$iCamp = ['id' => 5, 'propietario_id' => 0, 'plantilla_tipo' => 'texto', 'asunto' => '',
          'plantilla_asunto' => 'Retomando el contacto', 'cuerpo_html' => '',
          'cuerpo_texto' => "¡Hola {{nombre}}!\nTe escribo de nuevo.\nSaludos,\nCarlos"];
$iEnv = ['id' => 1, 'token' => str_repeat('a1', 16), 'email' => 'ana@cliente.com', 'nombre' => 'Ana Gómez', 'empresa' => 'ACME'];
$iMsg = campana_armar_mensaje($iCamp, $iEnv);
eq('una plantilla de texto no lleva HTML', $iMsg['html'], '');
ok('sale marcado como sólo texto', !empty($iMsg['solo_texto']));
ok('el cuerpo es el texto con el nombre', str_starts_with($iMsg['texto'], "¡Hola Ana!\nTe escribo de nuevo."));
contiene('al pie va el renglón de baja por respuesta', $iMsg['texto'], CAMPANA_PIE_TEXTO);
no_contiene('sin píxel de apertura', $iMsg['texto'] . $iMsg['html'], 'px?t=');
ok('la baja en un clic sigue en la cabecera', str_contains($iMsg['baja_url'], 'baja?t=' . str_repeat('a1', 16)));
eq('el asunto sale de la plantilla', $iMsg['asunto'], 'Retomando el contacto');

$iEnvio = (string) file_get_contents((getenv('CRM_SRC') ?: __DIR__ . '/../../app/web/app') . '/envio.php');
ok('smtp_enviar manda una sola parte text/plain cuando es sólo texto',
   (bool) preg_match("/solo_texto'\\]\\) && \\\$ics === ''\\) \\{.*?Content-Type: text\\/plain/s", $iEnvio));

echo "== Campañas · Lo que el CRM resuelve solo de una respuesta ==\n";
$iM = fn(string $asunto, string $texto) => respuesta_clasificar($asunto, $texto)['motivo'] ?? null;
eq('«falleció» de un compañero', $iM('RE: Seguimiento', 'Buenas tardes. El Cr. Pérez falleció hace varios años. Por favor, no enviar más mails.'), 'fallecido');
eq('la viuda que usa su correo', $iM('Re: Retomando el contacto', 'Hola Carlos, Daniel falleció en 2024, soy su esposa.'), 'fallecido');
eq('«nos dejó muy entusiasmados» NO es un fallecimiento', $iM('Re: Propuesta', 'La reunión nos dejó muy entusiasmados.'), null);
eq('BAJA en el asunto', $iM('BAJA', ''), 'baja');
eq('una respuesta corta con BAJA', $iM('Re: Retomando el contacto', 'Baja por favor'), 'baja');
eq('«no me envíen más»', $iM('Re: x', 'Les pido que no me envíen más correos, gracias.'), 'baja');
eq('«quitarme de la lista»', $iM('Re: x', 'Por favor quitarme de la lista de distribución.'), 'baja');
eq('«ya no trabaja en la empresa» de un compañero', $iM('RE: Seguimiento', 'Carlos, Rodolfo no trabaja más en esta empresa. Gracias.'), 'ya_no_trabaja');
eq('respuesta automática en inglés', $iM('Automatic reply', 'The person you are trying to reach no longer works for Umicore.'), 'ya_no_trabaja');
eq('«se desvinculó»', $iM('Respuesta automática', 'El Ing. Bosch se desvinculó de la empresa, contactarse con Valeria.'), 'ya_no_trabaja');
eq('«esta casilla ya no está activa»', $iM('Aviso automático', 'Te informamos que esta dirección de correo electrónico ya no se encuentra activa.'), 'ya_no_trabaja');
eq('«fuera de la oficina» no es nada de eso', $iM('Fuera de la oficina', 'Estoy de vacaciones hasta el lunes 3. Para urgencias, escribir a soporte.'), null);
eq('una respuesta común no dispara nada', $iM('Re: Retomando el contacto', 'Hola Carlos, me interesa. ¿Podemos hablar el martes?'), null);
eq('lo que dice la cita de nuestro correo no cuenta',
   $iM('Re: x', "Me interesa, llamame.\n\nEl lun, 3 nov 2026 a las 10:00, Carlos escribió:\n> Si preferís no recibir más correos míos, respondé BAJA"), null);
eq('si fallece y pide la baja, manda el fallecimiento', $iM('BAJA', 'Lamentablemente falleció. Den de baja este correo.'), 'fallecido');

echo "== Agenda · Invitados fijos de cada reunión ==\n";
$GLOBALS['__ajustes']['agenda_invitados_fijos'] = ' NBaldelli@intellihelp.tech, bsierra@intellihelp.tech, no-es-correo, nbaldelli@intellihelp.tech ';
eq('los invitados fijos salen de Ajustes, limpios y sin repetir', agenda_invitados_fijos(),
   ['nbaldelli@intellihelp.tech', 'bsierra@intellihelp.tech']);
unset($GLOBALS['__ajustes']['agenda_invitados_fijos']);
eq('sin el ajuste no hay invitados de más', agenda_invitados_fijos(), []);
ok('el evento de la reserva los suma', str_contains((string) file_get_contents((getenv('CRM_SRC') ?: __DIR__ . '/../../app/web/app') . '/agenda.php'),
   'array_merge($invitados, agenda_invitados_fijos())'));
$iV = ajustes_validar(['agenda_invitados_fijos' => 'a@x.com, malo'], fn($k, $d = null) => $d);
ok('Ajustes rechaza un invitado que no es correo', (bool) array_filter($iV['errores'], fn($e) => str_contains($e, 'malo')));

echo "== Campañas · Sólo días hábiles ==\n";
$iSinFer = fn(string $f) => null;
ok('un jueves cualquiera es hábil', campana_dia_habil('2026-11-26', $iSinFer));
ok('el sábado no', !campana_dia_habil('2026-11-28', $iSinFer));
ok('el domingo no', !campana_dia_habil('2026-11-29', $iSinFer));
ok('un lunes feriado no', !campana_dia_habil('2026-12-07', fn(string $f) => $f === '2026-12-07' ? ['nombre' => 'Feriado puente'] : null));
ok('el martes siguiente sí', campana_dia_habil('2026-12-09', fn(string $f) => $f === '2026-12-08' ? ['nombre' => 'Inmaculada'] : null));
$iSrc = (string) file_get_contents((getenv('CRM_SRC') ?: __DIR__ . '/../../app/web/app') . '/campanas.php');
ok('el despachador frena fuera de los días hábiles', (bool) preg_match("/function campana_en_horario.*?solo_habiles'\]\) && !campana_dia_habil/s", $iSrc));

echo "== Campañas · Cada uno ve lo suyo ==\n";
$iSrc = (string) file_get_contents((getenv('CRM_SRC') ?: __DIR__ . '/../../app/web/app') . '/campanas.php');
ok('sin sesión (cron) se ve todo', campanas_solo_mias() === null);
ok('la lista de campañas filtra por responsable o creador', str_contains($iSrc, "(c.propietario_id = ? OR c.creado_por = ?)"));
ok('la de listas, por creador', str_contains($iSrc, "(l.creado_por = ? OR l.creado_por IS NULL)"));
foreach (['campana-ver', 'campana-form', 'campana-accion', 'lista-ver', 'lista-form'] as $iPag) {
    ok("$iPag no muestra lo de otro usuario", str_contains((string) file_get_contents((getenv('CRM_SRC') ?: __DIR__ . '/../../app/web/app') . "/pages/$iPag.php"), '_visible('));
}

echo "== Agenda · De dónde vino cada reunión ==\n";
$iO = fn(array $r, ?array $e = null, ?string $c = null) => reserva_origen($r, $e, $c);
eq('con campaña es email marketing', $iO(['origen' => 'publica', 'campana_id' => 18], null, 'Retomando el contacto')['etiqueta'], 'Email marketing');
eq('y dice qué campaña', $iO(['origen' => 'publica', 'campana_id' => 18], null, 'Retomando el contacto')['detalle'], 'Campaña «Retomando el contacto»');
eq('desde la web es la página institucional', $iO(['origen' => 'web'], ['origen_pagina' => '/diagnostico-sin-cargo/'])['etiqueta'], 'Página institucional');
eq('con la página', $iO(['origen' => 'web'], ['origen_pagina' => '/diagnostico-sin-cargo/'])['detalle'], 'intellihelp.tech/diagnostico-sin-cargo/');
contiene('y si vino de un anuncio de Google', $iO(['origen' => 'web'], ['origen_pagina' => '/diagnostico-sin-cargo/', 'gclid' => 'x'])['detalle'], 'Google Ads');
eq('el enlace del CRM sin campaña', $iO(['origen' => 'publica'])['etiqueta'], 'Enlace directo de la agenda');
eq('la cargada a mano', $iO(['origen' => 'crm'])['etiqueta'], 'Cargada en el CRM');
contiene('venía de LinkedIn', $iO(['origen' => 'publica'], ['referrer' => 'https://www.linkedin.com/in/x'])['detalle'], 'linkedin.com');
$iV2 = ajustes_validar(['agenda_avisos_grupo' => 'no es mail'], fn($k, $d = null) => $d);
ok('Ajustes rechaza un grupo de avisos que no es un correo', (bool) array_filter($iV2['errores'], fn($x) => str_contains($x, 'grupo de avisos')));
$iSrcA = (string) file_get_contents((getenv('CRM_SRC') ?: __DIR__ . '/../../app/web/app') . '/agenda.php');
ok('el aviso de reunión nueva también va al grupo', str_contains($iSrcA, 'agenda_avisar_grupo($r, $tipo, $origenR)'));

echo "== Agenda · Aviso en Google Chat ==\n";
ok('acepta un webhook de Google Chat', chat_webhook_valido('https://chat.googleapis.com/v1/spaces/AAQAx1/messages?key=k&token=t'));
ok('no acepta otra dirección', !chat_webhook_valido('https://evil.example/v1/spaces/AAQ/messages?key=k'));
ok('ni http sin s', !chat_webhook_valido('http://chat.googleapis.com/v1/spaces/AAQ/messages?key=k'));
$iT = agenda_chat_texto('nueva', ['invitado' => 'Daniel Sargiotto', 'empresa' => 'EMINT 360', 'tipo' => 'Reunión de diagnóstico',
    'con' => 'Carlos Baldelli', 'cuando' => 'viernes 27 nov 2026 · 16:30–17:00', 'origen' => 'Email marketing',
    'origen_detalle' => 'Campaña «Retomando el contacto»', 'enlace' => 'https://intellihelp.tech/crm/reservas']);
eq('el aviso nuevo tiene el formato de RRHH', $iT, "🟣 *Nueva reunión agendada*\nDaniel Sargiotto (EMINT 360) agendó *Reunión de diagnóstico* con Carlos Baldelli · viernes 27 nov 2026 · 16:30–17:00\n📣 Origen: *Email marketing* · Campaña «Retomando el contacto»\n👉 https://intellihelp.tech/crm/reservas");
contiene('el reprogramado dice de qué horario a cuál', agenda_chat_texto('movida', ['invitado' => 'A', 'tipo' => 'T', 'con' => 'C', 'antes' => 'lunes', 'cuando' => 'martes']), 'de lunes a *martes*');
contiene('el cancelado lleva su emoji', agenda_chat_texto('cancelada', ['invitado' => 'A', 'tipo' => 'T', 'con' => 'C', 'cuando' => 'lunes']), '🚫 *Reunión cancelada*');
$iV3 = ajustes_validar(['agenda_chat_webhook' => 'https://otro.sitio/x'], fn($k, $d = null) => $d);
ok('Ajustes rechaza un webhook que no es de Google Chat', (bool) array_filter($iV3['errores'], fn($x) => str_contains($x, 'Google Chat')));
$iV4 = ajustes_validar(['agenda_chat_webhook' => ''], fn($k, $d = null) => $d);
ok('vacío no pisa el webhook que ya estaba', !array_key_exists('agenda_chat_webhook', $iV4['valores']));
$iSrcA = (string) file_get_contents((getenv('CRM_SRC') ?: __DIR__ . '/../../app/web/app') . '/agenda.php');
ok('avisa la nueva, la movida y la cancelada', str_contains($iSrcA, "agenda_avisar_chat('nueva'") && str_contains($iSrcA, "agenda_avisar_chat('movida'") && str_contains($iSrcA, "agenda_avisar_chat('cancelada'"));
