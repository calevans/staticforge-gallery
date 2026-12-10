<?php

declare(strict_types=1);

namespace Calevans\Gallery\Events;

use EICC\StaticForge\Core\Events\Event;

class CollectImagesEvent extends Event
{
    public const NAME = 'GALLERY_COLLECT_IMAGES';

    /**
     * @param string $galleryPath source-relative, no leading or trailing slash (after legacy resolution)
     * @param list<string> $files '/'-separated paths relative to the gallery directory
     */
    public function __construct(public readonly string $galleryPath, public array $files)
    {
        parent::__construct(self::NAME);
    }
}
