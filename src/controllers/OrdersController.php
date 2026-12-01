<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use supertext\crafttranslation\api\SupertextException;
use supertext\crafttranslation\helpers\Messages;
use supertext\crafttranslation\Plugin;
use supertext\crafttranslation\records\OrderRecord;
use supertext\crafttranslation\services\Orders;
use supertext\crafttranslation\services\Reviews;
use yii\web\Response;

/**
 * Professional translation (services\Orders):
 *
 *   GET  actions/supertext-translation/orders/info?elementId=   { configured, types, orders } (Supertext box)
 *   POST actions/supertext-translation/orders/quote             { elementId, sourceSiteId, targetSiteIds[], typeId } → price
 *   POST actions/supertext-translation/orders/place             { token, deliveryId } → one order per site
 *   POST actions/supertext-translation/orders/refresh           { id } → the order's status (and the write-back once done)
 *   POST actions/supertext-translation/orders/test-connection   admins: Supertext's accountcheck of the order credentials
 *   POST actions/supertext-translation/orders/callback          public: Supertext's call when an order is done
 *   GET  admin/supertext/history[?elementId=]       the History tab: every order and reviewed translation (or one element's)
 *
 * All but the callback need the permission *Order professional translations*. The callback needs no
 * login and no CSRF token: it only acts on a body with ReferenceData signed by this site.
 */
class OrdersController extends Controller
{
    protected array|bool|int $allowAnonymous = ['callback'];

    public function beforeAction($action): bool
    {
        if ($action->id === 'callback') {
            $this->enableCsrfValidation = false;

            return parent::beforeAction($action);
        }
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        if ($action->id === 'test-connection') {
            $this->requireAdmin(false);
        } else {
            $this->requirePermission(Plugin::PERMISSION_ORDER);
        }

        return true;
    }

    public function actionInfo(): Response
    {
        $orders = Plugin::getInstance()->getOrders();
        $elementId = (int) $this->request->getRequiredQueryParam('elementId');
        $configured = Plugin::getInstance()->getSettings()->ordersConfigured();

        // The box only needs which sites have an open order; the list itself is on the History tab.
        return $this->asJson([
            'configured' => $configured,
            'types' => $configured ? $orders->types() : [],
            'orders' => array_map(static fn(array $row) => [
                'siteId' => $row['siteId'],
                'open' => !$row['written'] && $row['status'] !== 'failed',
            ], $orders->forElement($elementId)),
            'historyUrl' => UrlHelper::cpUrl('supertext/history', ['elementId' => $elementId]),
        ]);
    }

    /** The History tab of the plugin's settings page (also for editors who may order, who can't open the settings). */
    public function actionHistory(): Response
    {
        $plugin = Plugin::getInstance();
        $orders = $plugin->getOrders();
        $translator = $plugin->getTranslator();
        $elementId = (int) $this->request->getQueryParam('elementId', 0);
        $rows = [];
        $title = null;
        foreach ($orders->all(200, $elementId > 0 ? $elementId : null) as $record) {
            $row = Orders::row($record);
            $element = $row['elementId'] !== null ? $translator->elementInSite($row['elementId'], (int) $record->sourceSiteId) : null;
            $row['editUrl'] = $element?->getCpEditUrl();
            $row['url'] = $row['orderId'] !== null ? Orders::orderUrl($row['orderId']) : null;
            $title ??= $row['title'];
            $rows[] = $row;
        }

        $reviews = [];
        foreach ($plugin->getReviews()->all(200, $elementId > 0 ? $elementId : null) as $record) {
            $row = Reviews::row($record);
            $element = $row['elementId'] !== null ? $translator->elementInSite($row['elementId'], (int) $record->sourceSiteId) : null;
            $row['editUrl'] = $element?->getCpEditUrl();
            $title ??= $row['title'];
            $reviews[] = $row;
        }

        return $this->renderTemplate('supertext-translation/_history', [
            'rows' => $rows,
            'reviews' => $reviews,
            'elementId' => $elementId,
            'elementTitle' => $title,
            'configured' => $plugin->getSettings()->ordersConfigured(),
            'tabs' => $plugin->settingsTabs(),
            'pluginName' => $plugin->name,
            'redirect' => 'supertext/history' . ($elementId > 0 ? '?elementId=' . $elementId : ''),
        ]);
    }

    public function actionQuote(): Response
    {
        $this->requirePostRequest();
        $targets = array_values(array_filter(array_map('intval', (array) $this->request->getBodyParam('targetSiteIds', []))));
        if ($targets === []) {
            return $this->asFailure(Craft::t('supertext-translation', 'Choose at least one site.'));
        }

        try {
            $quote = Plugin::getInstance()->getOrders()->quote(
                (int) $this->request->getRequiredBodyParam('elementId'),
                (int) $this->request->getRequiredBodyParam('sourceSiteId'),
                $targets,
                (int) $this->request->getRequiredBodyParam('typeId'),
                $this->identity(),
            );
        } catch (SupertextException $e) {
            return $this->asFailure(Messages::of($e));
        }

        return $this->asJson($quote);
    }

    public function actionPlace(): Response
    {
        $this->requirePostRequest();

        try {
            $results = Plugin::getInstance()->getOrders()->place(
                (string) $this->request->getRequiredBodyParam('token'),
                (int) $this->request->getRequiredBodyParam('deliveryId'),
                $this->identity(),
            );
        } catch (SupertextException $e) {
            return $this->asFailure(Messages::of($e));
        }

        return $this->asJson(['results' => $results]);
    }

    public function actionRefresh(): Response
    {
        $this->requirePostRequest();
        $record = OrderRecord::findOne(['id' => (int) $this->request->getRequiredBodyParam('id')]);
        if (!$record) {
            return $this->asFailure(Craft::t('supertext-translation', 'This order was not found.'));
        }

        try {
            Plugin::getInstance()->getOrders()->refresh($record);
        } catch (SupertextException $e) {
            return $this->asFailure(Messages::of($e));
        }

        return $this->asSuccess(Craft::t('supertext-translation', 'Status updated.'), ['order' => Orders::row($record)]);
    }

    public function actionTestConnection(): Response
    {
        $this->requirePostRequest();

        return $this->asJson(Plugin::getInstance()->getOrders()->testConnection());
    }

    public function actionCallback(): Response
    {
        $response = $this->response;
        $response->format = Response::FORMAT_JSON;
        $response->getHeaders()->set('Cache-Control', 'no-store');
        if (!$this->request->getIsPost()) {
            $response->setStatusCode(405);
            $response->getHeaders()->set('Allow', 'POST');
            $response->data = ['ok' => false];

            return $response;
        }

        $body = json_decode($this->request->getRawBody(), true);
        try {
            $result = Plugin::getInstance()->getOrders()->callback($body);
        } catch (\Throwable $e) {
            Craft::error($e, __METHOD__);
            $result = ['status' => 500, 'body' => ['ok' => false]];
        }
        $response->setStatusCode($result['status']);
        $response->data = $result['body'];

        return $response;
    }

    private function identity(): \craft\elements\User
    {
        $user = Craft::$app->getUser()->getIdentity();
        if (!$user) {
            throw new \yii\web\ForbiddenHttpException();
        }

        return $user;
    }
}
