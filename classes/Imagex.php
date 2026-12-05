<?php

declare(strict_types = 1);

namespace TimNarr;

use JsonSerializable;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Filesystem\F;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;
use TimNarr\Imagex\Options;
use WeakMap;

use function TimNarr\Imagex\addRatioBasedHeightToSrcsetPreset;
use function TimNarr\Imagex\applyUrlHandlerToAttributes;
use function TimNarr\Imagex\buildPreloadLinks;
use function TimNarr\Imagex\calculateWeightedFormatSize;
use function TimNarr\Imagex\escapeCssIdentifier;
use function TimNarr\Imagex\findKeyOfSmallestValue;
use function TimNarr\Imagex\getAspectRatio;
use function TimNarr\Imagex\isFormatSkippable;
use function TimNarr\Imagex\mergeHTMLAttributes;
use function TimNarr\Imagex\normalizeFormat;
use function TimNarr\Imagex\resolveFocusValue;
use function TimNarr\Imagex\transformForJson;

/**
 * Builds the attributes of a responsive, art-directed <picture> from a Kirby image.
 *
 * The getters return attribute arrays as passed to Kirby's `attr()`, keyed by
 * attribute name. `null` and `false` mean the attribute is left out, `true` is a
 * boolean attribute, `class` and `style` are lists of strings, and `width`/`height`
 * are integers. Other values are strings, or what you passed via `attributes`.
 */
class Imagex implements JsonSerializable
{
	/** The template stack the `imagex-picture` snippet pushes its preload links to. Output it with `<?php stack('imagex-preloads') ?>`. */
	public const PRELOAD_STACK = 'imagex-preloads';

	/** The template stack the `imagex-picture` snippet pushes its <style> elements to. Output it with `<?php stack('imagex-styles') ?>`. */
	public const STYLE_STACK = 'imagex-styles';

	/** The validated options, with defaults and global options applied. */
	protected readonly Options $options;

	/** Whether Kirby can resize/convert the main image (false e.g. for SVGs). */
	private bool $resizable;

	private App $kirby;

	private string|null $artDirectionId = null;
	private string|null $artDirectionStylesCache = null;

	/** Srcset presets with ratio-based heights, keyed by resolved ratio ('x/y') and preset name. */
	private array $dynamicSrcsetPresets = [];

	/** All <source> attributes, built once (used by the <picture> and the preload links). */
	private array|null $pictureSources = null;

	/** The <img> attributes, built once (used by the <img> and the preload links). */
	private array|null $imgAttributesCache = null;

	/** Smallest format per image and ratio, keyed by 'imageId|ratio'. */
	private array $smallestFormats = [];

	/** The instance __toString() is currently rendering, see fromSnippetData(). */
	private static self|null $rendering = null;

	/** How often each generated id was handed out, per Kirby instance (one per request). */
	private static WeakMap|null $generatedIds = null;

	/**
	 * Only `image` is required. Options that are missing or `null` fall back to
	 * their defaults (see Options::DEFAULTS), so the snippets and direct callers
	 * share one set of defaults.
	 *
	 * @param array $options
	 * @throws InvalidArgumentException If options are unknown, missing, invalid or misconfigured.
	 */
	public function __construct(array $options)
	{
		$this->kirby = kirby();
		$this->options = Options::resolve($options, $this->kirby);
		$this->resizable = $this->options->image->isResizable();
	}

	/**
	 * Creates an instance from a snippet's variables, picking only the known
	 * options so the snippets don't have to list them again.
	 *
	 * When the snippet is rendered by __toString(), the rendering instance is
	 * returned instead. It's matched by identity: Kirby merges controller data
	 * into every snippet's scope, so a controller variable named `imagex` must
	 * not be mistaken for it.
	 *
	 * @param array $vars The snippet's variables, e.g. get_defined_vars().
	 * @return static
	 * @throws InvalidArgumentException See __construct().
	 * @internal Not part of the public API — may change in any release.
	 */
	public static function fromSnippetData(array $vars): static
	{
		if (self::$rendering !== null && ($vars['imagex'] ?? null) === self::$rendering) {
			return self::$rendering;
		}

		return new static(array_intersect_key($vars, array_flip(Options::names())));
	}

	/**
	 * Renders the `imagex-picture` snippet for this instance, e.g. `<?= $image->imagex([...]) ?>`.
	 * A snippet override in `site/snippets` is used as well.
	 *
	 * @return string The <picture> HTML.
	 */
	public function __toString(): string
	{
		$previous = self::$rendering;
		self::$rendering = $this;

		try {
			return (string)$this->kirby->snippet('imagex-picture', ['imagex' => $this], return: true);
		} finally {
			self::$rendering = $previous;
		}
	}

