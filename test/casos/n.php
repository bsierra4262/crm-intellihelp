<?php
declare(strict_types=1);

// ============================================================
//  Casos sin base de los negocios ganados que pasan a Facturación: el CUIT
//  obligatorio al ganar y la forma de lo que se manda.
//  Los carga run_tests.php; usan ok(), eq(), contiene() y no_contiene().
// ============================================================

require_once $SRC . '/negocios.php';

$__err = static function (callable $f): string {
    try { $f(); return ''; } catch (\RuntimeException $e) { return $e->getMessage(); }
};

contiene('ganar sin empresa no se puede', $__err(fn() => negocio_cuit_para_ganar(null, '30-71031609-7')), 'vinculá la empresa');
contiene('ganar sin CUIT no se puede', $__err(fn() => negocio_cuit_para_ganar(['nombre' => 'ACME', 'cuit' => null])), 'falta el CUIT de ACME');
contiene('un CUIT mal escrito se rechaza', $__err(fn() => negocio_cuit_para_ganar(['nombre' => 'ACME', 'cuit' => ''], '30-71031609-1')), 'dígito verificador');
eq('el CUIT escrito se guarda sólo con dígitos', negocio_cuit_para_ganar(['nombre' => 'ACME', 'cuit' => null], '20-17031089-7'), '20170310897');
eq('si la empresa ya tiene CUIT, manda el suyo', negocio_cuit_para_ganar(['nombre' => 'ACME', 'cuit' => '20170310897'], '27-30463975-5'), '20170310897');

$__fila = ['id' => '7', 'nombre' => 'Soporte anual', 'descripcion' => ' ', 'importe' => '1500.5', 'moneda' => 'ARS',
    'cerrado_en' => '2026-12-30 10:00:00', 'propietario' => 'Brian', 'cuenta_id' => '3', 'cuenta' => 'ACME SA',
    'cuit' => '20170310897', 'calle' => 'Mitre 10', 'localidad' => '', 'provincia' => 'Buenos Aires',
    'contacto' => 'Ana', 'contacto_email' => 'ana@acme.com', 'contacto_telefono' => ''];
$__g = negocio_ganado_api($__fila);
eq('el importe viaja como texto con dos decimales', $__g['importe'], '1500.50');
eq('lo vacío viaja como null', $__g['descripcion'], null);
eq('la dirección se arma con lo que hay', $__g['empresa']['direccion'], 'Mitre 10, Buenos Aires');
eq('el contacto lleva el correo', $__g['contacto']['email'], 'ana@acme.com');
eq('un CUIT inválido viaja como null', negocio_ganado_api(['cuit' => '123'] + $__fila)['empresa']['cuit'], null);
eq('sin empresa viaja null', negocio_ganado_api(['cuenta_id' => null] + $__fila)['empresa'], null);

// La clave de la web pública no puede leer los negocios.
contiene('negocios-ganados pide el permiso de Facturación',
    (string)file_get_contents($SRC . '/pages/api/v1/negocios-ganados.php'), "api_autenticar('facturacion')");
contiene('y cada clave sirve sólo para su permiso',
    (string)file_get_contents($SRC . '/api.php'), 'if ($token[\'scope\'] !== $alcance');
