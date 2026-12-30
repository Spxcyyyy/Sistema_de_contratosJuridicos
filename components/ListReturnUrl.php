<?php

namespace app\components;

use app\models\Contrato;
use app\models\Firma;
use Yii;
use yii\helpers\Url;

final class ListReturnUrl
{
    public const PARAM = 'listado';
    private const SIGNATURE_VIEWS = 'vistasFirma';

    /** Enlaces y formularios que salen de un listado, incluido el historial general. */
    public static function fromList(array $route): array
    {
        $query = Yii::$app->request->getQueryString();
        if ($query !== '') {
            $route[self::PARAM] = $query;
        }
        return $route;
    }

    public static function url(string $route, ?string $query = null): string
    {
        $query ??= Yii::$app->request->get(self::PARAM);
        $params = ['/' . ltrim($route, '/')];
        if (is_string($query) && $query !== '') {
            parse_str($query, $values);
            $filter = match ($route) {
                'contrato/index' => 'ContratoSearchs',
                'firma/index' => 'FirmaSearchs',
                'user/index' => 'UserSearchs',
                default => null,
            };
            if ($filter && is_array($values[$filter] ?? null)) {
                $params[$filter] = array_filter($values[$filter], 'is_string');
            }
            foreach (['sort', 'page', 'pagina', 'per-page'] as $key) {
                if (is_string($values[$key] ?? null)) {
                    $params[$key] = $values[$key];
                }
            }
        }
        return Url::to($params);
    }

    /** Mantener el origen tras guardar, validar o publicar una nota. */
    public static function preserve(array $route): array
    {
        foreach ([self::PARAM, 'origen', 'vista', 'actividad-page'] as $key) {
            $value = Yii::$app->request->get($key);
            if (is_string($value) && $value !== '') {
                $route[$key] = $value;
            }
        }
        if (($route['origen'] ?? null) === 'panel' && self::priority() !== 'todos') {
            $route['prioridad'] = self::priority();
        }
        return $route;
    }

    public static function priority(): string
    {
        $value = Yii::$app->request->get('prioridad');
        return in_array($value, ['vencidos', 'proximos'], true) ? $value : 'todos';
    }

    public static function contract(?Contrato $contract = null): string
    {
        $origin = Yii::$app->request->get('origen');
        if ($origin === 'panel' && AccessPolicy::allows('site/dashboard')) {
            $priority = self::priority();
            return Url::to(['/site/dashboard', 'prioridad' => $priority === 'todos' ? null : $priority]);
        }
        if ($origin === 'historial' && AccessPolicy::allows('contrato/actividad')) {
            return self::url('contrato/actividad');
        }
        if ($origin === 'firma' && $contract && AccessPolicy::allows('firma/view')) {
            $view = Yii::$app->request->get('vista');
            $selection = self::signatureSelection($view);
            if ($selection) {
                foreach ($contract->firmas as $signature) {
                    if ((int) $signature->id === (int) $selection['firma']) {
                        return Url::to(['/firma/view', 'vista' => $view]);
                    }
                }
            }
        }
        return self::url('contrato/index');
    }

    public static function rememberSignature(Firma $signature, string $query): string
    {
        $view = Yii::$app->security->generateRandomString(24);
        $views = Yii::$app->session->get(self::SIGNATURE_VIEWS, []);
        $views[$view] = [
            'usuario' => (int) Yii::$app->user->id,
            'firma' => $signature->id,
            'listado' => $query,
        ];
        Yii::$app->session->set(self::SIGNATURE_VIEWS, array_slice($views, -50, null, true));
        return $view;
    }

    public static function signatureSelection(mixed $view): ?array
    {
        $views = Yii::$app->session->get(self::SIGNATURE_VIEWS, []);
        $selection = is_string($view) ? ($views[$view] ?? null) : null;
        return is_array($selection) && ($selection['usuario'] ?? null) === (int) Yii::$app->user->id
            ? $selection : null;
    }
}
