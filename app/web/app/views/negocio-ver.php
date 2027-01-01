<?php
// ============================================================
//  Vista de la ficha de un negocio.
//
//  La dibuja pages/negocio-ver.php. Recibe:
//    $n            el negocio con los nombres de etapa, embudo, cuenta,
//                  contacto, propietario y campaña (negocio_get)
//    $etapas       las etapas activas del embudo del negocio, más la actual
//                  aunque esté desactivada ('inactiva')
//    $historial    tramos de negocio_etapas, del más viejo al más nuevo
//    $notas, $actividades, $linea  para los paneles de la derecha
//
//  Los colores de etapa se pegan en atributos style; se escapan con e() y,
//  además, pages/embudos.php sólo acepta colores #rrggbb.
// ============================================================
/** @var array $n @var array $etapas @var array $historial @var array $notas
 *  @var array $actividades @var array $linea */
?>
<div class="detail-head">
    <span class="avatar-fallback" style="background:<?= e($n['etapa_color']) ?>"><?= icon('negocios', 22) ?></span>
    <div class="grow">
        <h1><?= e($n['nombre']) ?></h1>
        <div class="sub">
            <?php if ($n['cuenta_id']): ?>
                <a href="<?= e(url('cuenta-ver?id=' . (int)$n['cuenta_id'])) ?>"><?= e($n['cuenta']) ?></a>
            <?php else: ?>Sin empresa<?php endif; ?>
            <?php if ($n['contacto_id']): ?>
                · <a href="<?= e(url('contacto-ver?id=' . (int)$n['contacto_id'])) ?>"><?= e($n['contacto']) ?></a>
            <?php endif; ?>
        </div>
    </div>
    <div class="head-actions">
        <a class="btn btn-ghost" href="<?= e(url('actividad-form?negocio_id=' . (int)$n['id'])) ?>"><?= icon('tareas', 16) ?>Nueva actividad</a>
        <a class="btn btn-primary" href="<?= e(url('negocio-form?id=' . (int)$n['id'])) ?>"><?= icon('editar', 16) ?>Editar</a>
    </div>
</div>

<div class="cards">
    <div class="card stat">
        <span class="stat-label">Importe</span>
        <span class="stat-value"><?= money((float)$n['importe'], $n['moneda']) ?></span>
    </div>
    <div class="card stat">
        <span class="stat-label">Ponderado (<?= (int)$n['probabilidad'] ?> %)</span>
        <span class="stat-value accent"><?= money((float)$n['ingreso_esperado'], $n['moneda']) ?></span>
    </div>
    <div class="card stat">
        <span class="stat-label">Cierre estimado</span>
        <span class="stat-value sm"><?= fecha_corta($n['fecha_cierre']) ?></span>
        <span class="stat-foot"><?= $n['fecha_cierre'] ? tiempo_relativo($n['fecha_cierre']) : '' ?></span>
    </div>
    <div class="card stat">
        <span class="stat-label">Etapa</span>
        <span class="stat-value sm" style="color:<?= e($n['etapa_color']) ?>"><?= e($n['etapa']) ?></span>
        <span class="stat-foot"><?= e($n['embudo']) ?></span>
    </div>
</div>

<div class="card mb-4">
    <div class="card-head"><h2>Mover de etapa</h2></div>
    <?php // Postea a negocio-etapa. La etapa actual siempre está en la lista y queda marcada: «Mover» sin elegir otra no cambia nada. ?>
    <form method="post" action="<?= e(url('negocio-etapa')) ?>" class="urow">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
        <select name="etapa_id" class="w-lg">
            <?php foreach ($etapas as $et): ?>
                <option value="<?= (int)$et['id'] ?>" <?= (int)$n['etapa_id'] === (int)$et['id'] ? 'selected' : '' ?>>
                    <?= e($et['nombre']) ?> (<?= (int)$et['probabilidad'] ?> %)<?= !empty($et['inactiva']) ? ' · desactivada' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php // El motivo se guarda sólo al mover a una etapa perdida (vacío, se conserva el que había); a cualquier otra etapa se borra. ?>
        <input name="motivo_perdida" placeholder="Motivo (si se pierde)" maxlength="200" class="w-lg">
        <?php // Ganado pasa a Facturación, que reconoce al cliente por el CUIT. Si la empresa ya lo tiene no se pide. ?>
        <?php if ($n['cuenta_id'] && !validar_cuit($n['cuenta_cuit'])): ?>
            <input name="cuit" placeholder="CUIT de la empresa (si se gana)" maxlength="13" inputmode="numeric" class="w-lg"
                   aria-label="CUIT de la empresa, obligatorio para marcarlo como ganado">
        <?php endif; ?>
        <button class="btn btn-primary btn-sm"><?= icon('convertir', 15) ?>Mover</button>
    </form>
    <p class="muted small mt-3"><?= $n['etapa_tipo'] === 'ganada'
        ? 'Está ganado: aparece en Facturación, en Negocio, para cargarle las cuotas.'
        : 'Al ganarlo pasa a Facturación. Hace falta la empresa con su CUIT.' ?></p>
