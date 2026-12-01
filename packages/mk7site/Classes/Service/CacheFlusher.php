<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use TYPO3\CMS\Core\Cache\CacheManager;

/** DataHandler-Hook: Index/Markdown neu aufbauen, sobald Seiten/Inhalte gespeichert werden */
final class CacheFlusher
{
    public function __construct(private readonly CacheManager $cacheManager) {}

    public function flush(array $params): void
    {
        $table = (string)($params['table'] ?? '');
        if ($table === '' || in_array($table, ['pages', 'tt_content', 'sys_file_reference', 'sys_file_metadata'], true) || str_starts_with($table, 'mk7_')) {
            $this->cacheManager->getCache('mk7site')->flushByTag('mk7site_index');
        }
    }
}
