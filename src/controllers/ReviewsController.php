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
use supertext\crafttranslation\records\ReviewRecord;
use supertext\crafttranslation\services\Reviews;
use yii\web\Response;

/**
 * Reviewed translation (services\Reviews):
 *
 *   GET  actions/supertext-translation/reviews/info?elementId=   { available, reviews } (Supertext box)
 *   POST actions/supertext-translation/reviews/quote             { elementId, sourceSiteId, targetSiteIds[], optimisation, briefing[, skipUnavailable] } → price
 *   POST actions/supertext-translation/reviews/quote-batch       { elementIds[], sourceSiteId, targetSiteIds[], optimisation, briefing } → one price per site
 *   POST actions/supertext-translation/reviews/place             { token[, briefing] } → one order per site (the final briefing text)
 *   POST actions/supertext-translation/reviews/refresh           { id } → the review's status (and the write-back once delivered)
 *   POST actions/supertext-translation/reviews/webhook           public: Supertext's webhook (Standard Webhooks signature)
 *
 * All but the webhook need the permission *Order professional translations* (reviews are paid too). The
 * webhook needs a valid signature from the secret stored when it was registered (Reviews::ensureWebhook()).
 */
class ReviewsController extends Controller
{
    protected array|bool|int $allowAnonymous = ['webhook'];

    public function beforeAction($action): bool
    {
        if ($action->id === 'webhook') {
            $this->enableCsrfValidation = false;

            return parent::beforeAction($action);
        }
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        $this->requirePermission(Plugin::PERMISSION_ORDER);

        return true;
    }

    public function actionInfo(): Response
    {
        $reviews = Plugin::getInstance()->getReviews();
        $elementId = (int) $this->request->getRequiredQueryParam('elementId');

        // The box only needs which sites have an open review; the list itself is on the History tab.
        return $this->asJson([
            'available' => $reviews->available(),
            'reviews' => array_map(static fn(array $row) => ['siteId' => $row['siteId'], 'open' => $row['open']], $reviews->forElement($elementId)),
            'historyUrl' => UrlHelper::cpUrl('supertext/history', ['elementId' => $elementId]),
        ]);
    }

    public function actionQuote(): Response
    {
        $this->requirePostRequest();
        $targets = array_values(array_filter(array_map('intval', (array) $this->request->getBodyParam('targetSiteIds', []))));
        if ($targets === []) {
            return $this->asFailure(Craft::t('supertext-translation', 'Choose at least one site.'));
        }

        // Optimisation is ordered with a briefing (Supertext's API decides by it); Verification never sends one.
        $optimisation = (bool) $this->request->getBodyParam('optimisation', false);
        $briefing = $optimisation ? trim((string) $this->request->getBodyParam('briefing', '')) : '';
        if ($optimisation && $briefing === '') {
            // Supertext prices Optimisation only with a briefing, and its text doesn't change the price:
            // quote with a stand-in so the price shows as soon as *Optimise your review* is ticked. The
            // order needs the real briefing (Reviews::place()).
            $briefing = Reviews::QUOTE_BRIEFING;
        }

        try {
            $quote = Plugin::getInstance()->getReviews()->quote(
                (int) $this->request->getRequiredBodyParam('elementId'),
                (int) $this->request->getRequiredBodyParam('sourceSiteId'),
                $targets,
                $briefing,
                $this->identity(),
                (bool) $this->request->getBodyParam('skipUnavailable', false),
            );
        } catch (SupertextException $e) {
            return $this->asFailure(Messages::of($e));
        }

        return $this->asJson($quote);
    }

    /** The index action: one combined order per target site for all selected elements (Reviews::quoteBatch()). */
    public function actionQuoteBatch(): Response
    {
        $this->requirePostRequest();
        $elementIds = array_map('intval', (array) $this->request->getBodyParam('elementIds', []));
        $targets = array_map('intval', (array) $this->request->getBodyParam('targetSiteIds', []));
        if ($elementIds === [] || $targets === []) {
            return $this->asFailure(Craft::t('supertext-translation', 'Choose at least one site.'));
        }
        $optimisation = (bool) $this->request->getBodyParam('optimisation', false);
        $briefing = $optimisation ? trim((string) $this->request->getBodyParam('briefing', '')) : '';
        if ($optimisation && $briefing === '') {
            // Supertext prices Optimisation only with a briefing, and its text doesn't change the price:
            // quote with a stand-in so the price shows as soon as *Optimise your review* is ticked. The
            // order needs the real briefing (Reviews::place()).
            $briefing = Reviews::QUOTE_BRIEFING;
        }

        try {
            $quote = Plugin::getInstance()->getReviews()->quoteBatch(
                $elementIds,
                (int) $this->request->getRequiredBodyParam('sourceSiteId'),
                $targets,
                $briefing,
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
            $briefing = $this->request->getBodyParam('briefing');
            $results = Plugin::getInstance()->getReviews()->place(
                (string) $this->request->getRequiredBodyParam('token'),
                $this->identity(),
                \is_string($briefing) ? $briefing : null,
            );
        } catch (SupertextException $e) {
            return $this->asFailure(Messages::of($e));
        }

        return $this->asJson(['results' => $results]);
    }

    public function actionRefresh(): Response
    {
        $this->requirePostRequest();
        $record = ReviewRecord::findOne(['id' => (int) $this->request->getRequiredBodyParam('id')]);
        if (!$record) {
            return $this->asFailure(Craft::t('supertext-translation', 'This order was not found.'));
        }

        try {
            Plugin::getInstance()->getReviews()->check($record);
        } catch (SupertextException $e) {
            return $this->asFailure(Messages::of($e));
        }

        return $this->asSuccess(Craft::t('supertext-translation', 'Status updated.'), ['review' => Reviews::row($record)]);
    }

    /** Downloads a delivered review again and writes it into the site (all items of a combined order). */
    public function actionRewrite(): Response
    {
        $this->requirePostRequest();
        $record = ReviewRecord::findOne(['id' => (int) $this->request->getRequiredBodyParam('id')]);
        if (!$record) {
            return $this->asFailure(Craft::t('supertext-translation', 'This order was not found.'));
        }

        try {
            Plugin::getInstance()->getReviews()->rewrite($record);
        } catch (SupertextException $e) {
            return $this->asFailure(Messages::of($e));
        }
        if ($record->dateWritten === null) {
            return $this->asFailure($record->error ?? Craft::t('supertext-translation', 'The corrected translation is not available yet.'));
        }

        return $this->asSuccess(Craft::t('supertext-translation', 'Written into the site again.'), ['review' => Reviews::row($record)]);
    }

    private function identity(): \craft\elements\User
    {
        $user = Craft::$app->getUser()->getIdentity();
        if (!$user) {
            throw new \yii\web\ForbiddenHttpException();
        }

        return $user;
    }

    /** Supertext's webhook: verified with the stored secret; only queues a check of the review it names. */
    public function actionWebhook(): Response
    {
        $this->requirePostRequest();
        $headers = [];
        foreach ($this->request->getHeaders() as $name => $values) {
            $headers[(string) $name] = implode(', ', $values);
        }
        $status = Plugin::getInstance()->getReviews()->handleWebhook($headers, $this->request->getRawBody());
        $this->response->setStatusCode($status);

        return $this->asJson(['ok' => $status === 200]);
    }
}
