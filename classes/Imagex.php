<?php

declare(strict_types = 1);

namespace TimNarr;

use JsonSerializable;
use Kirby\Cms\File;
use Kirby\Cms\Helpers;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Filesystem\F;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;

use function TimNarr\Imagex\addRatioBasedHeightToSrcsetPreset;
use function TimNarr\Imagex\applyUrlHandlerToAttributes;
use function TimNarr\Imagex\buildPreloadLinks;
use function TimNarr\Imagex\calculateWeightedFormatSize;
use function TimNarr\Imagex\escapeCssIdentifier;
use function TimNarr\Imagex\exclusiveMediaConditions;
use function TimNarr\Imagex\findKeyOfSmallestValue;
use function TimNarr\Imagex\getAspectRatio;
use function TimNarr\Imagex\isFormatSkippable;
use function TimNarr\Imagex\mergeHTMLAttributes;
use function TimNarr\Imagex\normalizeAttributesStructure;
use function TimNarr\Imagex\normalizeFormat;
use function TimNarr\Imagex\normalizeSrcsetPreset;
use function TimNarr\Imagex\resolveCompareFormatsWeights;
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
	protected string $loading;
	protected bool $customLazyLoading;
	protected array $formats;
	protected File $image;
	/** Whether Kirby can resize/convert the main image (false e.g. for SVGs). */
	protected bool $resizable;
	protected array $imgAttributes;
	protected array $pictureAttributes;
	protected string $ratio;
	protected bool $focus;
	protected string|null $nonce;
	protected bool $preload;
	protected string|null $stack;
	protected array $artDirection;
	private string|null $artDirectionId = null;
	private string|null $artDirectionStylesCache = null;
	protected array $sourcesAttributes;
	protected string $srcset;
	protected bool $compareFormats;
	protected array $compareFormatsWeights;
	protected bool $addOriginalFormatAsSource;
	protected bool $srcsetInImg;
	protected bool $relativeUrls;
	protected $kirby;

	/** Normalized srcset presets from the config, keyed by preset name (see getSrcsetPresetName()). */
	private array $srcsetPresets;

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

	/** Accepted constructor options and their defaults. `image` has none — it's required. */
	private const DEFAULT_OPTIONS = [
		// null: use the global 'timnarr.imagex.*' option of the same name (see resolveGlobalOption())
		'addOriginalFormatAsSource' => null,
		'artDirection' => [],
		'attributes' => [],
		'compareFormats' => false,
		'compareFormatsWeights' => null,
		'customLazyLoading' => null,
		'focus' => false,
		'formats' => null,
		'image' => null,
		'loading' => 'lazy',
		'nonce' => null,
		'preload' => false,
		'ratio' => 'intrinsic',
		'relativeUrls' => null,
		'srcset' => 'default',
		'srcsetInImg' => null,
	];

	/** Renamed global options, keyed by their new name: [old name, whether its value is the opposite]. */
	private const RENAMED_GLOBAL_OPTIONS = [
		'customLazyLoading' => ['customLazyloading', false],
		'srcsetInImg' => ['noSrcsetInImg', true],
	];

	/** Accepted keys of the `attributes` option. */
	private const ATTRIBUTE_ELEMENTS = ['img', 'picture', 'sources'];

	/**
	 * Constructor to initialize Imagex with its options.
	 *
	 * Only `image` is required. Options that are missing or `null` fall back to
	 * their defaults (see DEFAULT_OPTIONS), so the snippets and direct callers
	 * share one set of defaults.
	 *
	 * @param array $options
	 * @throws InvalidArgumentException If options are unknown, missing or have invalid types.
	 */
	public function __construct(array $options)
	{
		$options = $this->resolveOptions($options);

		$this->loading = $options['loading'];
		$this->image = $options['image'];
		$this->resizable = $this->image->isResizable();
		$this->ratio = $options['ratio'];
		$this->srcset = $options['srcset'];
		$this->compareFormats = $options['compareFormats'];
		$this->focus = $options['focus'];
		$this->nonce = $options['nonce'];
		$this->preload = $options['preload'];

		$attributes = $this->validateAttributes($options['attributes']);
		$this->imgAttributes = normalizeAttributesStructure($attributes['img'] ?? []);
		$this->pictureAttributes = normalizeAttributesStructure($attributes['picture'] ?? []);
		$this->sourcesAttributes = normalizeAttributesStructure($attributes['sources'] ?? []);

		// Resolving the ratio validates its format (and dimensions for 'intrinsic') up front
		getAspectRatio($this->ratio, $this->image);

		$this->artDirection = $this->validateArtDirection($options['artDirection']);

		// Preload links need mutually exclusive media conditions — validate them up front
		if ($this->preload) {
			exclusiveMediaConditions(array_column($this->artDirection, 'media'));
		}

		// Options with a global default in config.php
		$this->kirby = kirby();
		$this->customLazyLoading = $this->getBoolOption($options, 'customLazyLoading');
		$this->compareFormatsWeights = resolveCompareFormatsWeights(...$this->resolveGlobalOption($options, 'compareFormatsWeights'));
		$this->addOriginalFormatAsSource = $this->getBoolOption($options, 'addOriginalFormatAsSource');
		$this->srcsetInImg = $this->getBoolOption($options, 'srcsetInImg');
		$this->relativeUrls = $this->getBoolOption($options, 'relativeUrls');
		$this->formats = $this->resolveFormats(...$this->resolveGlobalOption($options, 'formats'));
		$this->stack = $this->resolveStack($this->kirby->option('timnarr.imagex.stack'));

		if ($this->compareFormats && count($this->formats) <= 1) {
			throw new InvalidArgumentException('[kirby-imagex] Not enough formats to determine the smallest. Please set "compareFormats" to false or use at least two formats (globally or via the "formats" option).');
		}

		$this->srcsetPresets = $this->resolveSrcsetPresets();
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

		return new static(array_intersect_key($vars, self::DEFAULT_OPTIONS));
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
	 * Applies the defaults to the constructor options and validates their types.
	 *
	 * @param array $options The options as passed in.
	 * @return array All options, with defaults for missing or `null` ones.
	 * @throws InvalidArgumentException If an option is unknown, `image` is missing or a type is invalid.
	 */
	private function resolveOptions(array $options): array
	{
		$unknownOptions = array_diff(array_keys($options), array_keys(self::DEFAULT_OPTIONS));

		if (!empty($unknownOptions)) {
			throw new InvalidArgumentException('[kirby-imagex] Unknown option(s): ' . implode(', ', $unknownOptions) . '. Allowed: ' . implode(', ', array_keys(self::DEFAULT_OPTIONS)));
		}

		$options = [...self::DEFAULT_OPTIONS, ...array_filter($options, fn ($value) => $value !== null)];

		if ($options['image'] === null) {
			throw new InvalidArgumentException('[kirby-imagex] Missing required option: image');
		}

		if (!($options['image'] instanceof File)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'image' must be an instance of Kirby\Cms\File");
		}

		$loading = $options['loading'];

		if (!in_array($loading, ['eager', 'lazy'], true)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'loading' must be 'eager' or 'lazy'. Got: " . (is_string($loading) ? "'{$loading}'" : get_debug_type($loading)));
		}

		if (!is_string($options['ratio'])) {
			throw new InvalidArgumentException('[kirby-imagex] Invalid option: ratio. Must be a string (e.g. "16/9" or "intrinsic").');
		}

		if (!is_string($options['srcset'])) {
			throw new InvalidArgumentException('[kirby-imagex] Invalid option: srcset. Must be a string matching a "thumbs.srcsets" preset name.');
		}

		foreach (['compareFormats', 'focus', 'preload'] as $name) {
			if (!is_bool($options[$name])) {
				throw new InvalidArgumentException("[kirby-imagex] Invalid option: {$name}. Must be a boolean.");
			}
		}

		// Preloading defers nothing: a lazy image would be fetched up front anyway
		if ($options['preload'] && $loading !== 'eager') {
			throw new InvalidArgumentException("[kirby-imagex] Option 'preload' requires 'loading' => 'eager'. Lazy images shouldn't be preloaded.");
		}

		if ($options['nonce'] !== null && (!is_string($options['nonce']) || $options['nonce'] === '')) {
			throw new InvalidArgumentException('[kirby-imagex] Invalid option: nonce. Must be a non-empty string (e.g. kirby()->nonce()) or null.');
		}

		return $options;
	}

	/**
	 * Resolves an option with a global default: the instance option if set, otherwise the
	 * global 'timnarr.imagex.*' option. A renamed global option set under its old
	 * name still works, with a deprecation warning in debug mode.
	 *
	 * @param array $options The resolved constructor options.
	 * @param string $name Option name without the 'timnarr.imagex.' prefix.
	 * @return array{0: mixed, 1: string} The value, and the option's name for error messages.
	 * @throws InvalidArgumentException If a renamed option is set under its old name with a non-boolean value.
	 */
	private function resolveGlobalOption(array $options, string $name): array
	{
		if ($options[$name] !== null) {
			return [$options[$name], "Option '{$name}'"];
		}

		[$oldName, $isOpposite] = self::RENAMED_GLOBAL_OPTIONS[$name] ?? [null, false];
		$oldValue = $oldName !== null ? $this->kirby->option("timnarr.imagex.{$oldName}") : null;

		if ($oldValue === null) {
			return [$this->kirby->option("timnarr.imagex.{$name}"), "Option 'timnarr.imagex.{$name}'"];
		}

		Helpers::deprecated("[kirby-imagex] The option 'timnarr.imagex.{$oldName}' is deprecated. Use 'timnarr.imagex.{$name}'" . ($isOpposite ? ' with the opposite value' : '') . ' instead.');

		if (!is_bool($oldValue)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'timnarr.imagex.{$oldName}' must be a boolean. Got: " . get_debug_type($oldValue));
		}

		return [$isOpposite ? !$oldValue : $oldValue, "Option 'timnarr.imagex.{$oldName}'"];
	}

	/**
	 * Resolves a boolean option with a global default, throwing a descriptive error for other types.
	 *
	 * @param array $options The resolved constructor options.
	 * @param string $name Option name without the 'timnarr.imagex.' prefix.
	 * @return bool The option value.
	 * @throws InvalidArgumentException If the option is not a boolean.
	 */
	private function getBoolOption(array $options, string $name): bool
	{
		[$value, $label] = $this->resolveGlobalOption($options, $name);

		if (!is_bool($value)) {
			throw new InvalidArgumentException("[kirby-imagex] {$label} must be a boolean. Got: " . get_debug_type($value));
		}

		return $value;
	}

	/**
	 * Validates the `stack` plugin option: the name of a Kirby template stack.
	 *
	 * @param mixed $stack The option value.
	 * @return string|null The stack name, or null if none is configured.
	 * @throws InvalidArgumentException If it's neither null nor a non-empty string.
	 */
	private function resolveStack(mixed $stack): string|null
	{
		if ($stack !== null && (!is_string($stack) || trim($stack) === '')) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'timnarr.imagex.stack' must be a stack name (e.g. 'imagex-head') or null. Got: " . (is_string($stack) ? "'{$stack}'" : get_debug_type($stack)));
		}

		return $stack;
	}

	/**
	 * Validates the `attributes` option: an array keyed by element.
	 *
	 * @param mixed $attributes The attributes option as passed in.
	 * @return array The validated attributes.
	 * @throws InvalidArgumentException If it isn't an array, has unknown keys or an element's attributes aren't an array.
	 */
	private function validateAttributes(mixed $attributes): array
	{
		$allowed = implode(', ', self::ATTRIBUTE_ELEMENTS);

		if (!is_array($attributes)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'attributes' must be an array with the keys: {$allowed}");
		}

		$unknownKeys = array_diff(array_keys($attributes), self::ATTRIBUTE_ELEMENTS);

		if (!empty($unknownKeys)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'attributes' has unknown key(s): " . implode(', ', $unknownKeys) . ". Allowed: {$allowed}");
		}

		foreach ($attributes as $element => $elementAttributes) {
			if (!is_array($elementAttributes)) {
				throw new InvalidArgumentException("[kirby-imagex] Option 'attributes.{$element}' must be an array.");
			}
		}

		return $attributes;
	}

	/**
	 * Validates the shape of every artDirection entry.
	 *
	 * Each entry needs a `media` condition: a <source> without one always matches,
	 * so the default image (and every later source) would never be used.
	 *
	 * @param mixed $artDirection The artDirection option as passed in.
	 * @return array The validated artDirection sources, with `ratio` defaulting to 'intrinsic' (not the main
	 *               ratio) and `attributes` normalized to the shared/eager/lazy structure.
	 * @throws InvalidArgumentException If an entry is malformed.
	 */
	private function validateArtDirection(mixed $artDirection): array
	{
		if (!is_array($artDirection)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'artDirection' must be an array of sources.");
		}

		$allowedKeys = ['media', 'ratio', 'image', 'attributes'];

		foreach ($artDirection as $index => $source) {
			$prefix = "[kirby-imagex] artDirection[{$index}]";

			if (!is_array($source)) {
				throw new InvalidArgumentException("{$prefix} must be an array with the keys: " . implode(', ', $allowedKeys));
			}

			$unknownKeys = array_diff(array_keys($source), $allowedKeys);

			if (!empty($unknownKeys)) {
				throw new InvalidArgumentException("{$prefix} has unknown key(s): " . implode(', ', $unknownKeys) . '. Allowed: ' . implode(', ', $allowedKeys));
			}

			if (!is_string($source['media'] ?? null) || trim($source['media']) === '') {
				throw new InvalidArgumentException("{$prefix} is missing 'media' (e.g. '(width >= 800px)'). Without it the source always matches and the default image is never used.");
			}

			if (isset($source['ratio']) && !is_string($source['ratio'])) {
				throw new InvalidArgumentException("{$prefix}: 'ratio' must be a string (e.g. \"16/9\" or \"intrinsic\").");
			}

			// null is allowed and falls back to the main image, e.g. for an optional content field
			if (isset($source['image']) && !($source['image'] instanceof File)) {
				throw new InvalidArgumentException("{$prefix}: 'image' must be an instance of Kirby\\Cms\\File or null.");
			}

			if (isset($source['attributes']) && !is_array($source['attributes'])) {
				throw new InvalidArgumentException("{$prefix}: 'attributes' must be an array.");
			}

			// A <source> of a file Kirby can't resize would list the original under every
			// width and format type; art direction is pointless for it
			$sourceImage = $source['image'] ?? $this->image;

			if (!$sourceImage->isResizable()) {
				throw new InvalidArgumentException("{$prefix}: Kirby can't resize '{$sourceImage->filename()}' (e.g. an SVG), so it can't be used for art direction. Use a resizable image (JPEG, PNG, WebP, AVIF …) for this entry.");
			}

			$artDirection[$index]['ratio'] = $source['ratio'] ?? 'intrinsic';

			// Attribute and ratio errors come from shared helpers; prefix them with the entry index
			try {
				// Flat or structured, like every other attributes option
				$artDirection[$index]['attributes'] = normalizeAttributesStructure($source['attributes'] ?? []);
				getAspectRatio($artDirection[$index]['ratio'], $sourceImage);
			} catch (InvalidArgumentException $e) {
				throw new InvalidArgumentException("{$prefix}: " . str_replace('[kirby-imagex] ', '', $e->getMessage()), previous: $e);
			}
		}

		return $artDirection;
	}

	/**
	 * Resolves the formats to render <source> elements for: normalized, unique,
	 * in configured order, plus 'originalformat' if addOriginalFormatAsSource is set.
	 *
	 * @param mixed $configFormats Formats from the snippet option or the plugin config.
	 * @param string $label Name of the option for error messages.
	 * @return array List of format names.
	 * @throws InvalidArgumentException If it isn't an array of non-empty strings.
	 */
	private function resolveFormats(mixed $configFormats, string $label): array
	{
		$isFormatName = fn ($format) => is_string($format) && $format !== '';

		if (!is_array($configFormats) || !A::every($configFormats, $isFormatName)) {
			throw new InvalidArgumentException("[kirby-imagex] {$label} must be an array of format names (e.g. ['avif', 'webp']).");
		}

		$formats = $this->addOriginalFormatAsSource ? [...$configFormats, 'originalformat'] : $configFormats;

		return array_values(array_unique(array_map(normalizeFormat(...), $formats)));
	}

	/**
	 * Resolves and validates the base srcset preset (used by the <img>) and the
	 * preset of every active format, e.g. 'my-srcset', 'my-srcset-webp', 'my-srcset-avif'.
	 *
	 * Keyed by preset name, not format: the <img> always uses the base preset, even
	 * if the image's own format (e.g. a WebP upload) is also an active format.
	 *
	 * Runs once in the constructor, so misconfiguration is caught immediately
	 * with a helpful error message rather than during rendering.
	 *
	 * @return array Normalized srcset presets keyed by preset name.
	 * @throws InvalidArgumentException If presets are missing or malformed.
	 */
	private function resolveSrcsetPresets(): array
	{
		$allPresets = $this->kirby->option('thumbs.srcsets');

		if (!is_array($allPresets) || empty($allPresets)) {
			throw new InvalidArgumentException('[kirby-imagex] No srcset presets found. Please configure "thumbs.srcsets" in your config.');
		}

		$available = implode(', ', array_keys($allPresets));

		if (!isset($allPresets[$this->srcset])) {
			throw new InvalidArgumentException("[kirby-imagex] Srcset preset '{$this->srcset}' not found in 'thumbs.srcsets'. Available: {$available}");
		}

		$presetNames = array_map($this->getSrcsetPresetName(...), $this->formats);
		$missing = array_filter($presetNames, fn ($name) => !isset($allPresets[$name]));

		if (!empty($missing)) {
			$missingList = implode(', ', array_map(fn ($name) => "'{$name}'", $missing));

			throw new InvalidArgumentException("[kirby-imagex] Missing srcset preset(s) for active formats: {$missingList}. Add them to 'thumbs.srcsets' in config.php, or remove the corresponding format from the 'formats' option. Available presets: {$available}");
		}

		$normalize = fn (string $name) => is_array($allPresets[$name])
			? normalizeSrcsetPreset($allPresets[$name], $name)
			: throw new InvalidArgumentException("[kirby-imagex] Srcset preset '{$name}' must be an array.");

		$presets = [];

		// 'originalformat' shares the base preset
		foreach ([$this->srcset, ...$presetNames] as $name) {
			$presets[$name] ??= $normalize($name);
		}

		return $presets;
	}

	/**
	 * Get the srcset preset name for a format, e.g. 'my-srcset-webp' for 'webp'.
	 * 'originalformat' uses the base preset.
	 *
	 * @param string $format The format, as listed in the formats option.
	 * @return string The preset name in 'thumbs.srcsets'.
	 */
	private function getSrcsetPresetName(string $format): string
	{
		return $format === 'originalformat' ? $this->srcset : $this->srcset . '-' . $format;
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
		['x' => $ratioX, 'y' => $ratioY] = getAspectRatio($ratio ?? $this->ratio, $image ?? $this->image);
		$presets = $this->dynamicSrcsetPresets["{$ratioX}/{$ratioY}"] ??= addRatioBasedHeightToSrcsetPreset($this->srcsetPresets, $ratioX, $ratioY);

		return $presets[$format === null ? $this->srcset : $this->getSrcsetPresetName($format)];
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
		$image ??= $this->image;
		$ratio ??= $this->ratio;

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
		// if Kirby can't resize it, and validateArtDirection() rejects such files
		return $this->compareFormats
			&& isFormatSkippable($format, $this->formats, $this->getSmallestFormatForImage($image, $ratio));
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
			json_encode($this->srcsetPresets),
			implode(',', $this->formats),
			json_encode($this->compareFormatsWeights),
		]);
		$cacheId = 'compare-formats-' . Str::slug($image->id()) . '-' . hash('xxh3', $cacheKey);

		return $this->kirby->cache('timnarr.imagex')->getOrSet($cacheId, function () use ($image, $ratio) {
			$formatSizes = [];

			foreach ($this->formats as $format) {
				$formatSizes[$format] = calculateWeightedFormatSize($image, $this->getDynamicSrcsetPreset($format, $ratio, $image), $this->compareFormatsWeights);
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
		$src = $this->image->thumb($smallestEntry)->url();
		$srcset = !$this->srcsetInImg || !$this->resizable ? null : $this->image->srcset($srcsetPreset);

		// An id is only needed (and generated) when there are actual art-direction
		// style overrides to scope to this <img> — see getArtDirectionStyles().
		$artDirectionId = $this->getArtDirectionStyles() !== '' ? $this->resolveArtDirectionId() : null;

		$defaultAttributes = [
			'shared' => [
				'src' => $src,
				'width' => $width,
				'height' => $height,
				'decoding' => 'async',
				'fetchpriority' => $this->loading === 'eager' ? 'high' : null,
				'id' => $artDirectionId,
				// With a CSP nonce, focus styles go into getArtDirectionStyles() instead: strict
				// CSPs block style attributes, and nonces only apply to <style> elements
				'style' => $this->focus && $this->nonce === null ? ['object-fit: cover;', 'object-position: ' . resolveFocusValue($this->image) . ';'] : [],
			],
			'eager' => [
				'srcset' => $srcset,
			],
			'lazy' => [
				'loading' => $this->customLazyLoading ? null : 'lazy',
				'data-src' => $this->customLazyLoading ? $src : null,
				// custom lazy loading libraries swap data-src into src; a placeholder can be set via attributes
				'src' => $this->customLazyLoading ? null : $src,
				'data-srcset' => $this->customLazyLoading ? $srcset : null,
				'srcset' => $this->customLazyLoading ? null : $srcset,
			],
		];

		$mergedAttributes = mergeHTMLAttributes($this->imgAttributes, $this->loading, $defaultAttributes);

		// Apply urlHandler to all URL-based attributes (handles user-overridden attributes)
		return $this->imgAttributesCache = applyUrlHandlerToAttributes($mergedAttributes, $this->relativeUrls);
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
		$userId = (string)(mergeHTMLAttributes($this->imgAttributes, $this->loading)['id'] ?? '');

		// Not a truthy check: '0' is a valid id
		if ($userId !== '') {
			return $userId;
		}

		return $this->artDirectionId ??= 'imagex-' . substr(hash('xxh3', uniqid('', true)), 0, 8);
	}

	/**
	 * Generates scoped CSS for art-directed sources that change the aspect ratio
	 * and/or (when the `focus` option is enabled) the focus point of the image.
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
	 * through as-is like `ratio`/`srcset` elsewhere in Imagex — it can't be escaped
	 * without breaking valid media-query syntax, so it must not be built from
	 * untrusted/content-field input. `focus` values, which do come from a
	 * Panel-editable content field, are validated in resolveFocusValue().
	 *
	 * With a `nonce` set (for a strict Content Security Policy), the `focus`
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

		if ($this->focus && $this->nonce !== null) {
			array_unshift($rules, $this->getImgSelector() . ' { object-fit: cover; object-position: ' . resolveFocusValue($this->image) . '; }');
		}

		return $this->artDirectionStylesCache = implode(' ', $rules);
	}

	/**
	 * Get the CSP nonce for the generated <style> element.
	 *
	 * @return string|null The nonce, or null if none was set.
	 */
	public function getNonce(): string|null
	{
		return $this->nonce;
	}

	/**
	 * Get the name of the template stack that head elements (styles, preload
	 * links) are pushed to, as configured in `timnarr.imagex.stack`.
	 *
	 * @return string|null The stack name, or null to render styles inline.
	 */
	public function getStack(): string|null
	{
		return $this->stack;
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
		if (!$this->preload) {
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
		if (empty($this->artDirection)) {
			return [];
		}

		$defaults = [
			'aspect-ratio' => $this->getRatioCss($this->ratio, $this->image),
			'object-position' => $this->focus ? resolveFocusValue($this->image) : null,
		];

		$sources = [];

		foreach ($this->artDirection as $source) {
			$sourceImage = $source['image'] ?? $this->image;
			$sources[] = [
				'media' => $source['media'],
				'aspect-ratio' => $this->getRatioCss($source['ratio'], $sourceImage),
				'object-position' => $this->focus ? resolveFocusValue($sourceImage) : null,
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
		return mergeHTMLAttributes($this->pictureAttributes, $this->loading);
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
		$image = $source['image'] ?? $this->image;
		$srcsetPreset = $this->getDynamicSrcsetPreset($format, $source['ratio'] ?? $this->ratio, $image);
		$srcsetValue = $image->srcset($srcsetPreset);
		['width' => $width, 'height' => $height] = A::first($srcsetPreset);

		if ($format === 'originalformat') {
			$format = normalizeFormat($image->extension());
		}

		$defaultAttributes = [
			'shared' => [
				'type' => F::extensionToMime($format),
				'width' => $width,
				'height' => $height,
				'media' => $source['media'] ?? null,
				...($this->sourcesAttributes['shared'] ?? []),
			],
			'eager' => [
				'srcset' => $srcsetValue,
				...($this->sourcesAttributes['eager'] ?? []),
			],
			'lazy' => [
				'srcset' => $this->customLazyLoading ? null : $srcsetValue,
				'data-srcset' => $this->customLazyLoading ? $srcsetValue : null,
				...($this->sourcesAttributes['lazy'] ?? []),
			],
		];

		$mergedAttributes = mergeHTMLAttributes($source['attributes'] ?? [], $this->loading, $defaultAttributes);

		// Apply urlHandler to all URL-based attributes (handles user-overridden attributes)
		return applyUrlHandlerToAttributes($mergedAttributes, $this->relativeUrls);
	}

	/**
	 * Get the <source> attributes of one source in every format, in configured
	 * order, minus the formats compareFormats skips for its image.
	 *
	 * An art-directed entry with its own image gets its own format decision. Without
	 * one, it follows the main image's decision, so no extra thumbs are compared.
	 *
	 * 'originalformat' resolves per image, so it can match a configured format (e.g. a
	 * WebP upload with 'webp' in formats). Only the first <source> per type is kept:
	 * browsers would never pick the second.
	 *
	 * @param array|null $source A validated artDirection source, or null for the main image.
	 * @return array HTML attributes for the source's <source> elements.
	 */
	private function getSourcesPerFormat(array|null $source = null): array
	{
		$image = $source['image'] ?? $this->image;
		$sources = [];

		foreach ($this->formats as $format) {
			$isSkipped = isset($source['image'])
				? $this->isFormatSkipped($format, $source['image'], $source['ratio'])
				: $this->isFormatSkipped($format);

			$resolvedFormat = $format === 'originalformat' ? normalizeFormat($image->extension()) : $format;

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

		foreach ($this->artDirection as $source) {
			array_push($sources, ...$this->getSourcesPerFormat($source));
		}

		// A file Kirby can't resize (e.g. SVG) is only served as the <img>'s src
		if ($this->resizable) {
			array_push($sources, ...$this->getSourcesPerFormat());
		}

		return $this->pictureSources = $sources;
	}
}
