<?php

use yii\helpers\Html;
use app\components\ListReturnUrl;

$this->title = 'Nuevo usuario';
$volver = ListReturnUrl::url('user/index');
$this->params['breadcrumbs'][] = ['label' => 'Usuarios', 'url' => $volver];
$this->params['breadcrumbs'][] = $this->title;
?>
<?= Html::a('&larr; Regresar', $volver, ['class' => 'btn-back']) ?>
<h1 class="contrato-titulo mb-4"><?= Html::encode($this->title) ?></h1>
<?= $this->render('_form', ['model' => $model]) ?>
