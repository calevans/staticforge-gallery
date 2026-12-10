# PhotoGallery Feature

The **PhotoGallery** feature for StaticForge allows you to easily embed responsive, justified image galleries into your static site. It leverages the power of [Justified Gallery](http://miromannino.github.io/Justified-Gallery/) and [Magnific Popup](https://dimsemenov.com/plugins/magnific-popup/) to provide a seamless and beautiful viewing experience.

## Overview

This feature scans a specified directory for images and generates the necessary HTML, CSS, and JavaScript to display them in a grid layout. It automatically handles asset injection and script initialization, making it a "drop-in" solution for image galleries.

## Installation

To install the PhotoGallery feature, require it via Composer in your StaticForge project:

```bash
composer require calevans/staticforge-gallery
```

Once installed, the feature will be automatically discovered by StaticForge.

## Usage

The feature registers a `[[gallery]]` shortcode that you can use in your Markdown content.

### Basic Usage

To display a gallery of images located in `content/assets/images/vacation`, use the following shortcode. Note that the `id` attribute is required and must be unique for each gallery on a page:

```markdown
[[gallery path="assets/images/vacation" id="my-vacation-gallery"]]
```

### Customizing the Layout

You can customize the appearance of the gallery using additional attributes:

```markdown
[[gallery path="assets/images/portfolio" id="portfolio-gallery" rowHeight="250" margins="15" lastRow="justify"]]
```

### Available Attributes

| Attribute | Description | Default |
|-----------|-------------|---------|
| `path` | **Required**. The path to the directory containing your images, relative to your source directory (e.g., `assets/images/my-gallery`). | N/A |
| `id` | **Required**. A unique identifier for the gallery (e.g., `vacation-pics`). | N/A |
| `rowHeight` | The preferred height of rows in pixels. | `200` |
| `margins` | The margin between images in pixels. | `10` |
| `lastRow` | How to handle the last row. Options: `nojustify`, `justify`, `hide`, `center`, `right`, `left`. | `nojustify` |
| `limit` | The number of images to show initially. A "Load More" button will appear if there are more images. | `20` |

## Technical Details

### Asset Management

The feature is designed to copy its assets (CSS and JS files) to your output directory, listening to the `POST_LOOP` event to copy files from `src/assets/vendor` to `[OUTPUT_DIR]/assets/vendor/gallery`. However, the current Shortcode implementation utilizes **CDNs** (cdnjs.cloudflare.com) for Justified Gallery, Magnific Popup, and jQuery to ensure fast loading and reliability.

### Shortcode Processing

When the `[[gallery]]` shortcode is encountered, the `GalleryService` scans the provided `path` for supported image files (`jpg`, `jpeg`, `png`, `gif`, `webp`). It generates the initial HTML structure and registers the necessary CSS and JavaScript files from CDNs. If the number of images exceeds the `limit`, it automatically generates a "Load More" button and handles the pagination logic via JavaScript. Finally, it appends an initialization script to the output to activate the gallery and lightbox.

### Dependencies

This feature relies on **jQuery**, **Justified Gallery** (v3.8.1), and **Magnific Popup** (v1.1.0) which are loaded via CDN.

## Events

### `GALLERY_COLLECT_IMAGES`

Fired by `GalleryService::getImages()` once for each `[[gallery]]` shortcode, during PRE_RENDER. The event class is `Calevans\Gallery\Events\CollectImagesEvent` (name also available as `CollectImagesEvent::NAME`).

| Property | Description |
|----------|-------------|
| `galleryPath` (`string`, read-only) | Source-relative gallery path, no leading or trailing slash, after legacy `assets/images/` resolution. |
| `files` (`list<string>`) | `/`-separated paths relative to the gallery directory. Starts with the image and non-image files found on disk. |

Listeners append paths relative to the gallery directory and never remove entries. Listener priority does not matter. The event fires even when the gallery directory does not exist, so a listener can supply files that are not on disk. The "Gallery path not found" warning is logged only if no images remain after the event.

After the event the gallery drops every entry that is not a string or not a safe relative path (empty, leading `/`, a `\`, control characters, invalid UTF-8, or an empty, `.` or `..` segment), drops entries whose extension is not `jpg`, `jpeg`, `png`, `gif` or `webp`, removes duplicates, builds the entries and sorts them by `src`. Rejected and skipped entries are not an error: the remaining images are still shown.

## Release Notes

### 3.1.0

Behaviour changes:

* A nested image's `src` now includes its subfolder.
* Path segments in `src` are percent-encoded.
* Gallery paths containing `/` alone, `.`, `..`, empty segments or backslashes are refused; the shortcode shows an "Invalid gallery path" error.
* File names with control characters or invalid UTF-8 are skipped.
* `id` must match `^[A-Za-z][A-Za-z0-9_-]*$`.
* `lastRow` is restricted to justifiedGallery's values (`justify`, `nojustify`, `left`, `center`, `right`, `hide`); anything else becomes `nojustify`.
* The lightbox caption is shown as text, not HTML.

Changes:

* Added the `GALLERY_COLLECT_IMAGES` event (see Events).
* Fixed: images in a subfolder now get their real subfolder in `src` (3.0.1 dropped it, which broke the links).
* Changed: every segment of the gallery path is URL-encoded in `src`, so a path containing a space or other special characters now yields a valid URL.
* Fixed: the "Load More" data is JSON-encoded with unescaped slashes (and `JSON_HEX_*` flags so `</script>` cannot break out), so URL rewriters can match the paths.
* Fixed: "Load More" builds its links and images with jQuery `attr()` instead of string concatenation, so file names containing `"` or `<` cannot inject markup.
* `GalleryService` now takes an `EventManager` as its second constructor argument.

## License

This project is licensed under the MIT License.
