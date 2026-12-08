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

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * This class implements all needed functions to add JavaScripts and Stylesheets to a page.
 *
 * @author     Juergen Furrer <juergen.furrer@gmail.com>
 */
class MultiPageRenderer
{
    /**
     * @var array<string, mixed>
     */
    public array $conf = [];

    public string $extKey = 'jfmulticontent';

    /**
     * @var list<string>
     */
    private array $jsFiles = [];

    /**
     * @var list<string>
     */
    private array $js = [];

    /**
     * @var list<string>
     */
    private array $cssFiles = [];

    /**
     * @var list<array{file: string, rule: string}>
     */
    private array $cssFilesInc = [];

    /**
     * @var list<string>
     */
    private array $css = [];

    /**
     * Set the configuration for the PageRenderer.
     *
     * @param array<string, mixed> $conf
     */
    public function setConf(array $conf): void
    {
        $this->conf = $conf;
    }

    /**
     * Include all defined resources (JS / CSS).
     */
    public function addResources(): void
    {
        $pageRenderer = GeneralUtility::makeInstance(PageRenderer::class);
        $jsInFooter = (bool)($this->conf['jsInFooter'] ?? false);
        $jsMinify = (bool)($this->conf['jsMinify'] ?? false);
        $jsInline = (bool)($this->conf['jsInline'] ?? false);
        $cssMinify = (bool)($this->conf['cssMinify'] ?? false);

        // Add all defined JS files
        if (count($this->jsFiles) > 0) {
            foreach ($this->jsFiles as $jsToLoad) {
                $file = $this->getPath($jsToLoad);
                if ($file !== '') {
                    if ($jsInFooter) {
                        $pageRenderer->addJsFooterFile($file, 'text/javascript', $jsMinify);
                    } else {
                        $pageRenderer->addJsFile($file, 'text/javascript', $jsMinify);
                    }
                } else {
                    $this->getLogger()->error('File "' . $jsToLoad . '" does not exist!');
                }
            }
        }

        // Add all defined JS inline scripts
        if (count($this->js) > 0) {
            $tempJs = implode('', $this->js);
            $hash = md5($tempJs);
            if ($jsInline) {
                GeneralUtility::makeInstance(AssetCollector::class)
                    ->addInlineJavaScript(
                        $hash,
                        $tempJs,
                        [],
                        ['csp' => true]
                    );
            } elseif ($jsInFooter) {
                $pageRenderer->addJsFooterInlineCode($hash, $tempJs, $jsMinify, false, true);
            } else {
                $pageRenderer->addJsInlineCode($hash, $tempJs, $jsMinify, false, true);
            }
        }

        // Add all defined CSS files
        if (count($this->cssFiles) > 0) {
            foreach ($this->cssFiles as $cssToLoad) {
                $file = $this->getPath($cssToLoad);
                if ($file !== '') {
                    $pageRenderer->addCssFile($file, 'stylesheet', 'all', '', $cssMinify);
                } else {
                    $this->getLogger()->error('File "' . $cssToLoad . '" does not exist!');
                }
            }
        }

        // Add all defined CSS files for IE
        if (count($this->cssFilesInc) > 0) {
            foreach ($this->cssFilesInc as $cssToLoad) {
                $file = $this->getPath($cssToLoad['file'], true);
                if ($file !== '') {
                    $headerData = '<!--[if ' . $cssToLoad['rule'] . ']><link rel="stylesheet" type="text/css" href="'
                        . htmlspecialchars($file, ENT_QUOTES | ENT_HTML5)
                        . '" media="all" /><![endif]-->' . "\n";
                    $pageRenderer->addHeaderData($headerData);
                } else {
                    $this->getLogger()->error('File "' . $cssToLoad['file'] . '" does not exist!');
                }
            }
        }

        // Add all defined CSS inline blocks
        if (count($this->css) > 0) {
            $tempCss = implode('', $this->css);
            $hash = md5($tempCss);
            $pageRenderer->addCssInlineBlock($hash, $tempCss, $cssMinify);
        }
    }
    /**
     * Return a valid resource identifier (EXT:... or URL) for PageRenderer,
     * or optionally the resolved public web path for raw HTML tags.
     */
    public function getPath(string $path, bool $asWebPath = false): string
    {
        if ($path === '') {
            return '';
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '//')) {
            return $path;
        }

        $absFile = GeneralUtility::getFileAbsFileName($path);
        if ($absFile === '' || !is_file($absFile)) {
            return '';
        }

        if ($asWebPath) {
            return PathUtility::getPublicResourceWebPath($path);
        }

        return $path;
    }

    /**
     * Add additional JS file.
     */
    public function addJsFile(string $script = '', bool $first = false): void
    {
        if ($this->getPath($script) !== '' && !in_array($script, $this->jsFiles, true)) {
            if ($first) {
                array_unshift($this->jsFiles, $script);
            } else {
                $this->jsFiles[] = $script;
            }
        }
    }

    /**
     * Add JS to header/footer.
     */
    public function addJS(string $script = ''): void
    {
        if ($script !== '' && !in_array($script, $this->js, true)) {
            $this->js[] = $script;
        }
    }

    /**
     * Add additional CSS file.
     */
    public function addCssFile(string $script = ''): void
    {
        if ($this->getPath($script) !== '' && !in_array($script, $this->cssFiles, true)) {
            $this->cssFiles[] = $script;
        }
    }

    /**
     * Add additional CSS file to include into IE only.
     */
    public function addCssFileInc(string $script = '', string $include = 'IE'): void
    {
        if ($this->getPath($script) !== '' && !in_array($script, $this->cssFiles, true) && $include !== '') {
            $this->cssFilesInc[] = [
                'file' => $script,
                'rule' => $include,
            ];
        }
    }

    /**
     * Add CSS to header.
     */
    public function addCSS(string $script = ''): void
    {
        if ($script !== '' && !in_array($script, $this->css, true)) {
            $this->css[] = $script;
        }
    }

    /**
     * Returns the version of an extension.
     */
    public function getExtensionVersion(string $key): string
    {
        if (!ExtensionManagementUtility::isLoaded($key)) {
            return '';
        }

        return ExtensionManagementUtility::getExtensionVersion($key);
    }

    protected function getLogger(): LoggerInterface
    {
        return GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class);
    }
}
