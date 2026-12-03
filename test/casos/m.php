<?php
declare(strict_types=1);

// ============================================================
//  Casos sin base: los contactos nuevos que deja una respuesta
//  (respuesta_contactos_nuevos, campanas.php). Los textos son respuestas
//  reales a la campaña de noviembre de 2026, con nombres y dominios
//  cambiados. Prefijo $m.
// ============================================================

echo "== Campañas · Contactos nuevos en las respuestas ==\n";
$mX = ['de' => 'acoedo@viajes-ejemplo.com.ar', 'destino' => 'acoedo@viajes-ejemplo.com.ar'];
$mR = fn(string $asunto, string $texto, array $x = []) => respuesta_contactos_nuevos($asunto, $texto, ($x ?: $mX) + ['propios' => ['intellihelp.tech']]);

$mFuera = $mR('FUERA DE OFICINA / OUT OF OFFICE Re: Retomando el contacto',
  "El presente es un mensaje generado automáticamente.\n\nEstimado Señor/Señora\n\nNo me encuentro en la oficina  hasta el dia 16 de noviembre, cualquier urgencia por favor escribir a pasajes@viajes-ejemplo.com.ar\n\nSaludos Cordiales\n\nAmadeo Coedo");
eq('fuera de la oficina con otra casilla: se deriva', $mFuera['tipo'] ?? null, 'derivacion');
eq('…a la casilla que dejó', $mFuera['emails'] ?? null, ['pasajes@viajes-ejemplo.com.ar']);

$mYaNo = $mR('R: Retomando el contacto',
  "Buenos dias Carlos\n\nNo trabajo más para Golosinas Argentina\n\nLe dejo el contacto del Responsable de Compras:\n\nCarolina.Ciampa@golosinas-ejemplo.com\n\nSaludos\nAlfredo\n\n-----Messaggio originale-----\nDa: Carlos Baldelli <carlos.baldelli@intellihelp.tech>\nOggetto: Retomando el contacto",
  ['de' => 'alfredo.c@golosinas-ejemplo.com', 'destino' => 'alfredo.c@golosinas-ejemplo.com']);
eq('«No trabajo más» con un contacto: se deriva', $mYaNo['tipo'] ?? null, 'derivacion');
eq('…a la nueva responsable (en minúsculas)', $mYaNo['emails'] ?? null, ['carolina.ciampa@golosinas-ejemplo.com']);
eq('…con su cargo', $mYaNo['cargo'] ?? null, 'Responsable de Compras');
eq('«No trabajo más» ahora también es «ya no trabaja»', respuesta_clasificar('R: Retomando', "No trabajo más para Golosinas Argentina")['motivo'] ?? null, 'ya_no_trabaja');

$mCambio = $mR('Cambio de dirección de email. Retomando el contacto',
  "Estimado cliente\n\nrecibido correctamente su correo.\n\nPor favor, para futuros envíos modifique mi dirección de email a jc.lopez@calzados-ejemplo.com.ar \n\nEl dominio @seguridad-ejemplo.com.ar será desactivado en breve.\n\nMuchas gracias y saludos",
  ['de' => 'jc.lopez@seguridad-ejemplo.com.ar', 'destino' => 'jc.lopez@seguridad-ejemplo.com.ar']);
eq('«modifique mi dirección»: es la misma persona, se reemplaza', $mCambio['tipo'] ?? null, 'reemplazo');
eq('…por la nueva', $mCambio['emails'] ?? null, ['jc.lopez@calzados-ejemplo.com.ar']);

$mCasilla = $mR('Nueva dirección de correo electrónico',
  "La dirección de mail: despacho@palmeras-ejemplo.com.ar dejará de utilizarse. Por favor utilizar la casilla: fpalacios@palmeras-ejemplo.ar Muchas gracias.",
  ['de' => 'despacho@palmeras-ejemplo.com.ar', 'destino' => 'despacho@palmeras-ejemplo.com.ar']);
eq('«dejará de utilizarse, utilizar X»: se reemplaza', $mCasilla['tipo'] ?? null, 'reemplazo');
eq('…sin repetir la casilla vieja', $mCasilla['emails'] ?? null, ['fpalacios@palmeras-ejemplo.ar']);

eq('una respuesta común con la firma de otro no es nada',
   $mR('Re: Retomando', "Gracias Carlos, lo hablo con mi socio y te aviso.\n\nJuan Pérez\njuan@acme-ejemplo.com | +54 11 5555-0000"), null);
eq('fuera de la oficina sin otra casilla: nada', $mR('Respuesta automática', 'Estoy de vacaciones hasta el lunes 10.'), null);
eq('no se deriva a nosotros mismos', $mR('Out of office', 'Out of office. For urgent matters write to carlos.baldelli@intellihelp.tech'), null);
eq('ni a un no-reply', $mR('Fuera de la oficina', 'No me encuentro. Escribir a noreply@viajes-ejemplo.com.ar'), null);
eq('de un correo con contacto en inglés',
   $mR('Automatic reply', "I'm out of the office until Monday. For anything urgent, please contact maria.gomez@viajes-ejemplo.com.ar")['emails'] ?? null,
   ['maria.gomez@viajes-ejemplo.com.ar']);