	/**
	 * Get a srcset preset with dynamic heights based on aspect ratio.
	 *
	 * Memoized per instance: it's called for the <img>, every format and every
	 * art-directed source, but only depends on the resolved ratio. It's plain
	 * arithmetic, so a persistent cache lookup would cost more than it saves.
	 *
	 * @param string|null $format The format's preset, or null for the <img>'s base preset.
	 * @param string|null $ratio Optional aspect ratio; defaults to object's ratio.
	 * @param File|null $image Optional file object (for 'intrinsic'); defaults to main image.
	 * @return array Srcset preset with dynamic heights.
	 */
	private function getDynamicSrcsetPreset(string|null $format = null, string|null $ratio = null, File|null $image = null): array
	{
		['x' => $ratioX, 'y' => $ratioY] = getAspectRatio($ratio ?? $this->options->ratio, $image ?? $this->options->image);
		$presets = $this->dynamicSrcsetPresets["{$ratioX}/{$ratioY}"] ??= addRatioBasedHeightToSrcsetPreset($this->options->srcsetPresets, $ratioX, $ratioY);

		return $presets[$format === null ? $this->options->preset : $this->options->presetName($format)];
	}

	/**
	 * Get the smallest image format based on weighted file size comparison
	 * (see compareFormatsWeights). Only meaningful with compareFormats enabled,
	 * for which the constructor guarantees at least two formats.
	 *
	 * Protected (not private) so tests can pin the result in a subclass.
	 *
	 * @param File|null $image Optional file object; defaults to main image.
	 * @param string|null $ratio Optional aspect ratio; defaults to object's ratio.
	 * @return string The smallest format.
	 */
	protected function getSmallestFormatForImage(File|null $image = null, string|null $ratio = null): string
	{
		$image ??= $this->options->image;
		$ratio ??= $this->options->ratio;

		// Called per format for every art-directed source — memoize on top of the persistent cache
		return $this->smallestFormats[$image->id() . '|' . $ratio] ??= $this->compareFormatSizes($image, $ratio);
	}

	/**
	 * Whether a format's <source> is left out because compareFormats found a
	 * smaller format later in the configured order (see isFormatSkippable()).
	 *
	 * @param string $format The format to check.
	 * @param File|null $image Optional file object; defaults to main image.
	 * @param string|null $ratio Optional aspect ratio; defaults to object's ratio.
	 * @return bool True if the format's <source> should be skipped.
	 */
	private function isFormatSkipped(string $format, File|null $image = null, string|null $ratio = null): bool
	{
		// Only called for resizable images: getPictureSources() leaves out the main image
		// if Kirby can't resize it, and Options::resolve() rejects such files
		return $this->options->compareFormats
			&& isFormatSkippable($format, $this->options->formats, $this->getSmallestFormatForImage($image, $ratio));
	}

	/**
	 * Generates sample thumbs in every format and returns the format with the
	 * smallest weighted file size. The result is cached persistently, keyed by
	 * everything it depends on (including the file's modification time).
	 *
	 * @param File $image The image to compare formats for.
	 * @param string $ratio Aspect ratio of the generated thumbs.
	 * @return string The smallest format.
	 */
	private function compareFormatSizes(File $image, string $ratio): string
	{
		$cacheKey = implode('-', [
			$this->kirby->plugin('timnarr/imagex')->version(),
			$image->id(),
			(string)$image->modified(),
			$ratio,
			json_encode($this->options->srcsetPresets),
			implode(',', $this->options->formats),
			json_encode($this->options->compareFormatsWeights),
		]);
		$cacheId = 'compare-formats-' . Str::slug($image->id()) . '-' . hash('xxh3', $cacheKey);

		return $this->kirby->cache('timnarr.imagex')->getOrSet($cacheId, function () use ($image, $ratio) {
			$formatSizes = [];

			foreach ($this->options->formats as $format) {
				$formatSizes[$format] = calculateWeightedFormatSize($image, $this->getDynamicSrcsetPreset($format, $ratio, $image), $this->options->compareFormatsWeights);
			}

			return findKeyOfSmallestValue($formatSizes);
		});
	}

