<?php

declare(strict_types=1);

namespace JambageCom\Jfmulticontent\EventListener;

use JambageCom\Div2007\Base\PageContentPreviewRenderingListenerBase;

class PageContentPreviewRenderingListener extends PageContentPreviewRenderingListenerBase
{
    public string $extensionKey = 'jfmulticontent';
    protected string $flexFormFieldName = 'style';
}
