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
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use JambageCom\Div2007\Compatibility\AbstractPlugin;
use JambageCom\Jfmulticontent\Hooks\MultiPageRenderer;

/**
 * Plugin 'Multiple Content' for the 'jfmulticontent' extension.
 *
 * @author     Juergen Furrer <juergen.furrer@gmail.com>
 */
class MainController extends AbstractPlugin
{
    private const PLUGIN_CTYPE = 'jfmulticontent_plugin';

    public $prefixId = 'tx_jfmulticontent_pi1';
    public $extKey = 'jfmulticontent';
    public $pi_checkCHash = true;
    public $conf = [];

    /**
     * @var array<string, mixed>
     */
    private array $lConf = [];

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

    /**
     * @var array<string, mixed>
     */
    private array $piFlexForm = [];

    private ?MultiPageRenderer $pagerenderer = null;
    private ?ServerRequestInterface $currentRequest = null;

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
        $this->content = $content;
        $this->conf = $conf;
        $this->currentRequest = $request;
        $this->pi_setPiVarDefaults();
        $this->pi_loadLL('LLL:EXT:' . $this->extKey . '/Resources/Private/Language/Pi1/locallang.xlf');

        $context = GeneralUtility::makeInstance(Context::class);
        /** @var LanguageAspect $languageAspect */
        $languageAspect = $context->getAspect('language');
        $versioningWorkspaceId = (int)$context->getPropertyFromAspect('workspace', 'id');
        $pageRepository = $this->getPageRepository();
        $this->setFlexFormData();
        $jQueryAvailable = class_exists(PageRendererHook::class);

