<?php
declare(strict_types=1);

// ============================================================
//  Casos sin base: consultas de la web con pinta de bot
//  (entrada_web_spam, crm.php). Prefijo $k.
// ============================================================

echo "== Web · Consultas de bots ==\n";
$kS = fn(string $n, string $e, string $m) => entrada_web_spam(['nombre' => $n, 'empresa' => $e, 'mensaje' => $m]);
ok('el bot del 27/11: «Daniel Semly» en los tres campos', $kS('Daniel Semly', 'Daniel Semly', 'Daniel Semly') !== null);
ok('mayúsculas y espacios no lo salvan', $kS('Daniel  Semly', 'daniel semly', 'DANIEL SEMLY ') !== null);
ok('un enlace en el nombre', $kS('Ganá dinero https://x.example', 'Acme', 'Hola') !== null);
ok('www en la empresa', $kS('Ana Gómez', 'www.promo-seo.example', 'Hola') !== null);
ok('un mensaje con tres enlaces', $kS('Ana', 'Acme', 'mirá http://a.example http://b.example https://c.example') !== null);
eq('una consulta normal pasa', $kS('Ana Gómez', 'Acme S.A.', 'Quisiera una cotización de cámaras para dos sedes.'), null);
eq('un monotributista con su nombre como empresa pasa', $kS('Juan Pérez', 'Juan Pérez', 'Necesito soporte para mi estudio.'), null);
eq('sin mensaje y con su nombre como empresa, pasa', $kS('Juan Pérez', 'Juan Pérez', ''), null);
eq('una empresa que se llama «algo.com» pasa', $kS('Lucía Ruiz', 'Viajes.com', 'Hola, necesitamos una red nueva.'), null);
eq('un enlace en el mensaje no alcanza', $kS('Ana', 'Acme', 'Les dejo nuestra web: https://acme.example'), null);
