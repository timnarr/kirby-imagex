# Changelog

All notable changes to this project will be documented in this file.

## [0.6.0] - December 8, 2026

First stable release for Kirby 6. Install it with `composer require timnarr/kirby-imagex:^0.6`. For Kirby 5, stay on `0.5.x`. This release combines `0.6.0-beta.1` to `0.6.0-beta.4` and contains breaking changes: see the **Breaking** entries and the migration guide below. If you're updating from a beta, see "Changes since the betas" at the end.

### Added
- New `preload` snippet option: adds `<link rel="preload" as="image">` elements with `imagesrcset`/`imagesizes` for critical images, e.g. your LCP image, to the `imagex-preloads` template stack. One format per source (respecting `compareFormats`), and art-directed sources get mutually exclusive `media` conditions, so only the image `<picture>` actually uses is fetched. The exclusions use the Media Queries Level 4 range syntax where possible: `(width >= 800px)` and `(min-width: 800px)` are negated as `(width < 800px)`. `preload: true` sets `loading` to `'eager'`; an explicit `'loading' => 'lazy'` throws. The links copy `crossorigin` and `referrerpolicy` from the `<img>`, so the browser can reuse the preloaded file, e.g. for images from a CDN.
- New public `Imagex::getPreloadLinks()` getter. The `imagex-picture-json` snippet outputs the links under the new top-level `preloadLinks` key.
- New `inlineStyles` snippet option: renders the image's `<style>` element right before the `<picture>` instead of pushing it into the `imagex-styles` stack. For HTML without a `<head>`, e.g. a route returning a fragment for "load more" or htmx. New public `Imagex::rendersStylesInline()` getter.
- New `sizes` option: the `sizes` of the `<img>` and every `<source>` (and the `imagesizes` of preload links), e.g. `'sizes' => '(width >= 800px) 50vw, 100vw'`. A `<source>` doesn't inherit the `<img>`'s `sizes`, so it previously had to be set twice, via `attributes.img` and `attributes.sources`. A `sizes` in `attributes` still overrides it for that element.
- New `formats` snippet option: overrides the global `formats` for a single image, e.g. `['webp']` for animated GIFs (Kirby converts them to a still AVIF) or `[]` for no modern formats. `null` (default) uses the global option.
- The global options `customLazyLoading`, `relativeUrls` and `srcsetInImg` can now be overridden per image with the snippet option of the same name, like `formats`. `null` (default) uses the global option.
- New format `'original'` in `formats`: adds a `<source>` in the image's own format (e.g. JPEG), using the base srcset preset, at that position in the order, e.g. `'formats' => ['avif', 'webp', 'original']`. It replaces `addOriginalFormatAsSource` and the undocumented `'originalformat'`, see "Changed".
- `compareFormats` accepts a weights preset or array instead of `true`, e.g. `'compareFormats' => 'desktop'`, to compare with other weights than the global `compareFormatsWeights`.
- `nonce` accepts `true` for Kirby's nonce (`$kirby->nonce()`), and can be set globally via `timnarr.imagex.nonce`, so a strict CSP doesn't need the nonce passed to every image. `false` turns it off for one image.
- New `$file->imagex($options)` file method: creates an `Imagex` instance for the file with the same options as the snippets. Echo it to render the `<picture>` (via the `imagex-picture` snippet, including your own override), or use `toArray()`/`json_encode()` for the JSON data. Unlike the snippets, it only gets the options you pass: unknown options throw, and controller variables named like an option (e.g. `$ratio`, `$image`) are never picked up, which Kirby otherwise passes to every snippet.
- New public `Imagex::toArray()`: everything needed to render the `<picture>`, in the structure of the `imagex-picture-json` snippet, e.g. to return it from a Kirby route. `Imagex` also implements `JsonSerializable`, so `json_encode($imagex)` returns the snippet's JSON.
- Ratios may have spaces around the slash, like in CSS: `'16 / 9'`.

