<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\Controller;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2009 Juergen Furrer <juergen.furrer@gmail.com>
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://gnu.org.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Quellenform\LibJquery\Hooks\PageRendererHook;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use JambageCom\Jfmulticontent\Hooks\MultiPageRenderer;
use JambageCom\Jfmulticontent\Service\ContentLoaderService;
use JambageCom\Jfmulticontent\Service\FlexFormConfigService;
use JambageCom\Jfmulticontent\Service\StyleAssetConfigurator;
use JambageCom\Jfmulticontent\Service\TemplateRenderService;

/**
 * Plugin 'Multiple Content' for the 'jfmulticontent' extension.
 *
 * @author     Juergen Furrer <juergen.furrer@gmail.com>
 */
class MainController
{
    private const PLUGIN_CTYPE = 'jfmulticontent_plugin';

    public string $extKey = 'jfmulticontent';

    /**
     * @var array<string, mixed>
     */
    public array $conf = [];

    public ?ContentObjectRenderer $cObj = null;

    /**
     * @var array<string, mixed>
     */
    private array $confArr = [];

    private string $contentKey = '';
    private ?ServerRequestInterface $currentRequest = null;
    private ?LanguageService $languageService = null;

    /**
     * The main method of the PlugIn.
     *
     * @param array<string, mixed> $conf
     */
    #[AsAllowedCallable]
    public function main(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        $this->conf = $conf;
        $this->currentRequest = $request;
        $this->cObj = $request->getAttribute('currentContentObject')
            ?? GeneralUtility::makeInstance(ContentObjectRenderer::class);

        $siteLanguage = $request->getAttribute('language');
        if ($siteLanguage !== null) {
            $this->languageService = GeneralUtility::makeInstance(LanguageServiceFactory::class)
                ->createFromSiteLanguage($siteLanguage);
        }

        $extConf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get($this->extKey);
        $this->confArr = is_array($extConf) ? $extConf : [];

        $pageRenderer = GeneralUtility::makeInstance(MultiPageRenderer::class);
        $pageRenderer->setConf($this->conf);

        $flexFormService = GeneralUtility::makeInstance(FlexFormConfigService::class);
        $flexFormService->loadFromXml((string)($this->cObj->data['pi_flexform'] ?? ''));

        $contentLoader = GeneralUtility::makeInstance(ContentLoaderService::class);
        $initialTitles = [];
        $attributes = [];

        if (($this->cObj->data['CType'] ?? '') === self::PLUGIN_CTYPE) {
            $style = (string)$flexFormService->getValue('s_general', 'style');
            $this->conf = $flexFormService->applyToTypoScriptConfig($this->conf, $style);

            $titlesRaw = (string)$flexFormService->getValue('s_title', 'titles');
            $attributesRaw = (string)$flexFormService->getValue('s_attribute', 'attributes');
            $options = (string)$flexFormService->getValue('s_special', 'options');
            $optionsOverride = $flexFormService->getValue('s_special', 'optionsOverride');

            $this->conf['config.']['view'] = !empty($this->cObj->data['tx_jfmulticontent_view'])
                ? (string)$this->cObj->data['tx_jfmulticontent_view']
                : 'content';

            if (trim($titlesRaw) !== '') {
                $initialTitles = GeneralUtility::trimExplode("\n", $titlesRaw);
            }
            if (trim($attributesRaw) !== '') {
                $attributes = GeneralUtility::trimExplode("\n", $attributesRaw);
            }
            if ($optionsOverride || trim($options) !== '') {
                $this->conf['config.'][$style . 'Options'] = $options;
                $this->conf['config.'][$style . 'OptionsOverride'] = $optionsOverride;
            }

            $contentLoader->reset($initialTitles);
            $contentLoader->loadFromPlugin(
                (string)($this->conf['config.']['view'] ?? 'content'),
                $this->conf,
                $this->confArr,
                $this->cObj,
                GeneralUtility::makeInstance(Context::class),
                $this->currentRequest,
                $this,
                $content
            );
            $this->setContentKey('jfmulticontent_c' . ($this->cObj->data['uid'] ?? ''));
        } else {
            $this->setContentKey(!empty($this->conf['config.']['contentKey']) ? (string)$this->conf['config.']['contentKey'] : 'jfmulticontent_ts1');
            $contentLoader->reset();
            $contentLoader->loadFromTypoScript($this->conf, $this->cObj, $this->currentRequest);
        }

        $contentCount = count($contentLoader->cElements);
        if ($contentCount === 0) {
            return '';
        }
        $templateFile = $this->loadTemplateFile(
            (string)($this->conf['templateFile'] ?? ''),
            'EXT:' . $this->extKey . '/Resources/Private/Templates/tx_jfmulticontent_pi1.tmpl'
        );
        $templateFileJS = $this->loadTemplateFile(
            (string)($this->conf['templateFileJS'] ?? ''),
            'EXT:' . $this->extKey . '/Resources/Private/Templates/tx_jfmulticontent_pi1.js'
        );

        $assetConfigurator = GeneralUtility::makeInstance(StyleAssetConfigurator::class);
        $configured = $assetConfigurator->configure(
            $this->conf,
            $this->confArr,
            $flexFormService->getLConf(),
            $pageRenderer,
            $templateFileJS,
            $this->getContentKey(),
            $contentCount,
            $contentLoader->titles,
            $attributes,
            class_exists(PageRendererHook::class),
            $this->currentRequest,
            $this->languageService
        );

        if (!$configured) {
            $msg = $assetConfigurator->errorMessage !== '' ? $assetConfigurator->errorMessage : 'NO VALID TEMPLATE SELECTED';
            return $this->outputError($msg, $assetConfigurator->errorMessage !== '');
        }

        if (!empty($this->conf['cssFile'])) {
            $pageRenderer->addCssFile((string)$this->conf['cssFile']);
        }
        if (empty($this->conf['disableJs'])) {
            $pageRenderer->addResources();
        }

        $renderer = GeneralUtility::makeInstance(TemplateRenderService::class);
        $renderedHtml = $renderer->render(
            $this->conf,
            $this->confArr,
            $this->cObj,
            $templateFile,
            $assetConfigurator,
            $this->getContentKey(),
            $contentLoader->cElements,
            $contentLoader->titles,
            $contentLoader->rels,
            $contentLoader->contentIds,
            $this->currentRequest,
            $this->languageService
        );

        if ($renderedHtml === '' && $renderer->errorMessage !== '') {
            return $this->outputError($renderer->errorMessage, false);
        }

        return '<div class="tx-jfmulticontent-pi1">' . $renderedHtml . '</div>';
    }

