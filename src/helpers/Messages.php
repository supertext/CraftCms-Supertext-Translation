<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\helpers;

use Craft;
use supertext\crafttranslation\api\OrderClient;
use supertext\crafttranslation\api\SupertextException;
use supertext\crafttranslation\pluginhealth\KeyCheck;

/** Shows errors from the API client (which only speaks English) in the user's control panel language. */
final class Messages
{
    public const SIGNUP_URL = 'https://www.supertext.com/person/en/account/signin';
    public const API_KEY_URL = 'https://www.supertext.com/en/integrations/api';
    /** Where platform API (API v2) workspace keys are made: platform.supertext.com → Settings → Integrations → API keys. */
    /** Where platform API accounts are created. */
    public const PLATFORM_SIGNUP_URL = 'https://platform.supertext.com/en/signup';
    public const PLATFORM_KEY_URL = 'https://platform.supertext.com/en/settings/integrations';

    public static function of(\Throwable $e): string
    {
        if (!$e instanceof SupertextException || $e->reason === '') {
            return $e->getMessage();
        }

        $params = $e->args + ['signupUrl' => self::signupUrl(), 'url' => self::keyUrl()];
        $text = match ($e->reason) {
            'no_file_id' => Craft::t('supertext-translation', 'Supertext did not return a file id.'),
            'translation_failed' => Craft::t('supertext-translation', 'Supertext could not translate the document.'),
            'limit_exceeded' => Craft::t('supertext-translation', 'Your Supertext translation limit is exceeded. Please upgrade your subscription.'),
            'insufficient_credit' => Craft::t('supertext-translation', 'Your Supertext credit is used up. Please top up your Supertext account.'),
            'invalid_request' => Craft::t('supertext-translation', 'Supertext refused the request. Check the Supertext language and the form of address in the plugin settings (Languages).'),
            'deleted' => Craft::t('supertext-translation', 'The document was deleted at Supertext before it could be downloaded.'),
            'timeout' => Craft::t('supertext-translation', 'Timed out waiting for the Supertext translation.'),
            'empty' => Craft::t('supertext-translation', 'The translated document was empty.'),
            'review_needs_platform_api' => Craft::t('supertext-translation', 'Expert review uses Supertext’s platform API: turn off Classic API in the plugin settings and enter a workspace key.'),
            'no_api_key' => self::noApiKey(),
            'no_order_credentials' => self::noOrderCredentials(),
            'order_auth_failed' => Craft::t('supertext-translation', 'Supertext rejected the account email or the Order API Key. Check both in the plugin settings; you find the Order API Key in your Supertext account settings ({accountUrl}). No Supertext account yet? Create one at {signupUrl}.', $params + ['accountUrl' => OrderClient::ACCOUNT_SETTINGS_URL]),
            'order_account_invalid' => Craft::t('supertext-translation', 'Supertext doesn’t accept the account email and the Order API Key for orders. Check both in the plugin settings; you find the Order API Key in your Supertext account settings ({accountUrl}). No Supertext account yet? Create one at {signupUrl}.', $params + ['accountUrl' => OrderClient::ACCOUNT_SETTINGS_URL]),
            'order_forbidden' => Craft::t('supertext-translation', 'Supertext refused the order. Check in your Supertext account that it may place orders, or contact Supertext.'),
            'no_document_id' => Craft::t('supertext-translation', 'Supertext did not return a document id for the uploaded file.'),
            'no_order_id' => Craft::t('supertext-translation', 'Supertext did not confirm the order.'),
            'unreachable' => Craft::t('supertext-translation', 'Could not reach Supertext: {0}', $params),
            'auth_failed' => self::classic()
                ? Craft::t('supertext-translation', 'Authentication failed. Please check the Supertext API key. No Supertext account yet? Create one at {signupUrl}. Generate your API key at {url} (requires the Admin role).', $params)
                : Craft::t('supertext-translation', 'Authentication failed. Please check the Supertext platform API key. No Supertext account yet? Create one at {signupUrl}. Generate your key at {url} (Settings → Integrations → API keys).', $params),
            'invalid_language_pair' => Craft::t('supertext-translation', 'Supertext does not support this language pair ({0} → {1}). Check the language codes in the plugin settings.', $params),
            'not_found' => Craft::t('supertext-translation', 'The requested Supertext resource was not found.'),
            'too_large' => Craft::t('supertext-translation', 'The content is too large for Supertext to translate in one go.'),
            'rate_limited' => Craft::t('supertext-translation', 'Too many requests to Supertext. Please try again shortly.'),
            'unavailable' => Craft::t('supertext-translation', 'The Supertext service is currently unavailable.'),
            'http_error' => Craft::t('supertext-translation', 'Supertext answered with HTTP {0}.', $params),
            'unsupported_language' => Craft::t('supertext-translation', 'The language {0} has no Supertext language yet. Ask your administrator to choose it under Settings → Plugins → Supertext Translation → Languages (Supertext language).', $params),
            'unsupported_feature' => Craft::t('supertext-translation', 'Supertext offers no formal or informal tone for this language. Set its form of address to Default in the plugin settings (Languages).'),
            default => null,
        };

        if ($text === null) {
            return $e->getMessage();
        }

        return $e->detail !== '' ? $text . ' (' . $e->detail . ')' : $text;
    }

