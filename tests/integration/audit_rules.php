<?php

// Run in a disposable migrated database: AUDIT_DISPOSABLE=1 php tests/integration/audit_rules.php
use app\components\AccessPolicy;
use app\models\Contrato;
use app\models\Firma;
use app\models\ReporteContratoForm;
use app\models\User;

if (PHP_SAPI !== 'cli' || getenv('AUDIT_DISPOSABLE') !== '1') {
    exit(2);
}
$root = dirname(__DIR__, 2);
require "$root/vendor/autoload.php";
require "$root/vendor/yiisoft/yii2/Yii.php";
$config = require "$root/config/web.php";
$config['components']['user']['enableSession'] = false;
new yii\web\Application($config);
require __DIR__ . '/assertions.php';
$failures = 0;
$checks = 0;

$transaction = Yii::$app->db->beginTransaction();
try {
    $read = ['contrato/index', 'contrato/view', 'contrato/marcar-firmado', 'contrato/desmarcar-firmado'];
    $edit = ['site/dashboard', 'contrato/actividad', 'contrato/reporte', 'contrato/create',
        'contrato/update', 'contrato/delete', 'firma/index', 'firma/seleccionar', 'firma/view'];
    $admin = ['user/index', 'user/view', 'user/create', 'user/update', 'user/delete', 'user/reset-password'];
    $routes = [...$read, ...$edit, ...$admin, 'contrato/add-nota'];
    foreach (['admin', 'juridicos', 'recabador', 'desconocido'] as $role) {
        $user = new User(['role' => $role, 'status' => User::STATUS_ACTIVE, 'status_registro' => 'activo']);
        Yii::$app->user->setIdentity($user);
        $allowed = match ($role) {
            'admin' => $routes,
            'juridicos' => [...$read, ...$edit],
            'recabador' => [...$read, 'contrato/add-nota'],
            default => [],
        };
        foreach ($routes as $route) {
            checkAudit("$role $route", AccessPolicy::allows($route) === in_array($route, $allowed, true));
        }
        $user->status = User::STATUS_INACTIVE;
        checkAudit("$role inactive", !AccessPolicy::allows('contrato/index'));
        $user->status = User::STATUS_ACTIVE;
        $user->status_registro = 'eliminado';
        checkAudit("$role deleted", !AccessPolicy::allows('contrato/index'));
    }
    Yii::$app->user->setIdentity(null);
    $admins = User::find()->where(['role' => User::ROLE_ADMIN, 'status' => User::STATUS_ACTIVE])->all();
    if (count($admins) !== 1) {
        throw new RuntimeException('La base desechable requiere exactamente un administrador activo.');
    }
    $admin = $admins[0];
    $admin->scenario = User::SCENARIO_UPDATE;
    $admin->role = User::ROLE_JURIDICOS;
    checkAudit('preserve last admin role', !$admin->save() && $admin->hasErrors('role'));
    $admin->refresh();
    $admin->status = User::STATUS_INACTIVE;
    checkAudit('preserve last admin status', !$admin->save() && $admin->hasErrors('role'));
    $admin->refresh();
    checkAudit('preserve last admin on delete', $admin->delete() === false && $admin->refresh());
    $second = new User(['username' => 'adminExtra', 'email' => 'extra@example.invalid', 'role' => User::ROLE_ADMIN]);
    $second->setPassword(Yii::$app->security->generateRandomString());
    $second->generateAuthKey();
    checkAudit('allow removal with another active admin', $second->save() && $second->delete() === 1);
    $model = new Contrato(['codigo' => 'AUD-REGLAS', 'encargado' => 'José',
        'nomenclatura' => 'Prueba', 'fecha_documento' => '2026-01-01']);
    checkAudit('create without signers', $model->save());
    $sinFecha = Contrato::find()->where(['id' => $model->id])->resumen(date('Y-m-d'));
    checkAudit('undated dashboard count', $sinFecha['sin-fecha'] === 1 && $sinFecha['proceso'] === 1);
    foreach ([-1, 0, 1, 7, 8] as $days) {
        $model->fecha_vencimiento = date('Y-m-d', strtotime("$days days"));
        $model->save();
        checkAudit("dashboard expiry $days", Contrato::find()->where(['id' => $model->id])->proximos()->exists() === ($days >= 0 && $days <= 7));
        checkAudit("detail expiry $days", ($model->avisoVencimiento !== null) === ($days <= 7));
        $resumen = Contrato::find()->where(['id' => $model->id])->resumen(date('Y-m-d'));
        checkAudit(
            "dashboard counts $days",
            $resumen['vencidos'] === (int) ($days < 0) && $resumen['proximos'] === (int) ($days >= 0 && $days <= 7)
            && $resumen['sin-fecha'] === 0
        );
    }
    $model->estado = 'Todas las firmas recabadas';
    $model->fecha_vencimiento = date('Y-m-d');
    checkAudit('suppress notice for completed contract', $model->avisoVencimiento === null);
    $model->fecha_documento = '2026-02-30';
    checkAudit('reject invalid document date at model', !$model->validate(['fecha_documento']));
    $model->estado = 'No catalogado';
    checkAudit('reject unknown state at model', !$model->validate(['estado']));
    foreach ([49, 50, 51] as $n) {
        $model->nomenclatura = str_repeat('ñ', $n);
        checkAudit("text length $n", $model->validate(['nomenclatura']) === ($n <= 50));
    }
    $model->refresh();
    $model->costo = '100.555';
    checkAudit('reject rounding beyond two decimals', !$model->validate(['costo']));
    $model->costo = '10000000000.00';
    checkAudit('reject overflow of decimal(12,2)', !$model->validate(['costo']));
    $model->refresh();
    foreach (['Firmado', 'Cancelado'] as $state) {
        $model->estado = $state;
        checkAudit("reject contract state $state", !$model->save() && $model->hasErrors('estado'));
        $filter = new app\models\searchs\ContratoSearchs(['estado' => $state]);
        checkAudit("reject filter $state", !$filter->validate(['estado']));
        try {
            Contrato::updateAll(['estado' => " $state "], ['id' => $model->id]);
            checkAudit("database rejects $state", false);
        } catch (yii\db\Exception $error) {
            checkAudit("database rejects $state", str_contains($error->getMessage(), 'chk_contratos_estados_retirados'));
        }
    }
    $model->refresh();
    $firma = new Firma(['contrato_id' => $model->id, 'nombre' => 'Juan']);
    $otra = new Firma(['contrato_id' => $model->id, 'nombre' => 'Ana']);
    checkAudit('add two signers', $firma->save() && $otra->save());
    $firma->marcarComoFirmado();
    $date = $firma->fecha_firma;
    $firma->marcarComoFirmado();
    $model->refresh();
    checkAudit('preserve signature date while pending', $model->estado === 'En proceso de firmas' && $date !== null && $firma->fecha_firma == $date);
    $otra->marcarComoFirmado();
    $model->refresh();
    checkAudit('all signed completes contract', $model->estado === 'Todas las firmas recabadas');
    $firma->desmarcarComoFirmado();
    $model->refresh();
    checkAudit('reopen and clear date', $firma->fecha_firma === null && $model->estado === 'En proceso de firmas');
    $model->delete();
    $vacio = Contrato::find()->where(['id' => $model->id])->resumen(date('Y-m-d'));
    checkAudit('deleted contract absent from dashboard', $vacio['total'] === 0 && array_sum($vacio) === 0);
    checkAudit('deleted children hidden', !Firma::find()->where(['contrato_id' => $model->id])->exists());
    checkAudit('children retained physically', Firma::find()->withDeleted()->where(['contrato_id' => $model->id])->count() == 2);
    $activity = app\models\ContratoActividad::find()->withDeleted()->where(['contrato_id' => $model->id, 'accion' => 'eliminado']);
    checkAudit('deletion event retained', $activity->exists());
    checkAudit('normal history excludes deleted parent', !app\models\ContratoActividad::find()->where(['contrato_id' => $model->id])->exists());
    $report = new ReporteContratoForm(['alcance' => 'seleccion', 'ids_json' => json_encode([$model->id])]);
    checkAudit('reject deleted selection', !$report->validate());
} finally {
    $transaction->rollBack();
}
echo ($checks - $failures) . "/$checks passed\n";
exit((int) ($failures > 0));
