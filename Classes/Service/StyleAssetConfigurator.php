<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\Service;

use JambageCom\Jfmulticontent\Hooks\MultiPageRenderer;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class StyleAssetConfigurator
{
    private const LL_PREFIX = 'LLL:EXT:jfmulticontent/Resources/Private/Language/Pi1/locallang.xlf:';

    public string $templatePart = '';
    public int $contentCount = 0;

    /**
     * @var list<mixed>
     */
    public array $classes = [];

    /**
     * @var list<string>
     */
    public array $contentClass = [];

    /**
     * @var list<string>
     */
    public array $contentWrap = [];

    /**
     * @var array<string, mixed>
     */
    public array $additionalMarker = [];

    /**
     * @var array<int, string>
     */
    public array $attributes = [];

    public string $errorMessage = '';

    /**
     * Configures template part, wraps, classes and JS/CSS assets for the chosen style.
     *
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $confArr
     * @param array<string, mixed> $lConf
     * @param array<int, string> $titles
     * @param array<int, string> $attributes
     */
    public function configure(
        array $conf,
        array $confArr,
        array $lConf,
        MultiPageRenderer $pageRenderer,
        string $templateFileJS,
        string $contentKey,
        int $contentCount,
        array $titles,
        array $attributes,
        bool $jQueryAvailable,
        ?ServerRequestInterface $request,
        ?LanguageService $languageService
    ): bool {
        $this->contentCount = $contentCount;
        $this->attributes = $attributes;
        $this->errorMessage = '';
        $style = (string)($conf['config.']['style'] ?? '');

        if (in_array($style, ['2column', '3column', '4column', '5column'], true)) {
            $colCount = (int)$style[0];
            $this->templatePart = 'TEMPLATE_COLUMNS';
            $this->contentCount = $colCount;
            $this->classes = [];
            for ($i = 1; $i <= $colCount; $i++) {
                $this->classes[] = $conf['config.']['column' . $i] ?? '';
            }
            $this->contentClass = GeneralUtility::trimExplode('|*|', (string)($conf[$style . 'Classes'] ?? ''));
            $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($conf['columnWrap.']['wrap'] ?? ''));
            return true;
        }

        if (!empty($conf['jQueryNoConflict'])) {
            $pageRenderer->addJS('jQuery.noConflict();');
        }

        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);

        return match ($style) {
            'tab' => $this->configureTab($conf, $confArr, $lConf, $pageRenderer, $templateService, $templateFileJS, $contentKey, $jQueryAvailable, $request),
            'accordion' => $this->configureAccordion($conf, $confArr, $pageRenderer, $templateService, $templateFileJS, $contentKey, $jQueryAvailable),
            'slider' => $this->configureSlider($conf, $confArr, $pageRenderer, $templateService, $templateFileJS, $contentKey, $titles, $jQueryAvailable, $languageService),
            'slidedeck' => $this->configureSlidedeck($conf, $pageRenderer, $templateService, $templateFileJS, $contentKey, $jQueryAvailable),
            'easyaccordion' => $this->configureEasyAccordion($conf, $confArr, $pageRenderer, $templateService, $templateFileJS, $contentKey, $jQueryAvailable),
            'booklet' => $this->configureBooklet($conf, $pageRenderer, $templateService, $templateFileJS, $contentKey, $jQueryAvailable),
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $confArr
     * @param array<string, mixed> $lConf
     */
    private function configureTab(
        array $conf,
        array $confArr,
        array $lConf,
        MultiPageRenderer $pageRenderer,
        MarkerBasedTemplateService $templateService,
        string $templateFileJS,
        string $contentKey,
        bool $jQueryAvailable,
        ?ServerRequestInterface $request
    ): bool {
        $this->templatePart = 'TEMPLATE_TAB';
        $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($conf['tabWrap.']['wrap'] ?? ''));

        foreach ($this->attributes as $key => $attribute) {
            if (preg_match('/id=[\"|\'](.*?)[\"|\']/i', $attribute, $preg)) {
                $this->attributes[$key] = trim(str_replace($preg[0], '', $attribute));
            }
        }

        $options = [];
        if (!empty($conf['config.']['tabCollapsible'])) {
            $options['collapsible'] = 'collapsible:true';
            if (empty($conf['config.']['tabOpen'])) {
                $options['active'] = 'active:false';
            }
        }
        if (!empty($conf['config.']['tabRandomContent'])) {
            $options['active'] = 'active:Math.floor(Math.random()*' . $this->contentCount . ')';
        } elseif (is_numeric($conf['config.']['tabOpen'] ?? null)) {
            $options['active'] = 'active:' . ((int)$conf['config.']['tabOpen'] - 1);
        }
        if (in_array($conf['config.']['tabEvent'] ?? '', ['click', 'mouseover'], true)) {
            $options['event'] = "event:'{$conf['config.']['tabEvent']}'";
        }
        if (in_array($conf['config.']['tabHeightStyle'] ?? '', ['auto', 'fill', 'content'], true)) {
            $options['heightStyle'] = "heightStyle:'{$conf['config.']['tabHeightStyle']}'";
        }

        if ((int)($conf['config.']['tabCookieExpires'] ?? 0) > 0 && (int)($conf['config.']['tabOpen'] ?? 0) !== -1) {
            if (!$jQueryAvailable) {
                $pageRenderer->addJsFile((string)($conf['jQueryCookies'] ?? ''));
            }
            unset($options['active']);
            $normalizedParams = $request?->getAttribute('normalizedParams');
            $cookiePath = $normalizedParams instanceof NormalizedParams
                ? $normalizedParams->getRequestUri()
                : ($request?->getRequestTarget() ?? '/');
            if (!empty($lConf['tabCookieRoot']) || preg_match('/^\/index\.php/i', $cookiePath)) {
                $cookiePath = '/';
            }
            $options['activate'] = "activate:function(e,ui) { jQuery.cookie('{$contentKey}', ui.newTab.index(), { expires: " . (int)$conf['config.']['tabCookieExpires'] . ", path:'$cookiePath' }); }";
            $options['active'] = "active:jQuery.cookie('{$contentKey}')";
        }

        foreach (['hide' => 'tabHide', 'show' => 'tabShow'] as $prop => $prefix) {
            $effect = (string)($conf['config.'][$prefix . 'Effect'] ?? '');
            if ($effect === 'none') {
                $options[$prop] = $prop . ':false';
            } elseif ($effect !== '') {
                $fx = ["effect:'{$effect}'"];
                if (is_numeric($conf['config.'][$prefix . 'Transitionduration'] ?? null)) {
                    $fx[] = "duration:'{$conf['config.'][$prefix . 'Transitionduration']}'";
                }
                $trans = (string)($conf['config.'][$prefix . 'Transition'] ?? '');
                if ($trans !== '') {
                    $dir = (string)($conf['config.'][$prefix . 'Transitiondir'] ?? '');
                    $fx[] = "easing:'" . (in_array($trans, ['swing', 'linear'], true) ? '' : "ease{$dir}") . "{$trans}'";
                }
                $options[$prop] = $prop . ':{' . implode(', ', $fx) . '}';
            }
        }

        if (!empty($conf['config.']['tabOptionsOverride'])) {
            $options = [(string)($conf['config.']['tabOptions'] ?? '')];
        } elseif (!empty($conf['config.']['tabOptions'])) {
            $options['options'] = (string)$conf['config.']['tabOptions'];
        }

        $templateCode = trim($templateService->getSubpart($templateFileJS, '###TEMPLATE_TAB_JS###'));
        if ($templateCode === '') {
            $this->errorMessage = 'Template TEMPLATE_TAB_JS is missing';
            return false;
        }

        $tabSelector = !empty($confArr['tabSelectByHash']) ? trim($templateService->getSubpart($templateCode, '###TAB_SELECT_BY_HASH###')) : '';
        $openExtLink = !empty($confArr['openExternalLink']) ? trim($templateService->getSubpart($templateCode, '###OPEN_EXTERNAL_LINK###')) : '';
        $templateCode = trim($templateService->substituteSubpart($templateCode, '###TAB_SELECT_BY_HASH###', $tabSelector, 0));
        $templateCode = trim($templateService->substituteSubpart($templateCode, '###OPEN_EXTERNAL_LINK###', $openExtLink, 0));
        $templateCode = $templateService->substituteMarkerArray($templateCode, [
            'KEY' => $contentKey,
            'PREG_QUOTE_KEY' => preg_quote($contentKey, '/'),
            'OPTIONS' => implode(', ', $options),
        ], '###|###', 0);

        $this->addJQueryUiAssets($conf, $pageRenderer, $jQueryAvailable);
        $pageRenderer->addJS($templateCode);

        return true;
    }
    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $confArr
     */
    private function configureAccordion(
        array $conf,
        array $confArr,
        MultiPageRenderer $pageRenderer,
        MarkerBasedTemplateService $templateService,
        string $templateFileJS,
        string $contentKey,
        bool $jQueryAvailable
    ): bool {
        $this->templatePart = 'TEMPLATE_ACCORDION';
        $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($conf['accordionWrap.']['wrap'] ?? ''));

        $options = [];
        if (!empty($conf['config.']['accordionCollapsible'])) {
            $options['collapsible'] = 'collapsible:true';
        }
        if (!empty($conf['config.']['accordionClosed'])) {
            $options['active'] = 'active:false';
            $options['collapsible'] = 'collapsible:true';
        } elseif (!empty($conf['config.']['accordionRandomContent'])) {
            $options['active'] = 'active:Math.floor(Math.random()*' . $this->contentCount . ')';
        } elseif ((int)($conf['config.']['accordionOpen'] ?? 0) > 0) {
            $options['active'] = 'active:' . ((int)$conf['config.']['accordionOpen'] - 1);
        }

        if (in_array($conf['config.']['accordionEvent'] ?? '', ['click', 'mouseover'], true)) {
            $options['event'] = "event:'{$conf['config.']['accordionEvent']}'";
        }
        if (in_array($conf['config.']['accordionHeightStyle'] ?? '', ['auto', 'fill', 'content'], true)) {
            $options['heightStyle'] = "heightStyle:'{$conf['config.']['accordionHeightStyle']}'";
        }

        $trans = (string)($conf['config.']['accordionTransition'] ?? '');
        $dir = (string)($conf['config.']['accordionTransitiondir'] ?? '');
        $duration = $conf['config.']['accordionTransitionduration'] ?? '';
        $easing = (in_array($trans, ['swing', 'linear'], true) ? '' : 'ease' . $dir . $trans);

        if (empty($conf['config.']['accordionAnimate'])) {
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

        if (!empty($conf['config.']['accordionOptionsOverride'])) {
            $options = [(string)($conf['config.']['accordionOptions'] ?? '')];
        } elseif (!empty($conf['config.']['accordionOptions'])) {
            $options['options'] = (string)$conf['config.']['accordionOptions'];
        }

        $templateCode = trim($templateService->getSubpart($templateFileJS, '###TEMPLATE_ACCORDION_JS###'));
        if ($templateCode === '') {
            $this->errorMessage = 'Template TEMPLATE_ACCORDION_JS is missing';
            return false;
        }

        $openExtLink = !empty($confArr['openExternalLink']) ? trim($templateService->getSubpart($templateCode, '###OPEN_EXTERNAL_LINK###')) : '';
        $tabSelector = !empty($confArr['tabSelectByHash']) ? trim($templateService->getSubpart($templateCode, '###TAB_SELECT_BY_HASH###')) : '';
        $templateCode = trim($templateService->substituteSubpart($templateCode, '###OPEN_EXTERNAL_LINK###', $openExtLink, 0));
        $templateCode = trim($templateService->substituteSubpart($templateCode, '###TAB_SELECT_BY_HASH###', $tabSelector, 0));
        $templateCode = $templateService->substituteMarkerArray($templateCode, [
            'KEY' => $contentKey,
            'CONTENT_COUNT' => $this->contentCount,
            'EASING' => $easing,
            'TRANS_DURATION' => is_numeric($duration) ? $duration : 1000,
            'OPTIONS' => implode(', ', $options),
        ], '###|###', 0);

        $this->addJQueryUiAssets($conf, $pageRenderer, $jQueryAvailable);
        $pageRenderer->addJS(trim($templateCode));

        return true;
    }
    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $confArr
     * @param array<int, string> $titles
     */
    private function configureSlider(
        array $conf,
        array $confArr,
        MultiPageRenderer $pageRenderer,
        MarkerBasedTemplateService $templateService,
        string $templateFileJS,
        string $contentKey,
        array $titles,
        bool $jQueryAvailable,
        ?LanguageService $languageService
    ): bool {
        $this->templatePart = 'TEMPLATE_SLIDER';
        $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($conf['sliderWrap.']['wrap'] ?? ''));

        $options = [];
        $trans = (string)($conf['config.']['sliderTransition'] ?? '');
        if ($trans !== '') {
            $dir = (string)($conf['config.']['sliderTransitiondir'] ?? '');
            $options[] = "easing: '" . (in_array($trans, ['swing', 'linear'], true) ? '' : "ease{$dir}") . "{$trans}'";
        }
        if ((int)($conf['config.']['sliderTransitionduration'] ?? 0) > 0) {
            $options[] = 'animationTime: ' . (int)$conf['config.']['sliderTransitionduration'];
        }
        $options[] = 'autoPlay: ' . (!empty($conf['config.']['sliderAutoplay']) ? 'true' : 'false');

        if ((int)($conf['config.']['delayDuration'] ?? 0) > 0) {
            $options[] = 'delay: ' . (int)$conf['config.']['delayDuration'];
            $options[] = 'startStopped: ' . (!empty($conf['config.']['sliderAutoStart']) ? 'false' : 'true');
            $options[] = 'stopAtEnd: ' . (!empty($conf['config.']['sliderStopAtEnd']) ? 'true' : 'false');
        } else {
            $options[] = 'toggleArrows: ' . (!empty($conf['config.']['sliderToggleArrows']) ? 'true' : 'false');
            $options[] = 'toggleControls: ' . (!empty($conf['config.']['sliderToggleControls']) ? 'true' : 'false');
        }

        $sliderWidth = trim((string)($conf['config.']['sliderWidth'] ?? ''));
        $sliderHeight = trim((string)($conf['config.']['sliderHeight'] ?? ''));
        if ($sliderWidth !== '' || $sliderHeight !== '') {
            if (is_numeric($sliderWidth)) {
                $sliderWidth .= 'px';
            }
            if (is_numeric($sliderHeight)) {
                $sliderHeight .= 'px';
            }
            $pageRenderer->addCSS(
                "#{$contentKey} {\n"
                . ($sliderWidth !== '' ? "\twidth: {$sliderWidth};\n" : '')
                . ($sliderHeight !== '' ? "\theight: {$sliderHeight};\n" : '')
                . '}'
            );
        }

        if (!empty($conf['config.']['sliderResizeContents'])) {
            $options[] = 'resizeContents: true';
        }
        $pageRenderer->addCssFile((string)($conf['sliderCSS'] ?? ''));
        $pageRenderer->addCssFileInc((string)($conf['sliderCSSie7'] ?? ''), 'lte IE 7');

        if (!empty($conf['config.']['sliderTheme'])) {
            $theme = (string)$conf['config.']['sliderTheme'];
            $options[] = "theme: '" . self::slashJS($theme) . "'";
            $themeFolder = rtrim((string)($confArr['anythingSliderThemeFolder'] ?? 'EXT:jfmulticontent/Resources/Public/anythingslider/themes/'), '/') . '/';
            $pageRenderer->addCssFile($themeFolder . $theme . '/style.css');
        }
        if (!empty($conf['config.']['sliderMode'])) {
            $options[] = "mode: '{$conf['config.']['sliderMode']}'";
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
            $options[] = $jsOpt . ': ' . (!empty($conf['config.'][$confKey]) ? 'true' : 'false');
        }

        $options[] = "startText: '" . self::slashJS($this->getLabel($languageService, 'slider_start')) . "'";
        $options[] = "stopText: '" . self::slashJS($this->getLabel($languageService, 'slider_stop')) . "'";
        $forward = $this->getLabel($languageService, 'slider_forward');
        if ($forward !== '') {
            $options[] = "forwardText: '" . self::slashJS($forward) . "'";
        }
        $back = $this->getLabel($languageService, 'slider_back');
        if ($back !== '') {
            $options[] = "backText: '" . self::slashJS($back) . "'";
        }

        if (!empty($conf['config.']['sliderPanelFromHeader'])) {
            $tab = [];
            for ($a = 0; $a < $this->contentCount; $a++) {
                $tab[] = 'if(i==' . ($a + 1) . ') return ' . GeneralUtility::quoteJSvalue($titles[$a] ?? '') . ';';
            }
            $options[] = "navigationFormatter: function(i,p){\n" . implode("\n\t\t\t", $tab) . "\n\t\t}";
        } elseif (trim($this->getLabel($languageService, 'slider_panel')) !== '') {
            $options[] = "navigationFormatter: function(i,p){ var str = '" . self::slashJS($this->getLabel($languageService, 'slider_panel')) . "'; return str.replace('%i%',i); }";
        }

        if (!empty($conf['config.']['sliderRandomContent'])) {
            $options[] = 'startPanel: Math.floor(Math.random()*' . ($this->contentCount + 1) . ')';
        } elseif ((int)($conf['config.']['sliderOpen'] ?? 0) > 1) {
            $open = (int)$conf['config.']['sliderOpen'];
            $options[] = 'startPanel: ' . ($open < $this->contentCount ? $open : $this->contentCount);
        }

        if (!empty($conf['config.']['sliderOptionsOverride'])) {
            $options = [(string)($conf['config.']['sliderOptions'] ?? '')];
        } elseif (!empty($conf['config.']['sliderOptions'])) {
            $options[] = (string)$conf['config.']['sliderOptions'];
        }

        $templateCode = trim($templateService->getSubpart($templateFileJS, '###TEMPLATE_SLIDER_JS###'));
        if ($templateCode === '') {
            $this->errorMessage = 'Template TEMPLATE_SLIDER_JS is missing';
            return false;
        }

        $templateCode = $templateService->substituteMarkerArray($templateCode, [
            'KEY' => $contentKey,
            'OPTIONS' => implode(', ', $options),
        ], '###|###', 0);

        $this->addJQueryBaseAssets($conf, $pageRenderer, $jQueryAvailable, true);
        $pageRenderer->addJsFile((string)($conf['sliderJS'] ?? ''));
        if (!empty($conf['config.']['sliderResumeOnVideoEnd'])) {
            $pageRenderer->addJsFile((string)($conf['sliderJSvideo'] ?? ''));
        }
        $pageRenderer->addJS($templateCode);

        return true;
    }

    /**
     * @param array<string, mixed> $conf
     */
    private function configureSlidedeck(
        array $conf,
        MultiPageRenderer $pageRenderer,
        MarkerBasedTemplateService $templateService,
        string $templateFileJS,
        string $contentKey,
        bool $jQueryAvailable
    ): bool {
        $this->templatePart = 'TEMPLATE_SLIDEDECK';
        $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($conf['slidedeckWrap.']['wrap'] ?? ''));

        $options = [];
        if ((int)($conf['config.']['slidedeckTransitionduration'] ?? 0) > 0) {
            $options['speed'] = 'speed: ' . (int)$conf['config.']['slidedeckTransitionduration'];
        }
        $trans = (string)($conf['config.']['slidedeckTransition'] ?? '');
        if ($trans !== '') {
            $dir = (string)($conf['config.']['slidedeckTransitiondir'] ?? '');
            $options['transition'] = "transition: '" . (in_array($trans, ['swing', 'linear'], true) ? '' : "ease{$dir}") . "{$trans}'";
        }
        if ((int)($conf['config.']['slidedeckStart'] ?? 0) > 0) {
            $options['start'] = 'start: ' . (int)$conf['config.']['slidedeckStart'];
        }
        foreach ([
            'activeCorner' => 'slidedeckActivecorner',
            'index' => 'slidedeckIndex',
            'scroll' => 'slidedeckScroll',
            'keys' => 'slidedeckKeys',
            'hideSpines' => 'slidedeckHidespines',
        ] as $jsOpt => $confKey) {
            $options[$jsOpt] = $jsOpt . ': ' . (!empty($conf['config.'][$confKey]) ? 'true' : 'false');
        }
        if ((int)($conf['config.']['delayDuration'] ?? 0) > 0) {
            $options['autoPlay'] = 'autoPlay: true';
            $options['autoPlayInterval'] = 'autoPlayInterval: ' . (int)$conf['config.']['delayDuration'];
            $options['cycle'] = 'cycle: ' . (!empty($conf['config.']['autoplayCycle']) ? 'true' : 'false');
        }

        if (!empty($conf['config.']['slidedeckOptionsOverride'])) {
            $options = [(string)($conf['config.']['slidedeckOptions'] ?? '')];
        } elseif (!empty($conf['config.']['slidedeckOptions'])) {
            $options['options'] = (string)$conf['config.']['slidedeckOptions'];
        }

        $templateCode = trim($templateService->getSubpart($templateFileJS, '###TEMPLATE_SLIDEDECK_JS###'));
        if ($templateCode === '') {
            $this->errorMessage = 'Template TEMPLATE_SLIDEDECK_JS is missing';
            return false;
        }

        $height = (int)($conf['config.']['slidedeckHeight'] ?? 0);
        $templateCode = $templateService->substituteMarkerArray($templateCode, [
            'KEY' => $contentKey,
            'HEIGHT' => $height > 0 ? $height : 300,
            'OPTIONS' => implode(', ', $options),
        ], '###|###', 0);

        $this->addJQueryBaseAssets($conf, $pageRenderer, $jQueryAvailable, true);
        $pageRenderer->addJsFile((string)($conf['slidedeckJS'] ?? ''));
        $pageRenderer->addCssFile((string)($conf['slidedeckCSS'] ?? ''));
        if (!empty($conf['config.']['slidedeckScroll'])) {
            $pageRenderer->addJsFile((string)($conf['jQueryMouseWheel'] ?? ''));
        }
        $pageRenderer->addJS(trim($templateCode));

        return true;
    }

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $confArr
     */
    private function configureEasyAccordion(
        array $conf,
        array $confArr,
        MultiPageRenderer $pageRenderer,
        MarkerBasedTemplateService $templateService,
        string $templateFileJS,
        string $contentKey,
        bool $jQueryAvailable
    ): bool {
        $this->templatePart = 'TEMPLATE_EASYACCORDION';
        $skin = (string)($conf['config.']['easyaccordionSkin'] ?? '');
        $this->additionalMarker['SKIN'] = $skin;
        $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($conf['easyaccordionWrap.']['wrap'] ?? ''));

        $options = [];
        if ((int)($conf['config.']['delayDuration'] ?? 0) > 0) {
            $options['autoStart'] = 'autoStart: true';
            $options['slideInterval'] = 'slideInterval: ' . (int)$conf['config.']['delayDuration'];
        }
        $options['slideNum'] = 'slideNum: ' . (!empty($conf['config.']['easyaccordionSlideNum']) ? 'true' : 'false');

        if (!empty($conf['config.']['easyaccordionOptionsOverride'])) {
            $options = [(string)($conf['config.']['easyaccordionOptions'] ?? '')];
        } elseif (!empty($conf['config.']['easyaccordionOptions'])) {
            $options['options'] = (string)$conf['config.']['easyaccordionOptions'];
        }

        $templateCode = trim($templateService->getSubpart($templateFileJS, '###TEMPLATE_EASYACCORDION_JS###'));
        if ($templateCode === '') {
            $this->errorMessage = 'Template TEMPLATE_EASYACCORDION_JS is missing';
            return false;
        }

        $width = (int)($conf['config.']['easyaccordionWidth'] ?? 0);
        $templateCode = $templateService->substituteMarkerArray($templateCode, [
            'KEY' => $contentKey,
            'WIDTH' => $width > 0 ? $width : 600,
            'OPTIONS' => implode(', ', $options),
        ], '###|###', 0);

        if (!$jQueryAvailable) {
            $pageRenderer->addJsFile((string)($conf['jQueryLibrary'] ?? ''), true);
        }
        $pageRenderer->addJsFile((string)($conf['easyaccordionJS'] ?? ''));
        $pageRenderer->addCssFile((string)($conf['easyaccordionCSS'] ?? ''));
        $skinFolder = rtrim((string)($confArr['easyAccordionSkinFolder'] ?? 'EXT:jfmulticontent/Resources/Public/easyaccordion/skins/'), '/') . '/';
        $pageRenderer->addCssFile($skinFolder . $skin . '/style.css');
        $pageRenderer->addJS(trim($templateCode));

        return true;
    }
    /**
     * @param array<string, mixed> $conf
     */
    private function configureBooklet(
        array $conf,
        MultiPageRenderer $pageRenderer,
        MarkerBasedTemplateService $templateService,
        string $templateFileJS,
        string $contentKey,
        bool $jQueryAvailable
    ): bool {
        $this->templatePart = 'TEMPLATE_BOOKLET';
        $this->contentWrap = GeneralUtility::trimExplode('|*|', (string)($conf['bookletWrap.']['wrap'] ?? ''));

        $options = [];
        foreach ([
            'width' => 'bookletWidth',
            'height' => 'bookletHeight',
            'speed' => 'bookletSpeed',
            'startingPage' => 'bookletStartingPage',
            'pagePadding' => 'bookletPagePadding',
        ] as $jsOpt => $confKey) {
            if (is_numeric($conf['config.'][$confKey] ?? null)) {
                $options[$jsOpt] = $jsOpt . ': ' . $conf['config.'][$confKey];
            }
        }
        if (!empty($conf['config.']['bookletRTL'])) {
            $options['direction'] = "direction: 'RTL'";
        }
        $trans = (string)($conf['config.']['bookletTransition'] ?? '');
        if ($trans !== '') {
            $dir = (string)($conf['config.']['bookletTransitiondir'] ?? '');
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
            $options[$jsOpt] = $jsOpt . ': ' . (!empty($conf['config.'][$confKey]) ? 'true' : 'false');
        }

        if (!empty($conf['config.']['bookletOptionsOverride'])) {
            $options = [(string)($conf['config.']['bookletOptions'] ?? '')];
        } elseif (!empty($conf['config.']['bookletOptions'])) {
            $options['options'] = (string)$conf['config.']['bookletOptions'];
        }

        $templateCode = trim($templateService->getSubpart($templateFileJS, '###TEMPLATE_BOOKLET_JS###'));
        if ($templateCode === '') {
            $this->errorMessage = 'Template TEMPLATE_BOOKLET_JS is missing';
            return false;
        }

        $templateCode = $templateService->substituteMarkerArray($templateCode, [
            'KEY' => $contentKey,
            'OPTIONS' => implode(",\n\t\t", $options),
        ], '###|###', 0);

        $this->addJQueryBaseAssets($conf, $pageRenderer, $jQueryAvailable, true);
        $pageRenderer->addJsFile((string)($conf['bookletJS'] ?? ''));
        $pageRenderer->addCssFile((string)($conf['bookletCSS'] ?? ''));
        $pageRenderer->addJS(trim($templateCode));

        return true;
    }

    /**
     * @param array<string, mixed> $conf
     */
    private function addJQueryBaseAssets(array $conf, MultiPageRenderer $pageRenderer, bool $jQueryAvailable, bool $includeEasing = false): void
    {
        if (!$jQueryAvailable) {
            $pageRenderer->addJsFile((string)($conf['jQueryLibrary'] ?? ''), true);
        }
        if ($includeEasing) {
            $pageRenderer->addJsFile((string)($conf['jQueryEasing'] ?? ''));
        }
    }

    /**
     * @param array<string, mixed> $conf
     */
    private function addJQueryUiAssets(array $conf, MultiPageRenderer $pageRenderer, bool $jQueryAvailable): void
    {
        $this->addJQueryBaseAssets($conf, $pageRenderer, $jQueryAvailable, true);
        $pageRenderer->addJsFile((string)($conf['jQueryUI'] ?? ''));
        $pageRenderer->addCssFile((string)($conf['jQueryUIstyle'] ?? ''));
    }

    private function getLabel(?LanguageService $languageService, string $key): string
    {
        return $languageService?->sL(self::LL_PREFIX . $key) ?? '';
    }

    private static function slashJS(string $string): string
    {
        return str_replace('\'', '\\\'', $string);
    }
}