### Changed
- **Breaking:** Kirby 6 is now required (`extra.kirby.compatible` is `^6.0`). Kirby 5 is no longer supported. A `conflict` with `getkirby/cms` < 6.0 keeps Composer from installing this version into a Kirby 5 project. Migration: upgrade your site to Kirby 6, or stay on `0.5.x` while you are on Kirby 5.
- **Breaking:** PHP 8.3 is now the minimum version (Kirby 6 requires it). PHP 8.3–8.6 are supported, PHP 8.2 no longer.
- **Breaking:** The `imagex-picture` snippet pushes its `<style>` element (art-direction and focus styles) into the template stack `imagex-styles` and its preload links into `imagex-preloads`, so you can place them separately, e.g. preload links before your stylesheets. Styles are no longer rendered next to the `<picture>`. Migration: output `<?php stack('imagex-preloads') ?>` and `<?php stack('imagex-styles') ?>` in your `<head>`. The names are available as `Imagex::PRELOAD_STACK` and `Imagex::STYLE_STACK`. For HTML without a `<head>`, use `inlineStyles`.
- **Breaking:** `fetchpriority="high"` is only added to the `<img>` of images with `preload`, no longer to every eager image. Several eager images above the fold with high priority competed with the actual LCP image. Migration: use `preload` for your LCP image. To keep the old behavior for an image, set `'fetchpriority' => 'high'` in `attributes.img`.
- **Breaking:** Renamed the global option `noSrcsetInImg` to `srcsetInImg` (no double negation like `noSrcsetInImg: false`), and the `<img>` no longer gets a `srcset` by default: `srcsetInImg` defaults to `false`, so the `<img>` only gets a `src` with the smallest width. Every browser that supports WebP uses a `<source>`, so the third `srcset` was only extra HTML. Migration: with `formats` `[]` or without a format every browser supports, e.g. only `['avif']`, set `'srcsetInImg' => true`, globally or per image. Otherwise the `<img>` only shows the smallest width. The old name still works with its old meaning, with a deprecation warning in debug mode, and will be removed in a future release.
- **Breaking:** New structure for the `imagex-picture-json` output. `sources` moved from `picture.sources` to the top level, so `picture`, `img` and every source are plain attribute objects that can be spread onto their element (previously `picture` mixed its attributes with the `sources` list). `artDirectionStyles` and `preloadLinks` are always present: an empty string and an empty list when there's nothing to output (previously `artDirectionStyles` was left out). The structure is now defined by `Imagex::toArray()`. Migration: see "Migration Guide" below.
- **Breaking:** `thumbRatio()` throws an `InvalidArgumentException` when `height` is passed. The height is derived from the ratio, so it was overwritten silently. Migration: remove `height` and pass a `width`.
- **Breaking:** An `artDirection` entry using a file Kirby can't resize (e.g. an SVG), directly via its own `image` or by falling back to the main image, now throws a descriptive `InvalidArgumentException`. Previously it rendered `<source>` elements that repeated the original file under every width and format. Migration: give the entry its own resizable `image` (JPEG, PNG, WebP, AVIF …), or leave out `artDirection` for such files.
- Lazy images without a `sizes` option get `sizes="auto, 100vw"` on the `<img>` and every `<source>`. The `<source>` elements only get it while the `<img>` has it, e.g. not with a `sizes` in `attributes.img`. The browser then uses the width the image is laid out with instead of the whole viewport and doesn't load a larger file than needed; browsers without support use `100vw` as before. Eager images, preload links and custom lazy loading don't get it, since `auto` only works with `loading="lazy"`.
- The generated `id` of the `<img>` (for art-direction and focus styles) is derived from the image and its options instead of being random, so the HTML and JSON only change when the content does. Random ids changed on every uncached request, which defeated ETags and CDN validators. Repeats of the same image with the same options on a page get `-2`, `-3` ….
- Renamed the snippet option `srcset` to `preset`: it's the name of a srcset preset, and `srcset` was easy to mix up with the HTML attribute in `attributes.img.srcset`. Migration: `'srcset' => 'my-srcset'` becomes `'preset' => 'my-srcset'`. If both names are passed, `preset` wins and `srcset` is ignored, e.g. a controller variable `$srcset` that Kirby passes to every snippet.
- Renamed the snippet option `focus` to `focusPoint`: `focus: true` read like keyboard focus, and the option applies the image's focus point. Migration: `'focus' => true` becomes `'focusPoint' => true`. If both names are passed, `focusPoint` wins.
- Renamed the global option `customLazyloading` to `customLazyLoading` (camelCase). Migration: `'customLazyloading' => true` becomes `'customLazyLoading' => true`.
- Renamed the format `'originalformat'` to `'original'`.
- Deprecated `addOriginalFormatAsSource`: it did the same as `'original'` in `formats`. Migration: `'addOriginalFormatAsSource' => true` becomes `'formats' => ['avif', 'webp', 'original']`.
- All renamed and deprecated options and values above (`srcset`, `focus`, `customLazyloading`, `noSrcsetInImg`, `'originalformat'`, `addOriginalFormatAsSource`) still work, with a deprecation warning in debug mode, and will be removed in a future release.
- Errors for `ratio`, `preset`, `focusPoint` and `preload` follow the `Option 'x' must be …` format of the other options, and name a deprecated option as you passed it, e.g. `Option 'focus' (now 'focusPoint') must be a boolean`. Errors for invalid weights name the option they come from, e.g. `Option 'compareFormats' has an unknown weights preset 'mobil'`.
- README, examples and error messages use the Media Queries Level 4 range syntax, e.g. `(width >= 800px)` instead of `(min-width: 800px)`. Your own `media` strings are output unchanged.
- `Imagex::getSmallestFormatForImage()` is now `protected`. It was `@internal` and only public so tests could override it.
- The internal helper functions moved from the `TimNarr` namespace to `TimNarr\Imagex`, so they can't collide with functions of other `timnarr/*` packages. They are `@internal`; if you called them directly anyway, update the namespace.
- Internal: the option validation and resolution moved from `Imagex` into the new `@internal` class `TimNarr\Imagex\Options`. Behavior and the public API are unchanged. If you extend `Imagex`, its protected properties (`$image`, `$ratio`, `$formats` …) are gone: read them from `$this->options` instead.

