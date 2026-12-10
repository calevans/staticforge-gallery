<?php

declare(strict_types=1);

namespace Calevans\Gallery\Services;

use Calevans\Gallery\Events\CollectImagesEvent;
use EICC\StaticForge\Core\EventManager;
use EICC\Utils\Log;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use SplFileInfo;

class GalleryService
{
    private Log $logger;
    private EventManager $events;

    public function __construct(Log $logger, EventManager $events)
    {
        $this->logger = $logger;
        $this->events = $events;
    }

    /**
     * Whether a gallery path is acceptable (see isSafeRelative); getImages() returns [] for any other.
     */
    public function isValidGalleryPath(string $galleryPath): bool
    {
        return $this->isSafeRelative(trim($galleryPath, '/'));
    }

    /**
     * Get images from a gallery directory
     *
     * Fires CollectImagesEvent so listeners can add files. Returns [] if the path is rejected.
     *
     * @param string $baseDir The base content directory
     * @param string $galleryPath The gallery path relative to the source root, e.g. "assets/images/trip"
     * @return array<int, array<string, string>>
     */
    public function getImages(string $baseDir, string $galleryPath): array
    {
        $cleanPath = trim($galleryPath, '/');
        if (!$this->isValidGalleryPath($galleryPath)) {
            $this->logger->log('WARNING', "Gallery path rejected: {$galleryPath}");
            return [];
        }

        // We assume the user provides the full relative path from source root, e.g. "assets/images/trip"
        $fullPath = rtrim($baseDir, '/') . DIRECTORY_SEPARATOR . $cleanPath;
        $dirExists = is_dir($fullPath);

        $files = [];
        if ($dirExists) {
            try {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($fullPath, RecursiveDirectoryIterator::SKIP_DOTS)
                );

                /** @var SplFileInfo $file */
                foreach ($iterator as $file) {
                    if ($file->isFile()) {
                        $relative = substr($file->getPathname(), strlen($fullPath) + 1);
                        $files[] = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
                    }
                }
            } catch (\Exception $e) {
                $this->logger->log('ERROR', "Error scanning gallery directory: " . $e->getMessage());
                return [];
            }
        }

        // Fired even when the directory is missing: listeners may supply files that no longer exist on disk.
        $event = new CollectImagesEvent($cleanPath, $files);
        $this->events->fire(CollectImagesEvent::NAME, $event);

        $candidates = [];
        foreach ($event->files as $path) {
            // Kept on purpose: $files is a public mutable array, so a listener can put non-strings in it.
            // @phpstan-ignore function.alreadyNarrowedType
            if (is_string($path) &&$this->isSafeRelative($path) && $this->isImage($path)) {
                $candidates[] = $path;
            }
        }
        $candidates = array_values(array_unique($candidates));

        if ($candidates === [] && !$dirExists) {
            $this->logger->log('WARNING', "Gallery path not found: {$fullPath}");
        }

        $images = [];
        foreach ($candidates as $relative) {
            $src = '/' . implode('/', array_map(rawurlencode(...), explode('/', $cleanPath . '/' . $relative)));
            $title = $this->formatTitle(pathinfo($relative, PATHINFO_FILENAME));

            $images[] = [
                'src' => $src,
                'thumb' => $src, // Using same image for now
                'alt' => $title,
                'title' => $title,
            ];
        }

        usort($images, fn($a, $b) => strcmp($a['src'], $b['src']));

        return $images;
    }

    private function isImage(string $path): bool
    {
        $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions, true);
    }

    private function isSafeRelative(string $path): bool
    {
        if ($path === '' || $path[0] === '/' || str_contains($path, '\\')) {
            return false;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1 || !mb_check_encoding($path, 'UTF-8')) {
            return false;
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }
        return true;
    }

    private function formatTitle(string $filename): string
    {
        // Replace hyphens and underscores with spaces and capitalize
        return ucwords(str_replace(['-', '_'], ' ', $filename));
    }
}
