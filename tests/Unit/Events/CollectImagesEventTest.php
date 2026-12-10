<?php

declare(strict_types=1);

namespace Calevans\Gallery\Tests\Unit\Events;

use Calevans\Gallery\Events\CollectImagesEvent;
use EICC\StaticForge\Core\Events\Event;
use PHPUnit\Framework\TestCase;

class CollectImagesEventTest extends TestCase
{
    public function testEventNameIsGalleryCollectImages(): void
    {
        $event = new CollectImagesEvent('assets/images/trip', []);

        $this->assertSame('GALLERY_COLLECT_IMAGES', CollectImagesEvent::NAME);
        $this->assertSame('GALLERY_COLLECT_IMAGES', $event->name);
        $this->assertInstanceOf(Event::class, $event);
    }

    public function testEventCarriesGalleryPathAndFiles(): void
    {
        $event = new CollectImagesEvent('trip', ['a.jpg']);

        $this->assertSame('trip', $event->galleryPath);
        $this->assertSame(['a.jpg'], $event->files);
    }

    public function testGalleryPathIsReadOnly(): void
    {
        $event = new CollectImagesEvent('trip', []);

        $this->expectException(\Error::class);
        /** @phpstan-ignore-next-line assign.readOnlyProperty */
        $event->galleryPath = 'other';
    }

    public function testFilesCanBeAppendedByListeners(): void
    {
        $event = new CollectImagesEvent('trip', ['a.jpg']);
        $event->files[] = 'b.jpg';

        $this->assertSame(['a.jpg', 'b.jpg'], $event->files);
    }
}