### Fixed
- **Bug:** With `compareFormats` and an art-directed `image`, the art-directed image could be ignored. `<source>` elements were grouped by format, so when the art-directed image skipped AVIF but the main image didn't, the default AVIF `<source>` (no `media`) came first and always matched in AVIF browsers. `<source>` elements are now grouped by source: each `artDirection` entry in all its formats, then the main image in all its formats. **The order of `<source>` elements changes for every art-directed `<picture>` with more than one format**; browsers still pick the same image, except in the buggy case above. Migration: if your CSS or JavaScript relies on the position of `<source>` elements, select them by `media` or `type` instead.
- An `artDirection` entry with its own `image` now keeps every format its own comparison keeps, even if `compareFormats` skipped that format for the main image. Previously a format skipped for the main image was skipped for every source.
- Files Kirby can't resize (e.g. SVGs) are rendered as a plain `<img>` with the original file as `src`. Previously every format got a `<source>` listing the original SVG under every width, with a wrong `type` like `image/avif`. `compareFormats` is skipped for them.
- **Bug:** The `imagex-picture-json` snippet output Kirby fields as objects: `'alt' => $image->alt()`, as used in the README, became `"alt": {"value": "…"}`. Attribute values that are `Stringable` (e.g. Kirby fields) are now converted to strings when the `Imagex` instance is created, so the HTML and JSON output get the same value.
- **Bug:** The `imagex-picture-json` snippet left out empty strings, e.g. `alt=""` for decorative images, while the HTML kept them. Attributes in the JSON output are now left out exactly like in the HTML output: `null` and `false` remove an attribute (previously `false` was output as `false`), empty strings are kept.
- `class` and `style` set to `null`, `false` or a Kirby field threw a type mismatch error. `null` and `false` now add nothing, e.g. `'class' => $isActive ? 'active' : null`, and fields are converted to strings. `class` strings are split at any whitespace (tabs, line breaks), not only at spaces.
- **Bug:** `style` declarations without a trailing semicolon ran together when combined, e.g. `'color: red'` in `shared` and `'margin: 0'` in `lazy` became `style="color: red margin: 0"`. Each declaration now ends with a semicolon.
- **Bug:** `thumbRatio()` with `'crop' => false` returned a thumb in the image's own ratio instead of the requested one, e.g. 600×450 for `thumbRatio('16/9', ['width' => 800, 'crop' => false])`. Like in srcset presets, `false` is now replaced with `true`. Crop positions like `'top left'` still work. Migration: for an uncropped thumb, use Kirby's `thumb()` directly.
- A user-supplied `id` of `'0'` on the `<img>` was ignored for the art-direction and focus styles: the CSS targeted a generated id instead.
- `addOriginalFormatAsSource` (or `'original'` in `formats`) no longer adds a second `<source>` of the same type when the image's own format is also a configured format (e.g. a WebP upload with `'webp'` in `formats`). The first one in the `formats` order is kept.

### Migration Guide

#### From 0.5.x to 0.6.0

**1. Upgrade to Kirby 6 and PHP 8.3+**, then run `composer require timnarr/kirby-imagex:^0.6`.

**2. Add the template stacks to your `<head>`**

The `<style>` element for art-direction and focus styles is no longer rendered next to the `<picture>`, and preload links need a place too:
```php
<head>
  <?php stack('imagex-preloads') ?>
  <!-- your stylesheets -->
  <?php stack('imagex-styles') ?>
</head>
```
For HTML without a `<head>`, e.g. a fragment returned from a route, pass `'inlineStyles' => true` to the snippet.

