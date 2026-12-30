<?php

use app\components\AccessPolicy;
use yii\helpers\Html;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var array<string, int> $stats */
/** @var string $hoy */
/** @var array<string, app\models\Contrato[]> $vencimientos */
/** @var string $prioridad */
/** @var app\models\ContratoActividad[] $actividad */

$this->title = 'Inicio · Panel de seguimiento';
$this->registerCssFile('@web/css/panel.css');
$this->registerJsFile('@web/js/prioridades.js');
$formato = Yii::$app->formatter;
$icono = static fn(string $nombre): string => '<svg class="panel-icon" aria-hidden="true" focusable="false"><use href="'
    . Html::encode(Url::to('@web/images/panel.svg') . '#' . $nombre) . '"/></svg>';
$listado = static fn(string $grupo): array => $grupo === 'total'
    ? ['/contrato/index'] : ['/contrato/index', 'ContratoSearchs' => ['grupo' => $grupo]];
$origen = ['origen' => 'panel'];
if ($prioridad !== 'todos') {
    $origen['prioridad'] = $prioridad;
}
$tarjetas = [
    'total' => ['Contratos registrados', 'folder'],
    'proceso' => ['En proceso de firmas', 'clock'],
    'concluidos' => ['Concluidos', 'check'],
    'firmas' => ['Firmas pendientes', 'pen'],
];
$accesos = [
    'contrato/create' => ['Nuevo contrato', 'add', $origen],
    'contrato/index' => ['Consultar contratos', 'folder', []],
    'firma/index' => ['Consultar firmas', 'pen', []],
    'contrato/reporte' => ['Generar reporte', 'report', $origen],
    'contrato/actividad' => ['Historial de actividad', 'history', []],
];
$porcentaje = $stats['total'] ? 100 * $stats['proceso'] / $stats['total'] : 0;
$proporcion = static function (int $cantidad) use ($stats, $formato): string {
    $fraccion = $cantidad / $stats['total'];
    return match (true) {
        $fraccion > 0 && $fraccion < 0.001 => '< ' . $formato->asPercent(0.001, 1),
        $fraccion < 1 && $fraccion > 0.999 => '> ' . $formato->asPercent(0.999, 1),
        default => $formato->asPercent($fraccion, 1),
    };
};
?>
<div class="dashboard">
    <header class="panel-header">
        <h1>Panel de seguimiento</h1>
        <time datetime="<?= $hoy ?>"><?= $icono('calendar') ?><?= Html::encode(ucfirst($formato->asDate($hoy, 'full'))) ?></time>
    </header>

    <section class="panel-metrics" aria-label="Resumen de contratos y firmas">
        <?php foreach ($tarjetas as $grupo => [$titulo, $simbolo]): ?>
            <a class="panel-metric" href="<?= Html::encode(Url::to($listado($grupo))) ?>">
                <span class="metric-icon"><?= $icono($simbolo) ?></span>
                <span class="metric-label"><?= $titulo ?></span>
                <span class="metric-value">
                    <strong><?= $formato->asInteger($stats[$grupo]) ?></strong>
                    <?php if ($grupo === 'firmas' && $stats['firmas']): ?>
                        <small>en <?= $formato->asInteger($stats['contratosConFirmas']) ?> <?= $stats['contratosConFirmas'] === 1 ? 'contrato' : 'contratos' ?></small>
                    <?php endif; ?>
                </span>
                <?= $icono('arrow') ?>
            </a>
        <?php endforeach; ?>
    </section>

    <div class="panel-grid">
        <?= $this->render('_prioridades', compact('stats', 'hoy', 'vencimientos', 'prioridad', 'icono', 'listado', 'origen')) ?>

        <section class="panel-box distribution" aria-labelledby="distribucion">
            <h2 id="distribucion">Distribución de contratos</h2>
            <?php if ($stats['total']): ?>
                <div class="distribution-body">
                    <div class="distribution-chart" aria-hidden="true">
                        <svg viewBox="0 0 120 120" fill="none" stroke-width="16">
                            <circle cx="60" cy="60" r="50" stroke="var(--completed)"/>
                            <circle cx="60" cy="60" r="50" stroke="var(--pending)" transform="rotate(-90 60 60)"
                                pathLength="100" stroke-dasharray="<?= round($porcentaje, 5) ?> 100"/>
                        </svg>
                        <strong class="<?= $stats['total'] >= 100000 ? 'long-count' : '' ?>"><?= $formato->asInteger($stats['total']) ?></strong>
                        <span>Total</span>
                    </div>
                    <div class="distribution-key">
                        <?php foreach (['proceso' => 'En proceso', 'concluidos' => 'Concluidos'] as $grupo => $nombre): ?>
                            <a class="key-<?= $grupo ?>" href="<?= Html::encode(Url::to($listado($grupo))) ?>">
                                <span><?= $nombre ?></span>
                                <strong><?= $formato->asInteger($stats[$grupo]) ?></strong>
                                <span><?= Html::encode($proporcion($stats[$grupo])) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <p class="panel-empty">La distribución aparecerá al registrar el primer contrato.</p>
            <?php endif; ?>
        </section>

        <?php if (AccessPolicy::allows('contrato/actividad')): ?>
            <section class="panel-box recent" aria-labelledby="actividad">
                <div class="box-heading">
                    <h2 id="actividad">Actividad reciente</h2>
                    <?= Html::a('Ver historial ' . $icono('arrow'), ['/contrato/actividad']) ?>
                </div>
                <?php if (!$actividad): ?>
                    <p class="panel-empty">Todavía no hay movimientos registrados.</p>
                <?php endif; ?>
                <?php foreach ($actividad as $evento): ?>
                    <?php if (!$evento->contrato) { continue; } ?>
                    <a class="recent-event" href="<?= Html::encode(Url::to(['/contrato/view', 'registro' => $evento->contrato] + $origen)) ?>">
                        <span class="event-icon"><?= $icono(match ($evento->entidad) {
                            'firma' => 'pen', 'nota' => 'add', default => 'folder',
                        }) ?></span>
                        <span>
                            <strong><?= Html::encode($evento->resumen) ?></strong>
                            <span><?= Html::encode($evento->contrato->codigo) ?> · <?= Html::encode($evento->actor_nombre) ?></span>
                        </span>
                        <time datetime="<?= date('c', $evento->created_at) ?>">
                            <?= Html::encode($formato->asDatetime($evento->created_at, 'd MMM y, HH:mm')) ?>
                        </time>
                    </a>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <nav class="panel-box shortcuts" aria-labelledby="accesos">
            <h2 id="accesos">Accesos rápidos</h2>
            <?php foreach ($accesos as $ruta => [$texto, $simbolo, $parametros]): ?>
                <?php if (AccessPolicy::allows($ruta)): ?>
                    <?= Html::a($icono($simbolo) . $texto . $icono('right'), ['/' . $ruta] + $parametros) ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    </div>
</div>
