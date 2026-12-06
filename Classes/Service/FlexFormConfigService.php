<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\Service;

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Service\FlexFormService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class FlexFormConfigService
{
    /**
     * @var array<string, mixed>
     */
    private array $flexFormData = [];

    /**
     * @var array<string, mixed>
     */
    private array $lConf = [];

    public function loadFromXml(string $flexFormXml): void
    {
        $this->flexFormData = [];
        $this->lConf = [];

        if (trim($flexFormXml) === '') {
            return;
        }

        $flexFormService = GeneralUtility::makeInstance(FlexFormService::class);
        $this->flexFormData = $flexFormService->convertFlexFormContentToArray($flexFormXml);
    }

    /**
     * @return array<string, mixed>
     */
    public function getLConf(): array
    {
        return $this->lConf;
    }

    public function getValue(string $sheet, string $field, bool $devlog = true): mixed
    {
        // FlexFormService flattens sheets; support both flattened keys and raw xml2array structures
        if (array_key_exists($field, $this->flexFormData)) {
            return $this->flexFormData[$field];
        }

        if (isset($this->flexFormData[$sheet][$field])) {
            return $this->flexFormData[$sheet][$field];
        }

        if ($devlog) {
            $this->getLogger()->debug('Flexform data [' . $sheet . '][' . $field . '] not defined');
        }

        return '';
    }

    /**
     * Maps FlexForm values into $conf['config.'].
     *
     * @param array<string, mixed> $conf
     * @return array<string, mixed>
     */
    public function applyToTypoScriptConfig(array $conf, string $style): array
    {
        $this->lConf['style'] = $style;
        if ($style === 'typoscript') {
            return $conf;
        }

        $isColumn = in_array($style, ['2column', '3column', '4column', '5column'], true);
        if ($isColumn) {
            $conf['config.']['columnOrder'] = $this->getValue('s_general', 'columnOrder', true);
            for ($i = 1; $i <= 5; $i++) {
                $active = match ($i) {
                    1, 2 => true,
                    3 => in_array($style, ['3column', '4column', '5column'], true),
                    4 => in_array($style, ['4column', '5column'], true),
                    5 => $style === '5column',
                };
                $conf['config.']['column' . $i] = (int)$this->getValue('s_general', 'column' . $i, $active);
            }
        }

        $equalize = $this->getValue('s_general', 'equalize', in_array($style, ['1column', '2column', '3column', '4column', '5column'], true));
        if (is_numeric($equalize) && (int)$equalize < 2) {
            $conf['config.']['equalize'] = $equalize;
        }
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
                $val = $this->getValue('s_general', $field, $debugLog);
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
                    $conf['config.'][$field] = $val;
                }
            }
        }

        $delayDuration = $this->getValue('s_general', 'delayDuration', in_array($style, ['slider', 'slidedeck', 'easyaccordion'], true));
        if (is_numeric($delayDuration) && (int)$delayDuration > 0) {
            $conf['config.']['delayDuration'] = $delayDuration;
        }
        $autoplayCycle = $this->getValue('s_general', 'autoplayCycle', $style === 'slidedeck');
        if (is_numeric($autoplayCycle) && (int)$autoplayCycle < 2) {
            $conf['config.']['autoplayCycle'] = $autoplayCycle;
        }

        $conf['config.']['style'] = $style;

        return $conf;
    }

    private function getLogger(): LoggerInterface
    {
        return GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class);
    }
}
