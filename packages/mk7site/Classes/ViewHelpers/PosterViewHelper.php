<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** Poster-Bild einer Video-Referenz (FAL-Erweiterung tx_mk7site_poster) */
final class PosterViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly FileRepository $fileRepository) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('file', 'mixed', 'FileReference des Videos', true);
    }

    public function render(): ?FileReference
    {
        $file = $this->arguments['file'];
        if (!$file instanceof FileReference || !(int)$file->getProperty('tx_mk7site_poster')) {
            return null;
        }
        $refs = $this->fileRepository->findByRelation('sys_file_reference', 'tx_mk7site_poster', $file->getUid());
        return $refs[0] ?? null;
    }
}