	/**
	 * Get the <img> tag attributes based on srcset preset and user defined + default attributes.
	 *
	 * @return array<string, string|int|bool|array|null> Attributes for the <img> tag.
	 */
	public function getImgAttributes(): array
	{
		if ($this->imgAttributesCache !== null) {
			return $this->imgAttributesCache;
		}

		$srcsetPreset = $this->getDynamicSrcsetPreset();
		$smallestEntry = A::first($srcsetPreset);
		['width' => $width, 'height' => $height] = $smallestEntry;
		// Kirby returns the original for files it can't resize, so a srcset would only repeat it
		$src = $this->options->image->thumb($smallestEntry)->url();
		$srcset = !$this->options->srcsetInImg || !$this->resizable ? null : $this->options->image->srcset($srcsetPreset);

		// An id is only needed (and generated) when there are actual art-direction
		// style overrides to scope to this <img> — see getArtDirectionStyles().
		$artDirectionId = $this->getArtDirectionStyles() !== '' ? $this->resolveArtDirectionId() : null;

		$defaultAttributes = [
			'shared' => [
				'src' => $src,
				'width' => $width,
				'height' => $height,
				'decoding' => 'async',
				'sizes' => $this->getDefaultSizes(),
				// Only the preloaded (LCP) image: several eager images with high priority compete with it
				'fetchpriority' => $this->options->preload ? 'high' : null,
				'id' => $artDirectionId,
				// With a CSP nonce, focus point styles go into getArtDirectionStyles() instead: strict
				// CSPs block style attributes, and nonces only apply to <style> elements
				'style' => $this->options->focusPoint && $this->options->nonce === null ? ['object-fit: cover;', 'object-position: ' . resolveFocusValue($this->options->image) . ';'] : [],
			],
			'eager' => [
				'srcset' => $srcset,
			],
			'lazy' => [
				'loading' => $this->options->customLazyLoading ? null : 'lazy',
				'data-src' => $this->options->customLazyLoading ? $src : null,
				// custom lazy loading libraries swap data-src into src; a placeholder can be set via attributes
				'src' => $this->options->customLazyLoading ? null : $src,
				'data-srcset' => $this->options->customLazyLoading ? $srcset : null,
				'srcset' => $this->options->customLazyLoading ? null : $srcset,
			],
		];

		$mergedAttributes = mergeHTMLAttributes($this->options->imgAttributes, $this->options->loading, $defaultAttributes);

		// Apply urlHandler to all URL-based attributes (handles user-overridden attributes)
		return $this->imgAttributesCache = applyUrlHandlerToAttributes($mergedAttributes, $this->options->relativeUrls);
	}

	/**
	 * The `sizes` of the <img> and every <source>: the `sizes` option, or for
	 * natively lazy loaded images 'auto, 100vw'. With 'auto', the browser uses the
	 * width the image is laid out with instead of the whole viewport, so it doesn't
	 * load a larger file than needed. Browsers without support use '100vw', like
	 * without `sizes`. 'auto' is only valid together with loading="lazy", so eager
	 * images (and their preload links) and custom lazy loading don't get it.
	 *
	 * @return string|null The `sizes` value, or null for none.
	 */
	private function getDefaultSizes(): string|null
	{
		$nativeLazy = $this->options->loading === 'lazy' && !$this->options->customLazyLoading;

		return $this->options->sizes ?? ($nativeLazy ? 'auto, 100vw' : null);
	}

	/**
	 * The `sizes` of every <source>: the `sizes` option, or 'auto, 100vw' like the
	 * <img> (see getDefaultSizes()). 'auto' is only valid on a <source> if the <img>
	 * allows it, i.e. is lazy loaded and its own `sizes` starts with 'auto', so it
	 * depends on the final <img> attributes: e.g. a `sizes` in `attributes.img`
	 * replaces the 'auto' of the <img>.
	 *
	 * @return string|null The `sizes` value, or null for none.
	 */
	private function getSourceDefaultSizes(): string|null
	{
		if ($this->options->sizes !== null) {
			return $this->options->sizes;
		}

		$img = $this->getImgAttributes();
		$imgAllowsAutoSizes = ($img['loading'] ?? null) === 'lazy'
			&& preg_match('/^auto\s*(,|$)/i', trim((string)($img['sizes'] ?? ''))) === 1;

		return $imgAllowsAutoSizes ? 'auto, 100vw' : null;
	}

