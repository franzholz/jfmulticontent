<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\Service;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

final class TemplateRenderService
{
    private const LL_PREFIX = 'LLL:EXT:jfmulticontent/Resources/Private/Language/Pi1/locallang.xlf:';

    public string $errorMessage = '';

    /**
     * Renders the HTML template for the configured view and style.
     *
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $confArr
     * @param list<string> $cElements
     * @param array<int, string> $titles
     * @param list<string> $rels
     * @param array<int, mixed> $contentIds
     */
    public function render(
        array $conf,
        array $confArr,
        ContentObjectRenderer $cObj,
        string $templateFile,
        StyleAssetConfigurator $assetConfig,
        string $contentKey,
        array $cElements,
        array $titles,
        array $rels,
        array $contentIds,
        ?ServerRequestInterface $request,
        ?LanguageService $languageService
    ): string {
        $this->errorMessage = '';
        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);
        $templatePart = $assetConfig->templatePart;
        $contentCount = $assetConfig->contentCount;

        $markerArray = $assetConfig->additionalMarker;
        $markerArray['COLUMN_CLASSES'] = implode('', $assetConfig->classes);
        $markerArray['KEY'] = $contentKey;
        $markerArray['EQUALIZE_CLASS'] = !empty($conf['config.']['equalize'])
            ? ' ' . $cObj->stdWrap((string)($conf['equalizeClass'] ?? ''), $conf['equalizeClass.'] ?? [])
            : '';

        $templateCode = $templateService->getSubpart($templateFile, '###' . $templatePart . '###');
        if ($templateCode === '') {
            $this->errorMessage = 'Template ' . $templatePart . ' is missing';
            return '';
        }

        $templateCode = $templateService->substituteMarkerArray($templateCode, $markerArray, '###|###', 0);
        $titleCode = $templateService->getSubpart($templateCode, '###TITLES###');
        $columnCode = $templateService->getSubpart($templateCode, '###COLUMNS###');

        $contentWrapArray = match (count($assetConfig->contentWrap)) {
            1 => [$assetConfig->contentWrap[0], $assetConfig->contentWrap[0], $assetConfig->contentWrap[0]],
            2 => [$assetConfig->contentWrap[0], $assetConfig->contentWrap[0], $assetConfig->contentWrap[1]],
            3 => $assetConfig->contentWrap,
            default => [null, null, null],
        };

        $easyaccordionOpen = (int)($conf['config.']['easyaccordionOpen'] ?? 0);
        if ($easyaccordionOpen > $contentCount) {
            $easyaccordionOpen = $contentCount;
        }

        $renderedTitles = '';
        $renderedColumns = '';

        for ($a = 0; $a < $contentCount; $a++) {
            $itemMarkers = [
                'ATTRIBUTE' => !empty($assetConfig->attributes[$a]) ? ' ' . $assetConfig->attributes[$a] : '',
                'EASYACCORDION_ACTIVE' => ($easyaccordionOpen === ($a + 1)) ? 'class="active"' : '',
                'CONTENT' => '',
                'CONTENT_ID' => $contentIds[$a] ?? '',
                'ID' => $a + 1,
                'TITLE' => $templatePart !== 'TEMPLATE_COLUMNS' ? ($titles[$a] ?? '') : '',
                'REL' => htmlspecialchars((string)($rels[$a] ?? '')),
            ];

            if (!empty($assetConfig->classes[$a]) && isset($assetConfig->contentClass[$a]) && !preg_match('/class\=/i', $itemMarkers['ATTRIBUTE'])) {
                $itemMarkers['ATTRIBUTE'] .= $cObj->stdWrap(
                    (string)$assetConfig->classes[$a],
                    ['wrap' => ' class="' . $assetConfig->contentClass[$a] . '"', 'required' => 1]
                );
            }

            if (isset($conf['tabKey'])) {
                $itemMarkers['TAB_KEY'] = $this->renderTsObject($conf, 'tabKey', [
                    'key' => $contentKey,
                    'id' => $itemMarkers['ID'],
                    'content_id' => $itemMarkers['CONTENT_ID'],
                    'title' => $itemMarkers['TITLE'],
                ], $cObj, $request);
            }

            $wrap = $a === 0
                ? $contentWrapArray[0]
                : (($a + 1) === $contentCount ? $contentWrapArray[2] : $contentWrapArray[1]);

            $addContent = false;
            $columnOrder = (int)($conf['config.']['columnOrder'] ?? 0);
            if ($templatePart === 'TEMPLATE_COLUMNS' && $columnOrder > 0) {
                if ($columnOrder === 1 || $columnOrder === 2) {
                    foreach ($cElements as $key => $element) {
                        $offset = $columnOrder === 1 ? $a : ($contentCount - ($a + 1));
                        if ((($key - $offset) % $contentCount) === 0) {
                            $itemMarkers['CONTENT'] .= $cObj->stdWrap($element, ['wrap' => $wrap]);
                            $addContent = true;
                        }
                    }
                }
            } else {
                $itemMarkers['CONTENT'] = $cObj->stdWrap($cElements[$a] ?? '', ['wrap' => $wrap]);
                $addContent = true;
            }
            $itemMarkers['DEFAULT_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray($this->getLabel($languageService, 'default_quote_title_template'), $itemMarkers, '###|###', 0));
            $itemMarkers['TAB_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray($this->getLabel($languageService, 'tab_quote_title_template'), $itemMarkers, '###|###', 0));
            $itemMarkers['ACCORDION_QUOTE_TITLE'] = htmlspecialchars($templateService->substituteMarkerArray($this->getLabel($languageService, 'accordion_quote_title_template'), $itemMarkers, '###|###', 0));

            if (!empty($conf['additionalContentMarkers'])) {
                $this->applyAdditionalMarkers($conf, (string)$conf['additionalContentMarkers'], $itemMarkers, $cObj, $request);
            }

            if ($itemMarkers['CONTENT'] !== '' || ($addContent && !empty($confArr['showEmptyContent']))) {
                $renderedColumns .= $templateService->substituteMarkerArray($columnCode, $itemMarkers, '###|###', 0);
                $renderedTitles .= $templateService->substituteMarkerArray($titleCode, $itemMarkers, '###|###', 0);
            }
        }

        $output = $templateService->substituteSubpart($templateCode, '###TITLES###', $renderedTitles, 0);
        $output = $templateService->substituteSubpart($output, '###COLUMNS###', $renderedColumns, 0);

        if (!empty($conf['additionalMarkers'])) {
            $globalMarkers = [];
            $this->applyAdditionalMarkers($conf, (string)$conf['additionalMarkers'], $globalMarkers, $cObj, $request);
            $output = $templateService->substituteMarkerArray($output, $globalMarkers, '###|###', 0);
        }

        return $output;
    }

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed> $markerArray
     */
    private function applyAdditionalMarkers(
        array $conf,
        string $markerListConfig,
        array &$markerArray,
        ContentObjectRenderer $cObj,
        ?ServerRequestInterface $request
    ): void {
        $markers = GeneralUtility::trimExplode(',', $markerListConfig, true);
        foreach ($markers as $marker) {
            $markerArray[strtoupper($marker)] = $this->renderTsObject(
                $conf['additionalMarkerConf.'] ?? [],
                $marker,
                [],
                $cObj,
                $request
            );
        }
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

    private function getLabel(?LanguageService $languageService, string $key): string
    {
        return $languageService?->sL(self::LL_PREFIX . $key) ?? '';
    }
}
