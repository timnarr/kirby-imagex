![Kirby Imagex Banner](/.github/imagex-banner.png)

# Kirby Imagex
**Modern Images for Kirby CMS** – Imagex helps you orchestrate modern, responsive and performant images in Kirby.

**Requirements:** Kirby 6 · PHP 8.3–8.6 (for Kirby 5 use [v0.5.x](https://github.com/timnarr/kirby-imagex/releases/tag/0.5.1))


## Features
- 🌠 Dynamic generation of image srcsets for art-directed or media-condition-based images.
- 📐 Helps you easily change the aspect ratio without the need to define new srcset presets.
- 😴 Supports native lazy loading and is customizable for JavaScript lazy loading libraries.
- 🚀 Improve the performance of your critical LCP (Largest Contentful Paint) images, utilizing `Priority Hints` and preload links in the `<head>`.
- ⚡️ Supports multiple modern image formats, like AVIF and WebP.
- 🧩 Can easily be integrated as a snippet into existing blocks/projects.
- 🪄 Uses only Kirby's core capabilities for image handling.

## Getting Started
Five steps to get Imagex running:

1. [Install via Composer](#installation-via-composer)
2. [Set up Imagex global plugin config](#global-configuration)
3. [Adjust Kirby's thumbs config and add srcset presets](#adjust-kirbys-thumbs-config-and-add-srcset-presets)
4. [Place the Imagex stacks in your `<head>`](#place-the-imagex-stacks-in-your-head) (required)
5. [Configure and pass options to the Imagex snippet](#snippet-configuration-and-usage)

### Examples for Different Configurations and HTML Output
You'll find all examples in the [examples.md](/docs/examples/README.md).

## Installation via Composer
```
composer require timnarr/kirby-imagex
```

Composer is the only supported installation method. Imagex loads its classes and helpers through Composer's autoloader, so installing it as a ZIP download or Git submodule won't work.

## Global Configuration
Configure global settings in your `config.php` file:
```php
return [
  'timnarr.imagex' => [
    'cache' => true,
    'compareFormatsWeights' => 'mobile',
    'customLazyLoading' => false,
    'formats' => ['avif', 'webp'],
    'srcsetInImg' => true,
    'nonce' => null,
    'relativeUrls' => false,
  ],
];
```

### Global Options

Every global option except `cache` can be overridden for a single image with the [snippet option](#snippet-options) of the same name. `compareFormatsWeights` is overridden by passing the weights to `compareFormats`, e.g. `'compareFormats' => 'desktop'`.

| Option | Default | Type | Description |
| ------ | ------- | ---- | ----------- |
| `cache` | `true` | Boolean | Imagex will cache some calculations. Read more about it here: "[Cache](#cache)" |
| `compareFormatsWeights` | `'mobile'` | String or Array | Controls the weighting used when comparing format sizes via `compareFormats`. Preset strings: `'mobile'` (50/30/20), `'desktop'` (20/30/50), `'balanced'` (34/33/33). For custom weights pass an array: `['small' => 0.4, 'medium' => 0.4, 'large' => 0.2]` — values must sum to `1.0`. Read more: "[Dynamic Format Size Handling](#dynamic-format-size-handling)". |
| `customLazyLoading` | `false` | Boolean | Imagex will initially use native lazy loading with the `loading` attribute. Enable this option if you want to use a custom lazy loading library like lazysizes or any other JS-based solution. Imagex will then automatically use `data-src` and `data-srcset`. If you need something like `data-sizes="auto"` please use the snippet options to add it as a lazy HTML attribute. |
| `formats` | `['avif', 'webp']` | Array with Strings | Define the modern image formats you want to use. ⚠️ Order matters here! You should go from the most to less modern format. The order in this array also affects the `compareFormats` snippet-option. [Read more about why the correct order is important](#why-order-matters). Don't add the original format by name (e.g. `'jpeg'`), since the image's format differs per upload. Use `'original'` instead: it adds a `<source>` in the image's own format, using the base srcset preset, at this position in the order, e.g. `['avif', 'webp', 'original']`. Useful when modern formats like AVIF or WebP can't be used, but you still need art-directed picture sources at different breakpoints / media conditions: `['original']`. |
| `srcsetInImg` | `true` | Boolean | Set to `false` to only output the `src` attribute in the `<img>` tag. The smallest size from the given srcset-preset is used and the `srcset` attribute is omitted. |
| `nonce` | `null` | String or Boolean | CSP nonce for the generated `<style>` elements of all images. `true` uses Kirby's nonce (`$kirby->nonce()`). [Read more here](#content-security-policy-csp). |
| `relativeUrls` | `false` | Boolean | Output root-relative image URLs (`/media/…`) when active. Only the origin of your site URL is removed, so subfolder installs and multi-language sites keep working. |

`customLazyloading` and `noSrcsetInImg` were renamed to `customLazyLoading` and `srcsetInImg` (with the opposite value), and the format `'originalformat'` to `'original'`. `addOriginalFormatAsSource` is deprecated: add `'original'` to `formats` instead. The snippet option `compareFormatsWeights` is deprecated as well: pass the weights to `compareFormats`. The snippet options `srcset` and `focus` were renamed to `preset` and `focusPoint`. The old names still work, with a deprecation warning in debug mode, but will be removed in a future release.

## Adjust Kirby's Thumbs Config and Add Srcset Presets
The srcset configuration is still set up as you know it from Kirby, [like described here](https://getkirby.com/docs/reference/objects/cms/file/srcset#define-presets__extended-example).

Set your srcset preset, like `my-srcset`, and define only the `width` — no `height` needed. Imagex calculates the height from the `ratio` you pass to the snippet, so one preset works for any aspect ratio. Switching from `16/9` to `1/1` is a one-line change, no new presets needed.

Kirby's shorthand forms work too: `'my-srcset' => [400, 800, 1200]` or `[400 => '1x', 800 => '2x']`.

You don't need to set `crop`: Imagex sets a missing or `false` `crop` to `true`, since a thumb would otherwise lose its ratio. With `true`, Kirby anchors the crop at the image's [focus point](#focus-point-support). A crop position like `'top left'` is kept, but overrides the focus point.

If you use AVIF and/or WebP, add a separate preset per format by copying the base preset, appending `-{format}` to the name, and setting the `format` option. This gives you full control over quality per format.

The quality settings for the modern formats shouldn't simply be taken from the default preset: AVIF and WebP need different quality values than JPEG to look the same. As a rule of thumb, use **AVIF = JPEG − 15** and **WebP = JPEG + 5**. From JPEG 80 upwards, use the same value for WebP as for JPEG.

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


```php
// config.php
'thumbs' => [
  'srcsets' => [
    'my-srcset' => [ // preset for JPEG and PNG
      '400w'  => ['width' =>  400, 'crop' => true, 'quality' => 80],
      '800w'  => ['width' =>  800, 'crop' => true, 'quality' => 80],
      '1200w' => ['width' => 1200, 'crop' => true, 'quality' => 80],
    ],
    'my-srcset-webp' => [ // preset for webp
      '400w'  => ['width' =>  400, 'crop' => true, 'quality' => 80, 'format' => 'webp', 'sharpen' => 10],
      '800w'  => ['width' =>  800, 'crop' => true, 'quality' => 80, 'format' => 'webp', 'sharpen' => 10],
      '1200w' => ['width' => 1200, 'crop' => true, 'quality' => 80, 'format' => 'webp', 'sharpen' => 10],
    ],
    'my-srcset-avif' => [ // preset for avif
      '400w'  => ['width' =>  400, 'crop' => true, 'quality' => 65, 'format' => 'avif', 'sharpen' => 25],
      '800w'  => ['width' =>  800, 'crop' => true, 'quality' => 65, 'format' => 'avif', 'sharpen' => 25],
      '1200w' => ['width' => 1200, 'crop' => true, 'quality' => 65, 'format' => 'avif', 'sharpen' => 25],
    ],
    // other srcset definitions
```

## Place the Imagex Stacks in Your `<head>`
⚠️ **Required:** Imagex doesn't add anything to your `<head>` on its own. You have to place two Kirby 6 [template stacks](https://getkirby.com/releases/6) there manually, usually in your header snippet:

```php
// site/snippets/header.php
<head>
  <!-- … -->
  <?php stack('imagex-preloads') ?>
  <!-- your stylesheets … -->
  <?php stack('imagex-styles') ?>
</head>
```

The `imagex-picture` snippet pushes its head elements into these stacks, whose names are fixed:

- `imagex-preloads`: the [preload links](#preload-links) of images with `preload: true`. Identical links (e.g. the same image rendered twice) are only added once.
- `imagex-styles`: one `<style>` element per image with [art-direction](#art-directed-img-styles) or focus styles, with its [`nonce`](#content-security-policy-csp) if set. Images without styles push nothing.

Template stacks let snippets add content to another place of the page — even if it was rendered before: `stack()` outputs a placeholder that Kirby fills once the whole page is rendered. Where you place each stack is up to you, e.g. preload links before your stylesheets.

If a stack is missing on a page, Imagex can't tell: its preload links or styles are silently dropped, and art-directed images keep the default ratio. So place both on every page that renders `imagex-picture` snippets, even if you don't use `preload` yet. For HTML without a `<head>`, see [HTML fragments](#html-fragments-without-a-head). This applies to echoing [`$file->imagex()`](#imagexarray-options--) as well, since it renders the `imagex-picture` snippet. The `imagex-picture-json` snippet doesn't use the stacks: it returns `preloadLinks` and `artDirectionStyles` instead. The names are also available as `TimNarr\Imagex::PRELOAD_STACK` and `TimNarr\Imagex::STYLE_STACK`.

### HTML Fragments Without a `<head>`
Some HTML is rendered without a page around it, e.g. a route that returns more images for "load more", infinite scroll or htmx, or `$block->toHtml()` in an API response. There's no `<head>` that outputs the stacks, so the styles would be lost and art-directed images would keep the default ratio and focus point. Set `inlineStyles` for these images to render their `<style>` element right before the `<picture>`, as in a regular `<body>`:

```php
<?php snippet('imagex-picture', [
  'image' => $image->toFile(),
  'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '21/9']],
  'inlineStyles' => true,
]) ?>
```

```html
<style>@media (width >= 800px) { #imagex-a1b2c3d4 { aspect-ratio: 21 / 9 !important; } }</style>
<picture>
  <!-- sources ... -->
  <img id="imagex-a1b2c3d4" ...>
</picture>
```

Alternatively, output the stack inside the fragment's snippet itself: `<?php stack('imagex-styles') ?>` works anywhere, because Kirby replaces it once the outermost snippet is rendered. If your frontend builds the markup itself, use the `imagex-picture-json` snippet, which returns the CSS under `artDirectionStyles`. Preload links don't make sense in fragments: the page they're loaded into has already started.

## Snippet Configuration and Usage
Pass the file object of your image and other options to the Imagex snippet as follows:

```php
// Define your options and pass them to the `imagex-picture` snippet
<?php
$options = [
  'image' => $image->toFile(),
  'sizes' => '100vw',
  'attributes' => [
    'img' => [
      'class' => ['my-image'],
      'style' => ['background: red;'],
    ],
  ],
  'ratio' => '16/9',
  'preset' => 'my-srcset',
  'loading' => 'lazy',
];
?>

<?php snippet('imagex-picture', $options) ?>
```

Set `sizes`: Imagex adds it to the `<img>` and every `<source>`, since a `<source>` doesn't inherit the `<img>`'s `sizes`. Without it, the browser assumes `100vw` and may load a larger image than needed. A `sizes` in `attributes` overrides it for that element.

Imagex outputs a `<picture>` element with `<source>` elements and one `<img>`. If you need extra HTML you can wrap the Imagex snippet accordingly. Handle `svg` or `gif` files differently as needed!

```php
<?php

$options = [
  'image' => $image->toFile(),
  // ... other imagex options
];

?>

<figure>
  <?php if ($image->extension() === 'svg' || $image->extension() === 'gif'): ?>
    <?php snippet('svg-gif-image') ?> // handle svg and gif files differently
  <?php else: ?>
    <?php snippet('imagex-picture', $options) ?>
  <?php endif; ?>
  <figcaption>Lorem ipsum</figcaption>
</figure>
```

### JSON Output
If you need JSON output instead of HTML markup (for headless CMS setups, API endpoints, or JavaScript-driven rendering), use the `imagex-picture-json.php` snippet:

```php
<?php
$options = [
  'image' => $image->toFile(),
  'ratio' => '16/9',
  'preset' => 'my-srcset',
  // ... all other options work the same
];

$json = snippet('imagex-picture-json', $options, true);
echo $json;
?>
```

The JSON output always has the same five keys:

- `picture`, `img`: attribute objects for the `<picture>` and `<img>` elements
- `sources`: a list of attribute objects, one per `<source>`, in output order
- `artDirectionStyles`: the [art-directed `<img>` styles](#art-directed-img-styles) as a CSS string, empty if there are none
- `preloadLinks`: a list of attribute objects for the [preload links](#preload-links), empty unless `preload` is enabled

Each attribute object can be spread onto its element as is, e.g. `<img {...data.img} />` in JSX. In PHP, `Imagex::toArray()` returns the same data as an array. See the [JSON output example](/docs/examples/json-output.md) for more details.

### Snippet Options
Only `image` is required — everything else has sane defaults. The same options work for the snippets, [`$file->imagex()`](#imagexarray-options--) and the `Imagex` class.

⚠️ Snippets can't tell your options apart from other variables in their scope: a misspelled option like `ration` is ignored, and since Kirby passes controller data to every snippet, a controller variable named like an option (e.g. `$ratio` or `$image`) is used whenever you don't pass that option yourself. [`$file->imagex()`](#imagexarray-options--) only gets the options you pass and throws on unknown ones.

- **Flat attribute syntax:** Attributes passed directly to `picture`/`img`/`sources` are auto-treated as `shared`. Use the full `shared`/`eager`/`lazy` structure when you need loading-mode-specific values.
- **Override anything:** Developer-defined attributes always win. `class` and `style` are merged; all others are replaced. Defaults: `loading: 'eager'` → `fetchpriority: 'high'`; `decoding: 'async'`.
- **`class` and `style` accept strings or arrays** — strings are auto-converted (`'foo bar'` → `['foo', 'bar']`). `null`/`false`, as the value or inside arrays, add nothing, useful for conditional classes: `$condition ? 'my-class' : null`. Each `style` declaration gets a trailing `;` if it's missing, so declarations from `shared` and `eager`/`lazy` don't run together.
- **Kirby fields work as values**, e.g. `'alt' => $image->alt()`: they are converted to strings, so the HTML and JSON output get the same value.
- ⚠️ When overriding `width`, `height`, `src`, or `srcset`, you are responsible for keeping dimensions consistent with your ratio. [See details here](#overriding-default-attributes).

| Option | Default | Type | Description |
| ------ | ------- | ---- | ----------- |
| `image` | – | File-Object | Required. Your initial image. Be sure to return a file object here: `$imageField->toFile()`. |
| `loading` | `'lazy'`, `'eager'` with `preload` | String | Set to `'eager'` or `'lazy'`. If an image is placed "above-the-fold" it should use `'eager'`. When `'eager'`, Imagex disables lazy loading and sets `fetchpriority="high"` automatically. You can add your logic here to determine if an image is critical, for example: Let the editor choose in the panel by adding a toggle field or query the index of your image blocks. |
| `preset` | `'default'` | String | Name of the srcset preset (e.g. `'my-srcset'`, without format suffix), configured in [Kirby's config](#adjust-kirbys-thumbs-config-and-add-srcset-presets). Imagex automatically resolves the format-specific variants (`my-srcset-webp`, `my-srcset-avif`) — you only pass the base name. |
| `ratio` | `'intrinsic'` | String | Set the desired aspect ratio here. Can be omitted, default is `intrinsic`, which means the ratio of the provided image is used. Pass your ratio in this format: `x/y`. |
| `sizes` | `null` | String | The [`sizes`](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/img#sizes) of the `<img>` and every `<source>`, e.g. `'(width >= 800px) 50vw, 100vw'`. A `<source>` doesn't inherit the `<img>`'s `sizes`, so set it here instead of per element. A `sizes` in `attributes` overrides it for that element. Also used for the `imagesizes` of [preload links](#preload-links). |
| `attributes` | `[]` | Array | HTML attributes grouped by element: `picture`, `img`, `sources`. Each can be flat (auto-converted to `shared`) or use the full `shared`/`eager`/`lazy` structure for loading-mode-specific attributes. Other keys (e.g. `image` instead of `img`) throw an error. |
| `artDirection` | `[]` | Array | Art-directed sources with `media` (required, a media condition — we recommend the [range syntax](https://www.w3.org/TR/mediaqueries-4/#mq-range-context) like `(width >= 800px)`), `ratio`, `image`, and `attributes` options. Other keys throw an error. Order matters! Browsers use the first `<source>` with a matching media condition. Order width-based media queries from large to small. Per entry: `attributes` can be flat or structured, just like `attributes.sources`. `image` is optional — omit it to reuse the main `image` at a different ratio without needing a second file. `ratio` is optional — falls back to `'intrinsic'` (not the main `ratio`). [Read more about art-directed `<img>` styles here](#art-directed-img-styles). |
| `compareFormats` | `false` | Boolean, String or Array | In some cases AVIF files can be larger than WebP. If this option is set to `true`, it enables a dynamic size comparison between the specified image formats, weighted by the global `compareFormatsWeights`. Pass a weights preset (`'mobile'`, `'desktop'`, `'balanced'`) or a weights array instead of `true` to compare with those, e.g. `'compareFormats' => 'desktop'`. ⚠️ The `formats` order in `config.php` matters here! [Read more about it here](#dynamic-format-size-handling). |
| `focusPoint` | `false` | Boolean | Applies the image's Kirby `focus` field (the same one `thumb(['crop' => true])` already uses for cropping) as `object-position` on the `<img>`, plus `object-fit: cover`. Falls back to `'center'` when no focus point is set. [Read more here](#focus-point-support). |
| `nonce` | `null` | String or Boolean | CSP nonce for the generated `<style>` element. `true` uses Kirby's nonce (`$kirby->nonce()`), `false` none, `null` the global option. With a nonce set, the `focusPoint` styles are moved from the `<img>`'s `style` attribute into that `<style>` element, so the output works with a strict Content Security Policy. [Read more here](#content-security-policy-csp). |
| `inlineStyles` | `false` | Boolean | Renders this image's `<style>` element right before the `<picture>` instead of pushing it into the [`imagex-styles` stack](#place-the-imagex-stacks-in-your-head). Use it when there's no `<head>` to output the stack in, e.g. for [HTML fragments](#html-fragments-without-a-head). No effect in `imagex-picture-json`, which returns the CSS under `artDirectionStyles`. |
| `formats` | `null` | Array or `null` | Overrides the global [`formats`](#global-options) for this image, e.g. `['webp']` or `[]` for no modern formats at all. `null` uses the global option. Each format needs its srcset preset (`my-srcset-webp`, …). Useful for animated GIFs, see "[Files Kirby Can't Resize and Animated GIFs](#files-kirby-cant-resize-and-animated-gifs)". |
| `preload` | `false` | Boolean | Adds `<link rel="preload">` elements for this image to the `<head>`, so the browser starts fetching it before it reaches the `<picture>`. Sets `loading` to `'eager'` (an explicit `'lazy'` throws). For `imagex-picture`, output the [`imagex-preloads` stack](#place-the-imagex-stacks-in-your-head) in your `<head>` (`imagex-picture-json` returns the links under `preloadLinks` instead). Use it for your LCP image only. [Read more here](#preload-links). |
| `customLazyLoading`, `relativeUrls`, `srcsetInImg` | `null` | Like the global option | Override the [global option](#global-options) of the same name for this image, e.g. `'srcsetInImg' => false`. `null` uses the global option. |

```php
<?php
$options = [
  'image' => $image->toFile(),
  'loading' => $isCritical ? 'eager' : 'lazy',
  'preset' => 'my-srcset',
  'ratio' => '1/1',
  'focusPoint' => true, // apply the image's focus point as object-position
  'sizes' => '760px', // for the <img> and every <source>

  'attributes' => [
    // Simple flat syntax (auto-converted to 'shared')
    'picture' => [
      'class' => ['my-picture-class'],
      'data-attr' => 'my-picture-attribute',
    ],

    // Full syntax with loading-mode-specific attributes
    'img' => [
      'shared' => [
        'class' => [
          'my-image-class',
          $setThisClassWhenTrue ? 'optional-class' : null
        ],
        'alt' => $image->alt(),
        // `object-fit`/`object-position` from the focus point are handled by the `focusPoint` option — see below.
        'style' => ['background-color: red;'],
        'data-attr' => 'my-img-attribute',
      ],
      'eager' => [
        // extend `shared` attributes in eager loading mode
      ],
      'lazy' => [
        // extend `shared` attributes in lazy loading mode
        'class' => ['js-lazyload'],
      ],
    ],
  ],

  // Art direction with media query in each item
  'artDirection' => [
    [
      'media' => '(width >= 1200px)',
      'ratio' => '21/9',
    ],
    [
      'media' => '(width >= 820px)',
      'image' => $artDirectedImage,
    ],
    [
      'media' => '(prefers-color-scheme: dark)',
      'ratio' => '16/9',
      'image' => $darkModeImage,
    ],
    [
      'media' => '(orientation: landscape)',
      'ratio' => '21/9',
      'attributes' => ['shared' => ['data-landscape' => 'true']],
    ],
  ],
];

// Pass your options to the `imagex-picture` snippet
<?php snippet('imagex-picture', $options) ?>
```

### Overriding Default Attributes
Common reasons to override: provide a larger `src` for crawlers/SEO (they only read `<img src>`), set a LQIP placeholder for custom lazy loading, or change `loading`/`fetchpriority` for a specific image.

**`src` as fallback:** Modern browsers always prefer images from `srcset`/`<source>`. You can safely override `src` with a larger or differently-cropped image for SEO without affecting browser rendering.

```php
<?php
// Provide a larger image for crawlers while keeping optimized srcset for browsers
$options = [
  'image' => $image->toFile(),
  'attributes' => [
    'img' => [
      'src' => $image->thumb(['width' => 1200, 'quality' => 85])->url(), // large image for crawlers
      'alt' => $image->alt(),
    ],
  ],
  'preset' => 'my-srcset',
];

snippet('imagex-picture', $options);
```

**Ratio consistency:** When you override `width`, `height`, `src`, or `srcset`, ensure your custom values match each other and the image ratio to avoid layout shifts. Use `null` or `false` to remove an attribute entirely. In most cases you should let Imagex handle dimensions automatically.

See [overriding-attributes.md](/docs/examples/overriding-attributes.md) for more examples including LQIP placeholders and dimension overrides.

### Focus Point Support
Kirby's native `focus` content field is already used by `thumb(['crop' => true])` to anchor cropping — Imagex's srcset presets pick this up automatically since `crop` is always `true` there. Set `'focusPoint' => true` in the snippet options to also apply it as CSS on the `<img>`:

```php
<?php
$options = [
  'image' => $image->toFile(),
  'ratio' => '1/1',
  'preset' => 'my-srcset',
  'focusPoint' => true,
];
?>

<?php snippet('imagex-picture', $options) ?>
```

This adds `object-fit: cover;` and `object-position: <focus value>;` (falling back to `'center'` when no focus point is set, or when the field's content isn't a valid CSS position value) to the `<img>`'s `style` attribute. It's useful whenever the `<img>` is displayed at an aspect ratio or in a container that doesn't exactly match the cropped thumbnail. Like every other default, it can be overridden via `attributes.img` — `style` values are merged, so your own declarations simply take precedence in the cascade.

### Art-Directed `<img>` Styles
An `artDirection` entry's `ratio` only controls the crop of **that source's own thumbnail** (see the [`artDirection` option above](#snippet-options)) — it decides which file the browser fetches. It does **not** change the `<img>` element's own ratio: Imagex always derives the `<img>`'s `width`/`height`/`style` from the base `ratio` (and, with `focusPoint` enabled, the base image's focus point), regardless of which `<source>` the browser actually matched. This is a browser limitation, not an Imagex one: `<picture>` swaps which file is loaded, not the `<img>`'s own CSS.

To keep the `<img>` visually in sync, call `$imagex->getArtDirectionStyles()` — it returns `@media`-scoped CSS (targeting the `<img>`'s `id`, which is generated automatically unless you set your own) for every `artDirection` entry whose `ratio` or (with `focusPoint` enabled) `image` differs from the default. The `imagex-picture` snippet already does this for you:

```php
<?php
$options = [
  'image' => $image->toFile(),
  'ratio' => '3/2',
  'preset' => 'my-srcset',
  'focusPoint' => true,
  'artDirection' => [
    [
      'media' => '(width >= 800px)',
      'ratio' => '21/9',
      'image' => $wideImage->toFile(),
    ],
  ],
];
?>

<?php snippet('imagex-picture', $options) ?>
```

```html
<head>
  <!-- … -->
  <style>@media (width >= 800px) { #imagex-a1b2c3d4 { aspect-ratio: 21 / 9 !important; object-position: 30% 60% !important; } }</style>
</head>
<body>
  <picture>
    <!-- sources ... -->
    <img id="imagex-a1b2c3d4" style="object-fit: cover; object-position: 40% 50%;" ...>
  </picture>
</body>
```

The `<style>` element goes into the [`imagex-styles` stack](#place-the-imagex-stacks-in-your-head) in the `<head>`. Rules are only generated when at least one source actually changes the `aspect-ratio` or `object-position` — if none does, there's no `<style>` element and no generated `id`. Once one source changes a property, every source gets a rule for it, output in reverse order: several media queries can match at once, and CSS applies the last matching rule while `<picture>` uses the first matching `<source>`. When using `imagex-picture-json` for headless output, the same CSS string is available under the top-level `artDirectionStyles` key (an empty string if there are no rules) so the consuming frontend can inject it itself.

### Content Security Policy (CSP)
Imagex can output inline CSS in two places: the `<style>` element with [art-directed `<img>` styles](#art-directed-img-styles), and the `<img>`'s `style` attribute for [`focusPoint`](#focus-point-support). A strict CSP (`style-src` without `'unsafe-inline'`) blocks both.

Pass the nonce your CSP header uses via the `nonce` option, per image or once globally. `true` uses Kirby's nonce, `$kirby->nonce()`: use it in your CSP header as well, e.g. `style-src 'nonce-<?= $kirby->nonce() ?>'`.

```php
// config.php
return [
  'timnarr.imagex' => [
    'nonce' => true, // Kirby's nonce, or a string with your own
  ],
];
```

```php
<?php snippet('imagex-picture', [
  'image' => $image->toFile(),
  'focusPoint' => true,
  'nonce' => $cspNonce, // per image: the nonce from your Content-Security-Policy header
]) ?>
```

```html
<!-- in the <head> -->
<style nonce="r4nd0m">#imagex-a1b2c3d4 { object-fit: cover; object-position: 40% 50%; }</style>
<!-- … -->
<picture>
  <!-- sources ... -->
  <img id="imagex-a1b2c3d4" ...>
</picture>
```

The `<style>` element gets the `nonce` attribute, and since nonces only apply to `<style>` elements (not `style` attributes), the `focusPoint` styles move into it as an `#id` rule. Its specificity still beats class-based CSS. Style attributes you pass yourself via `attributes` stay inline — use classes instead when your CSP is strict. In the `imagex-picture-json` snippet, the nonce only moves the focus styles into `artDirectionStyles`; your frontend adds its own nonce when injecting them.

⚠️ **Nonces and Kirby's page cache:** a nonce has to change with every request. With the [page cache](https://getkirby.com/docs/guide/cache#caching-pages) enabled, the cached HTML keeps the nonce of the request that filled the cache, while your CSP header sends a new one: the browser then blocks the `<style>` elements. Exclude pages with nonces from the page cache (`'cache' => ['pages' => ['ignore' => …]]`), or use a CSP without nonces for cached pages.

### Files Kirby Can't Resize and Animated GIFs
**SVGs and other files Kirby can't resize** (`$file->isResizable()` is `false`) are rendered as a plain `<img>` with the original file as `src`: no `<source>` elements and no `srcset`, since every width and format would just be the original file again. `compareFormats` is skipped for them. `width` and `height` are still derived from the srcset preset and `ratio` as usual, so the `<img>` keeps reserving space (for `ratio: 'intrinsic'`, the SVG needs `width`/`height` attributes or a `viewBox`). The `<picture>` wrapper stays, so your `attributes.picture` keep working.

Art-directed sources need a resizable image. An `artDirection` entry whose image can't be resized — or which falls back to a main image that can't — throws an error. A non-resizable main image with resizable art-directed images works: the art-directed `<source>` elements are rendered, the SVG is the default.

**Animated GIFs** lose their animation in most modern formats: Kirby converts them to a still AVIF of the first frame, and only the `im` thumb driver is documented to keep all frames when converting to WebP. Use the `formats` snippet option to choose per image:

```php
<?php snippet('imagex-picture', [
  'image' => $image,
  // WebP only (needs the `im` driver to stay animated), or [] to keep the GIF
  'formats' => $image->extension() === 'gif' ? ['webp'] : null,
]) ?>
```

## File Methods

Imagex registers additional methods on Kirby's `File` object.

### `imagex(array $options = [])`

Creates an `Imagex` instance for the file, with the same [options](#snippet-options) as the snippets (without `image`). Echo it to render the `<picture>`, or use `toArray()` for the [JSON data](#json-output):

```php
<?= $image->imagex([
  'ratio' => '16/9',
  'loading' => 'eager',
  'attributes' => ['img' => ['alt' => $image->alt()]],
]) ?>
```

```php
// e.g. in a Kirby route
return ['hero' => $page->cover()->toFile()->imagex(['ratio' => '16/9'])->toArray()];
```

Unlike the snippets, it only gets the options you pass: unknown options like `ration` throw an error, and controller variables are never picked up. Echoing renders the `imagex-picture` snippet, including your own override in `site/snippets`. `json_encode()` returns the same JSON as the `imagex-picture-json` snippet.

### `thumbRatio(string $ratio, array $options = [])`

Generates a thumb whose dimensions are derived from an aspect ratio string instead of having to calculate the height manually.

| Parameter | Type | Description |
| --------- | ---- | ----------- |
| `$ratio` | String | Aspect ratio in `'x/y'` format (e.g. `'16/9'`), or `'intrinsic'` to use the image's natural ratio. |
| `$options` | Array | Standard Kirby thumb options (`width`, `quality`, `format`, …). `crop` defaults to `true` and is never `false`, so the ratio is always kept. A position like `'top left'` works too. |

**Returns** the thumb `File` object, so you can chain `->url()`, `->width()`, etc.

The primary use case is overriding `src` inside Imagex while keeping the ratio consistent — e.g. for SEO fallback images. Pass the same `$ratio` variable to both Imagex and `thumbRatio`, so the fallback `src` always matches the srcset aspect ratio:

```php
<?php
$ratio = '16/9';

$options = [
  'image' => $image->toFile(),
  'ratio' => $ratio,
  'preset' => 'my-srcset',
  'attributes' => [
    'img' => [
      'shared' => [
        'src' => $image->toFile()->thumbRatio($ratio, ['width' => 1200])->url(),
      ],
    ],
  ],
];
?>

<?php snippet('imagex-picture', $options) ?>
```

See the [thumbRatio example](/docs/examples/thumb-ratio.md) for more details.

## Public API
These are the parts of Imagex covered by semantic versioning. Breaking changes to them are listed in the [changelog](CHANGELOG.md) with a migration note:

- The `imagex-picture` and `imagex-picture-json` snippets and their [options](#snippet-options)
- The JSON structure returned by `imagex-picture-json` (see the [JSON output example](/docs/examples/json-output.md))
- The [global plugin options](#global-options)
- The [`imagex()`](#imagexarray-options--) and [`thumbRatio()`](#thumbratiostring-ratio-array-options--) file methods
- The `TimNarr\Imagex` class: its constructor (same options as the snippets), `getPictureAttributes()`, `getPictureSources()`, `getImgAttributes()`, `getArtDirectionStyles()`, `getInlineStyles()`, `getNonce()`, `getPreloadLinks()` and `toArray()`, the constants `PRELOAD_STACK` and `STYLE_STACK`, as well as rendering it as a string (`echo`) and `json_encode()`

The attribute getters return arrays ready for Kirby's `attr()`, keyed by attribute name. `getPictureSources()` and `getPreloadLinks()` return a list of them, one per `<source>`/`<link>`, in output order. Within an attribute array:

- `null` and `false` mean the attribute is left out. `attr()` skips them; filter them out if you render the attributes yourself.
- `true` is a boolean attribute.
- `class` and `style` are lists of strings (`style` declarations end with `;`), joined with spaces by `attr()`.
- `width` and `height` are integers.
- Other values are strings, or what you passed via `attributes`.

Everything else is internal and may change in any release. That includes the helper functions in the `TimNarr\Imagex` namespace (e.g. `getAspectRatio()`, `mergeHTMLAttributes()`) and `Imagex::fromSnippetData()`. They are marked `@internal`.

## Cache
When `compareFormats` is enabled, the result of the weighted format size comparison is cached per image. The cache key includes the image ID, its last-modified timestamp, the ratio, the srcset presets, the active formats, the weights and the Imagex version — so a new entry is used automatically whenever the image is replaced or updated, or any of these settings change.

Cache entries don't expire. Stale entries (e.g. for replaced or deleted images) stay on disk until the cache is flushed, e.g. by deleting `site/cache/<host>/timnarr/imagex` or calling `kirby()->cache('timnarr.imagex')->flush()`.

Srcset heights (derived from width and ratio) are plain arithmetic and are only memoized per `Imagex` instance, not cached persistently.

## Performance Improvements for Critical Images
Imagex provides features like Priority Hints and preload links for improving the loading times of critical images.

### Automatic Width & Height (CLS Prevention)
Imagex automatically sets `width` and `height` attributes on every `<img>` and `<source>` element. The values are derived from the srcset preset and the `ratio` you pass to the snippet — no manual configuration needed. This lets the browser reserve the correct amount of space before the image loads, preventing [Cumulative Layout Shift (CLS)](https://web.dev/articles/cls).

### Async Decoding
Imagex sets `decoding="async"` on every `<img>` by default. This allows the browser to decode the image off the main thread, keeping interactions smooth. You can override this via `attributes.img` if needed.

### Priority Hints
Imagex will set the priority hint `fetchpriority="high"` to critical images to get the browser to load it sooner. Imagex sets this automatically when you use `'loading' => 'eager'`. You can override this behavior via `attributes.img`. Read more about [fetchpriority here](https://web.dev/articles/fetch-priority#the_fetchpriority_attribute).

### Preload Links
An image is only fetched once the browser's preload scanner reaches its `<picture>`. For your LCP image (e.g. a hero), a preload link in the `<head>` starts the download earlier. Output the [`imagex-preloads` stack](#place-the-imagex-stacks-in-your-head) in your `<head>` and enable `preload` for that image:

```php
<?php snippet('imagex-picture', [
  'image' => $image->toFile(),
  'ratio' => '16/9',
  'preload' => true, // also sets 'loading' => 'eager'
  'sizes' => '100vw',
  'artDirection' => [
    ['media' => '(width >= 800px)', 'ratio' => '21/9'],
  ],
]) ?>
```

```html
<head>
  <!-- … -->
  <link as="image" fetchpriority="high" imagesizes="100vw" imagesrcset="/media/…/image-400x171-crop.avif 400w, …" media="(width >= 800px)" rel="preload" type="image/avif">
  <link as="image" fetchpriority="high" imagesizes="100vw" imagesrcset="/media/…/image-400x225-crop.avif 400w, …" media="(width < 800px)" rel="preload" type="image/avif">
</head>
```

How Imagex builds the links:

- **One format per source.** `<picture>` uses the first `<source>` with a supported format, but a browser fetches *every* preload link whose `type` it supports. So Imagex only preloads the format a browser supporting your most modern format would use — with `compareFormats`, the smallest one. Browsers without support for it simply skip the link.
- **Mutually exclusive media.** `<picture>` uses the first matching `<source>`, but every preload link with a matching `media` is fetched. Imagex therefore extends each art-directed source's `media` so it excludes all earlier ones, and the default source only matches when no art-directed source does. Earlier conditions are negated in [range syntax](https://www.w3.org/TR/mediaqueries-4/#mq-range-context) where possible (`(width >= 800px)` or `(min-width: 800px)` → `(width < 800px)`), otherwise with `not (…)`. This requires media *conditions* like `(width >= 800px)` — media types (`screen and …`) and comma-separated lists throw an error when `preload` is enabled.
- **`imagesizes` is the `<source>`'s `sizes`.** Set it with the [`sizes` option](#snippet-options), which Imagex adds to every `<source>`, or per element via `attributes.sources` or an `artDirection` entry's `attributes`. Without it, both the `<picture>` and the preload link fall back to `100vw`.
- **No `href`.** Browsers without `imagesrcset` support skip the link instead of fetching an image that might not be used. Only images without any `srcset` get an `href`: files Kirby can't resize (e.g. SVGs), or no formats combined with `srcsetInImg: false`.
- `fetchpriority="high"` is set on every link.

Preload only what's visible above the fold, usually a single image: preloads compete with other critical resources like CSS and fonts. In the `imagex-picture-json` snippet, the links are available under the top-level `preloadLinks` key (an empty list when `preload` is off). See the [preload links example](/docs/examples/preload-links.md).

## Why Order Matters?
### Format Order and Media Attribute
The order of `<source>` elements in a `<picture>` element is essential, as browsers select the first matching source based on supported formats and media conditions. Modern formats like AVIF should be listed first, falling back to formats like WebP or JPEG. Imagex will follow the order of the formats defined in the config and you should go from the most to less modern format: `'formats' => ['avif', 'webp']`.

The `media` attribute is also important for responsive designs or art-directed images. With the media attribute you can specify the conditions under which each source should be used. This is important if you want to switch the ratio or the complete image at a specific media condition. You have to take care about the ordering of your `artDirection` entries. Imagex outputs the `<source>` elements grouped by source: every art-directed entry in all its formats (in `artDirection` order), then the main image in all its formats. That way, an art-directed entry always wins over the default at its media condition, even if `compareFormats` picked different formats for the two images.

## Dynamic Format Size Handling
In some cases AVIF files can be larger than WebP and you end up sending larger files and more HTML to the user. If `compareFormats` is set to true, this option enables a dynamic size comparison between the specified image formats. The comparison is based on the order of the formats listed in the format array of your configuration. With the default `formats` array, this option checks whether AVIF is smaller than WebP and only outputs or creates files for AVIF if it's smaller. So again the order of your formats array matters for this feature.

### How Format Comparison Works

Imagex uses a **weighted multi-sample approach** to determine the smallest format:

1. **Multiple Samples**: Instead of checking just one size, Imagex samples three srcset widths:
   - First (smallest width)
   - Middle
   - Last (largest width)

   ⚠️ **This requires Kirby to generate up to three thumbs per format on the first request.** Kirby needs to create the thumb files on disk before their file sizes can be measured, and the comparison result is then stored in the Imagex cache. Subsequent requests are served from cache, but the initial render can be slow — especially with many formats or art-directed images using different source files. Make sure caching is enabled.

   ⚠️ **At least three srcset entries are recommended** for meaningful weighting. With only two entries, the middle and last sample are identical, so the `medium` and `large` weights effectively collapse into one. With a single entry all three samples are the same and weighting has no effect at all.

2. **Configurable Weighting**: The samples are weighted to reflect your audience's typical screen sizes. Configure this globally via `compareFormatsWeights` in your `config.php`, or per image by passing the weights to `compareFormats` instead of `true`, e.g. `'compareFormats' => 'desktop'`. Available presets:
   - `'mobile'` (default) — 50% smallest, 30% middle, 20% largest
   - `'desktop'` — 20% smallest, 30% middle, 50% largest
   - `'balanced'` — roughly equal weight across all three
   - Custom array — `['small' => 0.4, 'medium' => 0.4, 'large' => 0.2]`

3. **Per-Image Comparison for Art Direction**: When using `artDirection` with different source images, each image is compared individually. This means one art-directed image might use AVIF while another uses WebP, depending on which format is smaller for each specific image.

4. **Combining with `'original'`**: When `formats` contains `'original'`, the original format (e.g. JPEG or PNG) is included in the comparison alongside the modern formats. This can be useful when your source images are already well-optimised and a modern format isn't guaranteed to be smaller. Note that the original format always uses the base srcset preset — make sure its quality settings are comparable to the modern format presets, otherwise the comparison may be skewed.

## Roadmap / Ideas
- [x] Add tests for Imagex class
- [x] Use Preload Resource Hints

## License
[MIT License](./LICENSE) Copyright © 2024-present Tim Narr
