<?php

declare(strict_types=1);

namespace Calevans\Gallery\Tests\Unit\Services;

use Calevans\Gallery\Events\CollectImagesEvent;
use Calevans\Gallery\Services\GalleryService;
use Calevans\Gallery\Tests\Support\CallbackListener;
use Calevans\Gallery\Tests\Support\TempDirTrait;
use EICC\StaticForge\Core\EventManager;
use EICC\Utils\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GalleryServiceTest extends TestCase
{
    use TempDirTrait;

    private EventManager $events;
    private GalleryService $service;

    /** @var list<array{string, string}> */
    private array $logged = [];

    protected function setUp(): void
    {
        $this->createTempDir();
        $this->logged = [];

        $logger = $this->createStub(Log::class);
        $logger->method('log')->willReturnCallback(function (string $level, string $message): void {
            $this->logged[] = [$level, $message];
        });

        $this->events = new EventManager();
        $this->service = new GalleryService($logger, $this->events);
    }

    protected function tearDown(): void
    {
        $this->removeTempDir();
    }

    /**
     * @param list<mixed> $add
     */
    private function addListener(array $add, int $priority = 100): CallbackListener
    {
        $listener = new CallbackListener($add);
        $this->events->registerListener(CollectImagesEvent::NAME, [$listener, 'handle'], $priority);
        return $listener;
    }

    /**
     * @return list<string>
     */
    private function warnings(): array
    {
        return array_values(array_map(
            fn(array $entry) => $entry[1],
            array_filter($this->logged, fn(array $entry) => $entry[0] === 'WARNING')
        ));
    }

    /**
     * @param list<array<string, string>> $images
     * @return list<string>
     */
    private function srcs(array $images): array
    {
        return array_map(fn(array $image) => $image['src'], $images);
    }

    public function testGetImagesReturnsEmptyArrayIfDirectoryNotFound(): void
    {
        $this->assertSame([], $this->service->getImages($this->tempDir, 'non-existent'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeGalleryPaths(): array
    {
        return [
            'root' => ['/'],
            'empty' => [''],
            'parent' => ['../outside'],
            'nested parent' => ['a/../../outside'],
            'backslash' => ['a\\b'],
        ];
    }

    #[DataProvider('unsafeGalleryPaths')]
    public function testUnsafeGalleryPathIsRejectedBeforeAnyListenerRuns(string $path): void
    {
        $listener = $this->addListener(['a.jpg']);

        $this->assertSame([], $this->service->getImages($this->tempDir, $path));
        $this->assertSame([], $listener->received);
        $this->assertStringContainsString('Gallery path rejected', $this->warnings()[0]);
    }

    public function testGetImagesReturnsImagesAndSkipsNonImages(): void
    {
        $this->touchFiles([
            'assets/images/my-gallery/image1.jpg',
            'assets/images/my-gallery/image2.png',
            'assets/images/my-gallery/not-image.txt',
        ]);

        $images = $this->service->getImages($this->tempDir, 'assets/images/my-gallery');

        $this->assertCount(2, $images);
        $this->assertSame('/assets/images/my-gallery/image1.jpg', $images[0]['src']);
        $this->assertSame('Image1', $images[0]['title']);
        $this->assertSame('/assets/images/my-gallery/image2.png', $images[1]['src']);
    }

    public function testFlatGalleryWithoutListenersMatchesPreviousOutputExactly(): void
    {
        $this->touchFiles([
            'assets/images/trip/b_second-shot.JPG',
            'assets/images/trip/a-first_shot.jpeg',
            'assets/images/trip/c.webp',
            'assets/images/trip/d.gif',
            'assets/images/trip/readme.md',
        ]);

        $images = $this->service->getImages($this->tempDir, '/assets/images/trip/');

        $this->assertSame([
            [
                'src' => '/assets/images/trip/a-first_shot.jpeg',
                'thumb' => '/assets/images/trip/a-first_shot.jpeg',
                'alt' => 'A First Shot',
                'title' => 'A First Shot',
            ],
            [
                'src' => '/assets/images/trip/b_second-shot.JPG',
                'thumb' => '/assets/images/trip/b_second-shot.JPG',
                'alt' => 'B Second Shot',
                'title' => 'B Second Shot',
            ],
            [
                'src' => '/assets/images/trip/c.webp',
                'thumb' => '/assets/images/trip/c.webp',
                'alt' => 'C',
                'title' => 'C',
            ],
            [
                'src' => '/assets/images/trip/d.gif',
                'thumb' => '/assets/images/trip/d.gif',
                'alt' => 'D',
                'title' => 'D',
            ],
        ], $images);
    }

    public function testFlatGalleryFilenameWithSpaceIsEncodedInSrc(): void
    {
        $this->touchFiles(['trip/my photo.jpg']);

        $images = $this->service->getImages($this->tempDir, 'trip');

        $this->assertSame('/trip/my%20photo.jpg', $images[0]['src']);
        $this->assertSame('My Photo', $images[0]['title']);
    }

    public function testEventFiresOnceWithCleanGalleryPathAndLocalFiles(): void
    {
        $this->touchFiles([
            'trip/a.jpg',
            'trip/notes.txt',
            'trip/sub/b.png',
        ]);
        $listener = $this->addListener([]);

        $this->service->getImages($this->tempDir, '/trip/');

        $this->assertCount(1, $listener->received);
        $event = $listener->received[0];
        $this->assertSame('trip', $event->galleryPath);
        $files = $event->files;
        sort($files);
        $this->assertSame(['a.jpg', 'notes.txt', 'sub/b.png'], $files);
    }

    public function testListenerAddedFileAppearsWithEncodedSrcTitleAndSortOrder(): void
    {
        $this->touchFiles(['trip/b.jpg', 'trip/d.jpg']);
        $this->addListener(['a-first_one.jpg', 'c second.png']);

        $images = $this->service->getImages($this->tempDir, 'trip');

        $this->assertSame(
            ['/trip/a-first_one.jpg', '/trip/b.jpg', '/trip/c%20second.png', '/trip/d.jpg'],
            $this->srcs($images)
        );
        $this->assertSame('A First One', $images[0]['title']);
        $this->assertSame('A First One', $images[0]['alt']);
        $this->assertSame('/trip/a-first_one.jpg', $images[0]['thumb']);
        $this->assertSame('C Second', $images[2]['title']);
    }

    public function testListenerPriorityDoesNotAffectResult(): void
    {
        $this->touchFiles(['trip/b.jpg']);
        $this->addListener(['a.jpg'], 0);
        $this->addListener(['c.jpg'], 999);

        $images = $this->service->getImages($this->tempDir, 'trip');

        $this->assertSame(['/trip/a.jpg', '/trip/b.jpg', '/trip/c.jpg'], $this->srcs($images));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unsafeEntries(): array
    {
        return [
            'parent traversal' => ['../x.jpg'],
            'nested traversal' => ['a/../../x.jpg'],
            'absolute path' => ['/x.jpg'],
            'backslash' => ['a\\b.jpg'],
            'empty segment' => ['a//b.jpg'],
            'dot segment' => ['./x.jpg'],
            'trailing slash segment' => ['a/.jpg/'],
            'empty string' => [''],
            'control character' => ["a\x01b.jpg"],
            'newline' => ["a\nb.jpg"],
            'nul byte' => ["a\0.jpg"],
            'delete character' => ["a\x7Fb.jpg"],
            'invalid utf-8' => ["a\xFF.jpg"],
            'non-image extension' => ['song.mp3'],
            'no extension' => ['jpg'],
            'integer' => [42],
            'null' => [null],
            'array' => [['x.jpg']],
        ];
    }

    #[DataProvider('unsafeEntries')]
    public function testListenerAddedUnsafeOrNonImageEntriesAreDropped(mixed $entry): void
    {
        $this->touchFiles(['trip/ok.jpg']);
        $this->addListener([$entry]);

        $images = $this->service->getImages($this->tempDir, 'trip');

        $this->assertSame(['/trip/ok.jpg'], $this->srcs($images));
    }

    public function testEntryBothOnDiskAndAddedByListenerAppearsOnce(): void
    {
        $this->touchFiles(['trip/a.jpg', 'trip/sub/b.jpg']);
        $this->addListener(['a.jpg', 'sub/b.jpg', 'a.jpg', 'c.jpg', 'c.jpg']);

        $images = $this->service->getImages($this->tempDir, 'trip');

        $this->assertSame(['/trip/a.jpg', '/trip/c.jpg', '/trip/sub/b.jpg'], $this->srcs($images));
    }

    public function testEventFiresWhenDirectoryMissingAndListenerImagesAreReturnedWithoutWarning(): void
    {
        $listener = $this->addListener(['a.jpg', 'sub/b.png']);

        $images = $this->service->getImages($this->tempDir, 'gone');

        $this->assertCount(1, $listener->received);
        $this->assertSame('gone', $listener->received[0]->galleryPath);
        $this->assertSame([], $listener->received[0]->files);
        $this->assertSame(['/gone/a.jpg', '/gone/sub/b.png'], $this->srcs($images));
        $this->assertSame([], $this->warnings());
    }

    public function testMissingDirectoryWithoutListenersReturnsEmptyAndLogsWarning(): void
    {
        $images = $this->service->getImages($this->tempDir, 'gone');

        $this->assertSame([], $images);
        $warnings = $this->warnings();
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('Gallery path not found: ' . $this->tempDir . '/gone', $warnings[0]);
    }

    public function testMissingDirectoryWithListenerAddingOnlyInvalidEntriesLogsWarning(): void
    {
        $this->addListener(['../x.jpg', 'song.mp3']);

        $images = $this->service->getImages($this->tempDir, 'gone');

        $this->assertSame([], $images);
        $this->assertCount(1, $this->warnings());
    }

    public function testExistingEmptyDirectoryReturnsEmptyWithoutWarning(): void
    {
        mkdir($this->tempDir . '/empty');

        $this->assertSame([], $this->service->getImages($this->tempDir, 'empty'));
        $this->assertSame([], $this->warnings());
    }

    public function testNestedFileSrcIncludesSubfolder(): void
    {
        $this->touchFiles(['trip/day one/IMG_1.jpg', 'trip/top.jpg']);

        $images = $this->service->getImages($this->tempDir, 'trip');

        $this->assertSame(
            ['/trip/day%20one/IMG_1.jpg', '/trip/top.jpg'],
            $this->srcs($images)
        );
        $this->assertSame('IMG 1', $images[0]['title']);
    }

    public function testGalleryPathWithSpaceIsEncodedPerSegment(): void
    {
        $this->touchFiles(['my photos/summer trip/a.jpg']);

        $images = $this->service->getImages($this->tempDir, 'my photos/summer trip');

        $this->assertSame('/my%20photos/summer%20trip/a.jpg', $images[0]['src']);
        $this->assertSame('/my%20photos/summer%20trip/a.jpg', $images[0]['thumb']);
    }

    public function testSpecialCharactersInNamesAreEncoded(): void
    {
        $this->touchFiles(['trip/a&b"c#d.jpg']);

        $images = $this->service->getImages($this->tempDir, 'trip');

        $this->assertSame('/trip/a%26b%22c%23d.jpg', $images[0]['src']);
    }

    public function testIsValidGalleryPathMatchesGetImagesRejection(): void
    {
        $this->assertTrue($this->service->isValidGalleryPath('assets/images/trip'));
        $this->assertTrue($this->service->isValidGalleryPath('/trip/'));
        foreach (['', '/', '..', 'a/../b', 'a/./b', 'a//b', 'a\\b', "a\x01b"] as $path) {
            $this->assertFalse($this->service->isValidGalleryPath($path), $path);
        }
    }
}
