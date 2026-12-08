<?php

declare(strict_types=1);

defined('TYPO3') || die('Access denied.');

use JambageCom\Jfmulticontent\Hooks\ItemsProcFunc;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

call_user_func(static function (string $extensionKey, string $table): void {
    $pluginSignature = 'jfmulticontent_plugin';

    // Register plugin as a dedicated CType (replaces legacy list_type)
    ExtensionManagementUtility::addPlugin(
        [
            'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.list_type_pi1',
            'value' => $pluginSignature,
            'icon' => 'extensions-jfmulticontent-wizard',
            'group' => 'plugins',
            'description' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.list_type_pi1.description',
        ],
        'CType',
        $extensionKey
    );

    // Ensure CType icon is mapped in typeicon_classes
    $GLOBALS['TCA'][$table]['ctrl']['typeicon_classes'][$pluginSignature] = 'extensions-jfmulticontent-wizard';

    // Attach FlexForm directly to the CType
    ExtensionManagementUtility::addPiFlexFormValue(
        '*',
        'FILE:EXT:' . $extensionKey . '/Configuration/FlexForms/flexform_ds.xml',
        $pluginSignature
    );

    $GLOBALS['TCA'][$table]['types'][$pluginSignature] = [
        'showitem' => '
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
                --palette--;;general,
                --palette--;;headers,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:plugin,
                tx_jfmulticontent_view,
                tx_jfmulticontent_contents,
                tx_jfmulticontent_pages,
                tx_jfmulticontent_irre,
                pi_flexform,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:appearance,
                --palette--;;frames,
                --palette--;;appearanceLinks,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,
                --palette--;;language,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
                hidden,
                --palette--;;access,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:extended
        ',
        'columnsOverrides' => [
            'pi_flexform' => [
                'config' => [
                    'ds' => 'FILE:EXT:' . $extensionKey . '/Configuration/FlexForms/flexform_ds.xml',
                ],
            ],
        ],
    ];

    $extensionConfiguration = GeneralUtility::makeInstance(
        ExtensionConfiguration::class
    )->get($extensionKey);
    $colPosOfIrreContent = (int)($extensionConfiguration['colPosOfIrreContent'] ?? 0);

    $existingColPosValues = array_map(
        static fn(array $item): int => (int)($item['value'] ?? $item[1] ?? 0),
        $GLOBALS['TCA'][$table]['columns']['colPos']['config']['items'] ?? []
    );

    if (!in_array($colPosOfIrreContent, $existingColPosValues, true)) {
        $GLOBALS['TCA'][$table]['columns']['colPos']['config']['items'][] = [
            'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.colPosOfIrreContent',
            'value' => $colPosOfIrreContent,
        ];
    }

    $temporaryColumns = [
        'tx_jfmulticontent_view' => [
            'exclude' => true,
            'onChange' => 'reload',
            'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.view',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'size' => 1,
                'maxitems' => 1,
                'default' => 'content',
                'items' => [
                    [
                        'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.view.I.0',
                        'value' => 'content',
                    ],
                    [
                        'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.view.I.1',
                        'value' => 'page',
                    ],
                    [
                        'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.view.I.2',
                        'value' => 'irre',
                    ],
                ],
                'itemsProcFunc' => ItemsProcFunc::class . '->getViews',
            ],
        ],
        'tx_jfmulticontent_pages' => [
            'exclude' => true,
            'displayCond' => 'FIELD:tx_jfmulticontent_view:IN:page',
            'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.pages',
            'config' => [
                'type' => 'group',
                'allowed' => 'pages',
                'size' => 12,
                'minitems' => 0,
                'maxitems' => 1000,
                'suggestOptions' => [
                    'default' => [
                        'additionalSearchFields' => 'nav_title, url',
                    ],
                ],
            ],
        ],
        'tx_jfmulticontent_irre' => [
            'exclude' => true,
            'displayCond' => 'FIELD:tx_jfmulticontent_view:IN:irre',
            'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.irre',
            'config' => [
                'type' => 'inline',
                'foreign_table' => 'tt_content',
                'foreign_field' => 'tx_jfmulticontent_irre_parentid',
                'foreign_sortby' => 'sorting',
                'foreign_label' => 'header',
                'maxitems' => 1000,
                'appearance' => [
                    'showSynchronizationLink' => false,
                    'showAllLocalizationLink' => false,
                    'showPossibleLocalizationRecords' => false,
                    'showRemovedLocalizationRecords' => false,
                    'expandSingle' => true,
                    'newRecordLinkAddTitle' => true,
                    'useSortable' => true,
                ],
            ],
        ],
    ];
    if (!empty($extensionConfiguration['useStoragePidOnly'])) {
        $foreignTableWhere = 'AND {#tt_content}.{#pid} = ###PAGE_TSCONFIG_ID### AND {#tt_content}.{#hidden} = 0 AND {#tt_content}.{#deleted} = 0 AND {#tt_content}.{#sys_language_uid} IN (0,-1) ORDER BY tt_content.uid';

        $temporaryColumns['tx_jfmulticontent_contents'] = [
            'exclude' => true,
            'displayCond' => 'FIELD:tx_jfmulticontent_view:IN:,content',
            'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.contents',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectMultipleSideBySide',
                'foreign_table' => 'tt_content',
                'foreign_table_where' => $foreignTableWhere,
                'size' => 6,
                'autoSizeMax' => 20,
                'minitems' => 0,
                'maxitems' => 1000,
                'fieldControl' => [
                    'editPopup' => [
                        'disabled' => false,
                        'options' => [
                            'title' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.contents_edit',
                        ],
                    ],
                    'addRecord' => [
                        'disabled' => true,
                    ],
                    'listModule' => [
                        'disabled' => false,
                    ],
                ],
            ],
        ];
    } else {
        $temporaryColumns['tx_jfmulticontent_contents'] = [
            'exclude' => true,
            'displayCond' => 'FIELD:tx_jfmulticontent_view:IN:,content',
            'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.contents',
            'config' => [
                'type' => 'group',
                'allowed' => 'tt_content',
                'size' => 12,
                'minitems' => 0,
                'maxitems' => 1000,
                'suggestOptions' => [
                    'default' => [
                        'pidList' => '###PAGE_TSCONFIG_ID###',
                    ],
                ],
                'fieldControl' => [
                    'elementBrowser' => [
                        'disabled' => false,
                    ],
                    'addRecord' => [
                        'disabled' => false,
                        'pid' => '###PAGE_TSCONFIG_ID###',
                        'options' => [
                            'title' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.contents_add',
                        ],
                    ],
                    'editPopup' => [
                        'disabled' => false,
                        'options' => [
                            'title' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_db.xlf:tt_content.tx_jfmulticontent.contents_edit',
                        ],
                    ],
                    'listModule' => [
                        'disabled' => false,
                    ],
                ],
            ],
        ];
    }

    ExtensionManagementUtility::addTCAcolumns($table, $temporaryColumns);
}, 'jfmulticontent', basename(__FILE__, '.php'));
