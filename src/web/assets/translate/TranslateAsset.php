<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\web\assets\translate;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;

/** The Supertext box on the edit pages of entries, categories, global sets and assets. */
class TranslateAsset extends AssetBundle
{
    /** Strings the JavaScript translates with Craft.t('supertext-translation', …). */
    public const MESSAGES = [
        'From',
        'Into',
        'Already translated',
        'Translated with Supertext on {date}',
        'Overwrite existing translations',
        'Changes made to those translations are replaced by a new translation. Leave this off to translate only the sites without their own text.',
        'Supertext translates the saved version of this site. Save your changes first.',
        'Translate',
        'Translating…',
        'translated',
        'saved as a draft',
        'Open draft',
        '1 image to check',
        '{count} images to check',
        'already translated, skipped',
        'Open',
        'Supertext is not set up yet: an administrator needs to add the API key in the plugin settings.',
        'This content exists in no other site you can edit.',
        'Choose at least one site.',
        'Export for translation',
        'Import translation',
        'File format',
        'XLIFF 1.2 (for translation tools)',
        'HTML (one language per file)',
        'Download file',
        'Translated file (XLIFF or HTML)',
        'Also import texts whose source changed since the export',
        'Imported: {count}',
        'Skipped, source changed since the export: {count}',
        'Not translated in the file: {count}',
        'Formatting changed, not imported: {count}',
        'Not in the file: {count}',
        'Please choose a file.',
        'Order professional translation',
        'Order history',
        'Professional translation needs the permission Order professional translations.',
        'Ordered',
        'Professional translations are not set up yet: an administrator needs to enter the account email and the Order API Key in the plugin settings.',
        'Supertext’s professional translators translate the saved version of this site. When they’re done, the translation is written into the site.',
        'Translation type',
        'Get price',
        'Supertext offers no delivery option for this order.',
        '{count} words',
        'Delivery',
        'by {date}',
        'Ordering places a paid order with Supertext.',
        'Order',
        'Confirm paid order: {price}',
        'ordered (Supertext order {id})',
        'Order expert review',
        'Supertext translates the saved version of this site with AI, and a Supertext expert checks and corrects the translation. When the review is delivered, it is written into the site.',
        'Optimise your review',
        'Briefing',
        'Brief your reviewer on your tone, audience or brand voice',
        // Dialog of the index action (elements\actions\TranslateWithSupertext).
        'Off: sites that already have their own text are skipped.',
        'Translate with Supertext',
        '{count, plural, =1{One item} other{# items}} from {site}.',
        'Supertext AI',
        'Expert review',
        'A Supertext expert checks and corrects your translation',
        'Translated in the background.',
        'Select at most {max} items for an expert review.',
        'Nothing can be ordered for the selected items.',
        'Not included:',
        'Getting the price…',
        '{count, plural, =1{one item} other{# items}}',
        '{count, plural, =1{One order} other{# orders}}: one per language, with all items.',
        'Ordering…',
        '{count, plural, =1{One expert review is} other{# expert reviews are}} on the way.',
        'Each one is written into its site when the expert is done. The History tab lists them.',
        'Not ordered:',
        'Service',
        'A more detailed review with stylistic fixes.',
        'Write a briefing for your reviewer: an optimised review needs one.',
        'Total',
        'Language',
        'Price',
        'Delivered by',
        'Expert review, optimised',
        'ordered, in review',
        'In review',
        'For the languages ticked under Into above.',
        'Enter the briefing to get the price.',
    ];

    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->depends = [CpAsset::class];
        $this->js = ['translate.js'];
        $this->css = ['translate.css'];
        parent::init();
    }
}