	/**
	 * Resolves the id used to scope generated art-direction CSS to this <img>.
	 * Reuses a user-supplied 'id' attribute if present — resolved with the same
	 * shared/loading-mode merge as getImgAttributes(), so an id set only under
	 * 'eager'/'lazy' is still picked up — otherwise lazily
	 * generates and caches one for the lifetime of this instance.
	 *
	 * @return string The <img> element's id.
	 */
	private function resolveArtDirectionId(): string
	{
		$userId = (string)(mergeHTMLAttributes($this->options->imgAttributes, $this->options->loading)['id'] ?? '');

		// Not a truthy check: '0' is a valid id
		if ($userId !== '') {
			return $userId;
		}

		return $this->artDirectionId ??= $this->generateArtDirectionId();
	}

	/**
	 * Generates an id from the image and the options its styles depend on, so it's
	 * the same on every request: the HTML only changes when the content does, which
	 * keeps ETags and CDN validators working. The same image with the same options
	 * appears more than once on a page, e.g. in a slider, so a counter per request
	 * (per Kirby instance) keeps the ids unique.
	 *
	 * @return string An id like 'imagex-1a2b3c4d', with '-2', '-3' … for repeats.
	 */
	private function generateArtDirectionId(): string
	{
		$fileKey = fn (File $file) => $file->id() . '@' . $file->modified();
		$hash = substr(hash('xxh3', json_encode([
			$fileKey($this->options->image),
			$this->options->ratio,
			$this->options->focusPoint,
			array_map(fn (array $source) => [
				$source['media'],
				$source['ratio'],
				isset($source['image']) ? $fileKey($source['image']) : null,
			], $this->options->artDirection),
		])), 0, 8);

		self::$generatedIds ??= new WeakMap();
		$counts = self::$generatedIds[$this->kirby] ?? [];
		$count = $counts[$hash] = ($counts[$hash] ?? 0) + 1;
		self::$generatedIds[$this->kirby] = $counts;

		return 'imagex-' . $hash . ($count > 1 ? '-' . $count : '');
	}

	/**
	 * Generates scoped CSS for art-directed sources that change the aspect ratio
	 * and/or (when the `focusPoint` option is enabled) the focus point of the image.
	 *
	 * A <source>'s `media`/`ratio`/`image` only ever influences which thumbnail
	 * is picked by the browser — the rendered <img> keeps the default ratio and
	 * focus point regardless of which source matched. This produces `@media`-scoped
	 * `!important` rules (targeting this instance's <img> id) so the <img>'s
	 * `aspect-ratio` and `object-position` follow whichever art-directed source
	 * is currently active. A property is only emitted if at least one source
	 * differs from the default; if none does, no CSS (and no id) is generated.
	 *
	 * `media` is developer-supplied CSS syntax (e.g. '(width >= 800px)'), passed
	 * through as-is like `ratio`/`preset` elsewhere in Imagex — it can't be escaped
	 * without breaking valid media-query syntax, so it must not be built from
	 * untrusted/content-field input. `focus` values, which do come from a
	 * Panel-editable content field, are validated in resolveFocusValue().
	 *
	 * With a `nonce` set (for a strict Content Security Policy), the `focusPoint`
	 * styles are emitted here as a base `#id` rule instead of an inline `style`
	 * attribute on the <img>: CSP nonces only apply to <style> elements.
	 *
	 * @return string CSS rules (possibly empty), meant to be wrapped in a <style> tag.
	 */
	public function getArtDirectionStyles(): string
	{
		if ($this->artDirectionStylesCache !== null) {
			return $this->artDirectionStylesCache;
		}

		$rules = $this->getArtDirectionRules();

		if ($this->options->focusPoint && $this->options->nonce !== null) {
			array_unshift($rules, $this->getImgSelector() . ' { object-fit: cover; object-position: ' . resolveFocusValue($this->options->image) . '; }');
		}

		return $this->artDirectionStylesCache = implode(' ', $rules);
	}

	/**
	 * Whether the `imagex-picture` snippet renders the <style> element next to
	 * the <picture> instead of pushing it to the `imagex-styles` stack, as set
	 * with the `inlineStyles` option.
	 *
	 * @return bool True to render it inline.
	 */
	public function rendersStylesInline(): bool
	{
		return $this->options->inlineStyles;
	}

	/**
	 * Get the CSP nonce for the generated <style> element.
	 *
	 * @return string|null The nonce, or null if none was set.
	 */
	public function getNonce(): string|null
	{
		return $this->options->nonce;
	}

