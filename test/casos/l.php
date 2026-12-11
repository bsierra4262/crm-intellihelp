<?php
declare(strict_types=1);

// ============================================================
//  Casos sin base: el nombre del saludo de las campañas
//  (campana_nombre_saludo, campanas.php). Prefijo $l.
// ============================================================

echo "== Campañas · Nombre del saludo ==\n";
$lConocidos = ['victoria' => 'Victoria', 'veronica' => 'Verónica', 'pablo' => 'Pablo', 'juan' => 'Juan', 'antonio' => 'Antonio',
               'fabian' => 'Fabián', 'trinidad' => 'Trinidad', 'martin' => 'Martín', 'rodolfo' => 'Rodolfo', 'ana' => 'Ana'];
$lS = fn(string $n, string $e = 'x@y.com') => campana_nombre_saludo($n, $e, $lConocidos);
eq('el caso normal', $lS('Juan Carlos López', 'jclopez@acme.com'), 'Juan');
eq('saca el título «Cr.»', $lS('Cr. Rubén Giorgi'), 'Rubén');
eq('saca «Cra.» y «Ing.»', [$lS('Cra. Dora Nannini'), $lS('Ing. Lucas Álvarez')], ['Dora', 'Lucas']);
eq('«Ing.santiago» pegado', $lS('Ing.santiago Passerón'), 'Santiago');
eq('TODO MAYÚSCULAS', $lS('JEAN CARLOS MORENO'), 'Jean');
eq('todo minúsculas', $lS('analia gonzalez'), 'Analia');
eq('«Apellido, Nombre»', $lS('Vázquez, Joaquín'), 'Joaquín');
eq('una inicial adelante se saltea', $lS('F. Angelino'), 'Angelino');
eq('«Ing. Abel R.»', $lS('Ing. Abel R.'), 'Abel');
eq('un «#» suelto no molesta', $lS('Antonio Aracre #', 'aaracre@syngenta.com'), 'Antonio');
eq('caracteres rotos de la importación', $lS("Mart\u{00C3}\u{00AD}n Strada"), 'Martín');
eq('la dirección es de otra persona: se saluda a quien la lee', $lS('Pablo Dinitroff', 'victoria.mura@swissmedical.com.ar'), 'Victoria');
eq('…con su tilde', $lS('Antonio Aracre #', 'veronica.kockar@syngenta.com'), 'Verónica');
eq('si la dirección es suya, su nombre', $lS('Victoria Mura', 'victoria.mura@swissmedical.com.ar'), 'Victoria');
eq('si coincide el apellido, su nombre', $lS('Rodolfo Daniel Sormani', 'r.sormani@ema.com.ar'), 'Rodolfo');
eq('una dirección de un cargo no cambia el nombre', $lS('Marcos Actis', 'vice.institucional@unlp.edu.ar'), 'Marcos');
eq('sin nombre y con dirección de persona, el de la dirección', $lS('', 'trinidad.rivarola@mdlz.com'), 'Trinidad');
eq('sin nombre y dirección genérica: vacío (sale «¡Hola!»)', $lS('', 'info@acme.com'), '');

echo "== Campañas · Enlace a la página de diagnóstico ==\n";
eq('el enlace lleva la campaña', campana_enlace_diagnostico(18),
   'https://www.intellihelp.tech/diagnostico-sin-cargo/?utm_source=crm&utm_medium=email&utm_campaign=crm-18');
eq('sin campaña, la página sola', campana_enlace_diagnostico(null), 'https://www.intellihelp.tech/diagnostico-sin-cargo/');
contiene('{{diagnostico}} se reemplaza en la plantilla', render_plantilla('Elegí acá: {{diagnostico}}', ['diagnostico' => campana_enlace_diagnostico(18)]), 'utm_campaign=crm-18');
eq('una marca que no es de una campaña del CRM no se atribuye', campana_de_utm(['utm_campaign' => 'black-friday']), null);
