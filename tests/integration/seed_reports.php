<?php

// Sólo para el proyecto desechable de tests/compose.yaml.
use app\models\Contrato;

if (PHP_SAPI !== 'cli' || getenv('AUDIT_DISPOSABLE') !== '1') {
    exit(2);
}
$root = dirname(__DIR__, 2);
require "$root/vendor/autoload.php";
require "$root/vendor/yiisoft/yii2/Yii.php";
new yii\console\Application(require "$root/config/console.php");
Yii::$app->db->transaction(function ($db) {
    $db->createCommand("INSERT INTO contratos
        (codigo, encargado, nomenclatura, fecha_documento, fecha_vencimiento, costo, created_at, updated_at)
        SELECT CONCAT('CARGA-', seq), REPEAT('María ', 8), CONCAT(REPEAT('Convenio ', 5), seq),
        CASE WHEN seq <= 500 THEN '2030-01-01' WHEN seq <= 2500 THEN '2030-01-02' ELSE '2030-01-03' END,
        CASE WHEN seq = 15 THEN NULL
             ELSE DATE_ADD(:hoy, INTERVAL (CAST(LEAST(seq, 16) AS SIGNED) - 7) DAY) END,
        12456.89, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
        FROM seq_1_to_10000", [':hoy' => date('Y-m-d')])->execute();
    $id = Contrato::find()->select('id')->where(['codigo' => 'CARGA-1'])->scalar();
    $db->createCommand("INSERT INTO firmas (contrato_id, nombre, created_at, referencia_publica)
        SELECT :id, IF(seq = 1, 'Alfa', 'Beta'), UNIX_TIMESTAMP(), LPAD(HEX(seq),24,'0')
        FROM seq_1_to_100", [':id' => $id])->execute();
});