</div>

<div class="detail">
    <div class="col-stack">
        <div class="card">
            <div class="card-head"><h2>Detalle</h2></div>
            <div class="kv">
                <div><div class="k">Propietario</div><div class="v"><?= e($n['propietario'] ?: '—') ?></div></div>
                <div><div class="k">CUIT de la empresa</div><div class="v"><?= $n['cuenta_cuit'] ? e(formatear_cuit($n['cuenta_cuit'])) : '—' ?></div></div>
                <div><div class="k">Tipo</div><div class="v"><?= e($n['tipo'] ?: '—') ?></div></div>
                <div><div class="k">Fuente</div><div class="v"><?= e($n['fuente'] ?: '—') ?></div></div>
                <div><div class="k">Campaña de origen</div><div class="v">
                    <?php if ($n['campana_id']): ?>
                        <a href="<?= e(url('campana-ver?id=' . (int)$n['campana_id'])) ?>"><?= e($n['campana']) ?></a>
                    <?php else: ?>—<?php endif; ?>
                </div></div>
                <div><div class="k">Siguiente paso</div><div class="v"><?= e($n['siguiente_paso'] ?: '—') ?></div></div>
                <div><div class="k">Motivo de pérdida</div><div class="v"><?= e($n['motivo_perdida'] ?: '—') ?></div></div>
                <div><div class="k">Alta</div><div class="v"><?= fecha_hora($n['creado_en']) ?></div></div>
                <div><div class="k">Cerrado</div><div class="v"><?= $n['cerrado_en'] ? fecha_hora($n['cerrado_en']) : '—' ?></div></div>
            </div>
            <?php if (trim((string)$n['descripcion']) !== ''): ?>
                <p class="desc-sep"><?= e($n['descripcion']) ?></p>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-head"><h2>Recorrido por el embudo</h2></div>
            <?php if (!$historial): ?>
                <p class="muted small">Sin movimientos de etapa.</p>
            <?php else: ?>
                <div class="timeline">
                    <?php // Del tramo más nuevo al más viejo. Los días se calculan con la hora del servidor de PHP contra las fechas que puso MySQL (NOW()). ?>
                    <?php foreach (array_reverse($historial) as $h):
                        $dias = $h['hasta']
                            ? round((strtotime((string)$h['hasta']) - strtotime((string)$h['desde'])) / 86400, 1)
                            : round((time() - strtotime((string)$h['desde'])) / 86400, 1);
                    ?>
                        <div class="tl-item">
                            <div class="tl-when"><?= fecha_hora($h['desde']) ?> · <?= e($h['usuario'] ?: 'sistema') ?></div>
                            <div class="tl-title"><span class="chip" style="background:<?= e($h['color']) ?>1f;color:<?= e($h['color']) ?>"><?= e($h['etapa']) ?></span></div>
                            <div class="tl-detail"><?= $h['hasta'] ? 'Estuvo ' . $dias . ' días' : 'Etapa actual · hace ' . $dias . ' días' ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-stack">

<?php // Los parciales leen variables sueltas: _etiquetas.php $etqEntidad/$etqId, _adjuntos.php $adjEntidad/$adjId, _notas.php $notas y _actividades_panel.php $actividades. ?>
<?php $etqEntidad = 'negocio'; $etqId = (int)$n['id'];
      include APP . '/views/_etiquetas.php'; ?>
        <?php $adjEntidad = 'negocio'; $adjId = (int)$n['id'];
      include APP . '/views/_adjuntos.php'; ?>
        <?php include APP . '/views/_notas.php'; ?>
        <?php include APP . '/views/_actividades_panel.php'; ?>
        <div class="card">
            <div class="card-head"><h2>Historial</h2></div>
            <?php if (!$linea): ?>
                <p class="muted small">Sin movimientos registrados.</p>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($linea as $x): ?>
                        <div class="tl-item <?= e($x['tipo']) ?>">
                            <div class="tl-when"><?= fecha_hora($x['cuando']) ?> · <?= e($x['actor'] ?: 'sistema') ?></div>
                            <div class="tl-title"><?= e($x['titulo']) ?></div>
                            <?php if ($x['detalle']): ?><div class="tl-detail"><?= e($x['detalle']) ?></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
