<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\Controller;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2011 Juergen Furrer <juergen.furrer@gmail.com>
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
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * @author	Juergen Furrer <juergen.furrer@gmail.com>
 * @package	TYPO3
 * @subpackage	tx_jfmulticontent
 */
class TemplaVoilaPlusController
{
    protected ContentObjectRenderer $cObj;

    #[AsAllowedCallable]
    public function getContentFromField(string $content, array $conf): string
    {
        $request = $this->cObj->getRequest();
        if (!$request instanceof ServerRequestInterface) {
            return '';
        }

        $pageID = (int)$this->cObj->stdWrap((string)($conf['pageID'] ?? ''), $conf['pageID.'] ?? []);
        $field = (string)$this->cObj->stdWrap((string)($conf['field'] ?? ''), $conf['field.'] ?? []);

        $row = false;
        $languageContentId = (int)GeneralUtility::makeInstance(Context::class)
            ->getPropertyFromAspect('language', 'contentId', 0);

        if ($languageContentId > 0) {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
            $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));
            $row = $queryBuilder->select('*')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageID, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageContentId, Connection::PARAM_INT))
                )
                ->executeQuery()
                ->fetchAssociative();
        }

        if (!is_array($row)) {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
            $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));
            $row = $queryBuilder->select('*')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageID, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
                )
                ->executeQuery()
                ->fetchAssociative();
        }

        if (is_array($row)) {
            $registers = $request->getAttribute('frontend.typoscript.registers', []);
            foreach ($row as $key => $val) {
                $registers['page_' . $key] = $val;
            }
            $modifiedRequest = $request->withAttribute('frontend.typoscript.registers', $registers);
            $GLOBALS['TYPO3_REQUEST'] = $modifiedRequest;
            $this->cObj->setRequest($modifiedRequest);
            $request = $modifiedRequest;
        }

        $flexformXml = '';
        if (is_array($row)) {
            if (isset($row['tx_templavoilaplus_flex'])) {
                $flexformXml = (string)$row['tx_templavoilaplus_flex'];
            } elseif (isset($row['tx_templavoila_flex'])) {
                $flexformXml = (string)$row['tx_templavoila_flex'];
            }
        }
        $page_flex_array = $flexformXml !== '' ? GeneralUtility::xml2array($flexformXml) : [];

        $content_ids = [];
        if (is_array($page_flex_array['data']['sDEF']['lDEF'] ?? null)) {
            foreach ($page_flex_array['data']['sDEF']['lDEF'] as $key => $fields) {
                if ($key == $field && isset($fields['vDEF'])) {
                    $content_ids = array_merge(
                        $content_ids,
                        GeneralUtility::trimExplode(',', (string)$fields['vDEF'], true)
                    );
                }
            }
        }

        $content = '';
        foreach ($content_ids as $content_id) {
            $registers = $request->getAttribute('frontend.typoscript.registers', []);
            $registers['uid'] = $content_id;
            $modifiedRequest = $request->withAttribute('frontend.typoscript.registers', $registers);
            $this->cObj->setRequest($modifiedRequest);
            $GLOBALS['TYPO3_REQUEST'] = $modifiedRequest;
            $content .= $this->cObj->cObjGetSingle(
                (string)($conf['contentRender'] ?? ''),
                $conf['contentRender.'] ?? []
            );
            $request = $modifiedRequest;
        }

        return $content;
    }

    public function setContentObjectRenderer(ContentObjectRenderer $cObj): void
    {
        $this->cObj = $cObj;
    }
}
