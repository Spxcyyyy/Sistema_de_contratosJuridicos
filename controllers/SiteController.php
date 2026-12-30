<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use app\models\Contrato;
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
        return $this->render('dashboard', [
            'stats' => [
                'total' => Contrato::find()->count(),
                'proceso' => Contrato::find()->enProceso()->count(),
                'concluidos' => Contrato::find()->concluidos()->count(),
                'firmas' => \app\models\Firma::find()->where(['estado' => 'pendiente'])
                    ->andWhere(['contrato_id' => Contrato::find()->select('id')->enProceso()])->count(),
                'vencidos' => Contrato::find()->vencidos()->count(),
                'proximos' => Contrato::find()->proximos()->count(),
            ],
            'vencidos' => Contrato::find()->vencidos()->orderBy(['fecha_vencimiento' => SORT_ASC, 'id' => SORT_ASC])->limit(5)->all(),
            'proximos' => Contrato::find()->proximos()->orderBy(['fecha_vencimiento' => SORT_ASC, 'id' => SORT_ASC])->limit(5)->all(),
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
