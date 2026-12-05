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

use JambageCom\Jfmulticontent\Hooks\MultiPageRenderer;
use JambageCom\Jfmulticontent\Service\FlexFormConfigService;
use JambageCom\Jfmulticontent\Service\StyleAssetConfigurator;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Quellenform\LibJquery\Hooks\PageRendererHook;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Plugin 'Multiple Content' for the 'jfmulticontent' extension.
 *
 * @author     Juergen Furrer <juergen.furrer@gmail.com>
 */
class MainController
{
    private const PLUGIN_CTYPE = 'jfmulticontent_plugin';
    private const LL_PREFIX = 'LLL:EXT:jfmulticontent/Resources/Private/Language/Pi1/locallang.xlf:';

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

    private string $templateFile = '';
    private string $templateFileJS = '';
    private string $templatePart = '';

    /**
     * @var array<string, mixed>
     */
    private array $additionalMarker = [];

    private string $contentKey = '';
    private int $contentCount = 0;

    /**
     * @var list<string>
     */
    private array $contentClass = [];

    /**
     * @var list<mixed>
     */
    private array $classes = [];

    /**
     * @var list<string>
     */
    private array $contentWrap = [];

    /**
     * @var array<int, string>
     */
    private array $titles = [];

    /**
     * @var array<int, string>
     */
    private array $attributes = [];

    /**
     * @var list<string>
     */
    private array $cElements = [];

    /**
     * @var list<string>
     */
    private array $rels = [];

    /**
     * @var array<int, mixed>
     */
    private array $content_id = [];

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

        $context = GeneralUtility::makeInstance(Context::class);
        /** @var LanguageAspect $languageAspect */
        $languageAspect = $context->getAspect('language');
        $versioningWorkspaceId = (int)$context->getPropertyFromAspect('workspace', 'id');
        $pageRepository = $this->getPageRepository();
        $jQueryAvailable = class_exists(PageRendererHook::class);

        $extConf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get($this->extKey);
        $this->confArr = is_array($extConf) ? $extConf : [];

        $pageRenderer = GeneralUtility::makeInstance(MultiPageRenderer::class);
        $pageRenderer->setConf($this->conf);

        $flexFormService = GeneralUtility::makeInstance(FlexFormConfigService::class);
        $flexFormService->loadFromXml((string)($this->cObj->data['pi_flexform'] ?? ''));

        // Plugin or TypoScript template?
        if (($this->cObj->data['CType'] ?? '') === self::PLUGIN_CTYPE) {
            $style = (string)$flexFormService->getValue('s_general', 'style');
            $this->conf = $flexFormService->applyToTypoScriptConfig($this->conf, $style);

            $titles = (string)$flexFormService->getValue('s_title', 'titles');
            $attributes = (string)$flexFormService->getValue('s_attribute', 'attributes');
            $options = (string)$flexFormService->getValue('s_special', 'options');
            $optionsOverride = $flexFormService->getValue('s_special', 'optionsOverride');

            $this->conf['config.']['view'] = !empty($this->cObj->data['tx_jfmulticontent_view'])
                ? (string)$this->cObj->data['tx_jfmulticontent_view']
                : 'content';

            if (trim($titles) !== '') {
                $this->titles = GeneralUtility::trimExplode("\n", $titles);
            }
            if (trim($attributes) !== '') {
                $this->attributes = GeneralUtility::trimExplode("\n", $attributes);
            }
            if ($optionsOverride || trim($options) !== '') {
                $this->conf['config.'][$style . 'Options'] = $options;
                $this->conf['config.'][$style . 'OptionsOverride'] = $optionsOverride;
            }
            $viewName = (string)($this->conf['config.']['view'] ?? 'content');
            $view = is_array($this->conf['views.'][$viewName . '.'] ?? null)
                ? $this->conf['views.'][$viewName . '.']
                : [];

            if ($viewName === 'page') {
                $this->loadPageView($view, $languageAspect, $pageRepository);
            } elseif ($viewName === 'content') {
                $this->loadContentView($view, $languageAspect, $versioningWorkspaceId, $pageRepository);
            } elseif ($viewName === 'irre') {
                $elementUid = (int)(!empty($this->cObj->data['_LOCALIZED_UID']) ? $this->cObj->data['_LOCALIZED_UID'] : $this->cObj->data['uid']);
                if ($versioningWorkspaceId > 0 && isset($this->cObj->data['_ORIG_uid'])) {
                    $elementUid = (int)$this->cObj->data['_ORIG_uid'];
                }

                $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
                $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));
                $statement = $queryBuilder->select('*')
                    ->from('tt_content')
                    ->where(
                        $queryBuilder->expr()->eq('tx_jfmulticontent_irre_parentid', $queryBuilder->createNamedParameter($elementUid, Connection::PARAM_INT))
                    )
                    ->orderBy('sorting', 'ASC')
                    ->executeQuery();

