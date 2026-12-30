<?php

namespace app\models;

use Yii;
use yii\behaviors\TimestampBehavior;
use app\models\ContratoNota;

/**
 * This is the model class for table "contratos".
 *
 * @property int $id
 * @property string $codigo
 * @property string $encargado
 * @property string $nomenclatura
 * @property string $fecha_documento
 * @property string $estado
 * @property float $costo
 * @property int $created_at
 * @property int $updated_at
 *
 * @property string|null $fecha_vencimiento
 * @property string|null $ubicacion_archivo
 * @property Firma[] $firmas
 */
class Contrato extends SoftDeleteRecord
{
    public const EN_PROCESO = 'En proceso de firmas';
    public const CONCLUIDO = 'Todas las firmas recabadas';
    public const ESTADOS = [self::EN_PROCESO, self::CONCLUIDO];

    public static function estadosDisponibles(): array
    {
        return array_combine(self::ESTADOS, self::ESTADOS);
    }

    /** Incluye cambios de firmantes aunque no cambien el estado ni la hora del contrato. */
    public function versionEdicion(): string
    {
        $firmas = [];
        foreach ($this->firmas as $firma) {
            $firmas[$firma->id] = $firma->getOldAttributes();
        }
        ksort($firmas);
        return hash('sha256', serialize([$this->getOldAttributes(), $firmas]));
    }

    /** Primera lectura en la transacción de escritura, antes de cargar las relaciones. */
    public static function bloquear(int $id): void
    {
        static::getDb()->createCommand('SELECT id FROM contratos WHERE id = :id FOR UPDATE', [':id' => $id])->queryScalar();
    }
    /** @return ContratoQuery<static> */
    public static function find(): ContratoQuery
    {
        /** @var ContratoQuery<static> $query */
        $query = new ContratoQuery(static::class);
        return $query;
    }

    protected function softDeleteRelated(): void
    {
        // Preserve each signature/note and its business state; the parent deletion is audited.
        foreach ([Firma::class, ContratoNota::class] as $class) {
            $class::updateAll(
                ['status_registro' => self::REGISTRO_ELIMINADO],
                ['contrato_id' => $this->id, 'status_registro' => self::REGISTRO_ACTIVO]
            );
        }
    }
    public function transactions()
    {
        return [self::SCENARIO_DEFAULT => self::OP_ALL];
    }

    public function getAvisoVencimiento()
    {
        if (!$this->fecha_vencimiento || $this->estado !== self::EN_PROCESO) {
            return null;
        }
        $dias = (int) (new \DateTimeImmutable('today'))->diff(new \DateTimeImmutable($this->fecha_vencimiento))->format('%r%a');
        if ($dias < 0) {
            return ['clase' => 'danger', 'texto' => $dias === -1 ? 'Venció ayer' : 'Venció hace ' . abs($dias) . ' días'];
        }
        if ($dias <= 7) {
            return ['clase' => 'warning', 'texto' => match ($dias) {
                0 => 'Vence hoy',
                1 => 'Vence mañana',
                default => "Vence en $dias días",
            }];
        }
        return null;
    }


    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'contratos';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['fecha_vencimiento'], 'default', 'value' => null],
            [['fecha_vencimiento'], 'date', 'format' => 'php:Y-m-d'],
            [['estado'], 'default', 'value' => self::EN_PROCESO],
            [['costo'], 'default', 'value' => 0.00],
            [['codigo', 'encargado', 'nomenclatura', 'fecha_documento'], 'required'],
            [['fecha_documento'], 'date', 'format' => 'php:Y-m-d'],
            [['estado'], 'in', 'range' => self::ESTADOS, 'strict' => true],
            [['costo'], 'number', 'min' => -9999999999.99, 'max' => 9999999999.99],
            [['costo'], 'match', 'pattern' => '/^-?\d+(?:\.\d{1,2})?$/D', 'message' => 'Ingresa un monto con hasta dos decimales.'],
            [['codigo', 'estado'], 'string', 'max' => 50],
            [['encargado', 'nomenclatura'], 'string', 'max' => 50],
            [['encargado'], 'match', 'pattern' => '/\A(?=.*\p{L})[\p{L}\p{M} ]+\z/u',
                'message' => 'El nombre de la encargada solo puede contener letras y espacios.',
                // Un nombre antiguo fuera del formato actual no debe impedir editar a un firmante.
                'when' => static fn(self $model): bool => $model->isNewRecord || $model->isAttributeChanged('encargado'),
                'enableClientValidation' => false,
            ],
            [['codigo'], 'unique', 'filter' => static fn($query) => $query->withDeleted()],
            [['ubicacion_archivo'], 'string', 'max' => 50],
            [['ubicacion_archivo'], 'default', 'value' => null],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'codigo' => 'Codigo',
            'encargado' => 'Encargado',
            'nomenclatura' => 'Nomenclatura',
            'fecha_documento' => 'Fecha Documento',
            'fecha_vencimiento' => 'Fecha límite',
            'estado' => 'Estado',
            'costo' => 'Costo',
            'created_at' => 'Hora de creación',
            'updated_at' => 'Última actualización',
            'ubicacion_archivo' => 'Ubicación en archivo',
        ];
    }


    /** Genera el código CONV-YYYY-NNN automáticamente */
    public static function generarCodigo()
    {
        $anio = date('Y');
        $ultimo = static::find()->withDeleted()
            ->where('codigo LIKE :prefijo AND codigo REGEXP :patron', [
                ':prefijo' => "CONV-{$anio}-%", ':patron' => "^CONV-{$anio}-[0-9]+$",
            ])->max("CAST(SUBSTRING_INDEX(codigo, '-', -1) AS UNSIGNED)");
        $num = (int) $ultimo + 1;
        return sprintf('CONV-%s-%03d', $anio, $num);
    }


    /**
     * Gets query for [[Firmas]].
     *
     * @return \yii\db\ActiveQuery<Firma>
     */
    public function getFirmas()
    {
        return $this->hasMany(Firma::class, ['contrato_id' => 'id']);
    }


    /** @return \yii\db\ActiveQuery<ContratoNota> */
    public function getNotas()
    {
        return $this->hasMany(ContratoNota::class, ['contrato_id' => 'id'])->orderBy(['created_at' => SORT_DESC]);
    }

    /**
     * Si todas las firmas asociadas están en estado 'firmado',
     * actualiza el estado del contrato.
     */
    public function actualizarEstadoSiCompleto()
    {
        $totalFirmas = (int) $this->getFirmas()->count();

        $pendientes = (int) $this->getFirmas()
            ->where(['<>', 'estado', 'firmado'])
            ->count();

        $estado = $totalFirmas > 0 && $pendientes === 0 ? self::CONCLUIDO : self::EN_PROCESO;
        if ($this->estado === $estado) {
            return false;
        }
        $this->estado = $estado;
        if (!$this->save()) {
            throw new \RuntimeException('No se pudo validar el estado actualizado del contrato.');
        }
        return true;
    }

    public function behaviors()
    {
        return [
            TimestampBehavior::class,
            [
                'class' => \app\models\behaviors\ActividadBehavior::class,
                'entidad' => 'contrato',
                'campos' => ['codigo', 'encargado', 'nomenclatura', 'fecha_documento', 'fecha_vencimiento', 'estado', 'costo', 'ubicacion_archivo'],
            ],
        ];
    }
}
