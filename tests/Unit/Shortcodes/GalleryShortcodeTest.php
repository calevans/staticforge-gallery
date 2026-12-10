<?php

declare(strict_types=1);

namespace Calevans\Gallery\Tests\Unit\Shortcodes;

use Calevans\Gallery\Events\CollectImagesEvent;
use Calevans\Gallery\Services\GalleryService;
use Calevans\Gallery\Shortcodes\GalleryShortcode;
use Calevans\Gallery\Tests\Support\CallbackListener;
use Calevans\Gallery\Tests\Support\TempDirTrait;
use EICC\StaticForge\Core\AssetManager;
use EICC\StaticForge\Core\EventManager;
use EICC\Utils\Container;
use EICC\Utils\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GalleryShortcodeTest extends TestCase
{
    use TempDirTrait;

    private Container $container;
    private EventManager $events;
    private GalleryShortcode $shortcode;

    protected function setUp(): void
    {
        $this->createTempDir();

        $this->events = new EventManager();
        $service = new GalleryService($this->createStub(Log::class), $this->events);

        $this->container = new Container();
        $this->shortcode = new GalleryShortcode($service);
        $this->shortcode->setContainer($this->container);
    }

    protected function tearDown(): void
    {
        $this->removeTempDir();
    }

    private function configureSourceDir(): void
    {
        $this->container->setVariable('SOURCE_DIR', $this->tempDir);
    }

    /**
     * @return string the JSON literal assigned to the Load-more variable
     */
    private function extractJson(string $html, string $var): string
    {
        $this->assertSame(1, preg_match('/var ' . preg_quote($var, '/') . ' = (.*);\n/', $html, $m));
        return $m[1];
    }

    public function testHandleReturnsErrorIfPathMissing(): void
    {
        $this->assertStringContainsString('Gallery path not specified', $this->shortcode->handle([]));
    }

    public function testHandleReturnsErrorIfSourceDirNotConfigured(): void
    {
        $result = $this->shortcode->handle(['path' => 'test']);

        $this->assertStringContainsString('Source directory not configured', $result);
    }

    public function testHandleReturnsWarningWhenGalleryIsEmpty(): void
    {
        $this->configureSourceDir();

        $result = $this->shortcode->handle(['path' => 'nothing', 'id' => 'g']);

        $this->assertStringContainsString('No images found in gallery: nothing', $result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rejectedPaths(): array
    {
        return [
            'parent segment' => ['../secret'],
            'nested parent' => ['a/../b'],
            'dot segment' => ['a/./b'],
            'empty segment' => ['a//b'],
            'backslash' => ['a\\b'],
        ];
    }

    #[DataProvider('rejectedPaths')]
    public function testRejectedPathShowsErrorNotEmptyGalleryWarning(string $path): void
    {
        $this->configureSourceDir();

        $result = $this->shortcode->handle(['path' => $path, 'id' => 'g']);

        $this->assertStringContainsString('Invalid gallery path', $result);
        $this->assertStringNotContainsString('No images found', $result);
    }

    public function testHandleReturnsErrorWhenIdMissing(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['my-gallery/a.jpg']);

        $result = $this->shortcode->handle(['path' => 'my-gallery']);

        $this->assertStringContainsString('Gallery ID missing or invalid', $result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidIds(): array
    {
        return [
            'quote' => ['g" onmouseover="alert(1)'],
            'selector break' => ['g").remove();//'],
            'leading digit' => ['1g'],
            'space' => ['my gallery'],
        ];
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdIsRefused(string $id): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['my-gallery/a.jpg']);

        $result = $this->shortcode->handle(['path' => 'my-gallery', 'id' => $id]);

        $this->assertStringContainsString('Gallery ID missing or invalid', $result);
        $this->assertStringNotContainsString('<script>', $result);
    }

    public function testRootPathIsRefusedSoNoProtocolRelativeSrcIsProduced(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['a.jpg']);

        $result = $this->shortcode->handle(['path' => '/', 'id' => 'g']);

        $this->assertStringContainsString('Gallery path not specified', $result);
        $this->assertStringNotContainsString('//', $result);
    }

    public function testUnknownLastRowFallsBackToNojustify(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['my-gallery/a.jpg']);

        $result = $this->shortcode->handle(['path' => 'my-gallery', 'id' => 'g', 'lastRow' => 'x\\"+alert(1)+"']);

        $this->assertStringContainsString('lastRow: "nojustify"', $result);
        $this->assertStringNotContainsString('alert', $result);
    }

    public function testLightboxCaptionIsInsertedAsTextNotMarkup(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['my-gallery/a.jpg']);

        $result = $this->shortcode->handle(['path' => 'my-gallery', 'id' => 'g']);

        $this->assertStringContainsString(
            'image: { titleSrc: function (item) { return $("<div>").text(item.el.attr("title") || "").html(); } },',
            $result
        );
    }

    public function testHandleUsesDirectPathIfItExists(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['my-gallery/img.jpg', 'assets/images/my-gallery/other.jpg']);

        $result = $this->shortcode->handle(['path' => 'my-gallery', 'id' => 'g']);

        $this->assertStringContainsString('href="/my-gallery/img.jpg"', $result);
        $this->assertStringNotContainsString('other.jpg', $result);
    }

    public function testHandleFallsBackToAssetsImagesIfDirectPathDoesNotExist(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['assets/images/my-gallery/img.jpg']);

        $result = $this->shortcode->handle(['path' => 'my-gallery', 'id' => 'g']);

        $this->assertStringContainsString('href="/assets/images/my-gallery/img.jpg"', $result);
    }

    public function testEventReceivesGalleryPathAfterLegacyResolution(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['assets/images/my-gallery/img.jpg']);
        $listener = new CallbackListener([]);
        $this->events->registerListener(CollectImagesEvent::NAME, [$listener, 'handle']);

        $this->shortcode->handle(['path' => 'my-gallery', 'id' => 'g']);

        $this->assertCount(1, $listener->received);
        $this->assertSame('assets/images/my-gallery', $listener->received[0]->galleryPath);
    }

    public function testListenerAddedImageIsRenderedWithNoFilesOnDisk(): void
    {
        $this->configureSourceDir();
        mkdir($this->tempDir . '/trip');
        $this->events->registerListener(
            CollectImagesEvent::NAME,
            [new CallbackListener(['remote shot.jpg']), 'handle']
        );

        $result = $this->shortcode->handle(['path' => 'trip', 'id' => 'g']);

        $this->assertStringContainsString(
            '<a href="/trip/remote%20shot.jpg" title="Remote Shot">'
                . '<img src="/trip/remote%20shot.jpg" alt="Remote Shot" /></a>',
            $result
        );
    }

    public function testRegistersStylesAndScriptsWithAssetManager(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['my-gallery/img.jpg']);
        $assetManager = $this->createMock(AssetManager::class);
        $assetManager->expects($this->exactly(2))->method('addStyle');
        $assetManager->expects($this->exactly(3))->method('addScript');
        $this->container->stuff(AssetManager::class, $assetManager);

        $this->shortcode->handle(['path' => 'my-gallery', 'id' => 'g']);
    }

    public function testHandleWithoutAssetManagerStillRendersGallery(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['my-gallery/img.jpg']);

        $result = $this->shortcode->handle(['path' => 'my-gallery', 'id' => 'g']);

        $this->assertStringContainsString('<div class="justified-gallery" id="g">', $result);
    }

    public function testNoLoadMoreWhenAllImagesFitInLimit(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['t/a.jpg', 't/b.jpg']);

        $result = $this->shortcode->handle(['path' => 't', 'id' => 'g', 'limit' => '2']);

        $this->assertStringNotContainsString('Load More', $result);
        $this->assertStringNotContainsString('galleryImages_g', $result);
    }

    public function testLoadMoreJsonKeepsSlashesUnescaped(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['assets/images/t/a.jpg', 'assets/images/t/b.jpg']);

        $result = $this->shortcode->handle(['path' => 'assets/images/t', 'id' => 'g', 'limit' => '1']);

        $json = $this->extractJson($result, 'galleryImages_g');
        $this->assertStringContainsString('"/assets/images/t/b.jpg"', $json);
        $this->assertStringNotContainsString('\/', $json);
        $this->assertSame('/assets/images/t/b.jpg', json_decode($json, true)[0]['src']);
    }

    public function testLoadMoreJsonHexEncodesMarkupCharactersFromFileNames(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['t/a.jpg']);
        $this->events->registerListener(
            CollectImagesEvent::NAME,
            [new CallbackListener(['z<b>.jpg', 'q"\'&.png']), 'handle']
        );

        $result = $this->shortcode->handle(['path' => 't', 'id' => 'g', 'limit' => '1']);

        $json = $this->extractJson($result, 'galleryImages_g');
        foreach (['<', '>', '&', "'"] as $char) {
            $this->assertStringNotContainsString($char, $json);
        }
        $this->assertStringContainsString('\u003C', $json);
        $this->assertStringContainsString('\u0026', $json);

        $titles = array_column(json_decode($json, true), 'title');
        $this->assertContains('Z<b>', $titles);
        $this->assertContains('Q"\'&', $titles);
    }

    public function testScriptClosingTagInTitleCannotBreakOutOfLoadMoreScript(): void
    {
        $service = $this->createStub(GalleryService::class);
        $service->method('isValidGalleryPath')->willReturn(true);
        $service->method('getImages')->willReturn([
            ['src' => '/t/a.jpg', 'thumb' => '/t/a.jpg', 'alt' => 'A', 'title' => 'A'],
            [
                'src' => '/t/b.jpg',
                'thumb' => '/t/b.jpg',
                'alt' => '</script><script>alert(1)</script>',
                'title' => '</script><script>alert(1)</script>',
            ],
        ]);
        $shortcode = new GalleryShortcode($service);
        $shortcode->setContainer($this->container);
        $this->configureSourceDir();

        $result = $shortcode->handle(['path' => 't', 'id' => 'g', 'limit' => '1']);

        $json = $this->extractJson($result, 'galleryImages_g');
        $this->assertStringNotContainsString('</script>', $json);
        $this->assertStringNotContainsString('<', $json);
        $this->assertStringContainsString('\u003C/script\u003E', $json);
        $this->assertSame('</script><script>alert(1)</script>', json_decode($json, true)[0]['title']);
        $this->assertSame(2, substr_count($result, '</script>'));
    }

    public function testLoadMoreJsBuildsElementsWithAttrInsteadOfStringConcatenation(): void
    {
        $this->configureSourceDir();
        $this->touchFiles(['t/a.jpg', 't/b.jpg']);

        $result = $this->shortcode->handle(['path' => 't', 'id' => 'g', 'limit' => '1']);

        $this->assertStringContainsString('$("<a>").attr({href: image.src, title: image.title})', $result);
        $this->assertStringContainsString('$("<img>").attr({src: image.thumb, alt: image.alt})', $result);
        $this->assertStringContainsString('$gallery.append(', $result);
        $this->assertStringNotContainsString('var html', $result);
        $this->assertStringNotContainsString('html +=', $result);
        $this->assertStringNotContainsString("' + image.", $result);
        $this->assertStringNotContainsString('title="\' +', $result);
        $this->assertStringNotContainsString('<a href=', substr($result, (int) strpos($result, 'jQuery(document)')));
    }

    public function testInitialMarkupEscapesHtmlInTitleAndSrc(): void
    {
        $this->configureSourceDir();
        mkdir($this->tempDir . '/t');
        $this->events->registerListener(
            CollectImagesEvent::NAME,
            [new CallbackListener(['a"b<c>.jpg']), 'handle']
        );

        $result = $this->shortcode->handle(['path' => 't', 'id' => 'g']);

        $this->assertStringContainsString('title="A&quot;b&lt;c&gt;"', $result);
        $this->assertStringNotContainsString('title="A"b', $result);
    }
}
