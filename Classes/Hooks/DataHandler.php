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
 *  http://www.gnu.org/copyleft/gpl.html.
 *  A copy is found in the textfile GPL.txt and important notices to the license
 *  from the author is found in LICENSE.txt distributed with these scripts.
 *
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\DataHandling\DataHandler as CoreDataHandler;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * This class implements a hook to DataHandler to ensure that IRRE child content
 * elements get the configured colPos and are not referenced directly on the page
 * when using TemplaVoila / TemplaVoilaPlus.
 */
class DataHandler
{
    private const PLUGIN_CTYPE = 'jfmulticontent_plugin';

    /**
     * Checks if the colPos will be manipulated and if TemplaVoilaPlus references
     * should be disabled for IRRE child records of jfmulticontent.
     *
     * @param array<string, mixed> $incomingFieldArray
     */
    public function processDatamap_preProcessFieldArray(
        array &$incomingFieldArray,
        string $table,
        string|int $id,
        CoreDataHandler $pObj
    ): void {
        if ($table !== 'tt_content') {
            return;
        }

        // Do not alter the parent jfmulticontent_plugin container itself
        if (($incomingFieldArray['CType'] ?? '') === self::PLUGIN_CTYPE) {
            return;
        }

        if (!isset($pObj->datamap['tt_content']) || !is_array($pObj->datamap['tt_content'])) {
            return;
        }

        foreach ($pObj->datamap['tt_content'] as $recordUid => $fields) {
            if (!is_array($fields) || (string)$recordUid === (string)$id) {
                continue;
            }

            $isIrreView = ($fields['tx_jfmulticontent_view'] ?? '') === 'irre';
            $isMatchingCType = !isset($fields['CType']) || $fields['CType'] === self::PLUGIN_CTYPE;

            if ($isIrreView && $isMatchingCType) {
                $extensionConfiguration = GeneralUtility::makeInstance(
                    ExtensionConfiguration::class
                )->get('jfmulticontent');

                if (isset($extensionConfiguration['colPosOfIrreContent'])) {
                    // Change the colPos of the IRRE tt_content child element
                    $incomingFieldArray['colPos'] = $extensionConfiguration['colPosOfIrreContent'];
                }

                // Workaround for TemplaVoilaPlus / TemplaVoila
                if (
                    ExtensionManagementUtility::isLoaded('templavoilaplus')
                    || ExtensionManagementUtility::isLoaded('templavoila')
                ) {
                    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['tx_templavoilaplus_tcemain']['doNotInsertElementRefsToPage'] = true;
                    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['tx_templavoila_tcemain']['doNotInsertElementRefsToPage'] = true;
                }

                break;
            }
        }
    }
}