$mAreas = $mR('Re: Retomando el contacto',
  'La casilla administracion@cargas-ejemplo.com será dada de baja. Dirija su mensaje a: valeria@cargas-ejemplo.com por temas de personal, a; fany@cargas-ejemplo.com por facturación, a; natalia@cargas-ejemplo.com por pagos.',
  ['de' => 'administracion@cargas-ejemplo.com', 'destino' => 'administracion@cargas-ejemplo.com']);
eq('una casilla que se da de baja y deja varias por área: contactos nuevos, no un reemplazo', $mAreas['tipo'] ?? null, 'derivacion');
eq('…las tres', $mAreas['emails'] ?? null, ['valeria@cargas-ejemplo.com', 'fany@cargas-ejemplo.com', 'natalia@cargas-ejemplo.com']);
eq('«nombre_apellido@» es un formato, no una persona',
   $mR('De vacaciones', 'Estoy de vacaciones. Podés enviarnos un mail a calidad@super-ejemplo.com o a nombre_apellido@super-ejemplo.com')['emails'] ?? null,
   ['calidad@super-ejemplo.com']);

eq('no se cargan casillas de áreas a las que no se vende',
   $mR('Fuera de la oficina', 'Estoy de licencia. Por favor contactar a asistenciasrrhh@x-ejemplo.com, departamento.medico@x-ejemplo.com, reclamos@x-ejemplo.com, cobranzas@x-ejemplo.com, ar_datospersonales@x-ejemplo.com o compras@x-ejemplo.com')['emails'] ?? null,
   ['compras@x-ejemplo.com']);
ok('un apellido Pagotto o Medici no es un área', !respuesta_casilla_no_comercial('juan.pagotto@x.com') && !respuesta_casilla_no_comercial('ana.medici@x.com')
   && !respuesta_casilla_no_comercial('ornella.pagano@x.com') && !respuesta_casilla_no_comercial('marianela.medina@x.com'));
ok('…pero sanofi.brasilfarmacovigilancia@ sí', respuesta_casilla_no_comercial('sanofi.brasilfarmacovigilancia@x.com'));
ok('…y ta.hr@ también', respuesta_casilla_no_comercial('ta.hr@x.com'));
contiene('el HTML no pega la dirección con la palabra siguiente', respuesta_html_a_texto('<a href="mailto:g@seguros-ejemplo.com.ar">g@seguros-ejemplo.com.ar</a><br>Tel 1234'), 'g@seguros-ejemplo.com.ar');
no_contiene('…ni queda «com.arTel»', respuesta_html_a_texto('<span>g@seguros-ejemplo.com.ar</span><span>Tel</span>'), 'com.arTel');
eq('la dirección sale bien de un correo sólo en HTML',
   $mR('Fuera de Oficina', respuesta_html_a_texto('<p>No me encuentro. Cualquier urgencia escribir a <a href="mailto:pedro@seguros-ejemplo.com.ar">pedro@seguros-ejemplo.com.ar</a></p><p>Tel 4321</p>'))['emails'] ?? null,
   ['pedro@seguros-ejemplo.com.ar']);

echo "== Campañas · Nombre de un contacto a partir del correo ==\n";
eq('nombre.apellido', contacto_nombre_de_correo('carolina.ciampa@golosinas-ejemplo.com', ['carolina' => 'Carolina']), ['Carolina', 'Ciampa', false]);
eq('con tilde, si el nombre es conocido', contacto_nombre_de_correo('veronica.kock@x.com', ['veronica' => 'Verónica']), ['Verónica', 'Kock', false]);
eq('una casilla genérica queda para revisar', contacto_nombre_de_correo('pasajes@viajes-ejemplo.com.ar', []), ['Pasajes', '', true]);
eq('inicial y apellido: para revisar', contacto_nombre_de_correo('fpalacios@palmeras-ejemplo.ar', []), ['Fpalacios', '', true]);
$mNombres = ['federico' => 'Federico', 'carlos' => 'Carlos', 'matias' => 'Matías', 'valeria' => 'Valeria', 'ana' => 'Ana'];
eq('nombre y apellido pegados', contacto_nombre_de_correo('federicoarena@x.com', $mNombres), ['Federico', 'Arena', true]);
eq('…otro', contacto_nombre_de_correo('carlosdalmasso@x.com', $mNombres), ['Carlos', 'Dalmasso', true]);
eq('sólo el nombre, con su tilde', contacto_nombre_de_correo('matias@x.com', $mNombres), ['Matías', '', true]);
eq('nombre y una inicial: no inventa un apellido', contacto_nombre_de_correo('valeriac@x.com', $mNombres), ['Valeriac', '', true]);
eq('un nombre corto no se usa para partir («ana» en «analistas»)', contacto_nombre_de_correo('analistas@x.com', $mNombres), ['Analistas', '', true]);
