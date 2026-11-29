<?php
// ============================================================
//  Vista: listado de empresas.
//
//  La dibuja pages/cuentas.php. Filtros (GET), barra de selección para
//  aprobar o devolver a pendientes (POST a la misma página), tabla paginada
//  y borrado por fila (POST a `registro-eliminar`).
//
//  Variables que recibe:
//    $f         array  filtros (q, propietario_id, provincia, tipo, sector,
//                      pendiente, page). `sector` se acepta en la dirección
//                      pero no tiene selector en pantalla.
//    $data      array  cuentas_listar(): rows (con n_contactos), total y paginación
//    $usuarios  array  usuarios activos, para el filtro de propietario
//
//  La columna «Estado» usa ficha_pendiente(): una empresa incompleta que
//  alguien aprobó sale «Aprobado», igual que en el filtro.
//  «Exportar» sólo lo ve un administrador y la papelera de cada fila sólo el
//  propietario o un administrador.
//  Borrar una empresa no toca sus contactos: siguen apuntando a ella.
// ============================================================
?>
<?php /** @var array $f @var array $data @var array $usuarios */ ?>
<div class="page-head" data-vivo="cabecera">
    <div>
        <h1>Empresas</h1>
        <p class="muted"><?= number_format($data['total'], 0, ',', '.') ?> empresas en la base</p>
    </div>
    <div class="head-actions">
        <?php // Exportar a CSV es sólo de administradores (la página lo corta igual). ?>
        <?php if (auth_is_admin()): ?>
            <a class="btn btn-ghost" href="<?= e(url('cuentas' . query_con(['exportar' => 1]))) ?>"><?= icon('descargar', 16) ?>Exportar</a>
        <?php endif; ?>
        <a class="btn btn-primary" href="<?= e(url('cuenta-form')) ?>"><?= icon('mas', 16) ?>Nueva empresa</a>
    </div>
</div>

