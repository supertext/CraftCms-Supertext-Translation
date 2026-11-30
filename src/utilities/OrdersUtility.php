<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\utilities;

use Craft;
use craft\base\Utility;
use supertext\crafttranslation\Plugin;
use supertext\crafttranslation\services\Orders;

/**
 * Utilities → Supertext orders: every professional translation ordered through the plugin, with its
 * status, price and Supertext order; *Update status* asks Supertext and writes a finished
 * translation back (for sites Supertext's callback can't reach).
 */
class OrdersUtility extends Utility
{
    public static function displayName(): string
    {
        return Craft::t('supertext-translation', 'Supertext orders');
    }

    public static function id(): string
    {
        return 'supertext-orders';
    }

    public static function icon(): ?string
    {
        return 'language';
    }

    public static function contentHtml(): string
    {
        $orders = Plugin::getInstance()->getOrders();
        $translator = Plugin::getInstance()->getTranslator();
        $rows = [];
        foreach ($orders->all() as $record) {
            $row = Orders::row($record);
            $element = $row['elementId'] !== null ? $translator->elementInSite($row['elementId'], (int) $record->sourceSiteId) : null;
            $row['editUrl'] = $element?->getCpEditUrl();
            $row['url'] = $row['orderId'] !== null ? Orders::orderUrl($row['orderId']) : null;
            $rows[] = $row;
        }

        return Craft::$app->getView()->renderTemplate('supertext-translation/_orders', [
            'rows' => $rows,
            'canOrder' => Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_ORDER),
            'configured' => Plugin::getInstance()->getSettings()->ordersConfigured(),
        ]);
    }
}
