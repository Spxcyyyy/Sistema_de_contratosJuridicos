<?php

use yii\helpers\Html;
use yii\helpers\Url;

/** @var array<string, int> $stats */
/** @var string $hoy */
/** @var array<string, app\models\Contrato[]> $vencimientos */
/** @var string $prioridad */
/** @var Closure $icono */
/** @var Closure $listado */
/** @var array $origen */

$formato = Yii::$app->formatter;
$grupos = [
    'vencidos' => ['Vencidos', 'overdue', 'alert', 'Contratos vencidos', 'No hay contratos vencidos.'],
    'proximos' => ['Por vencer', 'upcoming', 'clock', 'Próximos vencimientos', 'No hay contratos por vencer en este periodo.'],
];
$total = $stats['vencidos'] + $stats['proximos'];
?>
<section class="panel-box priorities" aria-labelledby="prioridades">
    <div class="box-heading">
        <h2 id="prioridades">Atención prioritaria</h2>
        <time datetime="<?= $hoy ?>"><?= $icono('calendar') ?><?= Html::encode($formato->asDate($hoy, 'long')) ?></time>
    </div>
    <?= Html::beginForm(['/site/dashboard'], 'get', [
        'class' => 'deadline-filters', 'aria-label' => 'Filtrar por vencimiento',
    ]) ?>
        <?php foreach (['todos' => ['Todos', '']] + $grupos as $clave => [$nombre, $clase]): ?>
            <button type="submit" name="prioridad" value="<?= $clave ?>" class="<?= $clase ?>"
                aria-pressed="<?= $prioridad === $clave ? 'true' : 'false' ?>" aria-controls="vencimientos">
                <?= $nombre ?>
                <span class="deadline-count"><?= $formato->asInteger($clave === 'todos' ? $total : $stats[$clave]) ?></span>
            </button>
        <?php endforeach; ?>
    <?= Html::endForm() ?>
    <div id="vencimientos" aria-live="polite">
        <?php foreach ($grupos as $clave => [$nombre, $clase, $simbolo, $titulo, $vacio]): ?>
            <section class="deadline-group <?= $clase ?>" data-grupo="<?= $clave ?>"
                aria-labelledby="titulo-<?= $clave ?>"<?= $prioridad !== 'todos' && $prioridad !== $clave ? ' hidden' : '' ?>>
                <h3 id="titulo-<?= $clave ?>">
                    <?= $icono($simbolo) ?><?= $titulo ?>
                    <?php if ($clave === 'proximos'): ?>
                        <small>Hoy y los próximos 7 días</small>
                    <?php endif; ?>
                </h3>
                <?php foreach ($vencimientos[$clave] as $indice => $contrato):
                    $url = ['/contrato/view', 'registro' => $contrato] + $origen;
                    $extra = $indice >= 3;
                ?>
                    <a class="deadline-item" href="<?= Html::encode(Url::to($url)) ?>"
                        <?= $extra ? 'data-extra' : '' ?><?= $extra && $prioridad === 'todos' ? ' hidden' : '' ?>>
                        <span class="deadline-info">
                            <strong><?= Html::encode($contrato->nomenclatura) ?></strong>
                            <span><?= Html::encode($contrato->codigo) ?> · <?= Html::encode($contrato->encargado) ?></span>
                        </span>
                        <span class="deadline-date">
                            <span class="deadline-status"><?= Html::encode($contrato->avisoVencimiento['texto']) ?></span>
                            <time datetime="<?= Html::encode($contrato->fecha_vencimiento) ?>"><?= Html::encode($formato->asDate($contrato->fecha_vencimiento, 'd MMM y')) ?></time>
                        </span>
                        <?= $icono('right') ?>
                    </a>
                <?php endforeach; ?>
                <?php if (!$vencimientos[$clave]): ?>
                    <p class="panel-empty"><?= $icono('check') ?><?= $vacio ?></p>
                <?php else: ?>
                    <a class="deadline-more" href="<?= Html::encode(Url::to($listado($clave))) ?>">
                        Ver listado de contratos <?= strtolower($nombre) ?> <?= $icono('arrow') ?>
                    </a>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
    <?php if ($stats['sin-fecha']): ?>
        <a class="undated" href="<?= Html::encode(Url::to($listado('sin-fecha'))) ?>">
            <?= $icono('info') ?>
            <span><?= $formato->asInteger($stats['sin-fecha']) ?> <?= $stats['sin-fecha'] === 1 ? 'contrato' : 'contratos' ?> en proceso sin fecha límite</span>
            <?= $icono('arrow') ?>
        </a>
    <?php endif; ?>
</section>
