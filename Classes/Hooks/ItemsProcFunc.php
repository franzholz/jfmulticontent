<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\Hooks;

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

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * 'itemsProcFunc' for the 'jfmulticontent' extension.
 *
 * @author     Juergen Furrer <juergen.furrer@gmail.com>
 */
class ItemsProcFunc
{
    protected string $extensionKey = 'jfmulticontent';

    /**
     * Get defined views for dropdown (from hook)
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function getViews(array $config, mixed $item = null): array
    {
        $optionList = [];
        $viewHooks = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][$this->extensionKey]['getViews'] ?? null;

        if (is_array($viewHooks)) {
            foreach ($viewHooks as $classRef) {
                $procObj = GeneralUtility::makeInstance($classRef);
                if (!method_exists($procObj, 'isActive') || $procObj->isActive()) {
                    $optionList[] = [
                        'label' => trim((string)$procObj->getname()),
                        'value' => trim((string)$procObj->getIdentifier()),
                    ];
                }
            }
        }

        $config['items'] = array_merge($config['items'] ?? [], $optionList);

        return $config;
    }

    /**
     * Get the defined styles by pagesetup
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function getStyle(array $config, mixed $item = null): array
    {
        $lang = $this->getLanguageService();
        $prefix = 'LLL:EXT:' . $this->extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.style.I.';
        $iconPrefix = 'EXT:' . $this->extensionKey . '/Resources/Public/Icons/';

        $allStyles = [
            [
                'label' => $lang?->sL($prefix . '0') ?? '2column',
                'value' => '2column',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_0.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '1') ?? '3column',
                'value' => '3column',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_1.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '2') ?? '4column',
                'value' => '4column',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_2.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '6') ?? '5column',
                'value' => '5column',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_6.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '3') ?? 'tab',
                'value' => 'tab',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_3.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '4') ?? 'accordion',
                'value' => 'accordion',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_4.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '5') ?? 'slider',
                'value' => 'slider',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_5.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '7') ?? 'slidedeck',
                'value' => 'slidedeck',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_7.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '8') ?? 'easyaccordion',
                'value' => 'easyaccordion',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_8.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '9') ?? 'booklet',
                'value' => 'booklet',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_9.gif',
            ],
            [
                'label' => $lang?->sL($prefix . '10') ?? 'typoscript',
                'value' => 'typoscript',
                'icon' => $iconPrefix . 'selicon_tt_content_tx_jfmulticontent_style_10.png',
            ],
        ];

        $extensionConfiguration = GeneralUtility::makeInstance(
            ExtensionConfiguration::class
        )->get($this->extensionKey);
        $styles = $extensionConfiguration['style'] ?? [];

        $availableStyles = [];
        if (is_array($styles) && count($styles) > 0) {
            foreach ($styles as $key => $val) {
                if ($val) {
                    $availableStyles[] = (string)$key;
                }
            }
        }

        if (count($availableStyles) < 1) {
            $availableStyles = [
                '2column',
                '3column',
                '4column',
                '5column',
                'tab',
                'accordion',
                'slider',
                'slidedeck',
                'easyaccordion',
                'booklet',
            ];
        }

        $allowedStyles = [];
        foreach ($allStyles as $style) {
            if (in_array(trim($style['value']), $availableStyles, true)) {
                $allowedStyles[] = $style;
            }
        }

        $jfmulticontentStyles = [];
        if (isset($config['row']['pid'])) {
            $pageTS = BackendUtility::getPagesTSconfig((int)$config['row']['pid']);
            $availableStylesConfig = (string)($pageTS['mod.']['jfmulticontent.']['availableStyles'] ?? '');
            if ($availableStylesConfig !== '') {
                $jfmulticontentStyles = GeneralUtility::trimExplode(',', $availableStylesConfig, true);
            }
        }

        $optionList = [];
        if (count($jfmulticontentStyles) > 0) {
            foreach ($allowedStyles as $style) {
                if (in_array(trim($style['value']), $jfmulticontentStyles, true)) {
                    $optionList[] = $style;
                }
            }
        } else {
            $optionList = $allowedStyles;
        }

        $config['items'] = array_merge($config['items'] ?? [], $optionList);

        return $config;
    }

    /**
     * Get defined Class inner for dropdown
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function getClassInner(array $config, mixed $item = null): array
    {
        $extensionConfiguration = GeneralUtility::makeInstance(
            ExtensionConfiguration::class
        )->get($this->extensionKey);

        $classInnerConfig = (string)($extensionConfiguration['classInner'] ?? '');
        $availableClasses = $classInnerConfig !== ''
            ? GeneralUtility::trimExplode(',', $classInnerConfig)
            : [];

        if (count($availableClasses) < 1) {
            $availableClasses = ['', '16', '20', '25', '33', '38', '40', '50', '60', '62', '66', '75', '80'];
        }

        $jfmulticontentClasses = [];
        if (isset($config['row']['pid'])) {
            $pageTS = BackendUtility::getPagesTSconfig((int)$config['row']['pid']);
            $pageTsClassInner = (string)($pageTS['mod.']['jfmulticontent.']['classInner'] ?? '');
            if ($pageTsClassInner !== '') {
                $jfmulticontentClasses = GeneralUtility::trimExplode(',', $pageTsClassInner, true);
            }
        }

        $optionList = [];
        if (count($jfmulticontentClasses) > 0) {
            foreach ($availableClasses as $availableClass) {
                $trimmedClass = trim((string)$availableClass);
                if (in_array($trimmedClass, $jfmulticontentClasses, true)) {
                    $optionList[] = [
                        'label' => $trimmedClass,
                        'value' => $trimmedClass,
                    ];
                }
            }
        } else {
            foreach ($availableClasses as $availableClass) {
                $trimmedClass = trim((string)$availableClass);
                $optionList[] = [
                    'label' => $trimmedClass,
                    'value' => $trimmedClass,
                ];
            }
        }

        $config['items'] = array_merge($config['items'] ?? [], $optionList);

        return $config;
    }
    /**
     * Get all themes for anythingSlider
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function getAnythingSliderThemes(array $config, mixed $item = null): array
    {
        $extensionConfiguration = GeneralUtility::makeInstance(
            ExtensionConfiguration::class
        )->get($this->extensionKey);

        $themeFolder = (string)($extensionConfiguration['anythingSliderThemeFolder'] ?? '');
        $absThemeFolder = $themeFolder !== '' ? GeneralUtility::getFileAbsFileName($themeFolder) : '';

        if ($absThemeFolder === '' || !is_dir($absThemeFolder)) {
            $absThemeFolder = GeneralUtility::getFileAbsFileName(
                'EXT:' . $this->extensionKey . '/Resources/Public/anythingslider/themes/'
            );
        }

        $items = $absThemeFolder !== '' ? GeneralUtility::get_dirs($absThemeFolder) : false;
        if (is_array($items) && count($items) > 0) {
            $optionList = [];
            foreach ($items as $dirName) {
                $trimmedDirName = trim((string)$dirName);
                if ($trimmedDirName !== '' && !str_starts_with($trimmedDirName, '.')) {
                    $optionList[] = [
                        'label' => $trimmedDirName,
                        'value' => $trimmedDirName,
                    ];
                }
            }
            $config['items'] = array_merge($config['items'] ?? [], $optionList);
        }

        return $config;
    }

    /**
     * Get all modes for anythingSlider
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function getAnythingSliderModes(array $config, mixed $item = null): array
    {
        $extensionConfiguration = GeneralUtility::makeInstance(
            ExtensionConfiguration::class
        )->get($this->extensionKey);

        $modesConfig = (string)($extensionConfiguration['anythingSliderModes'] ?? '');
        $availableModes = $modesConfig !== ''
            ? GeneralUtility::trimExplode(',', $modesConfig)
            : [];

        if (count($availableModes) < 1) {
            $availableModes = ['horizontal', 'vertical', 'fade'];
        }

        $jfmulticontentModes = [];
        if (isset($config['row']['pid'])) {
            $pageTS = BackendUtility::getPagesTSconfig((int)$config['row']['pid']);
            $pageTsModes = (string)($pageTS['mod.']['jfmulticontent.']['anythingSliderModes'] ?? '');
            if ($pageTsModes !== '') {
                $jfmulticontentModes = GeneralUtility::trimExplode(',', $pageTsModes, true);
            }
        }

        $optionList = [];
        if (count($jfmulticontentModes) > 0) {
            foreach ($availableModes as $availableMode) {
                $trimmedMode = trim((string)$availableMode);
                if (in_array($trimmedMode, $jfmulticontentModes, true)) {
                    $optionList[] = [
                        'label' => $trimmedMode,
                        'value' => $trimmedMode,
                    ];
                }
            }
        } else {
            foreach ($availableModes as $availableMode) {
                $trimmedMode = trim((string)$availableMode);
                $optionList[] = [
                    'label' => $trimmedMode,
                    'value' => $trimmedMode,
                ];
            }
        }

        $config['items'] = array_merge($config['items'] ?? [], $optionList);

        return $config;
    }

    /**
     * Get all skins for easyAccordion
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function getEasyaccordionSkin(array $config, mixed $item = null): array
    {
        $extensionConfiguration = GeneralUtility::makeInstance(
            ExtensionConfiguration::class
        )->get($this->extensionKey);

        $skinFolder = (string)($extensionConfiguration['easyAccordionSkinFolder'] ?? '');
        $absSkinFolder = $skinFolder !== '' ? GeneralUtility::getFileAbsFileName($skinFolder) : '';

        if ($absSkinFolder === '' || !is_dir($absSkinFolder)) {
            $absSkinFolder = GeneralUtility::getFileAbsFileName(
                'EXT:' . $this->extensionKey . '/Resources/Public/easyaccordion/skins/'
            );
        }

        $items = $absSkinFolder !== '' ? GeneralUtility::get_dirs($absSkinFolder) : false;
        if (is_array($items) && count($items) > 0) {
            $optionList = [];
            foreach ($items as $dirName) {
                $trimmedDirName = trim((string)$dirName);
                if ($trimmedDirName !== '' && !str_starts_with($trimmedDirName, '.')) {
                    $optionList[] = [
                        'label' => ucfirst($trimmedDirName),
                        'value' => $trimmedDirName,
                    ];
                }
            }
            $config['items'] = array_merge($config['items'] ?? [], $optionList);
        }

        return $config;
    }

    protected function getLanguageService(): ?LanguageService
    {
        return $GLOBALS['LANG'] ?? null;
    }
}