	/**
	 * Get the attributes of the `<link rel="preload">` elements for this image,
	 * if the `preload` option is enabled.
	 *
	 * Derived from getPictureSources(), so the links always match what <picture>
	 * picks (see buildPreloadLinks()).
	 *
	 * @return list<array<string, string|int|bool|array|null>> One attribute array per <link>, empty if `preload` is disabled.
	 */
	public function getPreloadLinks(): array
	{
		if (!$this->options->preload) {
			return [];
		}

		return buildPreloadLinks($this->getPictureSources(), $this->getImgAttributes());
	}

	/**
	 * Get everything needed to render the <picture>, as output by the `imagex-picture-json` snippet.
	 *
	 * All keys are always present. The attribute arrays are prepared like Kirby's attr()
	 * renders them: `class` and `style` are strings, and attributes set to null or false
	 * are left out (see transformForJson()).
	 *
	 * @return array{picture: array<string, mixed>, sources: list<array<string, mixed>>, img: array<string, mixed>, artDirectionStyles: string, preloadLinks: list<array<string, mixed>>}
	 */
	public function toArray(): array
	{
		return transformForJson([
			'picture' => $this->getPictureAttributes(),
			'sources' => $this->getPictureSources(),
			'img' => $this->getImgAttributes(),
			'artDirectionStyles' => $this->getArtDirectionStyles(),
			'preloadLinks' => $this->getPreloadLinks(),
		]);
	}

	/**
	 * Like toArray(), but with every attribute array as an object, so it's a JSON object even when empty.
	 *
	 * @return array The data for json_encode().
	 */
	public function jsonSerialize(): array
	{
		$data = $this->toArray();
		$toObject = fn (array $attributes) => (object)$attributes;

		return [
			...$data,
			'picture' => $toObject($data['picture']),
			'sources' => array_map($toObject, $data['sources']),
			'img' => $toObject($data['img']),
			'preloadLinks' => array_map($toObject, $data['preloadLinks']),
		];
	}

	/**
	 * Builds the `@media`-scoped rules that keep the <img> in sync with the
	 * active art-directed source. See getArtDirectionStyles().
	 *
	 * @return array CSS rules, possibly empty.
	 */
	private function getArtDirectionRules(): array
	{
		if (empty($this->options->artDirection)) {
			return [];
		}

		$defaults = [
			'aspect-ratio' => $this->getRatioCss($this->options->ratio, $this->options->image),
			'object-position' => $this->options->focusPoint ? resolveFocusValue($this->options->image) : null,
		];

		$sources = [];

		foreach ($this->options->artDirection as $source) {
			$sourceImage = $source['image'] ?? $this->options->image;
			$sources[] = [
				'media' => $source['media'],
				'aspect-ratio' => $this->getRatioCss($source['ratio'], $sourceImage),
				'object-position' => $this->options->focusPoint ? resolveFocusValue($sourceImage) : null,
			];
		}

		// A property only needs rules if at least one source changes it. But once it
		// does, every source must set it: several media queries can match at once, and
		// a source that keeps the default would otherwise inherit another source's value.
		$properties = array_filter(
			array_keys($defaults),
			fn (string $property) => A::some($sources, fn (array $source) => $source[$property] !== $defaults[$property])
		);

		if (empty($properties)) {
			return [];
		}

		$selector = $this->getImgSelector();
		$rules = [];

		// <picture> uses the first matching <source>, whereas CSS applies the last
		// matching rule — so emit in reverse to let the first source win.
		foreach (array_reverse($sources) as $source) {
			$declarations = array_map(fn (string $property) => "{$property}: {$source[$property]} !important;", $properties);
			$rules[] = '@media ' . $source['media'] . ' { ' . $selector . ' { ' . implode(' ', $declarations) . ' } }';
		}

		return $rules;
	}

	/**
	 * Get the CSS selector targeting this instance's <img>.
	 *
	 * @return string The escaped `#id` selector.
	 */
	private function getImgSelector(): string
	{
		return '#' . escapeCssIdentifier($this->resolveArtDirectionId());
	}

	/**
	 * Resolves a ratio to its CSS `aspect-ratio` value (e.g. '16 / 9').
	 *
	 * @param string $ratio Aspect ratio string or 'intrinsic'.
	 * @param File $image Image used to resolve 'intrinsic'.
	 * @return string CSS `aspect-ratio` value.
	 */
	private function getRatioCss(string $ratio, File $image): string
	{
		['x' => $ratioX, 'y' => $ratioY] = getAspectRatio($ratio, $image);

		return "{$ratioX} / {$ratioY}";
	}

