<?php
declare(strict_types=1);

// ============================================================
//  GET api/v1/negocios-ganados — lo que Facturación tiene para facturar.
//
//  Lo pide la API de Facturación (apithub.intellihelp.tech), de servidor a
//  servidor, para mostrar los negocios ganados que todavía no cargó. El
//  negocio nace y se gana acá; allá se le ponen las cuotas y se factura.
//
//  ?id=N devuelve sólo ese (404 si no existe, está en la papelera o no está
//  ganado): con eso Facturación confirma que se puede cargar.
//
//  Contrato: md/INTEGRACION-FACTURACION.md. Firma obligatoria con una clave de
//  permiso 'facturacion': la de la web no sirve, porque esto trae importes y
//  datos de clientes. Límite: 60 pedidos por minuto por clave.
//  Módulo: Negocios (503 modulo_apagado si está apagado). Sólo lectura.
// ============================================================

try {
    api_contexto(['accion' => 'api/v1/negocios-ganados']);
    api_metodo(['GET']);
    $token = api_autenticar('facturacion');
    api_limitar('k:' . (int)$token['id'] . ':negocios-ganados:60', 60, 60);

    if (!modulo_activo('negocios')) {
        api_error(503, 'modulo_apagado', 'Los negocios no están disponibles en este momento.');
    }

    $idTxt = (string)($_GET['id'] ?? '');
    if ($idTxt !== '' && !preg_match('/^[1-9]\d{0,17}$/', $idTxt)) {
        api_error(400, 'parametros_invalidos', 'El negocio no es válido.', ['campos' => ['id' => 'Formato inválido.']]);
    }

    $filas = negocios_ganados($idTxt !== '' ? (int)$idTxt : null);
    if ($idTxt !== '' && !$filas) {
        api_error(404, 'no_encontrado', 'Ese negocio no existe o no está ganado.');
    }

    api_responder(200, [
        'ok'       => true,
        'negocios' => array_map('negocio_ganado_api', $filas),
        // true: hay más de NEGOCIOS_GANADOS_MAX y faltan los más viejos.
        'recortado' => count($filas) >= NEGOCIOS_GANADOS_MAX,
    ]);
} catch (\Throwable $e) {
    api_fallo($e);
}