    public function setContentKey(?string $contentKey = null): void
    {
        $this->contentKey = $contentKey ?? $this->extKey;
    }

    public function getContentKey(): string
    {
        return $this->contentKey;
    }

    public function outputError(string $msg = '', bool $js = false): string
    {
        if (!empty($this->confArr['FILEWRITER'])) {
            $this->getLogger()->error($msg);
        }

        if (!empty($this->confArr['frontendErrorMsg']) || !isset($this->confArr['frontendErrorMsg'])) {
            return $js ? 'alert(' . GeneralUtility::quoteJSvalue($msg) . ')' : '<p>' . $msg . '</p>';
        }

        return '';
    }

    private function loadTemplateFile(string $configuredPath, string $fallbackPath): string
    {
        $incFile = $configuredPath !== '' ? GeneralUtility::getFileAbsFileName($configuredPath) : '';
        if ($incFile !== '' && is_file($incFile)) {
            $content = file_get_contents($incFile);
            if ($content !== false) {
                return $content;
            }
        }

        $fallbackAbs = GeneralUtility::getFileAbsFileName($fallbackPath);
        return ($fallbackAbs !== '' && is_file($fallbackAbs)) ? (string)file_get_contents($fallbackAbs) : '';
    }

    private function getLogger(): LoggerInterface
    {
        return GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class);
    }
}