    /**
     * The automatic API key check's result (texts from the Commando Center's guide), as HTML: for
     * "invalid" and "missing" with the links to create an account and generate a key (new tab).
     */
    public static function keyCheck(KeyCheck $check): string
    {
        $links = [
            'signupUrl' => self::signupUrl(),
            'apiKeyUrl' => self::keyUrl(),
            'status' => (string) ($check->httpStatus ?? ''),
        ];

        if (!self::classic()) {
            return match ($check->status) {
                KeyCheck::OK => Craft::t('supertext-translation', 'API key checked: the connection to Supertext works.'),
                KeyCheck::INVALID => Craft::t('supertext-translation', 'Supertext rejected the API key. Check that you copied the whole key, or generate a new one at <a href="{apiKeyUrl}" target="_blank" rel="noopener">platform.supertext.com → Settings → Integrations → API keys</a>. No Supertext account yet? Create one at <a href="{signupUrl}" target="_blank" rel="noopener">platform.supertext.com</a>.', $links),
                KeyCheck::MISSING => Craft::t('supertext-translation', 'No API key is set yet. No Supertext account yet? Create one at <a href="{signupUrl}" target="_blank" rel="noopener">platform.supertext.com</a>. Generate your key at <a href="{apiKeyUrl}" target="_blank" rel="noopener">platform.supertext.com → Settings → Integrations → API keys</a>.', $links),
                KeyCheck::UNREACHABLE => Craft::t('supertext-translation', 'The API key couldn\'t be checked because Supertext can\'t be reached. The settings are saved; check again later.'),
                default => Craft::t('supertext-translation', 'The API key couldn\'t be checked: Supertext answered with an error ({status}). The settings are saved; check again later.', $links),
            };
        }

        return match ($check->status) {
            KeyCheck::OK => Craft::t('supertext-translation', 'API key checked: the connection to Supertext works.'),
            KeyCheck::INVALID => Craft::t('supertext-translation', 'Supertext rejected the API key. Check that you copied the whole key, or generate a new one at <a href="{apiKeyUrl}" target="_blank" rel="noopener">supertext.com → Integrations → API</a> (requires the Admin role). No Supertext account yet? Create one at <a href="{signupUrl}" target="_blank" rel="noopener">supertext.com</a>.', $links),
            KeyCheck::MISSING => Craft::t('supertext-translation', 'No API key is set yet. No Supertext account yet? Create one at <a href="{signupUrl}" target="_blank" rel="noopener">supertext.com</a>. Generate your API key at <a href="{apiKeyUrl}" target="_blank" rel="noopener">supertext.com → Integrations → API</a> (requires the Admin role).', $links),
            KeyCheck::UNREACHABLE => Craft::t('supertext-translation', 'The API key couldn\'t be checked because Supertext can\'t be reached. The settings are saved; check again later.'),
            default => Craft::t('supertext-translation', 'The API key couldn\'t be checked: Supertext answered with an error ({status}). The settings are saved; check again later.', $links),
        };
    }

