<?php

use app\models\Contrato;
use yii\db\Migration;

class m261229_000001_retirar_estados_contrato extends Migration
{
    public function up()
    {
        // Usar la misma baja lógica, cascada e historial que desde la aplicación.
        $this->db->transaction(function ($db) {
            $ids = $db->createCommand(
                "SELECT id FROM {{%contratos}}
                 WHERE status_registro = 'activo' AND LOWER(TRIM(estado)) IN ('cancelado', 'firmado')
                 ORDER BY id FOR UPDATE"
            )->queryColumn();
            foreach ($ids as $id) {
                if (Contrato::findOne($id)?->delete() !== 1) {
                    throw new RuntimeException("No se pudo dar de baja el contrato $id.");
                }
            }
            echo '    Contratos dados de baja: ' . count($ids) . "\n";
        });

        // MariaDB confirma implícitamente la transacción al ejecutar ALTER TABLE.
        $this->execute("ALTER TABLE {{%contratos}} ADD CONSTRAINT chk_contratos_estados_retirados
            CHECK (status_registro = 'eliminado' OR LOWER(TRIM(estado)) NOT IN ('cancelado', 'firmado'))");
    }

    public function down()
    {
        // Retirar la restricción no reactiva expedientes ni modifica el historial.
        $this->execute('ALTER TABLE {{%contratos}} DROP CONSTRAINT chk_contratos_estados_retirados');
    }
}
