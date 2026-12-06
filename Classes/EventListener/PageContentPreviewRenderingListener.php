<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\EventListener;

use JambageCom\Div2007\Base\PageContentPreviewRenderingListenerBase;

class PageContentPreviewRenderingListener extends PageContentPreviewRenderingListenerBase
{
    public string $extensionKey = 'jfmulticontent';
    protected string $flexFormFieldName = 'style';
    protected string $labelPrefix = 'LLL:EXT:jfmulticontent/Resources/Private/Language/locallang.xlf:';
    protected string $configuredLabelKey = 'cms_layout.style';
    protected string $notConfiguredLabelKey = 'cms_layout.not_configured';
}
