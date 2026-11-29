<?php
/** @var array $tipos @var bool $conectado @var array $proximas @var array $feriados */
// ============================================================
//  Vista de la pantalla «Agenda» (la arma pages/agenda.php).
//
//  Recibe:
//    · $tipos ...... tipos de reunión de quien entró, activos y ocultos
//    · $conectado .. si su Google está conectado (google_conectado())
//    · $proximas ... sus próximas 10 reservas confirmadas, con `tipo`
//    · $feriados ... feriados de los próximos 60 días, por fecha (Y-m-d)
//
//  El enlace público de cada tipo se arma con la parte del correo antes de
//  la arroba, igual que lo busca agenda_tipo_por_slug().
// ============================================================
$u = auth_user();
$usuarioSlug = explode('@', (string)$u['email'])[0];
?>
<div class="page-head" data-vivo="cabecera">
    <div>
        <h1>Agenda</h1>
        <p class="muted">Tu página pública de reservas, con Google Calendar y Meet</p>
    </div>
    <div class="head-actions">
        <?php if ($conectado): ?>
            <form class="inline-form" method="post" action="<?= e(url('google-desconectar')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost" data-peligro
                        data-confirmar-titulo="Desconectar Google Calendar"
                        data-confirmar="Se corta el acceso a tu calendario. Las reuniones ya agendadas quedan, pero la agenda pública deja de ofrecer horarios y no se crean más eventos ni enlaces de Meet."
                        data-confirmar-ok="Desconectar"><?= icon('x', 16) ?>Desconectar Google</button>
            </form>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('reservas')) ?>"><?= icon('agenda', 16) ?>Reuniones reservadas</a>
        <a class="btn btn-primary" href="<?= e(url('agenda-form')) ?>"><?= icon('mas', 16) ?>Nuevo tipo de reunión</a>
    </div>
</div>
<?php include APP . '/views/_aviso_gcal.php'; ?>
<?php // Aviso según Google: falta conectar (amarillo) o conectado y respondiendo (verde). ?>


<?php if (!$conectado): ?>
    <div class="flash flash-warn">
        <strong>Falta conectar tu Google Calendar.</strong>
        Sin eso no podemos ver tus horarios ocupados ni crear el Meet automáticamente.
        <a href="<?= e(url('google-login?conectar=1')) ?>">Conectar ahora</a>.
    </div>
<?php elseif (!gcal_falla_pendiente()): ?>
    <?php /* El verde sólo si además Google responde: convivía con el cartel
             rojo de más arriba y los dos se contradecían en la misma pantalla. */ ?>
    <div class="flash flash-success">
        Tu Google Calendar está conectado: los horarios ocupados no se ofrecen y cada reserva
        crea el evento con su Google Meet.
    </div>
<?php endif; ?>
<?php if ($conectado && !meet_tiene_permiso((int) current_user_id())): ?>
    <?php // Las cuentas conectadas antes del permiso de Meet lo tienen que dar una vez (meet.php). ?>
    <div class="flash flash-info">
        <strong>Falta un permiso para marcar solas las reuniones hechas.</strong>
        Cuando termina una reunión, el CRM mira en Google Meet si entraste vos o alguien del equipo y la marca como hecha.
        <a href="<?= e(url('google-login?conectar=1')) ?>">Dar el permiso de Google Meet</a>.
    </div>
<?php endif; ?>

<div class="card table-card mb-4" data-vivo="tabla">
    <div class="table-scroll">
        <table class="grid">
            <thead><tr><th>Tipo de reunión</th><th>Duración</th><th>Enlace público</th><th>Estado</th><th class="acts">Acciones</th></tr></thead>
            <tbody>
            <?php if (!$tipos): ?>
                <tr><td colspan="5" class="empty">Todavía no creaste ningún tipo de reunión. Creá uno y compartí el enlace en tus correos.</td></tr>
            <?php else: foreach ($tipos as $t): $enlace = url_abs('r/' . $usuarioSlug . '/' . $t['slug']); ?>
                <tr>
                    <td data-label="Tipo">
                        <div class="cell-main">
                            <a href="<?= e(url('agenda-form?id=' . (int)$t['id'])) ?>"><strong><?= e($t['nombre']) ?></strong></a>
                            <?php if ($t['con_meet']): ?><small>Crea Google Meet</small><?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Duración"><?= (int)$t['duracion_min'] ?> min</td>
                    <td data-label="Enlace">
                        <a href="<?= e($enlace) ?>" target="_blank" rel="noopener" class="mono"><?= e(recortar($enlace, 46)) ?></a>
                    </td>
                    <td data-label="Estado">
                        <span class="badge <?= $t['activo'] ? 'badge-ok' : 'badge-neutral' ?>"><?= $t['activo'] ? 'Publicado' : 'Oculto' ?></span>
                    </td>
                    <td class="acts" data-label="Acciones">
                        <a class="act" href="<?= e($enlace) ?>" target="_blank" rel="noopener" title="Abrir la página pública"><?= icon('enlace', 16) ?></a>
                        <a class="act" href="<?= e(url('agenda-form?id=' . (int)$t['id'])) ?>" title="Editar"><?= icon('editar', 16) ?></a>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php // Próximas reuniones; la marca «Feriado» compara la fecha de la instalación. ?>
<div class="card">
    <div class="card-head"><h2>Próximas reuniones</h2>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('reservas')) ?>">Ver todas</a>
    </div>
    <?php if (!$proximas): ?>
        <p class="muted small">No tenés reuniones agendadas.</p>
    <?php else: ?>
        <div class="timeline">
            <?php foreach ($proximas as $r): ?>
                <div class="tl-item">
                    <div class="tl-when"><?= fecha_hora($r['inicia_el']) ?> · <?= e($r['tipo']) ?>
                        <?php if (isset($feriados[substr((string)$r['inicia_el'], 0, 10)])): ?><span class="badge badge-pend">Feriado</span><?php endif; ?></div>
                    <div class="tl-title"><?= e($r['invitado_nombre']) ?><?= $r['invitado_empresa'] ? ' · ' . e($r['invitado_empresa']) : '' ?></div>
                    <div class="tl-detail">
                        <?= e($r['invitado_email']) ?>
                        <?php if ($r['meet_url']): ?> · <a href="<?= e($r['meet_url']) ?>" target="_blank" rel="noopener">Entrar por Meet</a><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card mt-4">
    <div class="card-head"><h2>Próximos feriados</h2>
        <?php if (auth_is_admin()): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('feriados')) ?>">Administrar</a><?php endif; ?>
    </div>
    <?php if (!$feriados): ?>
        <p class="muted small">No hay feriados en los próximos dos meses.</p>
    <?php else: ?>
        <p class="muted small">Esos días la agenda no ofrece horarios, ni en la web ni en tu enlace público. Se actualizan solos con el calendario oficial.</p>
        <div class="timeline">
            <?php foreach ($feriados as $f): ?>
                <div class="tl-item">
                    <div class="tl-when"><?= e(ucfirst(fecha_larga($f['fecha']))) ?></div>
                    <div class="tl-title"><?= e(feriado_etiqueta($f)) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
