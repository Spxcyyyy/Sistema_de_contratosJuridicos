<?php

namespace app\models;

/**
 * @property int|null $contrato_id
 * @property-read Contrato|null $contrato
 * @property string $codigo
 * @property int|null $actor_id
 * @property string $actor_nombre
 * @property string $entidad
 * @property int $entidad_id
 * @property string $accion
 * @property string $cambios
 * @property int $created_at
 */
class ContratoActividad extends SoftDeleteRecord
{
    public static function visibilityParents(): array
    {
        return ['contrato_id' => Contrato::class];
    }

    public static function tableName()
    {
        return 'contrato_actividad';
    }

    public function getContrato()
    {
        return $this->hasOne(Contrato::class, ['id' => 'contrato_id']);
    }

    public function getResumen(): string
    {
        $descripciones = [
            'contrato' => ['creado' => 'Contrato creado', 'actualizado' => 'Contrato actualizado', 'eliminado' => 'Contrato eliminado'],
            'firma' => ['creado' => 'Firmante agregado', 'actualizado' => 'Firmante actualizado', 'eliminado' => 'Firmante eliminado', 'firmado' => 'Firma recabada', 'desmarcado' => 'Firma desmarcada'],
            'nota' => ['creado' => 'Nota agregada', 'actualizado' => 'Nota actualizada', 'eliminado' => 'Nota eliminada'],
        ];
        return $descripciones[$this->entidad][$this->accion] ?? $this->getDescripcion();
    }

    public function rules()
    {
        return [
            [['codigo', 'actor_nombre', 'entidad', 'entidad_id', 'accion', 'cambios', 'created_at'], 'required'],
            [['contrato_id', 'actor_id', 'entidad_id', 'created_at'], 'integer'],
            [['codigo', 'actor_nombre'], 'string', 'max' => 255],
            [['entidad'], 'in', 'range' => ['contrato', 'firma', 'nota']],
            [['accion'], 'in', 'range' => ['creado', 'actualizado', 'eliminado', 'firmado', 'desmarcado']],
            [['cambios'], 'string'],
        ];
    }
    public function getDescripcion()
    {
        $acciones = ['creado' => 'Registro creado', 'actualizado' => 'Registro actualizado', 'eliminado' => 'Registro eliminado', 'firmado' => 'Firma recabada', 'desmarcado' => 'Firma desmarcada'];
        $entidades = ['contrato' => 'Contrato', 'firma' => 'Firmante', 'nota' => 'Nota'];
        return ($entidades[$this->entidad] ?? $this->entidad) . ' · ' . ($acciones[$this->accion] ?? $this->accion);
    }

    public function getDetalleCambios()
    {
        return json_decode($this->cambios, true, 512, JSON_THROW_ON_ERROR);
    }
}