**3. Preload your LCP image**

Eager images no longer get `fetchpriority="high"`. Add `'preload' => true` to your LCP image instead: it gets `fetchpriority="high"`, a preload link and `loading="eager"`.

**4. Check `srcsetInImg`**

The `<img>` only gets a `src` with the smallest width. If you use `formats` `[]` or only formats not every browser supports (e.g. only `['avif']`), set `'srcsetInImg' => true` globally or per image. `'noSrcsetInImg' => true` can be removed.

**5. Update code reading the JSON output**

```js
// Before
const { sources, ...pictureAttributes } = data.picture;
if (data.artDirectionStyles) { /* inject */ }

// After
const pictureAttributes = data.picture;
const sources = data.sources;
if (data.artDirectionStyles !== '') { /* inject */ }
if (data.preloadLinks.length) { /* add links */ }
```

**6. Rename deprecated options** (optional, the old names still work with a deprecation warning in debug mode)

| Before | After |
|---|---|
| `'srcset' => 'my-srcset'` | `'preset' => 'my-srcset'` |
| `'focus' => true` | `'focusPoint' => true` |
| `'customLazyloading' => true` | `'customLazyLoading' => true` |
| `'noSrcsetInImg' => false` | `'srcsetInImg' => true` |
| `'addOriginalFormatAsSource' => true` | `'formats' => ['avif', 'webp', 'original']` |
| `'originalformat'` in `formats` | `'original'` |

