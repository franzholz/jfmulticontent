<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\Backend;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class TsparserExtensionUpdate
{
    private readonly LanguageServiceFactory $languageServiceFactory;

    public function __construct(?LanguageServiceFactory $languageServiceFactory = null)
    {
        $this->languageServiceFactory = $languageServiceFactory
            ?? GeneralUtility::makeInstance(LanguageServiceFactory::class);
    }

    /**
     * Shows the update Message
     */
    public function render(array $parameters): string
    {
        $out = '';

        if ($this->checkConfig() === false) {
            $languageService = $this->languageServiceFactory
                ->createFromUserPreferences($GLOBALS['BE_USER'] ?? null);

            $out .= '
    <div style="position:absolute;top:10px;right:10px; width:300px;">
        <div class="typo3-message message-information">
            <div class="message-header">' . htmlspecialchars($languageService->sL('LLL:EXT:jfmulticontent/Resources/Private/Language/locallang.xlf:extmng.updatermsgInstall')) . '</div>
            <div class="message-body">
                ' . htmlspecialchars($languageService->sL('LLL:EXT:jfmulticontent/Resources/Private/Language/locallang.xlf:extmng.updatermsg')) . '<br />
            </div>
        </div>
    </div>';
        }

        return $out;
    }

    /**
     * Check the config for a given feature
     */
    public function checkConfig(): bool
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        if (!$request instanceof ServerRequestInterface) {
            return false;
        }

        $confDefault = [
            'useStoragePidOnly',
            'useSelectInsteadCheckbox',
            'useOwnUserFuncForPages',
            'openExternalLink',
            'showEmptyContent',
            'tabSelectByHash',
            'colPosOfIrreContent',
            'style',
            'classInner',
            'frontendErrorMsg',
            'anythingSliderThemeFolder',
            'anythingSliderModes',
            'easyAccordionSkinFolder',
        ];
        $parsedBody = $request->getParsedBody();

        $extensionConfiguration = GeneralUtility::makeInstance(
            ExtensionConfiguration::class
        )->get('jfmulticontent');

        foreach ($confDefault as $val) {
            if (!isset($extensionConfiguration[$val]) && !isset($parsedBody['data'][$val])) {
                return false;
            }
        }

        return true;
    }
}
