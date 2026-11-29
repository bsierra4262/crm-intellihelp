<?php
/** @var array $m @var array $emb @var array $ganadoMes (moneda => importe) @var array $hoy
 *  @var int $vencidas @var array $campanas @var bool $mio
 *  @var bool $verPosibles @var bool $verNegocios @var bool $verActividades @var bool $verCampanas
 *  @var bool $separado */
// Vista del panel, desde pages/dashboard.php (ver ahí qué es cada variable).
// Las zonas con data-vivo las vuelve a pedir vivo.js cada pocos segundos.
// Las tarjetas de módulos apagados no se dibujan.
$u = auth_user();

// Lo que falta terminar de cargar, en un solo número. Es lo más accionable que
// puede mostrar el panel cuando recién se está armando la base: dice cuánto
// trabajo de normalización queda, y lleva directo a hacerlo.
$pendientes = (int)($m['cont_pend'] ?? 0) + (int)($m['cta_pend'] ?? 0);
?>
<div class="page-head">
    <div>
        <h1>Hola, <?= e(explode(' ', (string)$u['nombre'])[0]) ?></h1>
        <p class="muted">
            <?= e(ucfirst(fecha_larga())) ?>
            · <?= $mio ? 'viendo sólo lo asignado a vos' : 'viendo todo el sistema' ?>
        </p>
    </div>
    <div class="head-actions">
        <div class="seg">
            <a class="seg-item <?= $mio ? '' : 'active' ?>" href="<?= e(url('dashboard?ambito=todos')) ?>">Todo</a>
            <a class="seg-item <?= $mio ? 'active' : '' ?>" href="<?= e(url('dashboard?ambito=mio')) ?>">Sólo lo mío</a>
        </div>
        <?php /* Cada uno arma su panel: separado muestra una tarjeta por cosa,
                 unificado junta los totales. Queda guardado por usuario. */ ?>
        <?php /* Va por POST: guarda una preferencia, y un GET no debe escribir. */ ?>
        <form class="inline-form" method="post" action="<?= e(url('dashboard')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="vista" value="<?= $separado ? 'unificado' : 'separado' ?>">
            <?php if ($mio): ?><input type="hidden" name="ambito" value="mio"><?php endif; ?>
            <button class="btn btn-ghost" type="submit" title="<?= $separado ? 'Juntar contactos y empresas en menos tarjetas' : 'Una tarjeta por cada cosa' ?>">
                <?= icon($separado ? 'menu' : 'panel', 16) ?><?= $separado ? 'Ver unificado' : 'Ver separado' ?>
            </button>
        </form>
        <?php /* El botón principal depende de los módulos activos: con Posibles
                 clientes apagado, ofrece «Nuevo contacto». */ ?>
        <?php if ($verPosibles): ?>
            <a class="btn btn-primary" href="<?= e(url('posible-form')) ?>"><?= icon('mas', 16) ?>Nuevo posible cliente</a>
        <?php else: ?>
            <a class="btn btn-primary" href="<?= e(url('contacto-form')) ?>"><?= icon('mas', 16) ?>Nuevo contacto</a>
        <?php endif; ?>
    </div>
</div>

<?php include APP . '/views/_aviso_gcal.php'; ?>