    /**
     * Errors of Export for translation / Import translation: the SDK's TranslationFileError codes
     * and FileExchange's import errors.
     *
     * @param array<string, string> $params `plugin`, `language`
     */
    public static function fileError(string $code, array $params = []): string
    {
        return match ($code) {
            'invalid_file' => Craft::t('supertext-translation', 'This file isn\'t a valid XLIFF or HTML translation file.'),
            'missing_metadata' => Craft::t('supertext-translation', 'This file wasn\'t exported by the Supertext plugin, or its header was removed.'),
            'too_large' => Craft::t('supertext-translation', 'The file is too large (at most 10 MB).'),
            'other_system' => Craft::t('supertext-translation', 'This file belongs to another system ({plugin}).', $params),
            'not_found' => Craft::t('supertext-translation', 'The content this file was exported from no longer exists.'),
            'no_language' => Craft::t('supertext-translation', 'The site has no language {language}.', $params),
            'forbidden' => Craft::t('supertext-translation', 'You are not allowed to edit this content in this site.'),
            'already_translated' => Craft::t('supertext-translation', 'This site already has its own text. Tick “Overwrite existing translations” to replace it.'),
            default => Craft::t('supertext-translation', 'Nothing to translate.'),
        };
    }

    /** Professional translation without account email or Order API Key. */
    public static function noOrderCredentials(): string
    {
        return Craft::t('supertext-translation', 'Enter the account email and the Order API Key for professional translations in the plugin settings. You find the Order API Key in your Supertext account settings ({accountUrl}). No Supertext account yet? Create one at {signupUrl}.', [
            'accountUrl' => OrderClient::ACCOUNT_SETTINGS_URL,
            'signupUrl' => self::SIGNUP_URL,
        ]);
    }

    public static function noApiKey(): string
    {
        if (!self::classic()) {
            return Craft::t('supertext-translation', 'No Supertext platform API key is configured. Set it in the plugin settings (usually as $SUPERTEXT_API_KEY_V2). No Supertext account yet? Create one at {signupUrl}. Generate your key at {url} (Settings → Integrations → API keys).', [
                'signupUrl' => self::PLATFORM_SIGNUP_URL,
                'url' => self::PLATFORM_KEY_URL,
            ]);
        }

        return Craft::t('supertext-translation', 'No Supertext API key is configured. Set it in the plugin settings (usually as $SUPERTEXT_API_KEY). No Supertext account yet? Create one at {signupUrl}. Generate your API key at {url} (requires the Admin role).', [
            'signupUrl' => self::SIGNUP_URL,
            'url' => self::API_KEY_URL,
        ]);
    }

    /** Where the key in use is generated: supertext.com for the Classic API, platform.supertext.com for the platform API. */
    public static function keyUrl(): string
    {
        return self::classic() ? self::API_KEY_URL : self::PLATFORM_KEY_URL;
    }

    /** Where an account is created: supertext.com for the Classic API, platform.supertext.com for the platform API. */
    public static function signupUrl(): string
    {
        return self::classic() ? self::SIGNUP_URL : self::PLATFORM_SIGNUP_URL;
    }

    /** Whether the plugin uses the Classic API (the setting *Classic API*); true when the plugin isn't loaded (tests). */
    private static function classic(): bool
    {
        $plugin = \supertext\crafttranslation\Plugin::getInstance();

        return $plugin === null || $plugin->getSettings()->classicApi;
    }
}