	/**
	 * Get HTML attributes for the <picture> element based on loading mode and user defined attributes.
	 *
	 * @return array<string, string|int|bool|array|null> HTML attributes for the <picture> element.
	 */
	public function getPictureAttributes(): array
	{
		return mergeHTMLAttributes($this->options->pictureAttributes, $this->options->loading);
	}

	/**
	 * Get HTML attributes for a <source> element within a <picture>: for the
	 * main image, or for an art-directed source.
	 *
	 * @param string $format Image format for the source.
	 * @param array|null $source A validated artDirection source, or null for the main image.
	 * @return array HTML attributes for the source element.
	 */
	private function getSourceAttributes(string $format, array|null $source = null): array
	{
		$image = $source['image'] ?? $this->options->image;
		$srcsetPreset = $this->getDynamicSrcsetPreset($format, $source['ratio'] ?? $this->options->ratio, $image);
		$srcsetValue = $image->srcset($srcsetPreset);
		['width' => $width, 'height' => $height] = A::first($srcsetPreset);

		if ($format === 'original') {
			$format = normalizeFormat($image->extension());
		}

		$defaultAttributes = [
			'shared' => [
				'type' => F::extensionToMime($format),
				'width' => $width,
				'height' => $height,
				'media' => $source['media'] ?? null,
				// A <source> doesn't inherit the <img>'s sizes
				'sizes' => $this->getSourceDefaultSizes(),
				...($this->options->sourcesAttributes['shared'] ?? []),
			],
			'eager' => [
				'srcset' => $srcsetValue,
				...($this->options->sourcesAttributes['eager'] ?? []),
			],
			'lazy' => [
				'srcset' => $this->options->customLazyLoading ? null : $srcsetValue,
				'data-srcset' => $this->options->customLazyLoading ? $srcsetValue : null,
				...($this->options->sourcesAttributes['lazy'] ?? []),
			],
		];

		$mergedAttributes = mergeHTMLAttributes($source['attributes'] ?? [], $this->options->loading, $defaultAttributes);

		// Apply urlHandler to all URL-based attributes (handles user-overridden attributes)
		return applyUrlHandlerToAttributes($mergedAttributes, $this->options->relativeUrls);
	}

	/**
	 * Get the <source> attributes of one source in every format, in configured
	 * order, minus the formats compareFormats skips for its image.
	 *
	 * An art-directed entry with its own image gets its own format decision. Without
	 * one, it follows the main image's decision, so no extra thumbs are compared.
	 *
	 * 'original' resolves per image, so it can match a configured format (e.g. a
	 * WebP upload with 'webp' in formats). Only the first <source> per type is kept:
	 * browsers would never pick the second.
	 *
	 * @param array|null $source A validated artDirection source, or null for the main image.
	 * @return array HTML attributes for the source's <source> elements.
	 */
	private function getSourcesPerFormat(array|null $source = null): array
	{
		$image = $source['image'] ?? $this->options->image;
		$sources = [];

		foreach ($this->options->formats as $format) {
			$isSkipped = isset($source['image'])
				? $this->isFormatSkipped($format, $source['image'], $source['ratio'])
				: $this->isFormatSkipped($format);

			$resolvedFormat = $format === 'original' ? normalizeFormat($image->extension()) : $format;

			if (!$isSkipped && !isset($sources[$resolvedFormat])) {
				$sources[$resolvedFormat] = $this->getSourceAttributes($format, $source);
			}
		}

		return array_values($sources);
	}

	/**
	 * Get all picture sources: every art-directed entry in all its formats, then
	 * the main image in all its formats.
	 *
	 * Grouped by source, not by format: browsers use the first <source> with a
	 * matching `media` and supported `type`. Grouped by format, the default AVIF
	 * source (no `media`, always matches) would come before an art-directed source
	 * that compareFormats limited to WebP, so AVIF browsers would never use it.
	 *
	 * @return list<array<string, string|int|bool|array|null>> One attribute array per <source>, in output order.
	 */
	public function getPictureSources(): array
	{
		if ($this->pictureSources !== null) {
			return $this->pictureSources;
		}

		$sources = [];

		foreach ($this->options->artDirection as $source) {
			array_push($sources, ...$this->getSourcesPerFormat($source));
		}

		// A file Kirby can't resize (e.g. SVG) is only served as the <img>'s src
		if ($this->resizable) {
			array_push($sources, ...$this->getSourcesPerFormat());
		}

		return $this->pictureSources = $sources;
	}
}
