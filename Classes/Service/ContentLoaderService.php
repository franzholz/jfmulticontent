<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\Service;

use JambageCom\Jfmulticontent\Controller\MainController;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

final class ContentLoaderService
{
    /**
     * @var list<string>
     */
    public array $cElements = [];

    /**
     * @var array<int, string>
     */
    public array $titles = [];

    /**
     * @var list<string>
     */
    public array $rels = [];

    /**
     * @var array<int, mixed>
     */
    public array $contentIds = [];

    /**
     * @param array<int, string> $initialTitles
     */
    public function reset(array $initialTitles = []): void
    {
        $this->cElements = [];
        $this->titles = $initialTitles;
        $this->rels = [];
        $this->contentIds = [];
    }

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $confArr
     */
    public function loadFromPlugin(
        string $viewName,
        array $conf,
        array $confArr,
        ContentObjectRenderer $cObj,
        Context $context,
        ?ServerRequestInterface $request,
        MainController $controller,
        string $rawContent
    ): void {
        /** @var LanguageAspect $languageAspect */
        $languageAspect = $context->getAspect('language');
        $versioningWorkspaceId = (int)$context->getPropertyFromAspect('workspace', 'id');
        $pageRepository = $this->getPageRepository();

        $view = is_array($conf['views.'][$viewName . '.'] ?? null)
            ? $conf['views.'][$viewName . '.']
            : [];

        if ($viewName === 'page') {
            $this->loadPageView($view, $confArr, $cObj, $languageAspect, $pageRepository, $request);
        } elseif ($viewName === 'content') {
            $this->loadContentView($view, $cObj, $languageAspect, $versioningWorkspaceId, $pageRepository, $request);
        } elseif ($viewName === 'irre') {
            $elementUid = (int)(!empty($cObj->data['_LOCALIZED_UID']) ? $cObj->data['_LOCALIZED_UID'] : $cObj->data['uid']);
            if ($versioningWorkspaceId > 0 && isset($cObj->data['_ORIG_uid'])) {
                $elementUid = (int)$cObj->data['_ORIG_uid'];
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
                $this->addIRREContent($a, $context, $row, $view, $cObj, $request);
            }
        }

        // Hook for custom views
        $viewHooks = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['jfmulticontent']['getViews'] ?? null;
        if (is_array($viewHooks)) {
            foreach ($viewHooks as $classRef) {
                $procObj = GeneralUtility::makeInstance($classRef);
                if ($viewName === $procObj->getIdentifier() && (!method_exists($procObj, 'isActive') || $procObj->isActive())) {
                    $procObj->main($rawContent, $conf, $controller);
                    $this->titles = $procObj->getTitles();
                    $innerContent = $procObj->getElements();
                    if ($innerContent) {
                        $this->cElements[] = $innerContent;
                        $this->contentIds = $procObj->getIds();
                        if (method_exists($procObj, 'getRels')) {
                            $this->rels = $procObj->getRels();
                        }
                    }
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $conf
     */
    public function loadFromTypoScript(array $conf, ContentObjectRenderer $cObj, ?ServerRequestInterface $request): void
    {
        if (!is_array($conf['contents.'] ?? null)) {
            return;
        }

        foreach ($conf['contents.'] as $contents) {
            if (!is_array($contents)) {
                continue;
            }
            $title = trim($this->renderTsObject($contents, 'title', [], $cObj, $request));
            $innerContent = trim($this->renderTsObject($contents, 'content', [], $cObj, $request));
            if ($innerContent !== '') {
                $this->titles[] = $title;
                $this->cElements[] = $innerContent;
                $this->rels[] = $this->renderTsObject($contents, 'rel', [], $cObj, $request);
                $this->contentIds[] = $cObj->stdWrap((string)($contents['id'] ?? ''), $contents['id.'] ?? []);
            }
        }
    }
    /**
     * @param array<string, mixed> $view
     * @param array<string, mixed> $confArr
     */
    private function loadPageView(
        array $view,
        array $confArr,
        ContentObjectRenderer $cObj,
        LanguageAspect $languageAspect,
        PageRepository $pageRepository,
        ?ServerRequestInterface $request
    ): void {
        $pageIds = GeneralUtility::trimExplode(',', (string)($cObj->data['tx_jfmulticontent_pages'] ?? ''), true);

        foreach ($pageIds as $index => $pageId) {
            $pageUid = (int)$pageId;
            $data = ['pid' => $pageUid];

            if (!empty($confArr['useOwnUserFuncForPages'])) {
                $innerContent = $this->renderTsObject($view, 'content', $data, $cObj, $request);
                $relContent = $this->renderTsObject($view, 'rel', $data, $cObj, $request);
                if ($innerContent !== '') {
                    $this->cElements[] = $innerContent;
                    $this->rels[] = $relContent;
                }
                continue;
            }

            $row = $pageRepository->getPage($pageUid);
            if (is_array($row) && $languageAspect->getId() > 0) {
                $overlayRow = $pageRepository->getLanguageOverlay('pages', $row, $languageAspect);
                if (is_array($overlayRow) && $overlayRow !== []) {
                    $row = $overlayRow;
                }
            }

            if (is_array($row)) {
                foreach ($row as $key => $val) {
                    $data['page_' . $key] = $val;
                }
            }

            $innerContent = $this->renderTsObject($view, 'content', $data, $cObj, $request);
            $relContent = $this->renderTsObject($view, 'rel', $data, $cObj, $request);
            if ($innerContent !== '') {
                $this->cElements[] = $innerContent;
                $this->rels[] = $relContent;
                $this->contentIds[$index] = $pageId;

                if (empty($this->titles[$index])) {
                    $this->titles[$index] = $this->renderTsObject($view, 'title', $data, $cObj, $request);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $view
     */
    private function loadContentView(
        array $view,
        ContentObjectRenderer $cObj,
        LanguageAspect $languageAspect,
        int $versioningWorkspaceId,
        PageRepository $pageRepository,
        ?ServerRequestInterface $request
    ): void {
        $contentIds = GeneralUtility::trimExplode(',', (string)($cObj->data['tx_jfmulticontent_contents'] ?? ''), true);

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
                    $row = $pageRepository->getLanguageOverlay('tt_content', $row, $languageAspect);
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
                $this->titles[$index] = $this->renderTsObject($view, 'title', $data, $cObj, $request);
                $data['title'] = $this->titles[$index];
            }

            $innerContent = $this->renderTsObject($view, 'content', $data, $cObj, $request);
            $relContent = $this->renderTsObject($view, 'rel', $data, $cObj, $request);
            if ($innerContent !== '') {
                $this->cElements[] = $innerContent;
                $this->rels[] = $relContent;
                $this->contentIds[$index] = $contentId;
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $view
     */
    public function addIRREContent(
        int &$a,
        Context $context,
        array $row,
        array $view,
        ContentObjectRenderer $cObj,
        ?ServerRequestInterface $request
    ): void {
        $pageRepository = $this->getPageRepository();
        /** @var LanguageAspect $languageAspect */
        $languageAspect = $context->getAspect('language');
        $versioningWorkspaceId = (int)$context->getPropertyFromAspect('workspace', 'id');

        if ($languageAspect->getContentId() > 0) {
            $row = $pageRepository->getLanguageOverlay('tt_content', $row, $languageAspect);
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
            $this->titles[$a] = $this->renderTsObject($view, 'title', $data, $cObj, $request);
            $data['title'] = $this->titles[$a];
        }

        $this->cElements[] = $this->renderTsObject($view, 'content', $data, $cObj, $request);
        $this->rels[] = $this->renderTsObject($view, 'rel', $data, $cObj, $request);
        $this->contentIds[$a] = $row['uid'];
        $a++;
    }

    /**
     * @param array<string, mixed> $tsConfig
     * @param array<string, mixed> $data
     */
    private function renderTsObject(
        array $tsConfig,
        string $key,
        array $data,
        ContentObjectRenderer $defaultCObj,
        ?ServerRequestInterface $request
    ): string {
        if (!isset($tsConfig[$key])) {
            return '';
        }

        $cObj = $defaultCObj;
        if ($data !== []) {
            $cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
            if ($request !== null) {
                $cObj->setRequest($request);
            }
            $cObj->start($data, 'tt_content');
        }

        return (string)$cObj->cObjGetSingle((string)$tsConfig[$key], $tsConfig[$key . '.'] ?? []);
    }

    private function getPageRepository(): PageRepository
    {
        return GeneralUtility::makeInstance(PageRepository::class);
    }
}
