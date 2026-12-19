![Kirby Imagex Banner](/.github/imagex-banner.png)

# Kirby Imagex
**Responsive images for Kirby CMS: any aspect ratio, AVIF and WebP, from one srcset preset.**

You define the widths once. Imagex crops every thumb to the ratio you pass, calculates the heights and renders a complete `<picture>` element with AVIF and WebP sources, `sizes`, `width` and `height`:

```php
<?php snippet('imagex-picture', ['image' => $image, 'ratio' => '16/9']) ?>
```

A square version is a one-line change: `'ratio' => '1/1'`. No extra preset, no heights to calculate.

That's the main feature, but there's more: art direction, preload links for your LCP image, lazy loading, smaller files with format comparison, and JSON for headless setups.

**Requirements:** Kirby 6 · PHP 8.3–8.6 (for Kirby 5 use [v0.5.x](https://github.com/timnarr/kirby-imagex/releases/tag/0.5.1))

## Features
- 📐 Any aspect ratio from one srcset preset.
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

Only Composer is supported: Imagex relies on Composer's autoloader, so a ZIP download or a Git submodule won't work.

### Add Srcset Presets
Imagex builds on Kirby's [srcset presets](https://getkirby.com/docs/reference/objects/cms/file/srcset#define-presets__extended-example). You only list the widths: Imagex calculates the heights from the ratio you pass later. For every modern format, add a copy of the preset with `-avif` or `-webp` appended to its name. Each format needs its own quality to look the same: see [Which quality?](#ratios-and-srcset-presets).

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

### Place the Imagex Stacks in Your `<head>`
⚠️ **Required.** Some images need a `<link>` or `<style>` element in the `<head>`. Imagex adds them through two Kirby 6 [template stacks](https://getkirby.com/releases/6), but it can't place the stacks for you. Add them to your header snippet:

```php
// site/snippets/header.php
<head>
  <!-- … -->
  <?php stack('imagex-preloads') ?>
  <!-- your stylesheets … -->
  <?php stack('imagex-styles') ?>
</head>
```

Add them to every page that shows Imagex images. If they're missing, preload links and art-direction styles are lost without an error. More in [Head Elements and HTML Fragments](#head-elements-and-html-fragments).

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

Output, with shortened URLs:

```html
<picture>
  <source height="225" sizes="(width >= 1200px) 1200px, 100vw" srcset="/media/…/image-400x225-crop-q65.avif 400w, /media/…/image-800x450-crop-q65.avif 800w, /media/…/image-1200x675-crop-q65.avif 1200w" type="image/avif" width="400" />
  <source height="225" sizes="(width >= 1200px) 1200px, 100vw" srcset="/media/…/image-400x225-crop-q80.webp 400w, …" type="image/webp" width="400" />
  <img alt="A mountain lake" decoding="async" height="225" loading="lazy" sizes="(width >= 1200px) 1200px, 100vw" src="/media/…/image-400x225-crop.jpg" width="400">
</picture>
```

The browser picks AVIF if it supports it, otherwise WebP, and from that format the width that fits `sizes`. The `<img>` is the fallback for browsers without WebP support: it only gets a `src` with the smallest width in the original format, e.g. JPEG (see [`srcsetInImg`](#global-options)). That's it: only `image` is required, everything else has [defaults](#snippet-options). To add a `<figure>` or a caption, wrap the snippet in your own markup.

## Ratios and Srcset Presets
Pass `ratio` as `x/y`, e.g. `'16/9'`. Every thumb is cropped to it, and `width` and `height` follow:

```php
<?php snippet('imagex-picture', ['image' => $image, 'ratio' => '1/1']) ?>
```

```html
<picture>
  <source height="400" sizes="auto, 100vw" srcset="/media/…/image-400x400-crop-q65.avif 400w, /media/…/image-800x800-crop-q65.avif 800w, …" type="image/avif" width="400" />
  <source height="400" sizes="auto, 100vw" srcset="/media/…/image-400x400-crop-q80.webp 400w, …" type="image/webp" width="400" />
  <img decoding="async" height="400" loading="lazy" sizes="auto, 100vw" src="/media/…/image-400x400-crop.jpg" width="400">
</picture>
```

Without `ratio`, the image keeps its own ratio (`'intrinsic'`). The same preset works for every ratio, since it only contains widths.

**Good to know**
- You don't need `crop` in your presets: Imagex always crops, or the ratio would be lost. Kirby crops around the image's [focus point](#focus-point). A position like `'top left'` in the preset is kept and wins over the focus point.
- With your own preset name, the format presets follow it: `'preset' => 'my-srcset'` needs `my-srcset-avif` and `my-srcset-webp`, one for each modern format in [`formats`](#global-options). `'original'` uses `my-srcset` itself.

**Which quality?** AVIF and WebP need different values than JPEG to look the same. Rule of thumb: **AVIF = JPEG − 15** and **WebP = JPEG + 5**. From JPEG 80 upwards, use the same value for WebP as for JPEG.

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
`sizes` tells the browser how wide the image is shown, so it can pick the right file from `srcset`. Without it, the browser assumes the full viewport width (`100vw`) and often loads a larger file than needed.

Without a `sizes` option, lazy images get `sizes="auto, 100vw"`: the browser uses the image's rendered width, and browsers without support fall back to `100vw`. `auto` only works with `loading="lazy"`, so eager images, [preload links](#preload-links) and [custom lazy loading](#custom-lazy-loading) don't get it. Pass `sizes` for those.

```php
'sizes' => '(width >= 800px) 50vw, 100vw', // half the viewport from 800px, full width below
```

Imagex adds `sizes` to the `<img>` and every `<source>`, because a `<source>` doesn't inherit it from the `<img>`. See the [Quick Start](#render-an-image) for the output. To set a different `sizes` for one element, pass it in [`attributes`](#attributes).

## Art Direction
Art direction means showing a different crop or a different image depending on a condition. Pass one entry per media condition:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'ratio' => '3/2',
  'sizes' => '100vw',
  'artDirection' => [
    ['media' => '(width >= 800px)', 'ratio' => '21/9', 'image' => $wideImage],
  ],
]) ?>
```

From 800px, the browser loads `$wideImage` in 21/9, below it `$image` in 3/2:

```html
<head>
  <style>@media (width >= 800px) { #imagex-8abf4ca4 { aspect-ratio: 21 / 9 !important; } }</style>
</head>
<body>
  <picture>
    <source height="171" media="(width >= 800px)" sizes="100vw" srcset="/media/…/landscape-400x171-crop-q65.avif 400w, …" type="image/avif" width="400" />
    <source height="171" media="(width >= 800px)" sizes="100vw" srcset="/media/…/landscape-400x171-crop-q80.webp 400w, …" type="image/webp" width="400" />
    <source height="267" sizes="100vw" srcset="/media/…/image-400x267-crop-q65.avif 400w, …" type="image/avif" width="400" />
    <source height="267" sizes="100vw" srcset="/media/…/image-400x267-crop-q80.webp 400w, …" type="image/webp" width="400" />
    <img decoding="async" height="267" id="imagex-8abf4ca4" loading="lazy" sizes="100vw" src="/media/…/image-400x267-crop.jpg" width="400">
  </picture>
</body>
```

Each entry takes:

| Key | Description |
| --- | ----------- |
| `media` | Required. A media condition, ideally in [range syntax](https://www.w3.org/TR/mediaqueries-4/#mq-range-context): `(width >= 800px)`. |
| `ratio` | Optional. Defaults to `'intrinsic'`: the entry's image keeps its own ratio. The snippet's `ratio` isn't inherited. |
| `image` | Optional. Without it, the entry uses the main image, e.g. to only change the ratio. |
| `attributes` | Optional. Attributes for this entry's `<source>` elements, like [`attributes.sources`](#attributes). |

**Order matters.** The browser takes the first `<source>` that matches. List wide conditions before narrow ones: `(width >= 1200px)`, then `(width >= 800px)`. The main image always comes last, so an entry wins wherever its condition matches.

### Other Media Conditions
`media` takes any media condition, not only widths: a dark version of the image in dark mode, a portrait crop on portrait screens, or a condition that combines width and dark mode:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'ratio' => '3/2',
  'artDirection' => [
    ['media' => '(width >= 800px) and (prefers-color-scheme: dark)', 'ratio' => '21/9', 'image' => $wideDarkImage],
    ['media' => '(width >= 800px)', 'ratio' => '21/9', 'image' => $wideImage],
    ['media' => '(prefers-color-scheme: dark)', 'ratio' => '3/2', 'image' => $darkImage],
    ['media' => '(orientation: portrait)', 'ratio' => '3/4'],
  ],
]) ?>
```

The most specific condition comes first: a wide screen in dark mode matches the first two entries, and the first one wins. The dark entry repeats `'3/2'`, since without `ratio` it would use the ratio of `$darkImage`.

### Keeping the `<img>` in Sync
The `<style>` element in the [first example's output](#art-direction) is needed because of how `<picture>` works: a `<source>` only swaps the *file*. The `<img>` keeps the size of the main image, 3/2 here, so the 21/9 image would be squeezed into a 3/2 box. Imagex adds CSS that gives the `<img>` the ratio of the active source.

- The `<style>` element goes into the [`imagex-styles` stack](#place-the-imagex-stacks-in-your-head).
- It only exists when an entry changes the ratio, or with [`focusPoint`](#focus-point) the focus point. Otherwise there's no `<style>` and no `id`.
- The CSS targets the `<img>` by `id`. Imagex generates one, or uses yours from `attributes.img`. A generated `id` is the same on every request, so the HTML only changes with the content. If the same image with the same options appears twice on a page, the second one gets `-2`.

With `focusPoint`, the CSS also switches `object-position` to the focus point of the active image:

```html
<style>@media (width >= 800px) { #imagex-a01849d9 { aspect-ratio: 21 / 9 !important; object-position: 30% 60% !important; } }</style>
```

## Focus Point
In the Panel, editors can set a focus point for each image. Kirby already crops thumbs around it. With `'focusPoint' => true`, Imagex also applies it in CSS, so the important part stays visible when your CSS shows the image in a box with a different ratio:

```php
<?php snippet('imagex-picture', ['image' => $image, 'ratio' => '1/1', 'focusPoint' => true]) ?>
```

```html
<img decoding="async" height="400" loading="lazy" sizes="auto, 100vw" src="/media/…/image-400x400-crop-40-50.jpg" style="object-fit: cover; object-position: 40% 50%;" width="400">
```

Without a focus point, or with an invalid one, Imagex uses `center`. Your own `style` from `attributes.img` comes after it, so it wins. With a [nonce](#content-security-policy-csp), the styles move from the `style` attribute into a `<style>` element.

## Attributes
Add HTML attributes to the `picture`, `img` and `sources` elements:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'attributes' => [
    'picture' => ['class' => 'hero'],
    'img' => [
      'alt' => $image->alt(),
      'class' => ['hero__img', $isWide ? 'is-wide' : null],
    ],
  ],
]) ?>
```

```html
<picture class="hero">
  <source height="300" sizes="auto, 100vw" srcset="/media/…/image-400x300-crop-q65.avif 400w, …" type="image/avif" width="400" />
  <source height="300" sizes="auto, 100vw" srcset="/media/…/image-400x300-crop-q80.webp 400w, …" type="image/webp" width="400" />
  <img alt="A mountain lake" class="hero__img is-wide" decoding="async" height="300" loading="lazy" sizes="auto, 100vw" src="/media/…/image-400x300-crop.jpg" width="400">
</picture>
```

**Good to know**
- Your attributes win over Imagex's. `class` and `style` are combined, all others are replaced.
- `class` and `style` take a string or an array. `null` and `false` in the array are skipped, which makes conditions easy.
- `null` or `false` as a value removes an attribute, e.g. `'decoding' => null`.
- Kirby fields work as values, e.g. `'alt' => $image->alt()`.

### Attributes per Loading Mode
Some attributes only make sense for [lazy or eager images](#loading-and-critical-images), e.g. a class for your lazy loading script. Group them under `shared` (always), `eager` or `lazy`:

```php
'attributes' => [
  'img' => [
    'shared' => ['alt' => $image->alt()],
    'lazy' => ['class' => ['js-lazyload']],
  ],
],
```

An `<img>` with `'loading' => 'lazy'` gets `alt` and `class="js-lazyload"`, an eager one only `alt`. Use either the flat form or the grouped form per element, not both: mixing them throws an error.

### Overriding `src`, `width` and `height`
Usually, Imagex sets these for you. One reason to override `src`: crawlers only read `<img src>`, while browsers use `srcset`. So you can give crawlers a larger image without changing what visitors load. Use [`thumbRatio()`](#thumbratiostring-ratio-array-options--) to keep the ratio:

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

```html
<img decoding="async" height="225" loading="lazy" sizes="auto, 100vw" src="/media/…/image-1200x675-crop.jpg" width="400">
```

If you override `width`, `height`, `src` or `srcset`, keep them in the same ratio, or the layout jumps while the image loads. More in the [overriding attributes example](/docs/examples/overriding-attributes.md), including placeholders for lazy loading.

## Loading and Critical Images
Images are lazy loaded by default: the browser only fetches them when they get close to the viewport. For images that are visible right away, like a hero, set `'loading' => 'eager'`:

```php
<?php snippet('imagex-picture', ['image' => $image, 'loading' => 'eager']) ?>
```

```html
<img decoding="async" height="300" src="/media/…/image-400x300-crop.jpg" width="400">
```

The only difference to a lazy image: `loading="lazy"` is missing. Base the choice on your layout, e.g. a toggle field in the Panel or the position of the block:

```php
'loading' => $isAboveTheFold ? 'eager' : 'lazy',
```

Eager isn't the same as high priority: for your LCP image, the largest image visible on load, use [`preload`](#preload-links). It also adds `fetchpriority="high"`, which tells the browser to load the image before others. Only that one image should get it, since several high-priority images compete with each other.

Imagex always sets `width` and `height`, so the browser reserves the space before the image loads and the layout doesn't jump. It also sets `decoding="async"`. You can change all of these via [`attributes`](#attributes).

### Custom Lazy Loading
To use a JavaScript library like lazysizes instead of the browser's lazy loading, set the global option `customLazyLoading` to `true`. Then add what your library needs:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'attributes' => [
    'img' => ['lazy' => ['class' => ['lazyload'], 'data-sizes' => 'auto']],
  ],
]) ?>
```

```html
<picture>
  <source data-srcset="/media/…/image-400x300-crop-q65.avif 400w, …" height="300" type="image/avif" width="400" />
  <source data-srcset="/media/…/image-400x300-crop-q80.webp 400w, …" height="300" type="image/webp" width="400" />
  <img class="lazyload" data-sizes="auto" data-src="/media/…/image-400x300-crop.jpg" decoding="async" height="300" width="400">
</picture>
```

With `customLazyLoading`, lazy images get `data-src` and `data-srcset` instead of `src`, `srcset` and `loading`, and your library swaps them in. Eager images are unchanged. See the [custom lazy loading example](/docs/examples/custom-lazy-loading.md).

### Preload Links
The browser only discovers an image when it reaches the `<picture>` in the HTML. A preload link in the `<head>` starts the download earlier. Use it for your LCP image, the largest image visible on load:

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
  <link as="image" fetchpriority="high" imagesizes="100vw" imagesrcset="/media/…/image-400x171-crop-q65.avif 400w, …" media="(width >= 800px)" rel="preload" type="image/avif">
  <link as="image" fetchpriority="high" imagesizes="100vw" imagesrcset="/media/…/image-400x225-crop-q65.avif 400w, …" media="(width < 800px)" rel="preload" type="image/avif">
</head>
```

There's one link per source and only one format, so the browser doesn't download the same image twice. The links go into the [`imagex-preloads` stack](#place-the-imagex-stacks-in-your-head).

**Good to know**
- Preload only what's visible right away, usually one image. Preloads compete with your CSS and fonts.
- `preload` sets `loading` to `'eager'`. Passing `'loading' => 'lazy'` as well throws an error.
- With `preload`, every `media` in `artDirection` must be a media condition like `(width >= 800px)`. Media types like `screen and …` and comma-separated lists throw an error. The browser loads every preload link whose `media` matches, so Imagex adds the negated earlier conditions to each link, like `(width < 800px)` above, and only conditions can be negated that way. Instead of `(a), (b)`, write `(a) or (b)`.

<details>
<summary>How Imagex builds the links</summary>

- **Only the first format.** In `<picture>`, AVIF and WebP each have their own `<source>`, and the browser uses the first one it supports. Preload links don't work that way: a browser that supports both would download both. So Imagex only preloads the first format in `formats`, usually AVIF. With `compareFormats`, it's the first format that isn't skipped. Browsers without support for that format ignore the link and load the image as usual, just without the head start.
- **Mutually exclusive media.** `<picture>` uses the first matching `<source>`, but every preload link with a matching `media` is fetched. So Imagex extends the `media` of each `artDirection` entry to exclude all earlier ones, and the main image only matches when no entry does. Earlier conditions are negated in range syntax where possible (`(width >= 800px)` or `(min-width: 800px)` → `(width < 800px)`), otherwise with `not (…)`.
- **`imagesizes` is the `<source>`'s `sizes`**: the [`sizes` option](#sizes), or a `sizes` in `attributes.sources` or an `artDirection` entry's `attributes`. Without it, it's `100vw`.
- **No `href`.** Browsers without `imagesrcset` support skip the link instead of fetching an image that might not be used. Only images without any `srcset` get an `href`: files Kirby can't resize, e.g. SVGs, or no formats without `srcsetInImg`.
- **`crossorigin` and `referrerpolicy` come from the `<img>`**, e.g. from `attributes.img`. The browser only reuses a preloaded file if the request matches, otherwise it downloads the image twice.
- `fetchpriority="high"` is set on every link and on the `<img>`.

See the [preload links example](/docs/examples/preload-links.md).

</details>

## Smaller Files with `compareFormats`
AVIF is usually smaller than WebP, but not always. With `'compareFormats' => true`, Imagex measures both for each image and leaves out AVIF if WebP is smaller. In general, every format before the smallest one is left out. With art direction, each image is measured on its own.

```php
<?php snippet('imagex-picture', ['image' => $image, 'compareFormats' => true]) ?>
```

If WebP is smaller for this image, the AVIF `<source>` is missing:

```html
<picture>
  <source height="300" sizes="auto, 100vw" srcset="/media/…/image-400x300-crop-q80.webp 400w, …" type="image/webp" width="400" />
  <img decoding="async" height="300" loading="lazy" sizes="auto, 100vw" src="/media/…/image-400x300-crop.jpg" width="400">
</picture>
```

⚠️ To measure, Kirby creates up to three thumbs per format on the first request, which can be slow. The result is [cached](#cache), so keep the cache enabled. `compareFormats` needs at least two formats, otherwise it throws an error.

**How it measures:** Imagex compares the smallest, the middle and the largest width of the preset, and weights them by the screen sizes of your audience. Set the weights globally with `compareFormatsWeights`, or per image instead of `true`, e.g. `'compareFormats' => 'desktop'`:

| Weights | Smallest | Middle | Largest |
|---|---:|---:|---:|
| `'mobile'` (default) | 50 % | 30 % | 20 % |
| `'desktop'` | 20 % | 30 % | 50 % |
| `'balanced'` | 34 % | 33 % | 33 % |

- For your own weights, pass an array that adds up to `1.0`: `['small' => 0.4, 'medium' => 0.4, 'large' => 0.2]`.
- Use at least three widths per preset. With two, the middle and the largest are the same; with one, the weights have no effect.
- With `'original'` in `formats`, the original format, e.g. JPEG, is compared too. It uses the base preset, so give it a comparable quality.

## Head Elements and HTML Fragments
Imagex puts two kinds of elements into the `<head>`, each into its own stack that you [place there](#place-the-imagex-stacks-in-your-head):

| Stack | Contains |
| ----- | -------- |
| `imagex-preloads` | The [preload links](#preload-links) of images with `preload`. The same link is only added once, even if the image is shown twice. |
| `imagex-styles` | One `<style>` element per image with [art-direction](#keeping-the-img-in-sync) or focus styles, with its [nonce](#content-security-policy-csp). Images without styles add nothing. |

Images further down the page still end up in the `<head>`: `stack()` leaves a placeholder that Kirby fills once the whole page is rendered. If a stack is missing, its content is lost without an error, since Imagex can't check where the stacks are output. This also applies when you echo [`$file->imagex()`](#file-imagex). In PHP, the names are available as `TimNarr\Imagex::PRELOAD_STACK` and `TimNarr\Imagex::STYLE_STACK`.

### HTML Fragments Without a `<head>`
Some HTML is rendered without a page around it: a route that returns more images for "load more" or htmx, or `$block->toHtml()` in an API response. There's no `<head>`, so art-directed images would lose their styles. Set `inlineStyles` to put the `<style>` element right before the `<picture>`:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  'ratio' => '3/2',
  'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '21/9']],
  'inlineStyles' => true,
]) ?>
```

```html
<style>@media (width >= 800px) { #imagex-a3ade03d { aspect-ratio: 21 / 9 !important; } }</style>
<picture>
  <source height="171" media="(width >= 800px)" sizes="auto, 100vw" srcset="/media/…/image-400x171-crop-q65.avif 400w, …" type="image/avif" width="400" />
  <!-- … -->
  <img decoding="async" height="267" id="imagex-a3ade03d" loading="lazy" sizes="auto, 100vw" src="/media/…/image-400x267-crop.jpg" width="400">
</picture>
```

Alternatively, add `<?php stack('imagex-styles') ?>` to the fragment's snippet. Kirby fills it once that snippet is rendered. Preload links don't help in fragments, since the page has already loaded.

## Content Security Policy (CSP)
A strict CSP (`style-src` without `'unsafe-inline'`) blocks `style` attributes and every `<style>` element without its nonce. Pass the nonce with the `nonce` option, globally or per image. `true` uses Kirby's nonce:

```php
// site/config/config.php
return [
  'timnarr.imagex' => [
    'nonce' => true, // or a string with your own nonce
  ],
];
```

Then use the same nonce in your CSP header, e.g. `style-src 'nonce-<?= $kirby->nonce() ?>'`. For an image with `'focusPoint' => true`:

```html
<head>
  <style nonce="r4nd0m">#imagex-23849647 { object-fit: cover; object-position: 40% 50%; }</style>
</head>
<body>
  <picture>
    <!-- sources … -->
    <img decoding="async" height="400" id="imagex-23849647" loading="lazy" sizes="auto, 100vw" src="…" width="400">
  </picture>
</body>
```

Every `<style>` element gets the nonce. A `style` attribute can't carry one, so with a nonce, the focus point moves from the `style` attribute into the `<style>` element. Styles you pass yourself in `attributes` stay inline, so use classes instead. In [JSON](#json-output), the focus styles move into `artDirectionStyles`; add the nonce yourself when you output them.

⚠️ **Kirby's page cache:** A nonce must change with every request. A cached page keeps the nonce of the request that filled the cache, so the browser blocks the styles. Exclude pages with nonces from the [page cache](https://getkirby.com/docs/guide/cache#caching-pages), or send cached pages a CSP that allows inline styles without a nonce: `style-src 'self' 'unsafe-inline'`. Browsers ignore `'unsafe-inline'` as soon as `style-src` contains a nonce, so the header must not have one.

## SVGs and Animated GIFs
**Files Kirby can't resize**, like SVGs, are output as they are, in a plain `<img>`:

```php
<?php snippet('imagex-picture', ['image' => $svg, 'ratio' => '16/9']) ?>
```

```html
<picture>
  <img decoding="async" height="225" loading="lazy" sizes="auto, 100vw" src="/media/…/icon.svg" width="400">
</picture>
```

There's no `<source>`, no `srcset` and no `compareFormats`, since every size and format would be the same file. `width` and `height` still come from the preset and the ratio. With `ratio: 'intrinsic'`, the SVG needs `width`/`height` attributes or a `viewBox`. Art direction needs images Kirby can resize: an entry with such an image throws an error, and so does an entry without `image` when the main image can't be resized.

**Animated GIFs** lose their animation in AVIF: Kirby only keeps the first frame. For WebP, only the `im` thumb driver is documented to keep all frames. Choose the formats per image:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  // WebP only (needs the `im` driver to stay animated)
  'formats' => $image->extension() === 'gif' ? ['webp'] : null,
]) ?>
```

To keep the GIF, pass `'formats' => []` together with `'srcsetInImg' => true`. Otherwise, without a `<source>`, the `<img>` only gets the smallest width.

## Headless and PHP Usage

### JSON Output
For headless setups, APIs or rendering in JavaScript, the `imagex-picture-json` snippet returns the same data as JSON. It takes the same options:

```php
<?= snippet('imagex-picture-json', [
  'image' => $image,
  'ratio' => '16/9',
  'attributes' => ['img' => ['alt' => $image->alt()]],
], return: true) ?>
```

```json
{
  "picture": {},
  "sources": [
    { "type": "image/avif", "width": 400, "height": 225, "sizes": "auto, 100vw", "srcset": "/media/…/image-400x225-crop-q65.avif 400w, …" },
    { "type": "image/webp", "width": 400, "height": 225, "sizes": "auto, 100vw", "srcset": "/media/…/image-400x225-crop-q80.webp 400w, …" }
  ],
  "img": {
    "src": "/media/…/image-400x225-crop.jpg",
    "width": 400,
    "height": 225,
    "decoding": "async",
    "sizes": "auto, 100vw",
    "loading": "lazy",
    "alt": "A mountain lake"
  },
  "artDirectionStyles": "",
  "preloadLinks": []
}
```

- `picture`, `img` and every entry of `sources` are attributes you can spread onto the element, e.g. `<img {...data.img} />` in JSX.
- `artDirectionStyles` is the [CSS for art direction](#keeping-the-img-in-sync), and `preloadLinks` are the attributes of the [preload links](#preload-links). Both are empty if not needed. The JSON snippet doesn't use the stacks, so output them yourself.

See the [JSON output example](/docs/examples/json-output.md).

### `$file->imagex()`
In PHP code, call `imagex()` on a file. It takes the same options, without `image`. Echo it for the `<picture>`, or call `toArray()` for the JSON data:

```php
<?= $image->imagex(['ratio' => '16/9', 'attributes' => ['img' => ['alt' => $image->alt()]]]) ?>
```

```php
// e.g. in a Kirby route
return ['hero' => $page->cover()->toFile()->imagex(['ratio' => '16/9'])->toArray()];
```

It's stricter than the snippets: a misspelled option like `ration` throws an error, and variables from your controller are never picked up. Echoing renders the `imagex-picture` snippet, including your own version in `site/snippets`. `json_encode()` returns the same JSON as the `imagex-picture-json` snippet.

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
    'srcsetInImg' => false,
  ],
];
```

Every option except `cache` can be overridden per image with the [snippet option](#snippet-options) of the same name. `compareFormatsWeights` is overridden by passing the weights to `compareFormats`.

| Option | Default | Description |
| ------ | ------- | ----------- |
| `cache` | `true` | Caches the result of [`compareFormats`](#cache). |
| `compareFormatsWeights` | `'mobile'` | Weights for [`compareFormats`](#smaller-files-with-compareformats): `'mobile'`, `'desktop'`, `'balanced'` or an array. |
| `customLazyLoading` | `false` | Outputs `data-src`/`data-srcset` for a [JavaScript lazy loading library](#custom-lazy-loading). |
| `formats` | `['avif', 'webp']` | The modern formats, from most to least modern: `<picture>` uses the first one the browser supports. Each needs a [format preset](#ratios-and-srcset-presets). Use `'original'` for a `<source>` in the image's own format, with the base preset, e.g. `['avif', 'webp', 'original']`, or `['original']` for art direction without modern formats. Don't add the original format by name, like `'jpeg'`, since it differs per upload. |
| `nonce` | `null` | CSP nonce for the `<style>` elements: a string, `true` for Kirby's nonce, or `false`/`null` for none. See [CSP](#content-security-policy-csp). |
| `relativeUrls` | `false` | Outputs root-relative URLs (`/media/…`). Only the origin is removed, so subfolder installs and multi-language sites keep working. |
| `srcsetInImg` | `false` | With `true`, the `<img>` also gets a `srcset` from the base preset. Without it, the `<img>` only has a `src` with the smallest width: every browser that supports WebP uses a `<source>` instead. Set it to `true` if there's no `<source>` in a format every browser supports, e.g. with `formats` `[]` or only `['avif']`. |

### Snippet Options
The options of the `imagex-picture` and `imagex-picture-json` snippets, [`$file->imagex()`](#imagexarray-options--) and the `Imagex` class. Only `image` is required.

| Option | Default | Description |
| ------ | ------- | ----------- |
| `image` | – | Required. A Kirby file, e.g. `$page->cover()->toFile()`. |
| `ratio` | `'intrinsic'` | Aspect ratio as `'x/y'`. `'intrinsic'` uses the image's own ratio. See [Ratios](#ratios-and-srcset-presets). |
| `preset` | `'default'` | Base name of the [srcset preset](#ratios-and-srcset-presets), without the format suffix. |
| `sizes` | `null` | The [`sizes`](#sizes) of the `<img>` and every `<source>`. |
| `loading` | `'lazy'` | `'lazy'` or `'eager'`. `preload` makes it `'eager'` and adds `fetchpriority="high"`. See [Loading](#loading-and-critical-images). |
| `attributes` | `[]` | HTML attributes for `picture`, `img` and `sources`. See [Attributes](#attributes). |
| `artDirection` | `[]` | Sources with their own `media`, `ratio`, `image` and `attributes`. See [Art Direction](#art-direction). |
| `focusPoint` | `false` | Applies the image's focus point as `object-position`. See [Focus Point](#focus-point). |
| `preload` | `false` | Adds [preload links](#preload-links) to the `<head>` and `fetchpriority="high"` to the `<img>`. For your LCP image only. |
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
Requires PHP 8.4.1+ with the GD extension (the plugin itself runs on PHP 8.3).

```
composer install    # also installs the Git hooks
composer test       # PHPUnit
composer lint       # PHP CS Fixer, dry run
composer lint:fix   # PHP CS Fixer, apply fixes
composer check      # lint + test, what CI runs
```

The hooks fix the code style of staged PHP files before each commit and run the tests before each push. See [CONTRIBUTING.md](CONTRIBUTING.md) for commits, pull requests and docs.

## License
[MIT License](./LICENSE) Copyright © 2024-present Tim Narr
