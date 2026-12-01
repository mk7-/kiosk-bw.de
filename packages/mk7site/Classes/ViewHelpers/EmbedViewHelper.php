<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * YouTube/Vimeo datensparsam: liefert die Embed-URL (youtube-nocookie / dnt=1),
 * geladen wird erst nach Klick (Click-to-Load im Frontend).
 * Rückgabe: ['provider' => 'youtube', 'id' => '…', 'src' => '…', 'watch' => '…'] oder null
 */
final class EmbedViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly OnlineMediaHelperRegistry $registry) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('file', 'mixed', 'FileReference', true);
    }

    public function render(): ?array
    {
        $file = $this->arguments['file'];
        if (!$file instanceof FileInterface) {
            return null;
        }
        $original = $file instanceof FileReference ? $file->getOriginalFile() : $file;
        $helper = $this->registry->getOnlineMediaHelper($original);
        if ($helper === false) {
            return null;
        }
        $id = $helper->getOnlineMediaId($original);
        return match ($original->getExtension()) {
            'youtube' => ['provider' => 'YouTube', 'id' => $id, 'src' => 'https://www.youtube-nocookie.com/embed/' . rawurlencode($id) . '?autoplay=1&rel=0&modestbranding=1', 'watch' => 'https://www.youtube.com/watch?v=' . rawurlencode($id)],
            'vimeo' => ['provider' => 'Vimeo', 'id' => $id, 'src' => 'https://player.vimeo.com/video/' . rawurlencode($id) . '?autoplay=1&dnt=1', 'watch' => 'https://vimeo.com/' . rawurlencode($id)],
            default => null,
        };
    }
}