<div class="cards" data-vivo="numeros">
    <?php if ($separado): ?>
        <a class="card stat stat-link" href="<?= e(url('contactos')) ?>">
            <span class="stat-label">Contactos</span>
            <span class="stat-value"><?= number_format($m['contactos'], 0, ',', '.') ?></span>
            <span class="stat-foot">en la base</span>
        </a>
        <a class="card stat stat-link" href="<?= e(url('cuentas')) ?>">
            <span class="stat-label">Empresas</span>
            <span class="stat-value"><?= number_format($m['cuentas'], 0, ',', '.') ?></span>
            <span class="stat-foot">en la base</span>
        </a>
        <?php /* Cada pendiente con su tarjeta y su número grande: en letra chica
                 debajo de otro número, nadie ve cuánto hay por aprobar. */ ?>
        <a class="card stat stat-link" href="<?= e(url('contactos?pendiente=1')) ?>">
            <span class="stat-label">Contactos a aprobar</span>
            <span class="stat-value <?= (int)$m['cont_pend'] ? 'warn' : '' ?>"><?= number_format((int)$m['cont_pend'], 0, ',', '.') ?></span>
            <span class="stat-foot"><?= (int)$m['cont_pend'] ? 'les falta algún dato' : 'todos completos' ?></span>
        </a>
        <a class="card stat stat-link" href="<?= e(url('cuentas?pendiente=1')) ?>">
            <span class="stat-label">Empresas a aprobar</span>
            <span class="stat-value <?= (int)$m['cta_pend'] ? 'warn' : '' ?>"><?= number_format((int)$m['cta_pend'], 0, ',', '.') ?></span>
            <span class="stat-foot"><?= (int)$m['cta_pend'] ? 'les falta algún dato' : 'todas completas' ?></span>
        </a>
    <?php else: ?>
        <a class="card stat stat-link" href="<?= e(url('contactos')) ?>">
            <span class="stat-label">Contactos</span>
            <span class="stat-value"><?= number_format($m['contactos'], 0, ',', '.') ?></span>
            <span class="stat-foot"><?= number_format($m['cuentas'], 0, ',', '.') ?> empresas</span>
        </a>
        <a class="card stat stat-link" href="<?= e(url('contactos?pendiente=1')) ?>">
            <span class="stat-label">Pendientes de aprobar</span>
            <span class="stat-value <?= $pendientes ? 'warn' : '' ?>"><?= number_format($pendientes, 0, ',', '.') ?></span>
            <span class="stat-foot">
                <?= $pendientes
                    ? number_format((int)$m['cont_pend'], 0, ',', '.') . ' contactos · '
                      . number_format((int)$m['cta_pend'], 0, ',', '.') . ' empresas'
                    : 'Todas las fichas están completas' ?>
            </span>
        </a>
    <?php endif; ?>
    <?php if ($verPosibles): ?>
        <a class="card stat stat-link" href="<?= e(url('posibles')) ?>">
            <span class="stat-label">Posibles clientes</span>
            <span class="stat-value"><?= number_format($m['posibles'] ?? 0, 0, ',', '.') ?></span>
            <span class="stat-foot"><?= number_format($m['sin_tocar'] ?? 0, 0, ',', '.') ?> sin contactar</span>
        </a>
    <?php endif; ?>
    <?php if ($verNegocios): ?>
        <a class="card stat stat-link" href="<?= e(url('embudo')) ?>">
            <span class="stat-label">Embudo abierto</span>
            <?php /* Por moneda, sin convertir: pesos y dólares por separado. */ ?>
            <span class="stat-value money"><?= e(money_por_moneda((array)($emb['total'] ?? []))) ?></span>
            <span class="stat-foot"><?= (int)($emb['n'] ?? 0) ?> negocios · <?= e(money_por_moneda((array)($emb['ponderado'] ?? []))) ?> ponderado</span>
        </a>
        <div class="card stat">
            <span class="stat-label">Ganado este mes</span>
            <span class="stat-value accent money"><?= e(money_por_moneda($ganadoMes)) ?></span>
            <?php // La consulta suma desde el 1.º del mes: eso es lo que se muestra. ?>
            <span class="stat-foot">desde el <?= date('01/m') ?></span>
        </div>
    <?php endif; ?>
    <?php if ($verActividades): ?>
        <?php // Lleva el mismo alcance que el número: «Todo» = todo el equipo (propietario_id vacío), «Sólo lo mío» = las propias. ?>
        <a class="card stat stat-link" href="<?= e(url('actividades?vencidas=1&propietario_id=' . ($mio ? (int) current_user_id() : ''))) ?>">
            <span class="stat-label">Actividades vencidas</span>
            <span class="stat-value <?= $vencidas ? 'danger' : '' ?>"><?= number_format($vencidas, 0, ',', '.') ?></span>
            <span class="stat-foot"><?= $vencidas ? 'Hay tareas sin cerrar' : 'Nada vencido' ?></span>
        </a>
    <?php endif; ?>
</div>

<?php if ($verActividades || $verCampanas): ?>
<div class="rep-grid">
    <?php if ($verActividades): ?>
    <div class="card">
        <div class="card-head">
            <h2>Agenda de hoy</h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('actividades?vista=hoy&propietario_id=' . ($mio ? (int) current_user_id() : ''))) ?>">Ver todas</a>
        </div>
        <?php if (!$hoy): ?>
            <p class="muted small">No tenés nada agendado para hoy.</p>
        <?php else: ?>
            <div class="timeline">
                <?php foreach ($hoy as $a):
                    $cuando = $a['inicia_el'] ?: $a['vence_el'];
                    $ico = ['tarea' => 'tareas', 'llamada' => 'llamadas', 'reunion' => 'agenda'][$a['tipo']] ?? 'tareas';
                ?>
                    <div class="tl-item">
                        <div class="tl-when"><?= $cuando ? date('H:i', strtotime($cuando)) : '—' ?> · <?= e(ucfirst($a['tipo'])) ?></div>
                        <div class="tl-title"><?= icon($ico, 14) ?> <?= e($a['asunto']) ?></div>
                        <?php if ($a['contacto']): ?><div class="tl-detail"><?= e($a['contacto']) ?></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($verCampanas): ?>
    <div class="card" data-vivo-campanas>
        <div class="card-head">
            <h2>Campañas en curso</h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('campanas')) ?>">Ver todas</a>
        </div>
        <?php if (!$campanas): ?>
            <p class="muted small">No hay campañas activas en este momento.</p>
        <?php else: ?>
            <?php foreach ($campanas as $c):
                $pct = $c['total'] > 0 ? min(100, round(100 * $c['enviados'] / $c['total'])) : 0;
            ?>
                <div class="mb-3" data-vivo-fila="<?= (int)$c['id'] ?>">
                    <div class="urow entre">
                        <a href="<?= e(url('campana-ver?id=' . (int)$c['id'])) ?>" class="strong"><?= e($c['nombre']) ?></a>
                        <span class="badge <?= $c['estado'] === 'enviando' ? 'badge-ok' : 'badge-neutral' ?>"><?= e($c['estado']) ?></span>
                    </div>
                    <div class="progreso"><i data-vivo-barra style="width:<?= $pct ?>%"></i></div>
                    <div class="small muted" data-vivo-resumen>
                        <?= (int)$c['enviados'] ?> de <?= (int)$c['total'] ?> enviados ·
                        <?= (int)$c['respondidos'] ?> respuestas · <?= (int)$c['rebotados'] ?> rebotes
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