        $extConf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get($this->extKey);
        $this->confArr = is_array($extConf) ? $extConf : [];
        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);
        $this->pagerenderer = GeneralUtility::makeInstance(MultiPageRenderer::class);
        $this->pagerenderer->setConf($this->conf);
        // Plugin or TypoScript template?
        if (($this->cObj->data['CType'] ?? '') === self::PLUGIN_CTYPE) {
            $style = (string)$this->getFlexformData('s_general', 'style');
            $this->lConf['style'] = $style;

            if ($style !== 'typoscript') {
                $this->applyFlexFormConfig($style);
                $this->conf['config.']['style'] = $style;
            }

            $titles = (string)$this->getFlexformData('s_title', 'titles');
            $attributes = (string)$this->getFlexformData('s_attribute', 'attributes');
            $options = (string)$this->getFlexformData('s_special', 'options');
            $optionsOverride = $this->getFlexformData('s_special', 'optionsOverride');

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
                        $procObj->main($this->content, $this->conf, $this);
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

        $jQueryNoConflict = !empty($this->conf['jQueryNoConflict']) ? 'jQuery.noConflict();' : '';

        if (!$this->configureStyleAssets($templateService, $jQueryAvailable, $jQueryNoConflict)) {
            return $this->outputError('NO VALID TEMPLATE SELECTED', false);
        }

        if (!empty($this->conf['cssFile'])) {
            $this->pagerenderer->addCssFile((string)$this->conf['cssFile']);
        }
        if (empty($this->conf['disableJs'])) {
            $this->pagerenderer->addResources();
        }

        return $this->pi_wrapInBaseClass($this->renderTemplate());
    }
    /**
     * Reads all style-specific FlexForm fields via compact rule definitions
     * and maps them directly into $this->conf['config.'].
     */
    private function applyFlexFormConfig(string $style): void
    {
        $isColumn = in_array($style, ['2column', '3column', '4column', '5column'], true);
        if ($isColumn) {
            $this->conf['config.']['columnOrder'] = $this->getFlexformData('s_general', 'columnOrder', true);
            for ($i = 1; $i <= 5; $i++) {
                $active = match ($i) {
                    1, 2 => true,
                    3 => in_array($style, ['3column', '4column', '5column'], true),
                    4 => in_array($style, ['4column', '5column'], true),
                    5 => $style === '5column',
                };
                $this->conf['config.']['column' . $i] = (int)$this->getFlexformData('s_general', 'column' . $i, $active);
            }
        }

        $equalize = $this->getFlexformData('s_general', 'equalize', in_array($style, ['1column', '2column', '3column', '4column', '5column'], true));
        if ((int)$equalize < 2) {
            $this->conf['config.']['equalize'] = $equalize;
        }

        // Rule types: 'bool' (< 2), 'gt0' (> 0), 'ge0' (>= 0), 'nonempty', 'str'
        $rulesByStyle = [
            'tab' => [
                'tabCollapsible' => 'bool',
                'tabOpen' => 'ge0',
                'tabRandomContent' => 'bool',
                'tabEvent' => ['click', 'mouseover'],
                'tabHeightStyle' => ['auto', 'fill', 'content'],
                'tabCookieExpires' => 'nonempty',
                'tabCookieRoot' => 'bool',
                'tabHideEffect' => 'str',
                'tabHideTransition' => 'str',
                'tabHideTransitiondir' => 'str',
                'tabHideTransitionduration' => 'gt0',
                'tabShowEffect' => 'str',
                'tabShowTransition' => 'str',
                'tabShowTransitiondir' => 'str',
                'tabShowTransitionduration' => 'gt0',
            ],
            'accordion' => [
                'accordionCollapsible' => 'bool',
                'accordionClosed' => 'bool',
                'accordionOpen' => 'gt0',
                'accordionRandomContent' => 'bool',
                'accordionEvent' => 'str',
                'accordionHeightStyle' => ['auto', 'fill', 'content'],
                'accordionAnimate' => 'bool',
                'accordionTransition' => 'str',
                'accordionTransitiondir' => 'str',
                'accordionTransitionduration' => 'gt0',
            ],
            'slider' => [
                'sliderWidth' => 'str',
                'sliderHeight' => 'str',
                'sliderResizeContents' => 'bool',
                'sliderTheme' => 'str',
                'sliderMode' => 'str',
                'sliderOpen' => 'gt0',
                'sliderRandomContent' => 'bool',
                'sliderHashTags' => 'bool',
                'sliderBuildArrows' => 'bool',
                'sliderToggleArrows' => 'bool',
                'sliderNavigation' => 'bool',
                'sliderStartStop' => 'bool',
                'sliderPanelFromHeader' => 'bool',
                'sliderToggleControls' => 'bool',
                'sliderAutoStart' => 'bool',
                'sliderPauseOnHover' => 'bool',
                'sliderAllowRapidChange' => 'bool',
                'sliderResumeOnVideoEnd' => 'bool',
                'sliderStopAtEnd' => 'bool',
                'sliderPlayRtl' => 'bool',
                'sliderTransition' => 'str',
                'sliderTransitiondir' => 'str',
                'sliderTransitionduration' => 'gt0',
                'sliderAutoplay' => 'bool',
            ],
            'slidedeck' => [
                'slidedeckHeight' => 'gt0',
                'slidedeckTransition' => 'str',
                'slidedeckTransitiondir' => 'str',
                'slidedeckTransitionduration' => 'gt0',
                'slidedeckStart' => 'gt0',
                'slidedeckActivecorner' => 'bool',
                'slidedeckIndex' => 'bool',
                'slidedeckScroll' => 'bool',
                'slidedeckKeys' => 'bool',
                'slidedeckHidespines' => 'bool',
            ],
            'easyaccordion' => [
                'easyaccordionSkin' => 'str',
                'easyaccordionOpen' => 'gt0',
                'easyaccordionWidth' => 'gt0',
                'easyaccordionSlideNum' => 'bool',
            ],
            'booklet' => [
                'bookletWidth' => 'gt0',
                'bookletHeight' => 'gt0',
                'bookletSpeed' => 'gt0',
                'bookletStartingPage' => 'gt0',
                'bookletRTL' => 'bool',
                'bookletTransition' => 'str',
                'bookletTransitiondir' => 'str',
                'bookletPagePadding' => 'nonempty',
                'bookletPageNumbers' => 'bool',
                'bookletManual' => 'bool',
                'bookletShadows' => 'bool',
                'bookletClosed' => 'bool',
                'bookletCovers' => 'bool',
                'bookletAutoCenter' => 'bool',
                'bookletHash' => 'bool',
                'bookletKeyboard' => 'bool',
                'bookletAuto' => 'bool',
                'bookletDelay' => 'bool',
                'bookletOverlays' => 'bool',
                'bookletArrows' => 'bool',
                'bookletArrowsHide' => 'bool',
                'bookletHovers' => 'bool',
            ],
        ];

        foreach ($rulesByStyle as $targetStyle => $fields) {
            $debugLog = ($style === $targetStyle);
            foreach ($fields as $field => $rule) {
                $val = $this->getFlexformData('s_general', $field, $debugLog);
                $this->lConf[$field] = $val;
                $apply = match (true) {
                    is_array($rule) => in_array($val, $rule, true),
                    $rule === 'bool' => is_numeric($val) && (int)$val < 2,
                    $rule === 'gt0' => is_numeric($val) && (int)$val > 0,
                    $rule === 'ge0' => is_numeric($val) && (int)$val >= 0,
                    $rule === 'nonempty' => (string)$val !== '',
                    default => (bool)$val,
                };
                if ($apply) {
                    $this->conf['config.'][$field] = $val;
                }
            }
        }

        $delayDuration = $this->getFlexformData('s_general', 'delayDuration', in_array($style, ['slider', 'slidedeck', 'easyaccordion'], true));
        if (is_numeric($delayDuration) && (int)$delayDuration > 0) {
            $this->conf['config.']['delayDuration'] = $delayDuration;
        }
        $autoplayCycle = $this->getFlexformData('s_general', 'autoplayCycle', $style === 'slidedeck');
        if (is_numeric($autoplayCycle) && (int)$autoplayCycle < 2) {
            $this->conf['config.']['autoplayCycle'] = $autoplayCycle;
        }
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
    /**
     * Configures template part, JS/CSS assets and options for the selected style.
     */
    private function configureStyleAssets(
        MarkerBasedTemplateService $templateService,
        bool $jQueryAvailable,
        string $jQueryNoConflict
    ): bool {
        $style = (string)($this->conf['config.']['style'] ?? '');

        if (in_array($style, ['2column', '3column', '4column', '5column'], true)) {
            $colCount = (int)$style[0];
            $this->templatePart = 'TEMPLATE_COLUMNS';
            $this->contentCount = $colCount;
            $this->classes = [];
            for ($i = 1; $i <= $colCount; $i++) {
                $this->classes[] = $this->conf['config.']['column' . $i] ?? '';
            }
            $this->contentClass = GeneralUtility::trimExplode('|*|', (string)($this->conf[$style . 'Classes'] ?? ''));
            $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($this->conf['columnWrap.']['wrap'] ?? ''));
            return true;
        }

        $this->pagerenderer->addJS($jQueryNoConflict);

        switch ($style) {
            case 'tab':
                $this->templatePart = 'TEMPLATE_TAB';
                $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($this->conf['tabWrap.']['wrap'] ?? ''));
                foreach ($this->attributes as $key => $attribute) {
                    if (preg_match('/id=[\"|\'](.*?)[\"|\']/i', $attribute, $preg)) {
                        $this->attributes[$key] = trim(str_replace($preg[0], '', $attribute));
                    }
                }

                $options = [];
                if (!empty($this->conf['config.']['tabCollapsible'])) {
                    $options['collapsible'] = 'collapsible:true';
                    if (empty($this->conf['config.']['tabOpen'])) {
                        $options['active'] = 'active:false';
                    }
                }
                if (!empty($this->conf['config.']['tabRandomContent'])) {
                    $options['active'] = 'active:Math.floor(Math.random()*' . $this->contentCount . ')';
                } elseif (is_numeric($this->conf['config.']['tabOpen'] ?? null)) {
                    $options['active'] = 'active:' . ((int)$this->conf['config.']['tabOpen'] - 1);
                }
                if (in_array($this->conf['config.']['tabEvent'] ?? '', ['click', 'mouseover'], true)) {
                    $options['event'] = "event:'{$this->conf['config.']['tabEvent']}'";
                }
                if (in_array($this->conf['config.']['tabHeightStyle'] ?? '', ['auto', 'fill', 'content'], true)) {
                    $options['heightStyle'] = "heightStyle:'{$this->conf['config.']['tabHeightStyle']}'";
                }

                if ((int)($this->conf['config.']['tabCookieExpires'] ?? 0) > 0 && (int)($this->conf['config.']['tabOpen'] ?? 0) !== -1) {
                    if (!$jQueryAvailable) {
                        $this->pagerenderer->addJsFile((string)($this->conf['jQueryCookies'] ?? ''));
                    }
                    unset($options['active']);
                    $normalizedParams = $this->currentRequest?->getAttribute('normalizedParams');
                    $cookiePath = $normalizedParams instanceof NormalizedParams
                        ? $normalizedParams->getRequestUri()
                        : ($this->currentRequest?->getRequestTarget() ?? '/');
                    if (!empty($this->lConf['tabCookieRoot']) || preg_match('/^\/index\.php/i', $cookiePath)) {
                        $cookiePath = '/';
                    }
                    $options['activate'] = "activate:function(e,ui) { jQuery.cookie('{$this->getContentKey()}', ui.newTab.index(), { expires: " . (int)$this->conf['config.']['tabCookieExpires'] . ", path:'$cookiePath' }); }";
                    $options['active'] = "active:jQuery.cookie('{$this->getContentKey()}')";
                }

                foreach (['hide' => 'tabHide', 'show' => 'tabShow'] as $prop => $prefix) {
                    $effect = (string)($this->conf['config.'][$prefix . 'Effect'] ?? '');
                    if ($effect === 'none') {
                        $options[$prop] = $prop . ':false';
                    } elseif ($effect !== '') {
                        $fx = ["effect:'{$effect}'"];
                        if (is_numeric($this->conf['config.'][$prefix . 'Transitionduration'] ?? null)) {
                            $fx[] = "duration:'{$this->conf['config.'][$prefix . 'Transitionduration']}'";
                        }
                        $trans = (string)($this->conf['config.'][$prefix . 'Transition'] ?? '');
                        if ($trans !== '') {
                            $dir = (string)($this->conf['config.'][$prefix . 'Transitiondir'] ?? '');
                            $fx[] = "easing:'" . (in_array($trans, ['swing', 'linear'], true) ? '' : "ease{$dir}") . "{$trans}'";
                        }
                        $options[$prop] = $prop . ':{' . implode(', ', $fx) . '}';
                    }
                }

                if (!empty($this->conf['config.']['tabOptionsOverride'])) {
                    $options = [(string)($this->conf['config.']['tabOptions'] ?? '')];
                } elseif (!empty($this->conf['config.']['tabOptions'])) {
                    $options['options'] = (string)$this->conf['config.']['tabOptions'];
                }

                $templateCode = trim($templateService->getSubpart($this->templateFileJS, '###TEMPLATE_TAB_JS###'))
                    ?: $this->outputError('Template TEMPLATE_TAB_JS is missing', true);
                $tabSelector = !empty($this->confArr['tabSelectByHash']) ? trim($templateService->getSubpart($templateCode, '###TAB_SELECT_BY_HASH###')) : '';
                $openExtLink = !empty($this->confArr['openExternalLink']) ? trim($templateService->getSubpart($templateCode, '###OPEN_EXTERNAL_LINK###')) : '';
                $templateCode = trim($templateService->substituteSubpart($templateCode, '###TAB_SELECT_BY_HASH###', $tabSelector, 0));
                $templateCode = trim($templateService->substituteSubpart($templateCode, '###OPEN_EXTERNAL_LINK###', $openExtLink, 0));
                $templateCode = $templateService->substituteMarkerArray($templateCode, [
                    'KEY' => $this->getContentKey(),
                    'PREG_QUOTE_KEY' => preg_quote($this->getContentKey(), '/'),
                    'OPTIONS' => implode(', ', $options),
                ], '###|###', 0);

                $this->addJQueryUiAssets($jQueryAvailable);
                $this->pagerenderer->addJS($templateCode);
                return true;

            case 'accordion':
                $this->templatePart = 'TEMPLATE_ACCORDION';
                $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($this->conf['accordionWrap.']['wrap'] ?? ''));

                $options = [];
                if (!empty($this->conf['config.']['accordionCollapsible'])) {
                    $options['collapsible'] = 'collapsible:true';
                }
                if (!empty($this->conf['config.']['accordionClosed'])) {
                    $options['active'] = 'active:false';
                    $options['collapsible'] = 'collapsible:true';
                } elseif (!empty($this->conf['config.']['accordionRandomContent'])) {
                    $options['active'] = 'active:Math.floor(Math.random()*' . $this->contentCount . ')';
                } elseif ((int)($this->conf['config.']['accordionOpen'] ?? 0) > 0) {
                    $options['active'] = 'active:' . ((int)$this->conf['config.']['accordionOpen'] - 1);
                }

                if (in_array($this->conf['config.']['accordionEvent'] ?? '', ['click', 'mouseover'], true)) {
                    $options['event'] = "event:'{$this->conf['config.']['accordionEvent']}'";
                }
                if (in_array($this->conf['config.']['accordionHeightStyle'] ?? '', ['auto', 'fill', 'content'], true)) {
                    $options['heightStyle'] = "heightStyle:'{$this->conf['config.']['accordionHeightStyle']}'";
                }

                $trans = (string)($this->conf['config.']['accordionTransition'] ?? '');
                $dir = (string)($this->conf['config.']['accordionTransitiondir'] ?? '');
                $duration = $this->conf['config.']['accordionTransitionduration'] ?? '';
                $easing = (in_array($trans, ['swing', 'linear'], true) ? '' : 'ease' . $dir . $trans);

                if (empty($this->conf['config.']['accordionAnimate'])) {
                    $options['animate'] = 'animate:false';
                } else {
                    $fx = [];
                    if (is_numeric($duration)) {
                        $fx[] = "duration:'{$duration}'";
                    }
                    if ($trans !== '') {
                        $fx[] = "easing:'{$easing}'";
                    }
                    $options['animate'] = 'animate:{' . implode(', ', $fx) . '}';
                }

                if (!empty($this->conf['config.']['accordionOptionsOverride'])) {
                    $options = [(string)($this->conf['config.']['accordionOptions'] ?? '')];
                } elseif (!empty($this->conf['config.']['accordionOptions'])) {
                    $options['options'] = (string)$this->conf['config.']['accordionOptions'];
                }

                $templateCode = trim($templateService->getSubpart($this->templateFileJS, '###TEMPLATE_ACCORDION_JS###'))
                    ?: $this->outputError('Template TEMPLATE_ACCORDION_JS is missing', true);
                $openExtLink = !empty($this->confArr['openExternalLink']) ? trim($templateService->getSubpart($templateCode, '###OPEN_EXTERNAL_LINK###')) : '';
                $tabSelector = !empty($this->confArr['tabSelectByHash']) ? trim($templateService->getSubpart($templateCode, '###TAB_SELECT_BY_HASH###')) : '';
                $templateCode = trim($templateService->substituteSubpart($templateCode, '###OPEN_EXTERNAL_LINK###', $openExtLink, 0));
                $templateCode = trim($templateService->substituteSubpart($templateCode, '###TAB_SELECT_BY_HASH###', $tabSelector, 0));
                $templateCode = $templateService->substituteMarkerArray($templateCode, [
                    'KEY' => $this->getContentKey(),
                    'CONTENT_COUNT' => $this->contentCount,
                    'EASING' => $easing,
                    'TRANS_DURATION' => is_numeric($duration) ? $duration : 1000,
                    'OPTIONS' => implode(', ', $options),
                ], '###|###', 0);

                $this->addJQueryUiAssets($jQueryAvailable);
                $this->pagerenderer->addJS(trim($templateCode));
                return true;
            case 'slider':
                $this->templatePart = 'TEMPLATE_SLIDER';
                $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($this->conf['sliderWrap.']['wrap'] ?? ''));

                $options = [];
                $trans = (string)($this->conf['config.']['sliderTransition'] ?? '');
                if ($trans !== '') {
                    $dir = (string)($this->conf['config.']['sliderTransitiondir'] ?? '');
                    $options[] = "easing: '" . (in_array($trans, ['swing', 'linear'], true) ? '' : "ease{$dir}") . "{$trans}'";
                }
                if ((int)($this->conf['config.']['sliderTransitionduration'] ?? 0) > 0) {
                    $options[] = 'animationTime: ' . (int)$this->conf['config.']['sliderTransitionduration'];
                }
                $options[] = 'autoPlay: ' . (!empty($this->conf['config.']['sliderAutoplay']) ? 'true' : 'false');

                if ((int)($this->conf['config.']['delayDuration'] ?? 0) > 0) {
                    $options[] = 'delay: ' . (int)$this->conf['config.']['delayDuration'];
                    $options[] = 'startStopped: ' . (!empty($this->conf['config.']['sliderAutoStart']) ? 'false' : 'true');
                    $options[] = 'stopAtEnd: ' . (!empty($this->conf['config.']['sliderStopAtEnd']) ? 'true' : 'false');
                } else {
                    $options[] = 'toggleArrows: ' . (!empty($this->conf['config.']['sliderToggleArrows']) ? 'true' : 'false');
                    $options[] = 'toggleControls: ' . (!empty($this->conf['config.']['sliderToggleControls']) ? 'true' : 'false');
                }

                $sliderWidth = trim((string)($this->conf['config.']['sliderWidth'] ?? ''));
                $sliderHeight = trim((string)($this->conf['config.']['sliderHeight'] ?? ''));
                if ($sliderWidth !== '' || $sliderHeight !== '') {
                    if (is_numeric($sliderWidth)) {
                        $sliderWidth .= 'px';
                    }
                    if (is_numeric($sliderHeight)) {
                        $sliderHeight .= 'px';
                    }
                    $this->pagerenderer->addCSS(
                        "#{$this->getContentKey()} {\n"
                        . ($sliderWidth !== '' ? "\twidth: {$sliderWidth};\n" : '')
                        . ($sliderHeight !== '' ? "\theight: {$sliderHeight};\n" : '')
                        . '}'
                    );
                }

                if (!empty($this->conf['config.']['sliderResizeContents'])) {
                    $options[] = 'resizeContents: true';
                }
                $this->pagerenderer->addCssFile((string)($this->conf['sliderCSS'] ?? ''));
                $this->pagerenderer->addCssFileInc((string)($this->conf['sliderCSSie7'] ?? ''), 'lte IE 7');

                if (!empty($this->conf['config.']['sliderTheme'])) {
                    $theme = (string)$this->conf['config.']['sliderTheme'];
                    $options[] = "theme: '" . static::slashJS($theme) . "'";
                    $themeFolder = rtrim((string)($this->confArr['anythingSliderThemeFolder'] ?? 'EXT:jfmulticontent/Resources/Public/anythingslider/themes/'), '/') . '/';
                    $this->pagerenderer->addCssFile($themeFolder . $theme . '/style.css');
                }
                if (!empty($this->conf['config.']['sliderMode'])) {
                    $options[] = "mode: '{$this->conf['config.']['sliderMode']}'";
                }
                foreach ([
                    'buildArrows' => 'sliderBuildArrows',
                    'allowRapidChange' => 'sliderAllowRapidChange',
                    'resumeOnVideoEnd' => 'sliderResumeOnVideoEnd',
                    'playRtl' => 'sliderPlayRtl',
                    'hashTags' => 'sliderHashTags',
                    'pauseOnHover' => 'sliderPauseOnHover',
                    'buildNavigation' => 'sliderNavigation',
                    'buildStartStop' => 'sliderStartStop',
                ] as $jsOpt => $confKey) {
                    $options[] = $jsOpt . ': ' . (!empty($this->conf['config.'][$confKey]) ? 'true' : 'false');
                }

                $options[] = "startText: '" . static::slashJS((string)$this->pi_getLL('slider_start')) . "'";
                $options[] = "stopText: '" . static::slashJS((string)$this->pi_getLL('slider_stop')) . "'";
                if ($this->pi_getLL('slider_forward')) {
                    $options[] = "forwardText: '" . static::slashJS((string)$this->pi_getLL('slider_forward')) . "'";
                }
                if ($this->pi_getLL('slider_back')) {
                    $options[] = "backText: '" . static::slashJS((string)$this->pi_getLL('slider_back')) . "'";
                }

                if (!empty($this->conf['config.']['sliderPanelFromHeader'])) {
                    $tab = [];
                    for ($a = 0; $a < $this->contentCount; $a++) {
                        $tab[] = 'if(i==' . ($a + 1) . ') return ' . GeneralUtility::quoteJSvalue($this->titles[$a] ?? '') . ';';
                    }
                    $options[] = "navigationFormatter: function(i,p){\n" . implode("\n\t\t\t", $tab) . "\n\t\t}";
                } elseif (trim((string)$this->pi_getLL('slider_panel')) !== '') {
                    $options[] = "navigationFormatter: function(i,p){ var str = '" . static::slashJS((string)$this->pi_getLL('slider_panel')) . "'; return str.replace('%i%',i); }";
                }

                if (!empty($this->conf['config.']['sliderRandomContent'])) {
                    $options[] = 'startPanel: Math.floor(Math.random()*' . ($this->contentCount + 1) . ')';
                } elseif ((int)($this->conf['config.']['sliderOpen'] ?? 0) > 1) {
                    $open = (int)$this->conf['config.']['sliderOpen'];
                    $options[] = 'startPanel: ' . ($open < $this->contentCount ? $open : $this->contentCount);
                }

                if (!empty($this->conf['config.']['sliderOptionsOverride'])) {
                    $options = [(string)($this->conf['config.']['sliderOptions'] ?? '')];
                } elseif (!empty($this->conf['config.']['sliderOptions'])) {
                    $options[] = (string)$this->conf['config.']['sliderOptions'];
                }

                $templateCode = trim($templateService->getSubpart($this->templateFileJS, '###TEMPLATE_SLIDER_JS###'))
                    ?: $this->outputError('Template TEMPLATE_SLIDER_JS is missing', true);
                $templateCode = $templateService->substituteMarkerArray($templateCode, [
                    'KEY' => $this->getContentKey(),
                    'OPTIONS' => implode(', ', $options),
                ], '###|###', 0);

                $this->addJQueryBaseAssets($jQueryAvailable, true);
                $this->pagerenderer->addJsFile((string)($this->conf['sliderJS'] ?? ''));
                if (!empty($this->conf['config.']['sliderResumeOnVideoEnd'])) {
                    $this->pagerenderer->addJsFile((string)($this->conf['sliderJSvideo'] ?? ''));
                }
                $this->pagerenderer->addJS($templateCode);
                return true;

            case 'slidedeck':
                $this->templatePart = 'TEMPLATE_SLIDEDECK';
                $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($this->conf['slidedeckWrap.']['wrap'] ?? ''));

                $options = [];
                if ((int)($this->conf['config.']['slidedeckTransitionduration'] ?? 0) > 0) {
                    $options['speed'] = 'speed: ' . (int)$this->conf['config.']['slidedeckTransitionduration'];
                }
                $trans = (string)($this->conf['config.']['slidedeckTransition'] ?? '');
                if ($trans !== '') {
                    $dir = (string)($this->conf['config.']['slidedeckTransitiondir'] ?? '');
                    $options['transition'] = "transition: '" . (in_array($trans, ['swing', 'linear'], true) ? '' : "ease{$dir}") . "{$trans}'";
                }
                if ((int)($this->conf['config.']['slidedeckStart'] ?? 0) > 0) {
                    $options['start'] = 'start: ' . (int)$this->conf['config.']['slidedeckStart'];
                }
                foreach ([
                    'activeCorner' => 'slidedeckActivecorner',
                    'index' => 'slidedeckIndex',
                    'scroll' => 'slidedeckScroll',
                    'keys' => 'slidedeckKeys',
                    'hideSpines' => 'slidedeckHidespines',
                ] as $jsOpt => $confKey) {
                    $options[$jsOpt] = $jsOpt . ': ' . (!empty($this->conf['config.'][$confKey]) ? 'true' : 'false');
                }
                if ((int)($this->conf['config.']['delayDuration'] ?? 0) > 0) {
                    $options['autoPlay'] = 'autoPlay: true';
                    $options['autoPlayInterval'] = 'autoPlayInterval: ' . (int)$this->conf['config.']['delayDuration'];
                    $options['cycle'] = 'cycle: ' . (!empty($this->conf['config.']['autoplayCycle']) ? 'true' : 'false');
                }

                if (!empty($this->conf['config.']['slidedeckOptionsOverride'])) {
                    $options = [(string)($this->conf['config.']['slidedeckOptions'] ?? '')];
                } elseif (!empty($this->conf['config.']['slidedeckOptions'])) {
                    $options['options'] = (string)$this->conf['config.']['slidedeckOptions'];
                }

                $templateCode = trim($templateService->getSubpart($this->templateFileJS, '###TEMPLATE_SLIDEDECK_JS###'))
                    ?: $this->outputError('Template TEMPLATE_SLIDEDECK_JS is missing', true);
                $height = (int)($this->conf['config.']['slidedeckHeight'] ?? 0);
                $templateCode = $templateService->substituteMarkerArray($templateCode, [
                    'KEY' => $this->getContentKey(),
                    'HEIGHT' => $height > 0 ? $height : 300,
                    'OPTIONS' => implode(', ', $options),
                ], '###|###', 0);

                $this->addJQueryBaseAssets($jQueryAvailable, true);
                $this->pagerenderer->addJsFile((string)($this->conf['slidedeckJS'] ?? ''));
                $this->pagerenderer->addCssFile((string)($this->conf['slidedeckCSS'] ?? ''));
                if (!empty($this->conf['config.']['slidedeckScroll'])) {
                    $this->pagerenderer->addJsFile((string)($this->conf['jQueryMouseWheel'] ?? ''));
                }
                $this->pagerenderer->addJS(trim($templateCode));
                return true;

            case 'easyaccordion':
                $this->templatePart = 'TEMPLATE_EASYACCORDION';
                $skin = (string)($this->conf['config.']['easyaccordionSkin'] ?? '');
                $this->additionalMarker['SKIN'] = $skin;
                $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($this->conf['easyaccordionWrap.']['wrap'] ?? ''));

                $options = [];
                if ((int)($this->conf['config.']['delayDuration'] ?? 0) > 0) {
                    $options['autoStart'] = 'autoStart: true';
                    $options['slideInterval'] = 'slideInterval: ' . (int)$this->conf['config.']['delayDuration'];
                }
                $options['slideNum'] = 'slideNum: ' . (!empty($this->conf['config.']['easyaccordionSlideNum']) ? 'true' : 'false');

                if (!empty($this->conf['config.']['easyaccordionOptionsOverride'])) {
                    $options = [(string)($this->conf['config.']['easyaccordionOptions'] ?? '')];
                } elseif (!empty($this->conf['config.']['easyaccordionOptions'])) {
                    $options['options'] = (string)$this->conf['config.']['easyaccordionOptions'];
                }

                $templateCode = trim($templateService->getSubpart($this->templateFileJS, '###TEMPLATE_EASYACCORDION_JS###'))
                    ?: $this->outputError('Template TEMPLATE_EASYACCORDION_JS is missing', true);
                $width = (int)($this->conf['config.']['easyaccordionWidth'] ?? 0);
                $templateCode = $templateService->substituteMarkerArray($templateCode, [
                    'KEY' => $this->getContentKey(),
                    'WIDTH' => $width > 0 ? $width : 600,
                    'OPTIONS' => implode(', ', $options),
                ], '###|###', 0);

                if (!$jQueryAvailable) {
                    $this->pagerenderer->addJsFile((string)($this->conf['jQueryLibrary'] ?? ''), true);
                }
                $this->pagerenderer->addJsFile((string)($this->conf['easyaccordionJS'] ?? ''));
                $this->pagerenderer->addCssFile((string)($this->conf['easyaccordionCSS'] ?? ''));
                $skinFolder = rtrim((string)($this->confArr['easyAccordionSkinFolder'] ?? 'EXT:jfmulticontent/Resources/Public/easyaccordion/skins/'), '/') . '/';
                $this->pagerenderer->addCssFile($skinFolder . $skin . '/style.css');
                $this->pagerenderer->addJS(trim($templateCode));
                return true;

            case 'booklet':
                $this->templatePart = 'TEMPLATE_BOOKLET';
                $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($this->conf['bookletWrap.']['wrap'] ?? ''));

                $options = [];
                foreach ([
                    'width' => 'bookletWidth',
                    'height' => 'bookletHeight',
                    'speed' => 'bookletSpeed',
                    'startingPage' => 'bookletStartingPage',
                    'pagePadding' => 'bookletPagePadding',
                ] as $jsOpt => $confKey) {
                    if (is_numeric($this->conf['config.'][$confKey] ?? null)) {
                        $options[$jsOpt] = $jsOpt . ': ' . $this->conf['config.'][$confKey];
                    }
                }
                if (!empty($this->conf['config.']['bookletRTL'])) {
                    $options['direction'] = "direction: 'RTL'";
                }
                $trans = (string)($this->conf['config.']['bookletTransition'] ?? '');
                if ($trans !== '') {
                    $dir = (string)($this->conf['config.']['bookletTransitiondir'] ?? '');
                    $options['transition'] = "easing: '" . (in_array($trans, ['swing', 'linear'], true) ? '' : "ease{$dir}") . "{$trans}'";
                }
                foreach ([
                    'pageNumbers' => 'bookletPageNumbers',
                    'manual' => 'bookletManual',
                    'shadows' => 'bookletShadows',
                    'closed' => 'bookletClosed',
                    'covers' => 'bookletCovers',
                    'autoCenter' => 'bookletAutoCenter',
                    'hash' => 'bookletHash',
                    'keyboard' => 'bookletKeyboard',
                    'overlays' => 'bookletOverlays',
                    'arrows' => 'bookletArrows',
                    'arrowsHide' => 'bookletArrowsHide',
                    'hovers' => 'bookletHovers',
                ] as $jsOpt => $confKey) {
                    $options[$jsOpt] = $jsOpt . ': ' . (!empty($this->conf['config.'][$confKey]) ? 'true' : 'false');
                }

                if (!empty($this->conf['config.']['bookletOptionsOverride'])) {
                    $options = [(string)($this->conf['config.']['bookletOptions'] ?? '')];
                } elseif (!empty($this->conf['config.']['bookletOptions'])) {
                    $options['options'] = (string)$this->conf['config.']['bookletOptions'];
                }

                $templateCode = trim($templateService->getSubpart($this->templateFileJS, '###TEMPLATE_BOOKLET_JS###'))
                    ?: $this->outputError('Template TEMPLATE_BOOKLET_JS is missing', true);
                $templateCode = $templateService->substituteMarkerArray($templateCode, [
                    'KEY' => $this->getContentKey(),
                    'OPTIONS' => implode(",\n\t\t", $options),
                ], '###|###', 0);

                $this->addJQueryBaseAssets($jQueryAvailable, true);
                $this->pagerenderer->addJsFile((string)($this->conf['bookletJS'] ?? ''));
                $this->pagerenderer->addCssFile((string)($this->conf['bookletCSS'] ?? ''));
                $this->pagerenderer->addJS(trim($templateCode));
                return true;
        }

        return false;
    }
    private function addJQueryBaseAssets(bool $jQueryAvailable, bool $includeEasing = false): void
    {
        if (!$jQueryAvailable) {
            $this->pagerenderer->addJsFile((string)($this->conf['jQueryLibrary'] ?? ''), true);
        }
        if ($includeEasing) {
            $this->pagerenderer->addJsFile((string)($this->conf['jQueryEasing'] ?? ''));
        }
    }

    private function addJQueryUiAssets(bool $jQueryAvailable): void
    {
        $this->addJQueryBaseAssets($jQueryAvailable, true);
        $this->pagerenderer->addJsFile((string)($this->conf['jQueryUI'] ?? ''));
        $this->pagerenderer->addCssFile((string)($this->conf['jQueryUIstyle'] ?? ''));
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

            $itemMarkers['DEFAULT_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray((string)$this->pi_getLL('default_quote_title_template'), $itemMarkers, '###|###', 0));
            $itemMarkers['TAB_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray((string)$this->pi_getLL('tab_quote_title_template'), $itemMarkers, '###|###', 0));
            $itemMarkers['ACCORDION_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray((string)$this->pi_getLL('accordion_quote_title_template'), $itemMarkers, '###|###', 0));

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

    protected function setFlexFormData(): void
    {
        if (empty($this->piFlexForm)) {
            $this->pi_initPIflexForm();
            $flexForm = $this->cObj->data['pi_flexform'] ?? [];
            $this->piFlexForm = is_array($flexForm) ? $flexForm : [];
        }
    }

    protected function getFlexformData(string $sheet = '', string $name = '', bool $devlog = true): mixed
    {
        if (!isset($this->piFlexForm['data'][$sheet]['lDEF'][$name])) {
            if ($devlog) {
                $this->getLogger()->debug('Flexform data [' . $sheet . '][' . $name . '] not defined');
            }
            return '';
        }

        if (isset($this->piFlexForm['data'][$sheet]['lDEF'][$name]['vDEF'])) {
            return $this->pi_getFFvalue($this->piFlexForm, $name, $sheet);
        }

        return $this->piFlexForm['data'][$sheet]['lDEF'][$name];
    }

    public static function slashJS(string $string): string
    {
        return str_replace('\'', '\\\'', $string);
    }

    protected function getPageRepository(): PageRepository
    {
        return GeneralUtility::makeInstance(PageRepository::class);
    }

    protected function getLogger(): LoggerInterface
    {
        return GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class);
    }
}
