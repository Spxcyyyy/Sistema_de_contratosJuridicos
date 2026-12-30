<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use app\components\AccessPolicy;
use app\components\ListReturnUrl;
use app\models\Contrato;
use app\models\ContratoActividad;
use app\models\Firma;
use app\models\LoginForm;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\base\Security;
use yii\web\Controller;
use yii\web\ErrorAction;
use yii\web\Response;

class SiteController extends Controller
{
    public function __construct(
        $id,
        $module,
        private readonly Security $security,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'actions' => ['login', 'request-password-reset', 'about', 'error'],
                        'allow' => true,
                    ],
                    [
                        'actions' => ['dashboard'],
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => static fn($rule, $action) => \app\components\AccessPolicy::allows($action->uniqueId),
                    ],
                    [
                        'actions' => ['logout'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['post'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions(): array
    {
        return [
            'error' => [
                'class' => ErrorAction::class,
            ],
        ];
    }

    /**
     * Displays the dashboard for authenticated users.
     *
     * @return string
     */
    public function actionDashboard(): string
    {
        $hoy = date('Y-m-d');
        $stats = Contrato::find()->resumen($hoy);
        /** @var array{firmas: int|string, contratosConFirmas: int|string} $firmas */
        $firmas = Firma::find()->select([
            'firmas' => 'COUNT(*)',
            'contratosConFirmas' => 'COUNT(DISTINCT contrato_id)',
        ])->where(['estado' => 'pendiente'])
            ->andWhere(['contrato_id' => Contrato::find()->select('id')->enProceso()])
            ->asArray()->one();

        $orden = ['fecha_vencimiento' => SORT_ASC, 'id' => SORT_ASC];
        $vencimientos = [
            'vencidos' => Contrato::find()->vencidos($hoy)->orderBy($orden)->limit(5)->all(),
            'proximos' => Contrato::find()->proximos($hoy)->orderBy($orden)->limit(5)->all(),
        ];
        $actividad = AccessPolicy::allows('contrato/actividad') ? ContratoActividad::find()
            ->select(['id', 'entidad', 'accion', 'actor_nombre', 'created_at', 'contrato_id'])
            ->with('contrato')->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])->limit(5)->all() : [];

        return $this->render('dashboard', [
            'hoy' => $hoy,
            'stats' => $stats + array_map('intval', $firmas),
            'vencimientos' => $vencimientos,
            'prioridad' => ListReturnUrl::priority(),
            'actividad' => $actividad,
        ]);
    }

    /**
     * Login action.
     *
     * @return Response|string
     */
    public function actionLogin(): Response|string
    {
        $identity = Yii::$app->user->identity;
        if ($identity instanceof \app\models\User) {
            return $this->redirect($identity->isRecabador()
                ? ['/contrato/index']
                : ['/site/dashboard']);
        }

        $model = new LoginForm($this->security);

        if ($model->load($this->request->post()) && $model->login()) {
            return $this->goBack($model->getUser()->isRecabador()
                ? ['/contrato/index']
                : ['/site/dashboard']);
        }

        $model->password = '';

        return $this->render('login', ['model' => $model]);
    }

    /**
     * Logout action.
     *
     * @return Response
     */
    public function actionLogout(): Response
    {
        Yii::$app->user->logout();

        return $this->goHome();
    }

    public function actionRequestPasswordReset(): Response|string
    {
        $model = new \app\models\PasswordResetRequestForm();
        if ($model->load(Yii::$app->request->post()) && $model->validate()) {
            if ($model->createRequest()) {
                Yii::$app->session->setFlash('success', 'Tu solicitud fue registrada. Un administrador la revisará y se pondrá en contacto contigo.');
                return $this->goHome();
            }

            $model->addError('username', 'No se pudo registrar la solicitud. Inténtalo de nuevo.');
        }

        return $this->render('requestPasswordResetToken', ['model' => $model]);
    }

    /**
     * Displays about page.
     *
     * @return string
     */
    public function actionAbout(): string
    {
        return $this->render('about');
    }
}
