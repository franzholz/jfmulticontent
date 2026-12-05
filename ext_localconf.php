<?php

declare(strict_types=1);

defined('TYPO3') || die('Access denied.');

use JambageCom\Jfmulticontent\Hooks\DataHandler;
use Psr\Log\LogLevel;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\CMS\Core\Utility\GeneralUtility;

call_user_func(static function (string $extensionKey): void {
    $extensionConfiguration = GeneralUtility::makeInstance(
        ExtensionConfiguration::class
    )->get($extensionKey);

    // Save the content
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][$extensionKey] =
        DataHandler::class;

    if (!empty($extensionConfiguration['FILEWRITER'])) {
        $GLOBALS['TYPO3_CONF_VARS']['LOG']['JambageCom']['Jfmulticontent'] = [
            'writerConfiguration' => [
                LogLevel::DEBUG => [
                    FileWriter::class => [
                        'logFile' => Environment::getVarPath() . '/log/jfmulticontent.log',
                    ],
                ],
            ],
        ];
    }
}, 'jfmulticontent');
