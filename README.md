![Kirby Imagex Banner](/.github/imagex-banner.png)

# Kirby Imagex
**Modern images for Kirby CMS.** Imagex renders responsive `<picture>` elements with AVIF and WebP sources, in any aspect ratio, from a single srcset preset.

**Requirements:** Kirby 6 · PHP 8.3–8.6 (for Kirby 5 use [v0.5.x](https://github.com/timnarr/kirby-imagex/releases/tag/0.5.1))

## Features
- 📐 Any aspect ratio from one srcset preset: switching from `16/9` to `1/1` is a one-line change.
- 🌠 Art direction: a different ratio or image per media condition, with the `<img>` kept in sync.
- ⚡️ Modern formats like AVIF and WebP, optionally only where they're actually smaller.
- 🚀 Fast LCP images: `fetchpriority`, preload links in the `<head>`, and `width`/`height` against layout shifts.
- 😴 Native lazy loading, or your JavaScript lazy loading library.
- 🧩 A snippet for HTML, JSON for headless setups.
- 🪄 Only Kirby's own thumb handling, no external services.

## Contents
- [Quick Start](#quick-start)
- Guides: [Ratios and Srcset Presets](#ratios-and-srcset-presets) · [Sizes](#sizes) · [Art Direction](#art-direction) · [Focus Point](#focus-point) · [Attributes](#attributes) · [Loading and Critical Images](#loading-and-critical-images) · [Smaller Files with `compareFormats`](#smaller-files-with-compareformats) · [Head Elements and HTML Fragments](#head-elements-and-html-fragments) · [Content Security Policy (CSP)](#content-security-policy-csp) · [SVGs and Animated GIFs](#svgs-and-animated-gifs) · [Headless and PHP Usage](#headless-and-php-usage)
- [Reference](#reference): [Global Options](#global-options) · [Snippet Options](#snippet-options) · [File Methods](#file-methods) · [Public API](#public-api) · [Cache](#cache)
- [Upgrading](#upgrading) · [Development](#development)
- More: [examples with their HTML output](/docs/examples/README.md)

## Quick Start

### Install
```
composer require timnarr/kirby-imagex
```

Composer is the only supported installation method: Imagex loads its classes and helpers through Composer's autoloader, so a ZIP download or Git submodule won't work.

### Add Srcset Presets
Define Kirby [srcset presets](https://getkirby.com/docs/reference/objects/cms/file/srcset#define-presets__extended-example) with widths only: Imagex calculates the heights from the ratio. Add one preset per modern format, named like the base preset plus `-{format}`:

```php
// site/config/config.php
return [
  'thumbs' => [
    'srcsets' => [
      'default' => [400, 800, 1200], // JPEG, PNG …
      'default-webp' => [
        '400w'  => ['width' =>  400, 'format' => 'webp', 'quality' => 80],
        '800w'  => ['width' =>  800, 'format' => 'webp', 'quality' => 80],
        '1200w' => ['width' => 1200, 'format' => 'webp', 'quality' => 80],
      ],
      'default-avif' => [
        '400w'  => ['width' =>  400, 'format' => 'avif', 'quality' => 65],
        '800w'  => ['width' =>  800, 'format' => 'avif', 'quality' => 65],
        '1200w' => ['width' => 1200, 'format' => 'avif', 'quality' => 65],
      ],
    ],
  ],
];
```

See [Ratios and Srcset Presets](#ratios-and-srcset-presets) for quality values and other preset names.

### Place the Imagex Stacks in Your `<head>`
⚠️ **Required.** Imagex adds nothing to your `<head>` on its own. Place its two Kirby 6 [template stacks](https://getkirby.com/releases/6) there, usually in your header snippet:

```php
// site/snippets/header.php
<head>
  <!-- … -->
  <?php stack('imagex-preloads') ?>
  <!-- your stylesheets … -->
  <?php stack('imagex-styles') ?>
</head>
```

Do this on every page that renders Imagex images, even if you don't use [preload links](#preload-links) yet: without the stacks, preload links and [art-direction styles](#keeping-the-img-in-sync) are silently dropped. More in [Head Elements and HTML Fragments](#head-elements-and-html-fragments).

### Render an Image
```php
<?php $image = $page->cover()->toFile() ?>

<?php snippet('imagex-picture', [
  'image' => $image,
  'ratio' => '16/9',
  'sizes' => '(width >= 1200px) 1200px, 100vw',
  'attributes' => [
    'img' => ['alt' => $image->alt()],
  ],
]) ?>
```

```html
<picture>
  <source height="225" sizes="(width >= 1200px) 1200px, 100vw" srcset="/media/…/image-400x225-crop.avif 400w, /media/…/image-800x450-crop.avif 800w, /media/…/image-1200x675-crop.avif 1200w" type="image/avif" width="400">
  <source height="225" sizes="(width >= 1200px) 1200px, 100vw" srcset="/media/…/image-400x225-crop.webp 400w, …" type="image/webp" width="400">
  <img alt="A mountain lake" decoding="async" height="225" loading="lazy" sizes="(width >= 1200px) 1200px, 100vw" src="/media/…/image-400x225-crop.jpg" srcset="/media/…/image-400x225-crop.jpg 400w, …" width="400">
</picture>
```

That's it. Only `image` is required; all [options](#snippet-options) and [global options](#global-options) have defaults. To add a `<figure>`, a caption or other markup, wrap the snippet.

## Ratios and Srcset Presets
Set `ratio` as `x/y`, e.g. `'16/9'`. Without it, Imagex uses the image's own ratio (`'intrinsic'`).

Srcset presets only need widths, since Imagex calculates every height from the `ratio`. That's why one preset serves every ratio.

- **Shorthands work:** `[400, 800, 1200]` or `[400 => '1x', 800 => '2x']`.
- **No `crop` needed:** Imagex sets a missing or `false` `crop` to `true`, since a thumb would otherwise lose its ratio. Kirby then crops around the image's [focus point](#focus-point). A position like `'top left'` is kept, but overrides the focus point.
- **One preset per format:** Every format in [`formats`](#global-options) needs a preset named like the base preset plus `-{format}`, e.g. `my-srcset-webp`, so you can set the quality per format. `'original'` uses the base preset.
- **Other preset names:** Pass the base name with the `preset` option, e.g. `'preset' => 'my-srcset'`. Imagex picks the format presets itself.

**Quality:** AVIF and WebP need different values than JPEG to look the same. Rule of thumb: **AVIF = JPEG − 15** and **WebP = JPEG + 5**. From JPEG 80 upwards, use the same value for WebP as for JPEG.

<details>
<summary>Where the rule of thumb comes from</summary>

The table compares the formats by [SSIMULACRA 2](https://github.com/cloudinary/ssimulacra2), a metric for perceived image quality: for each JPEG quality, it shows the AVIF and WebP quality that reach the same score.

| JPEG | SSIMULACRA 2 | AVIF | Δ | WebP | Δ |
|---:|---:|---:|---:|---:|---:|
| 60 | 67.9 | 51 | −9 | 66 | +6 |
| 65 | 70.0 | 53 | −12 | 72 | +7 |
| 70 | 72.5 | 56 | −14 | 76 | +6 |
| 75 | 75.0 | 60 | −15 | 79 | +4 |
| 80 | 77.8 | 66 | −14 | 82 | +2 |
| 85 | 80.7 | 71 | −14 | 86 | +1 |
| 90 | 84.3 | 79 | −11 | 89 | −1 |
| 95 | 88.3 | 89 | −6 | 95 | ±0 |

For more background, see this [article on AVIF and WebP quality settings](https://www.industrialempathy.com/posts/avif-webp-quality-settings/).

</details>

## Sizes
Set `sizes` to the width the image takes up in your layout, e.g. `'(width >= 800px) 50vw, 100vw'`. Without it, the browser assumes `100vw` and may load a larger image than needed.

Imagex adds it to the `<img>` and every `<source>`, since a `<source>` doesn't inherit the `<img>`'s `sizes`. It's also the `imagesizes` of [preload links](#preload-links). A `sizes` in `attributes` overrides it for that element.

## Art Direction
Use `artDirection` to switch the ratio or the image at a media condition:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'ratio' => '3/2',
  'artDirection' => [
    ['media' => '(width >= 1200px)', 'ratio' => '21/9'], // the main image in another ratio
    ['media' => '(width >= 800px)', 'ratio' => '16/9', 'image' => $wideImage],
    ['media' => '(prefers-color-scheme: dark)', 'image' => $darkImage],
  ],
]) ?>
```

Each entry takes:

- `media` (required): a media condition. Use the [range syntax](https://www.w3.org/TR/mediaqueries-4/#mq-range-context), e.g. `(width >= 800px)`.
- `ratio`: falls back to `'intrinsic'`, not to the main `ratio`.
- `image`: another file. Omit it to reuse the main image in a different ratio.
- `attributes`: attributes for this entry's `<source>` elements, flat or structured like [`attributes.sources`](#attributes).

Other keys throw an error.

**Order matters.** Browsers use the first `<source>` whose media condition matches, so order width-based conditions from large to small. Imagex outputs every entry in all its formats, in `artDirection` order, then the main image. An entry therefore always wins over the main image at its media condition, even if [`compareFormats`](#smaller-files-with-compareformats) picked different formats for them.

### Keeping the `<img>` in Sync
A `<source>` only decides which file the browser loads. The `<img>` itself keeps the main `ratio` and, with `focusPoint`, the main focus point: that's how `<picture>` works. So Imagex generates CSS that makes the `<img>` follow the active source:

```html
<head>
  <style>@media (width >= 800px) { #imagex-a1b2c3d4 { aspect-ratio: 21 / 9 !important; object-position: 30% 60% !important; } }</style>
</head>
<body>
  <picture>
    <!-- sources … -->
    <img id="imagex-a1b2c3d4" style="object-fit: cover; object-position: 40% 50%;" …>
  </picture>
</body>
```

- The `<style>` element goes into the [`imagex-styles` stack](#place-the-imagex-stacks-in-your-head), one per image.
- The CSS targets the `<img>`'s `id`, which Imagex generates unless you set your own.
- It's only generated if an entry changes the `aspect-ratio` or, with `focusPoint`, the `object-position`. Otherwise there's no `<style>` element and no `id`.
- Once one entry changes a property, every entry gets a rule for it, in reverse order: several media queries can match at once, and CSS applies the last matching rule, while `<picture>` uses the first matching `<source>`.

## Focus Point
Kirby crops thumbs around the image's `focus` field. Set `'focusPoint' => true` to also apply it to the `<img>`, e.g. when the `<img>` is shown in a container with a different ratio:

```html
<img style="object-fit: cover; object-position: 40% 50%;" …>
```

Without a focus point, or with an invalid value, Imagex uses `center`. A `style` you pass in `attributes.img` comes after it and wins. With a [nonce](#content-security-policy-csp), the styles move into a `<style>` element.

## Attributes
Pass HTML attributes for the `picture`, `img` and `sources` elements:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'attributes' => [
    'picture' => ['class' => 'hero'],
    'img' => ['alt' => $image->alt(), 'class' => ['hero__img', $isWide ? 'is-wide' : null]],
  ],
]) ?>
```

For values that depend on the [loading mode](#loading-and-critical-images), use `shared`, `eager` and `lazy` instead. Flat attributes are the same as `shared`, and the two styles can't be mixed in one element:

```php
'img' => [
  'shared' => ['alt' => $image->alt()],
  'lazy' => ['class' => ['js-lazyload']],
],
```

- **Your attributes win** over Imagex's defaults. `class` and `style` are merged, everything else is replaced.
- **`class` and `style`** take strings or arrays. `null` and `false` add nothing, handy for conditions. A missing `;` at the end of a `style` declaration is added.
- **Kirby fields work as values**, e.g. `'alt' => $image->alt()`.
- **`null` or `false`** removes an attribute.
- Other element keys, like `image` instead of `img`, throw an error.

### Overriding `src`, `width` and `height`
Usually, let Imagex set these. Reasons to override them: a larger `src` for crawlers (they only read `<img src>`, while browsers prefer `srcset`), or a placeholder for [custom lazy loading](#custom-lazy-loading). Keep `width`, `height`, `src` and `srcset` consistent with each other and the ratio, or the layout shifts. [`thumbRatio()`](#thumbratiostring-ratio-array-options--) keeps the ratio:

```php
<?php $ratio = '16/9' ?>

<?php snippet('imagex-picture', [
  'image' => $image,
  'ratio' => $ratio,
  'attributes' => [
    'img' => ['src' => $image->thumbRatio($ratio, ['width' => 1200])->url()],
  ],
]) ?>
```

More in the [overriding attributes example](/docs/examples/overriding-attributes.md), including LQIP placeholders.

## Loading and Critical Images
`loading` is `'lazy'` by default. Set it to `'eager'` for images above the fold, e.g. based on a toggle field or the position of the block:

```php
'loading' => $isAboveTheFold ? 'eager' : 'lazy',
```

Imagex sets these attributes automatically:

- `width` and `height` on the `<img>` and every `<source>`, from the preset and the ratio, so the browser reserves the space and avoids [layout shifts](https://web.dev/articles/cls).
- `decoding="async"` on the `<img>`.
- [`fetchpriority="high"`](https://web.dev/articles/fetch-priority#the_fetchpriority_attribute) on the `<img>` of eager images.

You can override each of them via [`attributes`](#attributes).

### Custom Lazy Loading
To use a JavaScript library like lazysizes, set the global option `customLazyLoading` to `true`. Lazy images then get `data-src` and `data-srcset` instead of `src`, `srcset` and `loading`. Add what your library needs as `lazy` attributes, e.g. `'img' => ['lazy' => ['class' => ['lazyload'], 'data-sizes' => 'auto']]`. See the [custom lazy loading example](/docs/examples/custom-lazy-loading.md).

### Preload Links
A browser only fetches an image once it reaches its `<picture>`. For your LCP image, e.g. a hero, a preload link in the `<head>` starts the download earlier:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'ratio' => '16/9',
  'sizes' => '100vw',
  'preload' => true, // also sets 'loading' => 'eager'
  'artDirection' => [
    ['media' => '(width >= 800px)', 'ratio' => '21/9'],
  ],
]) ?>
```

```html
<head>
  <link as="image" fetchpriority="high" imagesizes="100vw" imagesrcset="/media/…/image-400x171-crop.avif 400w, …" media="(width >= 800px)" rel="preload" type="image/avif">
  <link as="image" fetchpriority="high" imagesizes="100vw" imagesrcset="/media/…/image-400x225-crop.avif 400w, …" media="(width < 800px)" rel="preload" type="image/avif">
</head>
```

The links go into the [`imagex-preloads` stack](#place-the-imagex-stacks-in-your-head). Preload only what's visible above the fold, usually a single image: preloads compete with your CSS and fonts. An explicit `'loading' => 'lazy'` throws.

<details>
<summary>How Imagex builds the links</summary>

- **One format per source.** `<picture>` uses the first `<source>` with a supported format, but a browser fetches *every* preload link whose `type` it supports. So Imagex only preloads the format a browser supporting your most modern format would use: with `compareFormats`, the smallest one. Browsers without support for it skip the link.
- **Mutually exclusive media.** `<picture>` uses the first matching `<source>`, but every preload link with a matching `media` is fetched. So Imagex extends each art-directed source's `media` to exclude all earlier ones, and the main image only matches when no art-directed source does. Earlier conditions are negated in range syntax where possible (`(width >= 800px)` or `(min-width: 800px)` → `(width < 800px)`), otherwise with `not (…)`. This requires media *conditions*: media types (`screen and …`) and comma-separated lists throw an error with `preload`.
- **`imagesizes` is the `<source>`'s `sizes`**: the [`sizes` option](#sizes), or a `sizes` in `attributes.sources` or an `artDirection` entry's `attributes`. Without it, it's `100vw`.
- **No `href`.** Browsers without `imagesrcset` support skip the link instead of fetching an image that might not be used. Only images without any `srcset` get an `href`: files Kirby can't resize, e.g. SVGs, or no formats combined with `srcsetInImg: false`.
- `fetchpriority="high"` is set on every link.

See the [preload links example](/docs/examples/preload-links.md).

</details>

## Smaller Files with `compareFormats`
AVIF isn't always smaller than WebP. With `'compareFormats' => true`, Imagex compares the file sizes of the [`formats`](#global-options) per image and skips every format before the smallest one. With `['avif', 'webp']`, AVIF is only output if it's smaller than WebP. With art direction, every image is compared on its own. It needs at least two formats, otherwise it throws an error.

⚠️ To measure the sizes, Kirby has to create up to three thumbs per format on the first request, which can be slow. The result is [cached](#cache), so keep the cache enabled.

The comparison samples the smallest, the middle and the largest width of the preset, and weights them by your audience's screen sizes. Set the weights globally with `compareFormatsWeights`, or per image instead of `true`, e.g. `'compareFormats' => 'desktop'`:

| Weights | Smallest | Middle | Largest |
|---|---:|---:|---:|
| `'mobile'` (default) | 50 % | 30 % | 20 % |
| `'desktop'` | 20 % | 30 % | 50 % |
| `'balanced'` | 34 % | 33 % | 33 % |

- For custom weights, pass an array that sums to `1.0`, e.g. `['small' => 0.4, 'medium' => 0.4, 'large' => 0.2]`.
- Use at least three widths per preset: with two, the middle and the largest sample are the same; with one, the weights have no effect.
- With `'original'` in `formats`, the original format (e.g. JPEG) takes part in the comparison. It uses the base preset, so keep its quality comparable to the format presets.

## Head Elements and HTML Fragments
The `imagex-picture` snippet pushes its head elements into two [template stacks](https://getkirby.com/releases/6) with fixed names, which you [place in your `<head>`](#place-the-imagex-stacks-in-your-head):

- `imagex-preloads`: the [preload links](#preload-links) of images with `preload`. Identical links, e.g. of an image rendered twice, are only added once.
- `imagex-styles`: one `<style>` element per image with [art-direction](#keeping-the-img-in-sync) or focus styles, with its [nonce](#content-security-policy-csp). Images without styles add nothing.

`stack()` outputs a placeholder that Kirby fills once the whole page is rendered, so images further down the page still end up in the `<head>`. If a stack is missing, its preload links and styles are silently dropped: Imagex can't detect where the stacks are output. This also applies when you echo [`$file->imagex()`](#imagexarray-options--), which renders the snippet. The names are available as `TimNarr\Imagex::PRELOAD_STACK` and `TimNarr\Imagex::STYLE_STACK`.

### HTML Fragments Without a `<head>`
Some HTML is rendered without a page around it, e.g. a route returning more images for "load more", infinite scroll or htmx, or `$block->toHtml()` in an API response. Without a `<head>`, art-directed images would lose their styles. Set `inlineStyles` to render the `<style>` element right before the `<picture>` instead:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '21/9']],
  'inlineStyles' => true,
]) ?>
```

Alternatively, output `<?php stack('imagex-styles') ?>` in the fragment's snippet itself: Kirby fills it once the outermost snippet is rendered. Preload links make no sense in fragments, since the page has already loaded.

## Content Security Policy (CSP)
A strict CSP (`style-src` without `'unsafe-inline'`) blocks Imagex's `<style>` elements and the `style` attribute of [`focusPoint`](#focus-point). Set the nonce of your CSP header with the `nonce` option, globally or per image. `true` uses Kirby's nonce, so use `$kirby->nonce()` in your header as well, e.g. `style-src 'nonce-<?= $kirby->nonce() ?>'`:

```php
// site/config/config.php
return [
  'timnarr.imagex' => [
    'nonce' => true, // or a string with your own nonce
  ],
];
```

```html
<style nonce="r4nd0m">#imagex-a1b2c3d4 { object-fit: cover; object-position: 40% 50%; }</style>
<!-- … -->
<img id="imagex-a1b2c3d4" …>
```

Every `<style>` element gets the nonce. Since nonces don't apply to `style` attributes, the `focusPoint` styles move into the `<style>` element as an `#id` rule, which still beats class-based CSS. Style attributes you pass via `attributes` stay inline: use classes instead. In JSON, the nonce only moves the focus styles into `artDirectionStyles`; add your own nonce when you inject them.

⚠️ **Kirby's page cache:** A nonce must change with every request, but a cached page keeps the nonce of the request that filled the cache, so the browser blocks the styles. Exclude pages with nonces from the [page cache](https://getkirby.com/docs/guide/cache#caching-pages), or use a CSP without nonces for cached pages.

## SVGs and Animated GIFs
**Files Kirby can't resize** (`$file->isResizable()` is `false`), like SVGs, become a plain `<img>` with the original file as `src`: no `<source>`, no `srcset`, no `compareFormats`. `width` and `height` still come from the preset and the ratio, so the space is reserved. For `ratio: 'intrinsic'`, the SVG needs `width`/`height` attributes or a `viewBox`. The `<picture>` stays, so `attributes.picture` keeps working.

Art direction needs resizable images: an `artDirection` entry whose image can't be resized, or that falls back to such a main image, throws an error. A non-resizable main image with resizable art-directed images works.

**Animated GIFs** lose their animation in most modern formats: Kirby converts them to a still AVIF of the first frame, and only the `im` thumb driver is documented to keep all frames when converting to WebP. Choose the formats per image:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  // WebP only (needs the `im` driver to stay animated), or [] to keep the GIF
  'formats' => $image->extension() === 'gif' ? ['webp'] : null,
]) ?>
```

## Headless and PHP Usage

### JSON Output
For headless setups, APIs or JavaScript rendering, use the `imagex-picture-json` snippet. It takes the same options:

```php
<?= snippet('imagex-picture-json', ['image' => $image, 'ratio' => '16/9'], return: true) ?>
```

The JSON always has the same five keys:

- `picture`, `img`: the attributes of the `<picture>` and the `<img>`.
- `sources`: a list of attributes, one per `<source>`, in output order.
- `artDirectionStyles`: the [art-direction CSS](#keeping-the-img-in-sync), empty if there is none.
- `preloadLinks`: a list of attributes for the [preload links](#preload-links), empty unless `preload` is set.

Each attribute object can be spread onto its element, e.g. `<img {...data.img} />` in JSX. The JSON snippet doesn't use the [template stacks](#head-elements-and-html-fragments): inject `artDirectionStyles` and `preloadLinks` yourself. See the [JSON output example](/docs/examples/json-output.md).

### `$file->imagex()`
In PHP, `$file->imagex()` creates an `Imagex` instance with the same options, without `image`. Echo it to render the `<picture>`, or use `toArray()` for the JSON data:

```php
<?= $image->imagex(['ratio' => '16/9', 'attributes' => ['img' => ['alt' => $image->alt()]]]) ?>
```

```php
// e.g. in a Kirby route
return ['hero' => $page->cover()->toFile()->imagex(['ratio' => '16/9'])->toArray()];
```

Unlike the snippets, it only gets the options you pass: unknown options like `ration` throw an error, and controller variables are never picked up. Echoing renders the `imagex-picture` snippet, including your own override in `site/snippets`. `json_encode()` returns the same JSON as the `imagex-picture-json` snippet.

## Reference

### Global Options
Set them in your `config.php`. All of them are optional:

```php
return [
  'timnarr.imagex' => [
    'cache' => true,
    'compareFormatsWeights' => 'mobile',
    'customLazyLoading' => false,
    'formats' => ['avif', 'webp'],
    'nonce' => null,
    'relativeUrls' => false,
    'srcsetInImg' => true,
  ],
];
```

Every option except `cache` can be overridden per image with the [snippet option](#snippet-options) of the same name. `compareFormatsWeights` is overridden by passing the weights to `compareFormats`.

| Option | Default | Description |
| ------ | ------- | ----------- |
| `cache` | `true` | Caches the result of [`compareFormats`](#cache). |
| `compareFormatsWeights` | `'mobile'` | Weights for [`compareFormats`](#smaller-files-with-compareformats): `'mobile'`, `'desktop'`, `'balanced'` or an array. |
| `customLazyLoading` | `false` | Outputs `data-src`/`data-srcset` for a [JavaScript lazy loading library](#custom-lazy-loading). |
| `formats` | `['avif', 'webp']` | The modern formats, from most to least modern: `<picture>` uses the first one the browser supports. Each needs a [format preset](#ratios-and-srcset-presets). Use `'original'` for a `<source>` in the image's own format, e.g. `['avif', 'webp', 'original']`, or `['original']` for art direction without modern formats. Don't add the original format by name, like `'jpeg'`, since it differs per upload. |
| `nonce` | `null` | CSP nonce for the `<style>` elements: a string, `true` for Kirby's nonce, or `false`/`null` for none. See [CSP](#content-security-policy-csp). |
| `relativeUrls` | `false` | Outputs root-relative URLs (`/media/…`). Only the origin is removed, so subfolder installs and multi-language sites keep working. |
| `srcsetInImg` | `true` | With `false`, the `<img>` only gets a `src` with the smallest width of the preset, no `srcset`. |

### Snippet Options
The options of the `imagex-picture` and `imagex-picture-json` snippets, [`$file->imagex()`](#imagexarray-options--) and the `Imagex` class. Only `image` is required.

| Option | Default | Description |
| ------ | ------- | ----------- |
| `image` | – | Required. A Kirby file, e.g. `$page->cover()->toFile()`. |
| `ratio` | `'intrinsic'` | Aspect ratio as `'x/y'`. `'intrinsic'` uses the image's own ratio. See [Ratios](#ratios-and-srcset-presets). |
| `preset` | `'default'` | Base name of the [srcset preset](#ratios-and-srcset-presets), without the format suffix. |
| `sizes` | `null` | The [`sizes`](#sizes) of the `<img>` and every `<source>`. |
| `loading` | `'lazy'` | `'lazy'` or `'eager'`. `'eager'` sets `fetchpriority="high"`. `preload` makes it `'eager'`. See [Loading](#loading-and-critical-images). |
| `attributes` | `[]` | HTML attributes for `picture`, `img` and `sources`. See [Attributes](#attributes). |
| `artDirection` | `[]` | Sources with their own `media`, `ratio`, `image` and `attributes`. See [Art Direction](#art-direction). |
| `focusPoint` | `false` | Applies the image's focus point as `object-position`. See [Focus Point](#focus-point). |
| `preload` | `false` | Adds [preload links](#preload-links) to the `<head>`. For your LCP image only. |
| `compareFormats` | `false` | `true`, a weights preset or a weights array: [skips formats that are larger than a later one](#smaller-files-with-compareformats). |
| `formats` | `null` | Overrides the global `formats` for this image, e.g. `['webp']` or `[]`. See [Animated GIFs](#svgs-and-animated-gifs). |
| `nonce` | `null` | Overrides the global `nonce`: a string, `true` for Kirby's nonce, `false` for none. See [CSP](#content-security-policy-csp). |
| `inlineStyles` | `false` | Renders the `<style>` element before the `<picture>` instead of in the `<head>`. For [HTML fragments](#html-fragments-without-a-head). No effect in JSON. |
| `customLazyLoading`, `relativeUrls`, `srcsetInImg` | `null` | Override the [global option](#global-options) of the same name. `null` uses the global option. |

⚠️ **Snippets take options from their scope.** A misspelled option like `ration` is ignored. And since Kirby passes controller data to every snippet, a controller variable named like an option, e.g. `$ratio`, is used whenever you don't pass that option. [`$file->imagex()`](#imagexarray-options--) doesn't have this problem.

### File Methods

#### `imagex(array $options = [])`
Creates an `Imagex` instance for the file. See [`$file->imagex()`](#file-imagex).

#### `thumbRatio(string $ratio, array $options = [])`
Creates a thumb in an aspect ratio, without calculating the height yourself. Returns the thumb, so you can chain `->url()`, `->width()` and so on.

| Parameter | Description |
| --------- | ----------- |
| `$ratio` | Aspect ratio as `'x/y'`, e.g. `'16/9'`, or `'intrinsic'` for the image's own ratio. |
| `$options` | Kirby thumb options (`width`, `quality`, `format` …). `crop` defaults to `true` and is never `false`, so the ratio is kept. A position like `'top left'` works. `height` throws an error. |

Useful for an `src` that matches the ratio, see [Overriding `src`](#overriding-src-width-and-height) and the [thumbRatio example](/docs/examples/thumb-ratio.md).

### Public API
These parts are covered by semantic versioning. Breaking changes are listed in the [changelog](CHANGELOG.md) with a migration note:

- The `imagex-picture` and `imagex-picture-json` snippets and their [options](#snippet-options)
- The [JSON structure](#json-output) of `imagex-picture-json`
- The [global options](#global-options)
- The [file methods](#file-methods) `imagex()` and `thumbRatio()`
- The `TimNarr\Imagex` class: its constructor (same options as the snippets), `getPictureAttributes()`, `getPictureSources()`, `getImgAttributes()`, `getArtDirectionStyles()`, `rendersStylesInline()`, `getNonce()`, `getPreloadLinks()` and `toArray()`, the constants `PRELOAD_STACK` and `STYLE_STACK`, rendering it as a string (`echo`) and `json_encode()`
- The template stacks `imagex-preloads` and `imagex-styles`

The attribute getters return arrays for Kirby's `attr()`, keyed by attribute name. `getPictureSources()` and `getPreloadLinks()` return a list of them, in output order. Within an attribute array:

- `null` and `false` mean the attribute is left out. `attr()` skips them; filter them out if you render the attributes yourself.
- `true` is a boolean attribute.
- `class` and `style` are lists of strings (`style` declarations end with `;`), joined with spaces by `attr()`.
- `width` and `height` are integers.
- Other values are strings, or what you passed via `attributes`.

Everything else is internal and may change in any release, including the helper functions in the `TimNarr\Imagex` namespace and `Imagex::fromSnippetData()`. They are marked `@internal`.

### Cache
With `compareFormats`, the result of the comparison is cached per image. The cache key includes the image ID and its modification time, the ratio, the srcset presets, the formats, the weights and the Imagex version, so a changed image or setting gets a new entry automatically.

Entries don't expire. Stale ones, e.g. of deleted images, stay until you flush the cache: delete `site/cache/<host>/timnarr/imagex` or call `kirby()->cache('timnarr.imagex')->flush()`.

## Upgrading
See the [changelog](CHANGELOG.md) for breaking changes and migration notes. These old names still work, with a deprecation warning in debug mode, and will be removed in a future release:

| Old | New |
| --- | --- |
| Global `customLazyloading` | `customLazyLoading` |
| Global `noSrcsetInImg` | `srcsetInImg`, with the opposite value |
| Format `'originalformat'` | `'original'` |
| `addOriginalFormatAsSource` | `'original'` in `formats` |
| Snippet option `compareFormatsWeights` | Weights in `compareFormats`, e.g. `'compareFormats' => 'desktop'` |
| Snippet option `srcset` | `preset` |
| Snippet option `focus` | `focusPoint` |

## Development
```
composer install
composer test       # PHPUnit
composer lint       # PHP CS Fixer, dry run
composer lint:fix   # PHP CS Fixer, apply fixes
```

## License
[MIT License](./LICENSE) Copyright © 2024-present Tim Narr