<form class="filters card" method="get" action="<?= e(url('cuentas')) ?>">
    <div class="filter-grid">
        <label><span>Buscar</span>
            <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Nombre, sitio web, CUIT…">
        </label>
        <label><span>Propietario</span>
            <select name="propietario_id">
                <option value="">Todos</option>
                <?php foreach ($usuarios as $u): ?>
                    <option value="<?= (int)$u['id'] ?>" <?= (string)$f['propietario_id'] === (string)$u['id'] ? 'selected' : '' ?>><?= e($u['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><span>Tipo</span>
            <select name="tipo">
                <option value="">Todos</option>
                <?php foreach (tipos_cuenta() as $t): ?>
                    <option value="<?= e($t) ?>" <?= $f['tipo'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><span>Provincia</span>
            <select name="provincia">
                <option value="">Todas</option>
                <?php foreach (provincias_ar() as $pv): ?>
                    <option value="<?= e($pv) ?>" <?= $f['provincia'] === $pv ? 'selected' : '' ?>><?= e($pv) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <div class="filter-actions">
        <button class="btn btn-primary btn-sm"><?= icon('filtro', 15) ?>Filtrar</button>
        <button type="button" class="btn btn-ghost btn-sm" data-limpiar>Limpiar</button>
        <?php /* Las empresas a las que les falta CUIT, tipo o sector. Muchas
                 nacen de un nombre suelto —una importación, la ficha de un
                 contacto, alguien que reservó una reunión— y hay que poder
                 encontrarlas para completarlas. */ ?>
        <label class="switch push">
            <input type="checkbox" name="pendiente" value="1" <?= ($f['pendiente'] ?? '') === '1' ? 'checked' : '' ?>>
            <span class="track"></span><span class="small">Pendientes de aprobar</span>
        </label>
    </div>
</form>

<?php /* La acción vive FUERA de la tabla y las casillas la referencian con
         `form=`: un <form> adentro de un <table> es HTML inválido y el navegador
         lo saca de ahí al interpretarlo, que es como se desarmó Embudos. */ ?>
<form method="post" id="aprobar" class="barra-sel" data-barra-seleccion hidden>
    <?= csrf_field() ?>
    <span class="barra-sel-n"><strong data-sel-n>0</strong> marcadas</span>
    <button class="btn btn-primary btn-sm" name="accion" value="aprobar"
            data-confirmar-titulo="Aprobar las fichas marcadas"
            data-confirmar="Quedan aprobadas así como están, aunque les falte algún dato. Se puede deshacer."
            data-confirmar-ok="Aprobar"><?= icon('ok', 15) ?>Aprobar las marcadas</button>
    <button class="btn btn-ghost btn-sm" name="accion" value="pendiente"><?= icon('refrescar', 15) ?>Volver a pendientes</button>
</form>
<div class="card table-card" data-vivo="tabla">
    <div class="table-scroll">
        <table class="grid">
            <thead>
                <tr>
                    <?php /* La casilla de la cabecera marca y desmarca la página
                             entera: repasar 100 fichas de a una sería tan lento
                             que nadie lo haría. */ ?>
                    <th class="w-check"><input type="checkbox" data-marcar-todo aria-label="Marcar todas"></th>
                    <th class="w-main">Empresa</th>
                    <th class="num">Contactos</th>
                    <th class="prio-2">Tipo</th>
                    <th class="prio-3">Teléfono</th>
                    <th class="prio-3">Localidad</th>
                    <th class="prio-4">Sitio web</th>
                    <th class="prio-4">Propietario</th>
                    <th class="w-estado">Estado</th>
                    <th class="acts">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$data['rows']): ?>
                <tr><td colspan="10" class="empty">No hay empresas que coincidan con el filtro.</td></tr>
            <?php else: foreach ($data['rows'] as $c): ?>
                <tr>
                    <td class="w-check" data-label="">
                        <input type="checkbox" name="ids[]" value="<?= (int)$c['id'] ?>" form="aprobar" aria-label="Marcar esta ficha">
                    </td>
                    <td data-label="Empresa">
                        <div class="cell-main">
                            <a href="<?= e(url('cuenta-ver?id=' . (int)$c['id'])) ?>"><strong><?= e($c['nombre']) ?></strong></a>
                            <?php if ($c['cuit']): ?><small><?= e(formatear_cuit($c['cuit'])) ?></small><?php endif; ?>
                            <?php if (ficha_pendiente($c)): ?>
                                <small class="pend">Falta <?= e(implode(', ', cuenta_falta($c))) ?></small>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Contactos" class="num"><?= (int)$c['n_contactos'] ?></td>
                    <td data-label="Tipo" class="prio-2">
                        <?= $c['tipo'] ? '<span class="badge badge-info">' . e($c['tipo']) . '</span>' : '<span class="muted">—</span>' ?>
                    </td>
                    <td data-label="Teléfono" class="prio-3"><?= e(telefono_formato($c['telefono']) ?: '—') ?></td>
                    <td data-label="Localidad" class="prio-3"><?= e($c['localidad'] ?: $c['provincia'] ?: '—') ?></td>
                    <td data-label="Sitio web" class="prio-4">
                        <?php if ($c['sitio_web']): ?>
                            <?php // Sin esquema se le antepone https://: así el enlace no puede quedar como javascript: ni relativo. ?>
                            <a href="<?= e(preg_match('#^https?://#i', $c['sitio_web']) ? $c['sitio_web'] : 'https://' . $c['sitio_web']) ?>" target="_blank" rel="noopener"><?= e(recortar($c['sitio_web'], 26)) ?></a>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                    <td data-label="Propietario" class="prio-4"><?= e($c['propietario'] ?: '—') ?></td>
                    <?php /* Una columna propia, no sólo el texto debajo del nombre:
                             de un vistazo se ve cuáles están listas y cuáles no. */ ?>
                    <td data-label="Estado" class="w-estado">
                        <?php if (ficha_pendiente($c)): ?>
                            <span class="badge badge-pend" title="Falta <?= e(implode(', ', cuenta_falta($c))) ?>">Pendiente</span>
                        <?php elseif (!empty($c['pendiente_norm'])): ?>
                            <?php // Aprobada a mano aunque le falte algo: se dice qué, en el título. ?>
                            <span class="badge badge-ok" title="Aprobada aunque falte <?= e(implode(', ', cuenta_falta($c))) ?>">Aprobado</span>
                        <?php else: ?>
                            <span class="badge badge-ok">Aprobado</span>
                        <?php endif; ?>
                    </td>
                    <td class="acts" data-label="Acciones">
                        <a class="act" href="<?= e(url('cuenta-form?id=' . (int)$c['id'])) ?>" title="Editar"><?= icon('editar', 16) ?></a>
                        <?php // Sólo el propietario o un administrador (puedo_mandar_papelera(), registros.php). ?>
                        <?php if (puedo_mandar_papelera('cuenta', $c)): ?>
                        <form class="inline-form" method="post" action="<?= e(url('registro-eliminar')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="entidad" value="cuenta">
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <input type="hidden" name="volver" value="cuentas">
                            <button class="act danger" title="Enviar a la papelera" data-peligro
                                    data-confirmar-titulo="Enviar a la papelera"
                                    data-confirmar="La empresa «<?= e($c['nombre']) ?>» se va a la papelera. Sus contactos siguen existiendo."
                                    data-confirmar-ok="Enviar a la papelera"><?= icon('papelera', 16) ?></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include APP . '/views/_pager.php'; ?>