**7. Fix new errors**: remove `height` from `thumbRatio()` calls, and give `artDirection` entries for SVGs (or other files Kirby can't resize) their own resizable `image`.

#### Changes since the betas

If you tested a beta, these behaved differently there:
- The `stack` plugin option (beta.1) and `Imagex::getStack()` are removed. The snippet always uses the stacks `imagex-preloads` and `imagex-styles`, see step 2 above. Remove `stack` from your config.
- `preload` no longer requires `loading: 'eager'` and the `stack` option.
- `srcsetInImg` (beta.2) defaults to `false` instead of `true`.
- `'originalformat'` (documented in beta.2) is now `'original'`, and the per-image `addOriginalFormatAsSource` (beta.2) is deprecated.
- The snippet option `compareFormatsWeights` (beta.2) is deprecated: `'compareFormats' => true, 'compareFormatsWeights' => 'desktop'` becomes `'compareFormats' => 'desktop'`. The global option `compareFormatsWeights` stays.
- The snippet option `srcset` is now `preset`, and `focus` is now `focusPoint`.

## [0.5.1] - October 13, 2026

### Changed
- Declare Kirby 5 support via `extra.kirby.compatible` in `composer.json`, so the Kirby plugin directory picks it up.
- README now states the supported Kirby and PHP versions and that Composer is the only supported installation method.

## [0.5.0] - October 02, 2026

### Fixed
- **Bug:** The `imagex-picture-json` snippet crashed with `Call to undefined function transformForJson()`: the helper lives in the `TimNarr` namespace, but the snippet called it unqualified. It now imports the function.
- **Bug:** Art-direction styles applied the wrong `aspect-ratio`/`object-position` when several `media` queries matched at once (e.g. `(min-width: 1200px)` followed by `(min-width: 600px)`). `<picture>` uses the first matching `<source>`, but CSS applies the last matching rule, so the later source's values won. Rules are now emitted in reverse order, and once a property is overridden by any source, every source sets it — including sources that keep the default, which previously inherited another source's value.
- **Bug:** With `customLazyloading: true`, eager images (`loading: 'eager'`) were rendered without a `src` attribute — and, combined with `noSrcsetInImg: true`, without any image URL at all. Eager images now always get `src`.
- **Bug:** `relativeUrls: true` produced broken or absolute URLs on subfolder installs and multi-language sites. It stripped the full `site()->url()` — which includes the subfolder (`/blog/media/…` became `/media/…`) and, on multi-language sites, the language prefix (so nothing matched). Only the origin of Kirby's index URL is stripped now (new `getUrlOrigin()` helper). Hosts that merely share the prefix (`example.com.cdn.net`) are no longer mangled.
- **Bug:** Kirby's shorthand srcset presets (`'default' => [400, 800]` or `[400 => '1x', 800 => '2x']`) crashed with `Cannot use a scalar value as an array`. They are now normalized via the new `normalizeSrcsetPreset()` helper, which also throws a descriptive error for empty presets or entries without a positive `width`.
- `ratio: 'intrinsic'` on an image without readable dimensions (e.g. SVG) now throws a descriptive `InvalidArgumentException` naming the file instead of a bare `DivisionByZeroError`.
- Both snippets now report a missing `image` with the plugin's own `Missing required option: image` error instead of a preceding PHP "undefined variable" warning.
- **Bug:** Flat `attributes` on `artDirection` entries (e.g. `['data-x' => 'y']`) were dropped silently with a PHP warning, and `class`/`style` strings threw a type mismatch error. They are now normalized like `attributes.img`/`picture`/`sources`, so flat and structured attributes as well as `class`/`style` strings work everywhere.
- An invalid ratio like `'0/9'` threw a generic `Kirby\Exception\Exception`. It now throws `InvalidArgumentException` like every other validation error. Ratio errors include the offending value, and for `artDirection` entries also the entry index (e.g. `artDirection[0]: Invalid ratio format '16:9'`). Attribute errors on `artDirection` entries carry the index too.
- **Bug:** A user-supplied `<img>` `id` starting with a digit (e.g. a UUID) or containing characters like `.` or `:` produced an invalid `#id` selector in the art-direction styles, which browsers silently dropped. The id is now escaped via the new `escapeCssIdentifier()` helper (CSSOM `CSS.escape()` semantics, plus hex-escaping `<`/`>` so it can't close the `<style>` element).
- **Bug:** For images that already are in one of the configured `formats` (e.g. a WebP upload with `formats: ['avif', 'webp']`), the `<img>` used the format preset (`my-srcset-webp`) instead of the base preset (`my-srcset`), including its quality settings. Srcset presets are now resolved by preset name, so the `<img>` always uses the base preset, as documented.

### Added
- New `nonce` snippet option for strict Content Security Policies. It is added to the generated `<style>` element, and the `focus` styles move from the `<img>`'s `style` attribute into that element as an `#id` rule (CSP nonces don't cover `style` attributes). New `Imagex::getNonce()` getter.
- Integration tests for the `Imagex` class (`tests/imagexTest.php`), running against a real Kirby instance with generated fixture images. `tests/bootstrap.php` now registers the plugin once for the whole run.

### Changed
- **BREAKING:** Unknown options now throw an `InvalidArgumentException` listing the allowed ones. This covers top-level `Imagex` options (e.g. `ration`) and `attributes` keys other than `img`, `picture` and `sources` (e.g. `image`). Previously both were ignored silently. Migration: fix the misspelled key. A misspelled snippet option is still ignored, because the snippets only forward known options.
- Invalid `class`/`style` attribute types (e.g. an integer) now throw when the `Imagex` instance is created rather than when its attributes are read.
- The option defaults now live in the `Imagex` class only, so the snippets no longer repeat them. `new Imagex(['image' => $file])` now works with the same defaults as the snippets, and options passed as `null` fall back to the default. Previously `ratio`, `srcset` and `compareFormats` were required when using the class directly.
- The helper functions in the `TimNarr` namespace, as well as `Imagex::getSmallestFormatForImage()`, are now marked `@internal`. They are not part of the public API and may change in any release. The README has a new "Public API" section listing what is covered by semantic versioning.
- **BREAKING:** Attributes that mix flat keys with `shared`/`eager`/`lazy` keys (e.g. `['class' => 'x', 'lazy' => [...]]`) now throw an `InvalidArgumentException`. Previously the flat keys were dropped silently. Migration: move the flat keys into `shared`.
- **BREAKING:** `artDirection` entries are validated at construction time. Each entry must have a non-empty `media` string (a `<source>` without `media` always matches, so the default image was never used), only the keys `media`, `ratio`, `image` and `attributes` are accepted, `image` must be a `Kirby\Cms\File` or `null` (still falls back to the main image), and `ratio` must be valid. Migration: add a `media` condition to every entry and fix typos in keys.
- The main `ratio` is now validated at construction time instead of on first render.
- **BREAKING:** The `relativeUrls` plugin option must be a boolean. A non-boolean value (e.g. `1` or a string from `env()`) was previously coerced silently and now throws an `InvalidArgumentException`. Migration: set it to `true` or `false`.
- The plugin options `formats`, `compareFormatsWeights`, `customLazyloading`, `addOriginalFormatAsSource`, `noSrcsetInImg` and `relativeUrls` are type-checked at construction time, throwing a descriptive `InvalidArgumentException` instead of a `TypeError`.
- All srcset preset errors (missing `thumbs.srcsets`, missing base or format preset, malformed preset) and the `compareFormats` "not enough formats" error are now thrown at construction time as `InvalidArgumentException`. Previously a missing `thumbs.srcsets` config crashed with a `TypeError`, and some errors only surfaced during rendering.
- All PHP files declare `strict_types`, enforced by php-cs-fixer's `declare_strict_types` rule.

### Performance
- Ratio-based srcset presets are memoized per `Imagex` instance instead of going through the persistent cache. They were resolved for the `<img>`, every format and every art-directed source — each time re-validating the config, JSON-encoding and hashing it, and reading a cache file for what is plain arithmetic. Existing `srcset-config-*` cache entries are no longer used and can be removed by flushing the plugin cache.
- The `compareFormats` result is memoized per image and ratio on top of the persistent cache; it was looked up once per format for every art-directed source.
- Srcset presets are resolved, normalized and validated once in the constructor (previously checked twice and rebuilt on every call).

### Removed
- **BREAKING:** `Imagex::getSmallestFormat()`. It was an unused wrapper around `getSmallestFormatForImage()` without arguments. Migration: call `getSmallestFormatForImage()` instead (now `@internal`).
- **BREAKING:** `srcHandler()` helper. Its only job — dropping `src` for custom lazy loading — is now a plain default attribute in `Imagex::getImgAttributes()`; user-supplied `src` overrides are handled by `mergeHTMLAttributes()` as for every other attribute. Migration: none for snippet users; if you called it directly, set `src` via `attributes.img` instead.

### Migration Guide

#### From 0.4.x to 0.5.0

Most setups need no changes. 0.5.0 validates options up front and throws where 0.4.x silently ignored mistakes, so an upgrade surfaces misconfigurations that were already there. Go through these points; each error message names the offending option and the valid alternatives.

**1. Add a `media` condition to every `artDirection` entry**

An entry without `media` always matched, so the default image was never shown. It now throws.
```php
// Before
'artDirection' => [
  ['ratio' => '21/9', 'image' => $wideImage],
],

// After
'artDirection' => [
  ['media' => '(min-width: 800px)', 'ratio' => '21/9', 'image' => $wideImage],
],
```
Only the keys `media`, `ratio`, `image` and `attributes` are accepted; a typo like `ratios` now throws instead of being ignored.

**2. Don't mix flat and structured attributes**

Flat keys next to `shared`/`eager`/`lazy` were dropped silently. Move them into `shared`:
```php
// Before
'attributes' => [
  'img' => [
    'class' => 'hero',
    'lazy' => ['data-sizes' => 'auto'],
  ],
],

// After
'attributes' => [
  'img' => [
    'shared' => ['class' => 'hero'],
    'lazy' => ['data-sizes' => 'auto'],
  ],
],
```

**3. Fix unknown option and `attributes` keys**

`attributes` only accepts `img`, `picture` and `sources` (e.g. `image` throws). When you use the `Imagex` class directly, misspelled options like `ration` throw too. Misspelled snippet options are still ignored.

**4. Set `relativeUrls` to a real boolean**
```php
// Before
'timnarr.imagex.relativeUrls' => env('RELATIVE_URLS'), // e.g. '1'

// After
'timnarr.imagex.relativeUrls' => env('RELATIVE_URLS') === '1',
```

**5. Only if you call PHP internals directly**

- `Imagex::getSmallestFormat()` was removed. Use `getSmallestFormatForImage()`.
- The `srcHandler()` helper was removed. Set `src` via `attributes.img` instead.
- The helper functions in the `TimNarr` namespace and `Imagex::getSmallestFormatForImage()` are now `@internal` and may change in any release. See "Public API" in the README for what is covered by semantic versioning.

## [0.4.0] - September 04, 2026

### Added
- New `focus` snippet option (default `false`). Applies Kirby's native `focus` content field (the same one `thumb(['crop' => true])` already uses for cropping) as `object-position` on the `<img>`, plus `object-fit: cover`. Falls back to `'center'` when no focus point is set. New `resolveFocusValue()` helper, backed by a new `isValidCssPositionValue()` validator: since `focus` is Panel-editable content rather than developer-controlled input, its value is validated against the shape `object-position` actually accepts before being embedded in generated CSS, falling back to `'center'` on anything else — closing a CSS/HTML-injection path into the `<style>` tag described below.
- New `Imagex::getArtDirectionStyles()` method. `artDirection` sources only ever control which thumbnail the browser picks — the rendered `<img>` keeps the base `ratio`/focus point regardless of which source matched. This method returns `@media`-scoped `!important` CSS (targeting the `<img>`'s `id`, auto-generated unless one is set via `attributes.img`) for every `artDirection` entry whose `ratio` or (with `focus` enabled) `image` actually differs from the default, so the `<img>` stays visually in sync with the active source. The `imagex-picture` snippet renders this automatically in a `<style>` tag; `imagex-picture-json` exposes it as the `artDirectionStyles` key. Result is memoized per instance. The `id` lookup checks the active loading mode before falling back to `shared`, matching `getImgAttributes()`'s own resolution order.
- New `tests/bootstrap.php`, wired up via `phpunit.xml`'s `bootstrap` attribute. Sets `Kirby\Cms\App::$enableWhoops = false` — needed now that `resolveFocusValue()` is tested against a real `Kirby\Cms\File`, which lazily bootstraps a default `App` instance for blueprint resolution and would otherwise register Whoops as a global error/exception handler for the rest of the test run.

### Fixed
- **Bug:** `compareFormats` could serve a larger, non-optimal format when 3+ formats were configured (e.g. `formats: ['avif', 'webp']` combined with `addOriginalFormatAsSource: true`). The format-skip logic only skipped the format immediately preceding the smallest one, not every format before it, so browsers could still pick a larger format listed earlier. Fixed by extracting the (already-correct) skip logic used for art-directed sources into a shared `isFormatSkippable()` helper, now used by both the default and art-directed source paths.
- `Imagex` constructor now validates `ratio`, `srcset`, and `compareFormats` the same way it already validates `image` and `loading`, throwing a descriptive `InvalidArgumentException` instead of a generic `TypeError` when instantiated directly with missing/invalid options.

### Changed
- `srcHandler()` now accepts an optional `$customLazyloading` override parameter instead of always re-reading the `timnarr.imagex.customLazyloading` config option; `Imagex` passes its already-cached value.

## [0.3.0] - August 03, 2026

### Changed
- **BREAKING:** Minimum PHP version raised from 8.1 to 8.2 — PHP 8.1 reached end of life in November 2025
- Added PHP 8.5 to the supported version range; CI now runs the full lint/test suite on 8.4–8.5 and a dependency-resolution/syntax compatibility check on 8.2–8.3 (phpunit ^13 itself requires PHP >=8.4)
- Update Dev-Dependencies

## [0.2.0] - April 06, 2026
[0.2.0]: https://github.com/timnarr/kirby-imagex/compare/0.1.4...HEAD

### Added
- New `thumbRatio()` file method — generates a thumb with dimensions derived from an aspect ratio string (e.g. `'16/9'`) or `'intrinsic'`. Accepts an optional array of thumb options (`width`, `quality`, `format`, etc.). `crop` defaults to `true`. Useful for overriding the `src` attribute in Imagex while keeping the ratio consistent with the rest of the image.
- New `loading` option with values `'eager'` or `'lazy'` (replaces `critical`)
- Automatic `fetchpriority="high"` when `loading: 'eager'` (overridable via `attributes.img`)
- Default `decoding="async"` attribute (overridable via `attributes.img`)
- Simplified flat attribute syntax — attributes are auto-converted to `shared` structure
- New `normalizeAttributesStructure()` helper function
- Cache invalidation when `srcset` config changes
- Improved `compareFormats` with weighted multi-sample approach (samples first, middle, last srcset widths)
- Per-image format comparison for art-directed images (each image is compared individually when using different source files)
- New helper functions: `getSampleElements()` and `calculateWeightedFormatSize()`
- New method `getSmallestFormatForImage()` with optional image and ratio parameters
- New `compareFormatsWeights` global config option — controls how sampled file sizes are weighted when `compareFormats` is active. Presets: `'mobile'` (default, 50/30/20), `'desktop'` (20/30/50), `'balanced'` (34/33/33). Custom weights can be passed as an array (must sum to `1.0`)
- New `resolveCompareFormatsWeights()` helper for preset resolution and validation
- Format comparison result is now cached per image — cache key is derived from file ID, last-modified timestamp, ratio, srcset preset, and active formats; auto-invalidates when a file is replaced or updated
- `crop` is automatically set to `true` in srcset entries where the height is ratio-calculated and `crop` is not explicitly configured
- Exception is now thrown when `thumbs.srcsets` is not configured in `config.php`
- New `imagex-picture-json` snippet that returns a JSON structure instead of HTML — useful for headless CMS setups, API endpoints, and JavaScript-driven rendering (accepts the same options as `imagex-picture`)
- New unit tests: 3 tests for `normalizeAttributesStructure()`, 7 tests for `resolveCompareFormatsWeights()`, additional edge case tests for helper functions
- New `coerceClassStyleToArrays()` helper — `class` and `style` attributes now accept both strings and arrays; strings are automatically converted (`class: 'foo bar'` → `['foo', 'bar']`)
- Early srcset preset validation in the `Imagex` constructor — missing format-specific presets (e.g. `my-srcset-avif`) are now detected immediately with a clear error message listing which presets are missing and which are available

### Changed
- **BREAKING:** `critical` option renamed to `loading` with string values `'eager'`/`'lazy'` instead of boolean
- **BREAKING:** `srcsetName` option renamed to `srcset`
- **BREAKING:** `formatSizeHandling` option renamed to `compareFormats`
- **BREAKING:** `imgAttributes`, `pictureAttributes`, `sourcesAttributes` merged into single `attributes` option with `img`, `picture`, `sources` keys
- **BREAKING:** `sourcesArtDirected` renamed to `artDirection`
- `class` and `style` attributes now accept strings in addition to arrays — strings are silently converted (was a hard error before)
- **BREAKING:** `includeInitialFormat` option renamed to `addOriginalFormatAsSource` for clarity — the new name makes explicit that a `<source>` element is added for the image's original format (e.g. `jpeg`, `png`)

- Improved error messages with available options when invalid values are passed
- User-defined attributes always take precedence over Imagex-generated defaults for all attributes — including `src`, `srcset`, `width`, `height`, `loading`, `fetchpriority`, and `decoding`
- `relativeUrls` now also processes user-defined URL attributes (previously only applied to Imagex-generated URLs)

### Fixed
- PHP 8.4 compatibility

### Migration Guide

#### From 0.1.x to 0.2.0

**1. Replace `critical` with `loading`**
```php
// Before
'critical' => true,
'critical' => false,

// After
'loading' => 'eager',
'loading' => 'lazy',
```

**2. Replace `srcsetName` with `srcset`**
```php
// Before
'srcsetName' => 'my-preset',

// After
'srcset' => 'my-preset',
```

**3. Replace `formatSizeHandling` with `compareFormats`**
```php
// Before
'formatSizeHandling' => true,

// After
'compareFormats' => true,
```

**4. Merge attribute options into `attributes`**
```php
// Before
'imgAttributes' => [
  'shared' => ['alt' => 'text', 'sizes' => '100vw'],
  'lazy' => ['class' => ['lazyload']],
],
'pictureAttributes' => [
  'shared' => ['class' => ['my-picture']],
],
'sourcesAttributes' => [
  'shared' => ['sizes' => '100vw'],
],

// After
'attributes' => [
  'img' => [
    'shared' => ['alt' => 'text', 'sizes' => '100vw'],
    'lazy' => ['class' => ['lazyload']],
  ],
  'picture' => [
    'shared' => ['class' => ['my-picture']],
  ],
  'sources' => [
    'shared' => ['sizes' => '100vw'],
  ],
],

// Or use simplified flat syntax (auto-converted to 'shared')
'attributes' => [
  'img' => ['alt' => 'text', 'sizes' => '100vw'],
  'picture' => ['class' => ['my-picture']],
  'sources' => ['sizes' => '100vw'],
],
```

**5. Rename `sourcesArtDirected` to `artDirection`**
```php
// Before
'sourcesArtDirected' => [
  [
    'media' => '(min-width: 800px)',
    'ratio' => '21/9',
    'image' => $wideImage,
  ],
],

// After
'artDirection' => [
  [
    'media' => '(min-width: 800px)',
    'ratio' => '21/9',
    'image' => $wideImage,
  ],
],
```

**6. Remove manual `fetchpriority` for eager images**

`fetchpriority="high"` is now automatically set when `loading: 'eager'`. You can still override it:
```php
'loading' => 'eager',
'attributes' => [
  'img' => [
    'fetchpriority' => 'low', // Override automatic 'high'
  ],
],
```

**7. Remove manual `decoding` if using default**

`decoding="async"` is now set by default. You can still override it:
```php
'attributes' => [
  'img' => [
    'decoding' => 'sync', // Override automatic 'async'
  ],
],
```

**8. `class` attribute — strings are now auto-converted**

The `class` attribute accepts both strings and arrays. Strings are automatically split by whitespace, so no migration is required. Arrays are still recommended for conditional classes:
```php
// Both work
'class' => 'my-image another-class',
'class' => ['my-image', 'another-class'],

// Arrays are still the better choice for conditional classes
'class' => [
  'my-image',
  $isActive ? 'is-active' : null,  // null values are filtered out
],
```

## [0.1.4] - May 28, 2025
[0.1.4]: https://github.com/timnarr/kirby-imagex/releases/tag/0.1.4

Previous stable release.
