<?php

declare(strict_types=1);

namespace app\models;

use Yii;
use yii\behaviors\TimestampBehavior;
use yii\web\IdentityInterface;

/**
 * @property int $id
 * @property string $username
 * @property string $email
 * @property string $role
 * @property int $status
 * @property string $auth_key
 * @property string $password_hash
 * @property string $referencia_publica
 */
class User extends SoftDeleteRecord implements IdentityInterface
{
    public const STATUS_INACTIVE = 0;
    public const STATUS_ACTIVE = 10;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_JURIDICOS = 'juridicos';
    public const ROLE_RECABADOR = 'recabador';

    public const SCENARIO_CREATE = 'create';
    public const SCENARIO_UPDATE = 'update';

    public $password;

    public static function tableName()
    {
        return 'user';
    }

    public function transactions()
    {
        return [self::SCENARIO_UPDATE => self::OP_UPDATE, self::SCENARIO_DEFAULT => self::OP_UPDATE];
    }

    /** La lectura bloqueante se mantiene hasta confirmar el cambio o la baja lógica. */
    private function puedeRetirarAdministrador(): bool
    {
        $ids = static::getDb()->createCommand('SELECT id FROM {{%user}} WHERE role = :role AND status = :status
             AND status_registro = :activo ORDER BY id FOR UPDATE', [':role' => self::ROLE_ADMIN, ':status' => self::STATUS_ACTIVE, ':activo' => self::REGISTRO_ACTIVO])->queryColumn();
        if (count($ids) === 1 && (int) $ids[0] === (int) $this->id) {
            $this->addError('role', 'Debe quedar al menos un administrador activo. Asigna otro antes de continuar.');
            return false;
        }
        return true;
    }

    public function beforeSave($insert)
    {
        if (
            !$insert && (($this->isAttributeChanged('role') && !$this->isAdmin())
            || ($this->isAttributeChanged('status') && (int) $this->status !== self::STATUS_ACTIVE))
            && !$this->puedeRetirarAdministrador()
        ) {
            return false;
        }
        return parent::beforeSave($insert);
    }

    public function beforeDelete()
    {
        return $this->puedeRetirarAdministrador() && parent::beforeDelete();
    }
    protected function softDeleteRelated(): void
    {
        PasswordResetRequest::updateAll(
            ['status_registro' => self::REGISTRO_ELIMINADO],
            ['user_id' => $this->id, 'status_registro' => self::REGISTRO_ACTIVO]
        );
    }
    public function behaviors()
    {
        return [
            TimestampBehavior::class,
        ];
    }

    public function rules()
    {
        return [
            [['email'], 'string', 'max' => 50],
            [['username', 'email'], 'required'],
            [['username'], 'string', 'max' => 50],
            [['username'], 'unique', 'filter' => static fn($query) => $query->withDeleted()],
            [['email'], 'email', 'enableIDN' => true],
            [['email'], 'unique', 'filter' => static fn($query) => $query->withDeleted()],
            [['role'], 'in', 'range' => [self::ROLE_ADMIN, self::ROLE_JURIDICOS, self::ROLE_RECABADOR]],
            [['role'], 'default', 'value' => self::ROLE_JURIDICOS],
            [['status'], 'default', 'value' => self::STATUS_ACTIVE],
            [['status'], 'in', 'range' => [self::STATUS_ACTIVE, self::STATUS_INACTIVE]],
            [['password'], 'required', 'on' => self::SCENARIO_CREATE],
            [['password'], 'string', 'min' => 8, 'max' => 50],
        ];
    }

    public function scenarios()
    {
        $scenarios = parent::scenarios();
        $scenarios[self::SCENARIO_CREATE] = ['username', 'email', 'role', 'status', 'password'];
        $scenarios[self::SCENARIO_UPDATE] = ['username', 'email', 'role', 'status', 'password'];
        return $scenarios;
    }

    public function attributeLabels()
    {
        return [
            'username' => 'Usuario',
            'email' => 'Correo',
            'role' => 'Rol',
            'status' => 'Estado',
            'password' => 'Contraseña',
            'created_at' => 'Fecha de creación',
        ];
    }

    public static function roleLabels(): array
    {
        return [
            self::ROLE_JURIDICOS => 'Jurídicos',
            self::ROLE_ADMIN => 'Administrador',
            self::ROLE_RECABADOR => 'Recabador',
        ];
    }

    public static function findIdentity($id)
    {
        return static::findOne(['id' => $id, 'status' => self::STATUS_ACTIVE]);
    }

    public static function findIdentityByAccessToken($token, $type = null)
    {
        return null;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getAuthKey()
    {
        return $this->auth_key;
    }

    public function validateAuthKey($authKey)
    {
        return $this->auth_key === $authKey;
    }

    public static function findByUsername($username)
    {
        return static::findOne(['username' => $username, 'status' => self::STATUS_ACTIVE]);
    }

    public function validatePassword($password)
    {
        return Yii::$app->security->validatePassword($password, $this->password_hash);
    }

    public function setPassword($password)
    {
        $this->password_hash = Yii::$app->security->generatePasswordHash($password);
    }

    public function generateAuthKey()
    {
        $this->auth_key = Yii::$app->security->generateRandomString();
    }

    public function isAdmin()
    {
        return $this->role === self::ROLE_ADMIN;
    }


    public function isRecabador()
    {
        return $this->role === self::ROLE_RECABADOR;
    }
}