                $a = 0;
                while ($row = $statement->fetchAssociative()) {
                    $this->addIRREContent($a, $context, $row, $view);
                }
            }

            // HOOK for additional views
            $viewHooks = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['jfmulticontent']['getViews'] ?? null;
            if (is_array($viewHooks)) {
                foreach ($viewHooks as $classRef) {
                    $procObj = GeneralUtility::makeInstance($classRef);
                    if ($viewName === $procObj->getIdentifier() && (!method_exists($procObj, 'isActive') || $procObj->isActive())) {
                        $procObj->main($content, $this->conf, $this);
                        $this->titles = $procObj->getTitles();
                        $innerContent = $procObj->getElements();
                        if ($innerContent) {
                            $this->cElements[] = $innerContent;
                            $this->content_id = $procObj->getIds();
                            if (method_exists($procObj, 'getRels')) {
                                $this->rels = $procObj->getRels();
                            }
                        }
                    }
                }
            }

            $this->setContentKey('jfmulticontent_c' . ($this->cObj->data['uid'] ?? ''));
        } else {
            // Pure TypoScript rendering
            $this->setContentKey(!empty($this->conf['config.']['contentKey']) ? (string)$this->conf['config.']['contentKey'] : 'jfmulticontent_ts1');
            if (is_array($this->conf['contents.'] ?? null)) {
                foreach ($this->conf['contents.'] as $contents) {
                    if (!is_array($contents)) {
                        continue;
                    }
                    $title = trim($this->renderTsObject($contents, 'title'));
                    $innerContent = trim($this->renderTsObject($contents, 'content'));
                    if ($innerContent !== '') {
                        $this->titles[] = $title;
                        $this->cElements[] = $innerContent;
                        $this->rels[] = $this->renderTsObject($contents, 'rel');
                        $this->content_id[] = $this->cObj->stdWrap((string)($contents['id'] ?? ''), $contents['id.'] ?? []);
                    }
                }
            }
        }

        $this->contentCount = count($this->cElements);
        if ($this->contentCount === 0) {
            return '';
        }

        $this->templateFile = $this->loadTemplateFile(
            (string)($this->conf['templateFile'] ?? ''),
            'EXT:' . $this->extKey . '/Resources/Private/Templates/tx_jfmulticontent_pi1.tmpl'
        );
        $this->templateFileJS = $this->loadTemplateFile(
            (string)($this->conf['templateFileJS'] ?? ''),
            'EXT:' . $this->extKey . '/Resources/Private/Templates/tx_jfmulticontent_pi1.js'
        );

        $assetConfigurator = GeneralUtility::makeInstance(StyleAssetConfigurator::class);
        $configured = $assetConfigurator->configure(
            $this->conf,
            $this->confArr,
            $flexFormService->getLConf(),
            $pageRenderer,
            $this->templateFileJS,
            $this->getContentKey(),
            $this->contentCount,
            $this->titles,
            $this->attributes,
            $jQueryAvailable,
            $this->currentRequest,
            $this->languageService
        );

        if (!$configured) {
            $msg = $assetConfigurator->errorMessage !== '' ? $assetConfigurator->errorMessage : 'NO VALID TEMPLATE SELECTED';
            return $this->outputError($msg, $assetConfigurator->errorMessage !== '');
        }

        $this->templatePart = $assetConfigurator->templatePart;
        $this->contentCount = $assetConfigurator->contentCount;
        $this->classes = $assetConfigurator->classes;
        $this->contentClass = $assetConfigurator->contentClass;
        $this->contentWrap = $assetConfigurator->contentWrap;
        $this->additionalMarker = $assetConfigurator->additionalMarker;
        $this->attributes = $assetConfigurator->attributes;

        if (!empty($this->conf['cssFile'])) {
            $pageRenderer->addCssFile((string)$this->conf['cssFile']);
        }
        if (empty($this->conf['disableJs'])) {
            $pageRenderer->addResources();
        }

        return '<div class="tx-jfmulticontent-pi1">' . $this->renderTemplate() . '</div>';
    }

    /**
     * @param array<string, mixed> $view
     */
    private function loadPageView(array $view, LanguageAspect $languageAspect, PageRepository $pageRepository): void
    {
        $pageIds = GeneralUtility::trimExplode(',', (string)($this->cObj->data['tx_jfmulticontent_pages'] ?? ''), true);

        foreach ($pageIds as $index => $pageId) {
            $pageUid = (int)$pageId;
            $data = ['pid' => $pageUid];

            if (!empty($this->confArr['useOwnUserFuncForPages'])) {
                $innerContent = $this->renderTsObject($view, 'content', $data);
                $relContent = $this->renderTsObject($view, 'rel', $data);
                if ($innerContent !== '') {
                    $this->cElements[] = $innerContent;
                    $this->rels[] = $relContent;
                }
                continue;
            }

            $row = $pageRepository->getPage($pageUid);
            if (is_array($row) && $languageAspect->getContentId() > 0) {
                $row = $pageRepository->getPageOverlay($row, $languageAspect);
            }

            if (is_array($row)) {
                foreach ($row as $key => $val) {
                    $data['page_' . $key] = $val;
                }
            }

            $innerContent = $this->renderTsObject($view, 'content', $data);
            $relContent = $this->renderTsObject($view, 'rel', $data);
            if ($innerContent !== '') {
                $this->cElements[] = $innerContent;
                $this->rels[] = $relContent;
                $this->content_id[$index] = $pageId;

                if (empty($this->titles[$index])) {
                    $this->titles[$index] = $this->renderTsObject($view, 'title', $data);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $view
     */
    private function loadContentView(
        array $view,
        LanguageAspect $languageAspect,
        int $versioningWorkspaceId,
        PageRepository $pageRepository
    ): void {
        $contentIds = GeneralUtility::trimExplode(',', (string)($this->cObj->data['tx_jfmulticontent_contents'] ?? ''), true);

        foreach ($contentIds as $index => $contentId) {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
            $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));
            $row = $queryBuilder->select('*')
                ->from('tt_content')
                ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter((int)$contentId, Connection::PARAM_INT)))
                ->setMaxResults(1)
                ->executeQuery()
                ->fetchAssociative();

            if (is_array($row)) {
                if ($languageAspect->getContentId() > 0) {
                    $row = $pageRepository->getRecordOverlay('tt_content', $row, $languageAspect);
                } elseif ($versioningWorkspaceId > 0) {
                    $pageRepository->versionOL('tt_content', $row);
                }
            }

            if (!is_array($row)) {
                continue;
            }

            $resolvedUid = !empty($row['_LOCALIZED_UID']) ? $row['_LOCALIZED_UID'] : $row['uid'];
            $resolvedTitle = !empty(trim($this->titles[$index] ?? '')) ? $this->titles[$index] : (string)($row['header'] ?? '');
            $data = [
                'uid' => $resolvedUid,
                'title' => $resolvedTitle,
            ];

            if (empty($this->titles[$index])) {
                $this->titles[$index] = $this->renderTsObject($view, 'title', $data);
                $data['title'] = $this->titles[$index];
            }

            $innerContent = $this->renderTsObject($view, 'content', $data);
            $relContent = $this->renderTsObject($view, 'rel', $data);
            if ($innerContent !== '') {
                $this->cElements[] = $innerContent;
                $this->rels[] = $relContent;
                $this->content_id[$index] = $contentId;
            }
        }
    }

    /**
     * Add an IRRE content record.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $view
     */
    public function addIRREContent(int &$a, Context $context, array $row, array $view): void
    {
        $pageRepository = $this->getPageRepository();
        /** @var LanguageAspect $languageAspect */
        $languageAspect = $context->getAspect('language');
        $versioningWorkspaceId = (int)$context->getPropertyFromAspect('workspace', 'id');

        if ($languageAspect->getContentId() > 0) {
            $row = $pageRepository->getRecordOverlay('tt_content', $row, $languageAspect);
        } elseif ($versioningWorkspaceId > 0) {
            $pageRepository->versionOL('tt_content', $row);
        }

        if (!is_array($row)) {
            return;
        }

        $uid = $row['_LOCALIZED_UID'] ?? $row['uid'];
        if (!empty($row['t3ver_oid'])) {
            $uid = $row['t3ver_oid'];
        }

        $data = [
            'uid' => $uid,
            'title' => !empty(trim($this->titles[$a] ?? '')) ? $this->titles[$a] : (string)($row['header'] ?? ''),
        ];

        if (empty($this->titles[$a])) {
            $this->titles[$a] = $this->renderTsObject($view, 'title', $data);
            $data['title'] = $this->titles[$a];
        }

        $this->cElements[] = $this->renderTsObject($view, 'content', $data);
        $this->rels[] = $this->renderTsObject($view, 'rel', $data);
        $this->content_id[$a] = $row['uid'];
        $a++;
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

    /**
     * @param array<string, mixed> $tsConfig
     * @param array<string, mixed> $data
     */
    private function renderTsObject(array $tsConfig, string $key, array $data = []): string
    {
        if (!isset($tsConfig[$key])) {
            return '';
        }

        $cObj = $this->cObj;
        if ($data !== []) {
            $cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
            if ($this->currentRequest !== null) {
                $cObj->setRequest($this->currentRequest);
            }
            $cObj->start($data, 'tt_content');
        }

        return (string)$cObj->cObjGetSingle((string)$tsConfig[$key], $tsConfig[$key . '.'] ?? []);
    }

    /**
     * @param array<string, mixed> $markerArray
     */
    private function applyAdditionalMarkers(string $markerListConfig, array &$markerArray): void
    {
        $markers = GeneralUtility::trimExplode(',', $markerListConfig, true);
        foreach ($markers as $marker) {
            $markerArray[strtoupper($marker)] = $this->renderTsObject(
                $this->conf['additionalMarkerConf.'] ?? [],
                $marker
            );
        }
    }

    public function setContentKey(?string $contentKey = null): void
    {
        $this->contentKey = $contentKey ?? $this->extKey;
    }

    public function getContentKey(): string
    {
        return $this->contentKey;
    }

    public function renderTemplate(): string
    {
        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);
        $markerArray = $this->additionalMarker;
        $markerArray['COLUMN_CLASSES'] = implode('', $this->classes);
        $markerArray['KEY'] = $this->getContentKey();
        $markerArray['EQUALIZE_CLASS'] = !empty($this->conf['config.']['equalize'])
            ? ' ' . $this->cObj->stdWrap((string)($this->conf['equalizeClass'] ?? ''), $this->conf['equalizeClass.'] ?? [])
            : '';

        $templateCode = $templateService->getSubpart($this->templateFile, '###' . $this->templatePart . '###')
            ?: $this->outputError('Template ' . $this->templatePart . ' is missing', false);
        $templateCode = $templateService->substituteMarkerArray($templateCode, $markerArray, '###|###', 0);

        $titleCode = $templateService->getSubpart($templateCode, '###TITLES###');
        $columnCode = $templateService->getSubpart($templateCode, '###COLUMNS###');

        $contentWrapArray = match (count($this->contentWrap)) {
            1 => [$this->contentWrap[0], $this->contentWrap[0], $this->contentWrap[0]],
            2 => [$this->contentWrap[0], $this->contentWrap[0], $this->contentWrap[1]],
            3 => $this->contentWrap,
            default => [null, null, null],
        };

        if (isset($this->conf['config.']['easyaccordionOpen']) && (int)$this->conf['config.']['easyaccordionOpen'] > $this->contentCount) {
            $this->conf['config.']['easyaccordionOpen'] = $this->contentCount;
        }

        $titles = '';
        $columns = '';

        for ($a = 0; $a < $this->contentCount; $a++) {
            $itemMarkers = [
                'ATTRIBUTE' => !empty($this->attributes[$a]) ? ' ' . $this->attributes[$a] : '',
                'EASYACCORDION_ACTIVE' => ((int)($this->conf['config.']['easyaccordionOpen'] ?? 0) === ($a + 1)) ? 'class="active"' : '',
                'CONTENT' => '',
                'CONTENT_ID' => $this->content_id[$a] ?? '',
                'ID' => $a + 1,
                'TITLE' => $this->templatePart !== 'TEMPLATE_COLUMNS' ? ($this->titles[$a] ?? '') : '',
                'REL' => htmlspecialchars((string)($this->rels[$a] ?? '')),
            ];

            if (!empty($this->classes[$a]) && isset($this->contentClass[$a]) && !preg_match('/class\=/i', $itemMarkers['ATTRIBUTE'])) {
                $itemMarkers['ATTRIBUTE'] .= $this->cObj->stdWrap(
                    (string)$this->classes[$a],
                    ['wrap' => ' class="' . $this->contentClass[$a] . '"', 'required' => 1]
                );
            }

            if (isset($this->conf['tabKey'])) {
                $itemMarkers['TAB_KEY'] = $this->renderTsObject($this->conf, 'tabKey', [
                    'key' => $this->getContentKey(),
                    'id' => $itemMarkers['ID'],
                    'content_id' => $itemMarkers['CONTENT_ID'],
                    'title' => $itemMarkers['TITLE'],
                ]);
            }

            $wrap = $a === 0
                ? $contentWrapArray[0]
                : (($a + 1) === $this->contentCount ? $contentWrapArray[2] : $contentWrapArray[1]);

            $addContent = false;
            $columnOrder = (int)($this->conf['config.']['columnOrder'] ?? 0);
            if ($this->templatePart === 'TEMPLATE_COLUMNS' && $columnOrder > 0) {
                if ($columnOrder === 1 || $columnOrder === 2) {
                    foreach ($this->cElements as $key => $element) {
                        $offset = $columnOrder === 1 ? $a : ($this->contentCount - ($a + 1));
                        if ((($key - $offset) % $this->contentCount) === 0) {
                            $itemMarkers['CONTENT'] .= $this->cObj->stdWrap($element, ['wrap' => $wrap]);
                            $addContent = true;
                        }
                    }
                }
            } else {
                $itemMarkers['CONTENT'] = $this->cObj->stdWrap($this->cElements[$a] ?? '', ['wrap' => $wrap]);
                $addContent = true;
            }

            $itemMarkers['DEFAULT_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray($this->getLabel('default_quote_title_template'), $itemMarkers, '###|###', 0));
            $itemMarkers['TAB_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray($this->getLabel('tab_quote_title_template'), $itemMarkers, '###|###', 0));
            $itemMarkers['ACCORDION_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray($this->getLabel('accordion_quote_title_template'), $itemMarkers, '###|###', 0));

            if (!empty($this->conf['additionalContentMarkers'])) {
                $this->applyAdditionalMarkers((string)$this->conf['additionalContentMarkers'], $itemMarkers);
            }

            if ($itemMarkers['CONTENT'] !== '' || ($addContent && !empty($this->confArr['showEmptyContent']))) {
                $columns .= $templateService->substituteMarkerArray($columnCode, $itemMarkers, '###|###', 0);
                $titles .= $templateService->substituteMarkerArray($titleCode, $itemMarkers, '###|###', 0);
            }
        }

        $output = $templateService->substituteSubpart($templateCode, '###TITLES###', $titles, 0);
        $output = $templateService->substituteSubpart($output, '###COLUMNS###', $columns, 0);

        if (!empty($this->conf['additionalMarkers'])) {
            $globalMarkers = [];
            $this->applyAdditionalMarkers((string)$this->conf['additionalMarkers'], $globalMarkers);
            $output = $templateService->substituteMarkerArray($output, $globalMarkers, '###|###', 0);
        }

        return $output;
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

    private function getLabel(string $key): string
    {
        return $this->languageService?->sL(self::LL_PREFIX . $key) ?? '';
    }

    private function getPageRepository(): PageRepository
    {
        return GeneralUtility::makeInstance(PageRepository::class);
    }

    private function getLogger(): LoggerInterface
    {
        return GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class);
    }
}
