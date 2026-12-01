<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Mcp\Tool;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

abstract class AbstractKioskTool
{
    public function __construct(protected readonly SiteFinder $siteFinder) {}

    protected function site(): Site
    {
        foreach ($this->siteFinder->getAllSites() as $site) {
            if (in_array('mk7site/site', $site->getSets(), true) || $site->getConfiguration()['dependencies'] ?? false) {
                return $site;
            }
        }
        $all = $this->siteFinder->getAllSites();
        return reset($all);
    }

    protected function out(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
