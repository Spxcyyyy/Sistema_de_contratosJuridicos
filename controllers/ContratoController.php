<?php

namespace app\controllers;

use app\models\Contrato;
use app\models\Firma;
use app\models\searchs\ContratoSearchs;
use app\components\ListReturnUrl;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\web\Response;
use app\components\ContratoPdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * ContratoController implements the CRUD actions for Contrato model.
 */
class ContratoController extends Controller
{
    public function actionActividad()
    {
        return $this->render('actividad', [
            'actividadProvider' => \app\components\AccessPolicy::allows('contrato/actividad') ? new \yii\data\ActiveDataProvider([
                'query' => \app\models\ContratoActividad::find()->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC]),
                'pagination' => ['pageSize' => 20, 'pageSizeParam' => false],
                'sort' => false,
            ]) : null,
        ]);
    }

    public function actionIndex()
    {
        $searchModel = new ContratoSearchs();
        $dataProvider = $searchModel->search($this->request->queryParams);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * Displays a single Contrato model.
     * @param int $id ID
     * @return string
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView($id)
    {
        return $this->render('view', [
            'model' => $this->findModel($id),
            'actividadProvider' => \app\components\AccessPolicy::allows('contrato/actividad') ? new \yii\data\ActiveDataProvider([
                'query' => \app\models\ContratoActividad::find()->where(['contrato_id' => $id])->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC]),
                'pagination' => ['pageSize' => 20, 'pageParam' => 'actividad-page', 'pageSizeParam' => false],
                'sort' => false,
            ]) : null,
        ]);
    }


    public function actionCreate()
    {
        $model = new Contrato();
        $firmas = [new Firma()];
        if ($model->load(Yii::$app->request->post())) {
            $firmas = $this->cargarFirmas($model);
            // La restricción UNIQUE decide si dos altas concurrentes toman el mismo número.
            for ($intento = 0; $intento < 3; $intento++) {
                $model->codigo = Contrato::generarCodigo();
                if ($guardado = $this->guardarContrato($model, $firmas)) {
                    return $this->redirect(ListReturnUrl::preserve(['view', 'id' => $guardado->id]));
                }
                if (!$model->hasErrors('codigo') || count($model->getErrors()) > 1) {
                    break;
                }
            }
        } else {
            $model->codigo = Contrato::generarCodigo();
        }
        return $this->render('create', ['model' => $model, 'firmas' => $firmas]);
    }

    public function actionUpdate($id)
    {
        if ($this->request->isPost) {
            return Yii::$app->db->transaction(function () use ($id) {

                Contrato::bloquear((int) $id);
                $model = $this->findModel($id);
                if ($this->request->post('version_edicion') !== $model->versionEdicion()) {
                    Yii::$app->session->setFlash('error', 'No se guardaron tus cambios. El contrato o sus firmantes cambiaron o el formulario llegó incompleto. Revisa la versión actual antes de editar de nuevo.');
                    return $this->redirect(ListReturnUrl::preserve(['update', 'id' => $id]));
                }
                if (!$model->load($this->request->post())) {
                    throw new \yii\web\BadRequestHttpException('Faltan los datos del contrato.');
                }
                $model->codigo = $model->getOldAttribute('codigo');
                $firmas = $this->cargarFirmas($model);
                if ($guardado = $this->guardarContrato($model, $firmas)) {
                    return $this->redirect(ListReturnUrl::preserve(['view', 'id' => $guardado->id]));
                }
                return $this->render('update', ['model' => $model, 'firmas' => $firmas]);
            });
        }
        $model = $this->findModel($id);
        $firmas = $model->firmas ?: [new Firma()];
        return $this->render('update', ['model' => $model, 'firmas' => $firmas]);
    }

    /** Conserva los datos y errores de cada fila sin aceptar IDs de otros contratos. */
    private function cargarFirmas(Contrato $model): array
    {
        $datos = Yii::$app->request->post('Firma', []);
        if (!is_array($datos)) {
            $firma = new Firma();
            $firma->addError('nombre', 'Los datos de los firmantes no son válidos.');
            return [$firma];
        }
        $existentes = $model->isNewRecord ? [] : $model->getFirmas()->indexBy('id')->all();
        $firmas = [];
        $vistos = [];
        foreach ($datos as $fila) {
            $firma = new Firma();
            if (!is_array($fila)) {
                $firma->addError('nombre', 'Los datos del firmante no son válidos.');
            } else {
                $id = $fila['id'] ?? null;
                if ($id !== null && $id !== '') {
                    if (!is_scalar($id) || !isset($existentes[$id]) || isset($vistos[$id])) {
                        $firma->addError('nombre', 'El firmante no pertenece al contrato o está duplicado.');
                    } else {
                        $firma = clone $existentes[$id];
                        $vistos[$id] = true;
                    }
                }
                $nombre = $fila['nombre'] ?? '';
                if (!is_string($nombre)) {
                    $firma->addError('nombre', 'El nombre del firmante debe ser texto.');
                } else {
                    $firma->nombre = $nombre;
                    // Una fila nueva vacía es opcional; un firmante existente no se borra al vaciarlo.
                    if ($nombre !== '' || !$firma->isNewRecord) {
                        $firma->validate(['nombre'], false);
                    }
                }
            }
            $firmas[] = $firma;
        }
        return $firmas;
    }

    private function guardarContrato(Contrato $model, array $firmas): ?Contrato
    {
        $valido = $model->validate();
        foreach ($firmas as $firma) {
            $valido = !$firma->hasErrors() && $valido;
        }
        if (!$valido) {
            return null;
        }
        $transaction = Yii::$app->db->beginTransaction();
        try {
            // Guardar copias evita mostrar IDs generados que se revierten ante un fallo.
            $guardado = clone $model;
            if (!$guardado->save()) {
                $model->addErrors($guardado->getErrors());
                $transaction->rollBack();
                return null;
            }
            $this->guardarFirmas($guardado, $firmas);
            $transaction->commit();
            return $guardado;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            if (
                $model->isNewRecord && $e instanceof \yii\db\IntegrityException
                && ($e->errorInfo[1] ?? null) === 1062
                && Contrato::find()->withDeleted()->where(['codigo' => $model->codigo])->exists()
            ) {
                $model->addError('codigo', 'El consecutivo cambió. Intenta guardar de nuevo.');
                return null;
            }
            Yii::error($e, __METHOD__);
            Yii::$app->session->setFlash('error', 'No se pudo guardar el contrato con sus firmas. Revisa los datos e inténtalo de nuevo.');
            return null;
        }
    }

    private function guardarFirmas(Contrato $model, ?array $firmas = null): void
    {
        $firmas ??= $this->cargarFirmas($model);
        foreach ($firmas as $firma) {
            if ($firma->hasErrors()) {
                throw new \InvalidArgumentException('Firmante inválido.');
            }
        }
        $existentes = $model->getFirmas()->indexBy('id')->all();
        $conservar = [];
        foreach ($firmas as $fila) {
            if ($fila->isNewRecord && $fila->nombre === '') {
                continue;
            }
            $firma = clone $fila;
            $firma->contrato_id = $model->id;
            if (!$firma->save()) {
                $fila->addErrors($firma->getErrors());
                throw new \RuntimeException('No se pudo guardar el firmante.');
            }
            $conservar[$firma->id] = true;
        }
        foreach ($existentes as $id => $firma) {
            if (!isset($conservar[$id]) && $firma->delete() === false) {
                throw new \RuntimeException('No se pudo quitar al firmante.');
            }
        }
        $model->refresh();
        $model->actualizarEstadoSiCompleto();
    }

    public function actionDelete($id)
    {
        Yii::$app->db->transaction(function () use ($id) {

            Contrato::bloquear((int) $id);
            if ($this->findModel($id)->delete() === false) {
                throw new \yii\web\ServerErrorHttpException('No se pudo eliminar el registro.');
            }
        });
        return $this->redirect(ListReturnUrl::url('contrato/index'));
    }

    /**
     * Finds the Contrato model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param int $id ID
     * @return Contrato the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        if (($model = Contrato::findOne(['id' => $id])) !== null) {
            return $model;
        }

        throw new NotFoundHttpException('The requested page does not exist.');
    }

    public function behaviors()
    {
        return array_merge(
            parent::behaviors(),
            [
                'access' => \app\components\AccessPolicy::accessBehavior(),
                'verbs' => [
                    'class' => VerbFilter::className(),
                    'actions' => [
                        'delete' => ['POST'],
                        'marcar-firmado' => ['POST'],
                        'desmarcar-firmado' => ['POST'],
                        'add-nota' => ['POST'],
                    ],
                ],
            ]
        );
    }

    private const COLUMNAS = \app\models\ReporteContratoForm::COLUMNAS;

    public function actionReporte()
    {
        $reporte = new \app\models\ReporteContratoForm();
        if (Yii::$app->request->isPost) {
            $reporte->load(Yii::$app->request->post(), '');
            if (Yii::$app->request->post('paso') !== 'preparar' && !Yii::$app->request->post('columnas')) {
                $reporte->columnas = [];
            }
            if ($reporte->validate() && Yii::$app->request->post('paso') !== 'preparar') {
                $consulta = $reporte->crearConsulta();
                $limite = $reporte->limiteFilas();
                // Acotar también la consulta por si cambió el conjunto después del conteo.
                $excede = (int) $consulta->count() > $limite;
                $contratos = $excede ? [] : $consulta->limit($limite + 1)->all();
                if ($excede || count($contratos) > $limite) {
                    $reporte->addError('ids_json', "El reporte supera el límite de {$limite} contratos para este formato y columnas. Reduce el rango de fechas, selecciona menos columnas o divide el reporte.");
                } elseif ($reporte->alcance === 'seleccion' && count($contratos) !== count($reporte->getIds())) {
                    $reporte->addError('ids_json', 'La selección cambió mientras se generaba el reporte. Revisa los contratos seleccionados.');
                } elseif (!$contratos) {
                    $reporte->addError('ids_json', 'No hay contratos que coincidan con el reporte.');
                } else {
                    return match ($reporte->formato) {
                        'xlsx' => $this->generarExcel($contratos, $reporte->columnas),
                        default => $this->generarPdf($contratos, $reporte->columnas),
                    };
                }
            }
        }
        $seleccionados = $reporte->alcance === 'seleccion' && !$reporte->hasErrors('ids_json')
            ? Contrato::find()->select(['id', 'codigo'])->where(['id' => $reporte->getIds()])->orderBy(['codigo' => SORT_ASC])->asArray()->all() : [];
        return $this->render('reporte', ['reporte' => $reporte, 'seleccionados' => $seleccionados]);
    }

    private function formatearValor($contrato, $columna)
    {
        $valor = $contrato->$columna;
        if (in_array($columna, ['fecha_documento', 'fecha_vencimiento'])) {
            return $valor ? Yii::$app->formatter->asDate($valor, 'php:d/m/Y') : '';
        }
        if ($columna === 'created_at') {
            return $valor ? Yii::$app->formatter->asDatetime($valor) : '';
        }
        if ($columna === 'costo') {
            return $valor !== null ? Yii::$app->formatter->asCurrency($valor, 'MXN') : '';
        }
        return $valor;
    }

    private function generarPdf($contratos, $columnas)
    {
        $pdf = new ContratoPdf(array_map(fn($col) => self::COLUMNAS[$col], $columnas));
        foreach ($contratos as $contrato) {
            $pdf->fila(array_map(fn($col) => $this->formatearValor($contrato, $col), $columnas));
        }
        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', 'application/pdf');
        Yii::$app->response->headers->set('Content-Disposition', 'attachment; filename="contratos_' . date('Y-m-d') . '.pdf"');
        return $pdf->contenido();
    }

    private function generarExcel($contratos, $columnas)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $col = 1;
        foreach ($columnas as $key) {
            $sheet->setCellValueExplicit([$col, 1], self::COLUMNAS[$key], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $col++;
        }

        $row = 2;
        foreach ($contratos as $contrato) {
            $col = 1;
            foreach ($columnas as $key) {
                $sheet->setCellValueExplicit([$col, $row], (string) $this->formatearValor($contrato, $key), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $col++;
            }
            $row++;
        }

        $writer = new Xlsx($spreadsheet);

        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        Yii::$app->response->headers->set('Content-Disposition', 'attachment; filename="contratos_' . date('Y-m-d') . '.xlsx"');

        ob_start();
        $writer->save('php://output');
        return ob_get_clean();
    }

    public function actionMarcarFirmado($id)
    {
        return $this->cambiarFirma((int) $id, true);
    }

    public function actionDesmarcarFirmado($id)
    {
        return $this->cambiarFirma((int) $id, false);
    }

    private function cambiarFirma(int $id, bool $marcar): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $contratoId = Firma::find()->select('contrato_id')->where(['id' => $id])->scalar();
        if (!$contratoId) {
            return ['success' => false, 'message' => 'Firma no encontrada.'];
        }
        return Yii::$app->db->transaction(function () use ($id, $contratoId, $marcar) {

            Contrato::bloquear((int) $contratoId);
            $firma = Firma::findOne(['id' => $id, 'contrato_id' => $contratoId]);
            if (!$firma) {
                return ['success' => false, 'message' => 'Firma no encontrada.'];
            }
            if (!($marcar ? $firma->marcarComoFirmado() : $firma->desmarcarComoFirmado())) {
                return ['success' => false, 'message' => 'No se pudo actualizar la firma.'];
            }
            return [
                'success' => true,
                'fecha_firma' => $marcar ? Yii::$app->formatter->asDatetime($firma->fecha_firma) : null,
                'contrato_estado' => $firma->contrato->estado,
                'todas_firmadas' => $firma->contrato->estado === Contrato::CONCLUIDO,
            ];
        });
    }


    public function actionAddNota($id)
    {
        $contrato = $this->findModel($id);

        $nota = new \app\models\ContratoNota();
        $nota->contrato_id = $contrato->id;
        $nota->user_id = Yii::$app->user->id;
        $nota->contenido = Yii::$app->request->post('contenido');

        if ($nota->validate() && $nota->save()) {
            Yii::$app->session->setFlash('success', 'Nota agregada.');
        } else {
            Yii::$app->session->setFlash('error', 'No se pudo guardar la nota.');
        }

        return $this->redirect(ListReturnUrl::preserve(['view', 'id' => $contrato->id]));
    }
}
