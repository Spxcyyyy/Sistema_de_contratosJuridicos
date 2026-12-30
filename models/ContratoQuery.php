<?php

namespace app\models;

use yii\db\Query;

/**
 * @template T of Contrato
 * @extends SoftDeleteQuery<T>
 */
class ContratoQuery extends SoftDeleteQuery
{
    public const GRUPOS = [
        'proceso' => 'En proceso de firmas',
        'concluidos' => 'Todas las firmas recabadas',
        'firmas' => 'Con firmas pendientes',
        'vencidos' => 'Vencidos',
        'proximos' => 'Hoy y próximos 7 días',
        'sin-fecha' => 'En proceso sin fecha límite',
    ];

    private static function limiteProximos(string $hoy): string
    {
        return (new \DateTimeImmutable($hoy))->modify('+7 days')->format('Y-m-d');
    }

    /** Contar contratos antes de consultar firmas evita duplicar expedientes con varios firmantes. */
    public function resumen(string $hoy): array
    {
        $estados = $this->select([
            'estado',
            'cantidad' => 'COUNT(*)',
            'vencidos' => 'COUNT(CASE WHEN fecha_vencimiento < :hoy THEN 1 END)',
            'proximos' => 'COUNT(CASE WHEN fecha_vencimiento BETWEEN :desde AND :limite THEN 1 END)',
            'sin-fecha' => 'COUNT(*) - COUNT(fecha_vencimiento)',
        ])->addParams([':hoy' => $hoy, ':desde' => $hoy, ':limite' => self::limiteProximos($hoy)])
            ->groupBy('estado')->indexBy('estado')->asArray()->all();
        $proceso = $estados[Contrato::EN_PROCESO] ?? [];

        return [
            'total' => array_sum(array_column($estados, 'cantidad')),
            'proceso' => (int) ($proceso['cantidad'] ?? 0),
            'concluidos' => (int) ($estados[Contrato::CONCLUIDO]['cantidad'] ?? 0),
            'vencidos' => (int) ($proceso['vencidos'] ?? 0),
            'proximos' => (int) ($proceso['proximos'] ?? 0),
            'sin-fecha' => (int) ($proceso['sin-fecha'] ?? 0),
        ];
    }

    public function enProceso()
    {
        return $this->andWhere(['contratos.estado' => Contrato::EN_PROCESO]);
    }

    public function concluidos()
    {
        return $this->andWhere(['contratos.estado' => Contrato::CONCLUIDO]);
    }

    public function vencidos($hoy = null)
    {
        return $this->enProceso()->andWhere(['<', 'fecha_vencimiento', $hoy ?? date('Y-m-d')]);
    }

    public function proximos($hoy = null)
    {
        $hoy = $hoy ?? date('Y-m-d');
        return $this->enProceso()->andWhere(['between', 'fecha_vencimiento', $hoy, self::limiteProximos($hoy)]);
    }

    public function firmasPendientes()
    {
        return $this->enProceso()->andWhere(['exists', (new Query())->select('id')->from('firmas')
            ->where('firmas.contrato_id = contratos.id')->andWhere(['estado' => 'pendiente', 'status_registro' => SoftDeleteRecord::REGISTRO_ACTIVO])]);
    }

    public function grupo($grupo)
    {
        return match ($grupo) {
            'proceso' => $this->enProceso(),
            'concluidos' => $this->concluidos(),
            'vencidos' => $this->vencidos(),
            'proximos' => $this->proximos(),
            'firmas' => $this->firmasPendientes(),
            'sin-fecha' => $this->enProceso()->andWhere(['fecha_vencimiento' => null]),
            default => $this,
        };
    }
}
