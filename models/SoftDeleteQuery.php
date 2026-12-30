<?php

namespace app\models;

use yii\db\ActiveQuery;

/**
 * @template T of SoftDeleteRecord
 * @extends ActiveQuery<T>
 */
class SoftDeleteQuery extends ActiveQuery
{
    private bool $_includeDeleted = false;

    public function withDeleted(): static
    {
        $this->_includeDeleted = true;
        return $this;
    }

    public function prepare($builder)
    {
        $query = parent::prepare($builder);
        if (!$this->_includeDeleted) {
            [, $alias] = $this->getTableNameAndAlias();
            $query->andWhere([$alias . '.status_registro' => SoftDeleteRecord::REGISTRO_ACTIVO]);
            /** @var class-string<T> $modelClass */
            $modelClass = $this->modelClass;
            foreach ($modelClass::visibilityParents() as $foreignKey => $parentClass) {
                $query->andWhere([$alias . '.' . $foreignKey => $parentClass::find()->select('id')]);
            }
        }
        return $query;
    }
}
