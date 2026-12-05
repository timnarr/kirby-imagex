<?php

declare(strict_types = 1);

namespace TimNarr\Imagex;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Helpers;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\A;
use Stringable;

/**
 * The validated options of an Imagex instance, with the global options and
 * defaults applied.
 *
 * Built by resolve() in one go, so an instance is always complete: options that
 * depend on others (srcset presets on formats) are resolved in that order
 * there, not via half-initialized state.
 *
 * @internal Not part of the public API — may change in any release.
 */
final class Options
{
	/** Accepted options and their defaults. `image` has none — it's required. */
	public const DEFAULTS = [
		// null: use the global 'timnarr.imagex.*' option of the same name (see resolveGlobalOption())
		// Deprecated, see resolveAddOriginalFormatAsSource()
		'addOriginalFormatAsSource' => null,
		'artDirection' => [],
		'attributes' => [],
		// true, or the weights to compare with (see resolveCompareFormats())
		'compareFormats' => false,
		// Deprecated per image: pass the weights to 'compareFormats'. The global option stays.
		'compareFormatsWeights' => null,
		'customLazyLoading' => null,
		// Apply the image's focus point as object-position
		'focusPoint' => false,
		'formats' => null,
		'image' => null,
		// null: 'eager' with preload, otherwise 'lazy'
		'loading' => null,
		'nonce' => null,
		// Name of the base srcset preset in 'thumbs.srcsets'
		'preset' => 'default',
		'preload' => false,
		'ratio' => 'intrinsic',
		'relativeUrls' => null,
		// The `sizes` of the <img> and every <source>
		'sizes' => null,
		'srcsetInImg' => null,
	];

	/** Renamed options, keyed by their new name: the old name. The old name still works, with a deprecation warning. */
	private const RENAMED_OPTIONS = [
		'focusPoint' => 'focus',
		'preset' => 'srcset',
	];

	/** Renamed global options, keyed by their new name: [old name, whether its value is the opposite]. */
	private const RENAMED_GLOBAL_OPTIONS = [
		'customLazyLoading' => ['customLazyloading', false],
		'srcsetInImg' => ['noSrcsetInImg', true],
	];

	/** Accepted keys of the `attributes` option. */
	private const ATTRIBUTE_ELEMENTS = ['img', 'picture', 'sources'];

	/**
	 * @param array $imgAttributes Normalized to the shared/eager/lazy structure, like the other attributes.
	 * @param array $artDirection Validated sources, see validateArtDirection().
	 * @param array $formats Format names, see resolveFormats().
	 * @param array $srcsetPresets Normalized srcset presets keyed by preset name, see resolveSrcsetPresets().
	 */
	private function __construct(
		public readonly File $image,
		public readonly string $loading,
		public readonly string $ratio,
		public readonly string $preset,
		public readonly bool $compareFormats,
		public readonly bool $focusPoint,
		public readonly string|null $nonce,
		public readonly bool $preload,
		public readonly string|null $sizes,
		public readonly array $imgAttributes,
		public readonly array $pictureAttributes,
		public readonly array $sourcesAttributes,
		public readonly array $artDirection,
		public readonly bool $customLazyLoading,
		public readonly array $compareFormatsWeights,
		public readonly bool $srcsetInImg,
		public readonly bool $relativeUrls,
		public readonly array $formats,
		public readonly string|null $stack,
		public readonly array $srcsetPresets,
	) {
	}

	/**
	 * Validates the options and resolves them against the defaults and global options.
	 *
	 * Only `image` is required. Options that are missing or `null` fall back to
	 * their defaults (see DEFAULTS), so the snippets and direct callers share one
	 * set of defaults.
	 *
	 * @param array $options The options as passed to Imagex.
	 * @param App $kirby The Kirby instance to read the global options from.
	 * @return self The resolved options.
	 * @throws InvalidArgumentException If options are unknown, missing, invalid or misconfigured.
	 */
	public static function resolve(array $options, App $kirby): self
	{
		$options = self::applyDefaults($options);
		$image = $options['image'];

		$attributes = self::validateAttributes($options['attributes']);
		$imgAttributes = normalizeAttributesStructure($attributes['img'] ?? []);
		$pictureAttributes = normalizeAttributesStructure($attributes['picture'] ?? []);
		$sourcesAttributes = normalizeAttributesStructure($attributes['sources'] ?? []);

		// Resolving the ratio validates its format (and dimensions for 'intrinsic') up front
		getAspectRatio($options['ratio'], $image);

		$artDirection = self::validateArtDirection($options['artDirection'], $image);

		// Preload links need mutually exclusive media conditions — validate them up front
		if ($options['preload']) {
			exclusiveMediaConditions(array_column($artDirection, 'media'));
		}

		// Options with a global default in config.php. The srcset presets depend on the formats.
		$customLazyLoading = self::getBoolOption($options, 'customLazyLoading', $kirby);
		[$compareFormats, $compareFormatsWeights] = self::resolveCompareFormats($options, $kirby);
		$addOriginalFormatAsSource = self::resolveAddOriginalFormatAsSource($options, $kirby);
		$srcsetInImg = self::getBoolOption($options, 'srcsetInImg', $kirby);
		$relativeUrls = self::getBoolOption($options, 'relativeUrls', $kirby);
		$formats = self::resolveFormats(...self::resolveGlobalOption($options, 'formats', $kirby), addOriginalFormatAsSource: $addOriginalFormatAsSource);
		$stack = self::resolveStack($kirby->option('timnarr.imagex.stack'));
		$nonce = self::resolveNonce($options, $kirby);

		if ($compareFormats && count($formats) <= 1) {
			throw new InvalidArgumentException('[kirby-imagex] Not enough formats to determine the smallest. Please set "compareFormats" to false or use at least two formats (globally or via the "formats" option).');
		}

		$srcsetPresets = self::resolveSrcsetPresets($kirby->option('thumbs.srcsets'), $options['preset'], $formats);

		return new self(
			image: $image,
			loading: $options['loading'],
			ratio: $options['ratio'],
			preset: $options['preset'],
			compareFormats: $compareFormats,
			focusPoint: $options['focusPoint'],
			nonce: $nonce,
			preload: $options['preload'],
			sizes: $options['sizes'],
			imgAttributes: $imgAttributes,
			pictureAttributes: $pictureAttributes,
			sourcesAttributes: $sourcesAttributes,
			artDirection: $artDirection,
			customLazyLoading: $customLazyLoading,
			compareFormatsWeights: $compareFormatsWeights,
			srcsetInImg: $srcsetInImg,
			relativeUrls: $relativeUrls,
			formats: $formats,
			stack: $stack,
			srcsetPresets: $srcsetPresets,
		);
	}

	/**
	 * All accepted option names, including the deprecated names of renamed options.
	 *
	 * @return list<string>
	 */
	public static function names(): array
	{
		return [...array_keys(self::DEFAULTS), ...array_values(self::RENAMED_OPTIONS)];
	}

	/**
	 * Get the srcset preset name for a format, e.g. 'my-srcset-webp' for 'webp'.
	 * 'original' uses the base preset.
	 *
	 * @param string $format The format, as listed in the formats option.
	 * @return string The preset name in 'thumbs.srcsets'.
	 */
	public function presetName(string $format): string
	{
		return self::presetNameFor($this->preset, $format);
	}

	private static function presetNameFor(string $preset, string $format): string
	{
		return $format === 'original' ? $preset : $preset . '-' . $format;
	}

	/**
	 * Applies the defaults to the options and validates their types.
	 *
	 * @param array $options The options as passed in.
	 * @return array All options, with defaults for missing or `null` ones.
	 * @throws InvalidArgumentException If an option is unknown, `image` is missing or a type is invalid.
	 */
	private static function applyDefaults(array $options): array
	{
		$unknownOptions = array_diff(array_keys($options), self::names());

		if (!empty($unknownOptions)) {
			throw new InvalidArgumentException('[kirby-imagex] Unknown option(s): ' . implode(', ', $unknownOptions) . '. Allowed: ' . implode(', ', array_keys(self::DEFAULTS)));
		}

		$renamedFrom = [];

		foreach (self::RENAMED_OPTIONS as $name => $oldName) {
			$oldValue = $options[$oldName] ?? null;
			unset($options[$oldName]);

			// The new name wins: in snippets, the old one may just be a controller variable
			// with the same name, which Kirby passes to every snippet
			if ($oldValue === null || ($options[$name] ?? null) !== null) {
				continue;
			}

			Helpers::deprecated("[kirby-imagex] The option '{$oldName}' is deprecated. Use '{$name}' instead.");
			$options[$name] = $oldValue;
			$renamedFrom[$name] = $oldName;
		}

		// Errors name the option as passed, e.g. 'focus' instead of 'focusPoint'
		$label = fn (string $name) => isset($renamedFrom[$name]) ? "Option '{$renamedFrom[$name]}' (now '{$name}')" : "Option '{$name}'";

		$options = [...self::DEFAULTS, ...array_filter($options, fn ($value) => $value !== null)];

		if ($options['image'] === null) {
			throw new InvalidArgumentException('[kirby-imagex] Missing required option: image');
		}

		if (!($options['image'] instanceof File)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'image' must be an instance of Kirby\Cms\File");
		}

		if (!is_string($options['ratio'])) {
			throw new InvalidArgumentException("[kirby-imagex] {$label('ratio')} must be a string (e.g. '16/9' or 'intrinsic'). Got: " . get_debug_type($options['ratio']));
		}

		if (!is_string($options['preset'])) {
			throw new InvalidArgumentException("[kirby-imagex] {$label('preset')} must be the name of a 'thumbs.srcsets' preset. Got: " . get_debug_type($options['preset']));
		}

		foreach (['focusPoint', 'preload'] as $name) {
			if (!is_bool($options[$name])) {
				throw new InvalidArgumentException("[kirby-imagex] {$label($name)} must be a boolean. Got: " . get_debug_type($options[$name]));
			}
		}

		// A preloaded image is fetched up front anyway, so it's eager unless set otherwise
		$loading = $options['loading'] ??= $options['preload'] ? 'eager' : 'lazy';

		if (!in_array($loading, ['eager', 'lazy'], true)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'loading' must be 'eager' or 'lazy'. Got: " . (is_string($loading) ? "'{$loading}'" : get_debug_type($loading)));
		}

		if ($options['preload'] && $loading !== 'eager') {
			throw new InvalidArgumentException("[kirby-imagex] Option 'preload' can't be combined with 'loading' => 'lazy': a preloaded image is fetched up front anyway. Remove 'loading', preload sets it to 'eager'.");
		}

		// Kirby fields work, like for attributes
		if ($options['sizes'] instanceof Stringable) {
			$options['sizes'] = (string)$options['sizes'];
		}

		if ($options['sizes'] !== null && (!is_string($options['sizes']) || trim($options['sizes']) === '')) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'sizes' must be a non-empty string (e.g. '(width >= 800px) 50vw, 100vw') or null. Got: " . get_debug_type($options['sizes']));
		}

		return $options;
	}

	/**
	 * Resolves an option with a global default: the instance option if set, otherwise the
	 * global 'timnarr.imagex.*' option. A renamed global option set under its old
	 * name still works, with a deprecation warning in debug mode.
	 *
	 * @param array $options The options with defaults applied.
	 * @param string $name Option name without the 'timnarr.imagex.' prefix.
	 * @param App $kirby The Kirby instance to read the global option from.
	 * @return array{0: mixed, 1: string} The value, and the option's name for error messages.
	 * @throws InvalidArgumentException If a renamed option is set under its old name with a non-boolean value.
	 */
	private static function resolveGlobalOption(array $options, string $name, App $kirby): array
	{
		if ($options[$name] !== null) {
			return [$options[$name], "Option '{$name}'"];
		}

		[$oldName, $isOpposite] = self::RENAMED_GLOBAL_OPTIONS[$name] ?? [null, false];
		$oldValue = $oldName !== null ? $kirby->option("timnarr.imagex.{$oldName}") : null;

		if ($oldValue === null) {
			return [$kirby->option("timnarr.imagex.{$name}"), "Option 'timnarr.imagex.{$name}'"];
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
	 * @param array $options The options with defaults applied.
	 * @param string $name Option name without the 'timnarr.imagex.' prefix.
	 * @param App $kirby The Kirby instance to read the global option from.
	 * @return bool The option value.
	 * @throws InvalidArgumentException If the option is not a boolean.
	 */
	private static function getBoolOption(array $options, string $name, App $kirby): bool
	{
		[$value, $label] = self::resolveGlobalOption($options, $name, $kirby);

		if (!is_bool($value)) {
			throw new InvalidArgumentException("[kirby-imagex] {$label} must be a boolean. Got: " . get_debug_type($value));
		}

		return $value;
	}

	/**
	 * Resolves `compareFormats`: `true` compares with the global weights
	 * (`timnarr.imagex.compareFormatsWeights`), a preset name or a weights array
	 * compares with those. The per-image option `compareFormatsWeights` still
	 * works, with a deprecation warning in debug mode.
	 *
	 * @param array $options The options with defaults applied.
	 * @param App $kirby The Kirby instance to read the global option from.
	 * @return array{0: bool, 1: array} Whether to compare, and the resolved weights.
	 * @throws InvalidArgumentException If `compareFormats` or the weights are invalid.
	 */
	private static function resolveCompareFormats(array $options, App $kirby): array
	{
		$compareFormats = $options['compareFormats'];

		if (!is_bool($compareFormats) && !is_string($compareFormats) && !is_array($compareFormats)) {
			throw new InvalidArgumentException("[kirby-imagex] Option 'compareFormats' must be a boolean, a weights preset name (mobile, desktop, balanced) or a weights array. Got: " . get_debug_type($compareFormats));
		}

		if ($options['compareFormatsWeights'] !== null) {
			Helpers::deprecated("[kirby-imagex] The option 'compareFormatsWeights' is deprecated. Pass the weights to 'compareFormats' instead, e.g. 'compareFormats' => 'desktop'. The global option 'timnarr.imagex.compareFormatsWeights' stays.");
		}

		if (is_bool($compareFormats)) {
			return [$compareFormats, resolveCompareFormatsWeights(...self::resolveGlobalOption($options, 'compareFormatsWeights', $kirby))];
		}

		return [true, resolveCompareFormatsWeights($compareFormats, "Option 'compareFormats'")];
	}

	/**
	 * Resolves the deprecated `addOriginalFormatAsSource` option, set per image or
	 * globally. It appends 'original' to the formats, which you can do yourself.
	 * Setting it at all triggers a deprecation warning in debug mode.
	 *
	 * @param array $options The options with defaults applied.
	 * @param App $kirby The Kirby instance to read the global option from.
	 * @return bool Whether to append 'original' to the formats.
	 * @throws InvalidArgumentException If the option is not a boolean.
	 */
	private static function resolveAddOriginalFormatAsSource(array $options, App $kirby): bool
	{
		[$value, $label] = self::resolveGlobalOption($options, 'addOriginalFormatAsSource', $kirby);

		if ($value === null) {
			return false;
		}

		// $label is e.g. "Option 'addOriginalFormatAsSource'"
		Helpers::deprecated('[kirby-imagex] The ' . lcfirst($label) . " is deprecated. Add 'original' to 'formats' instead, e.g. ['avif', 'webp', 'original'].");

		if (!is_bool($value)) {
			throw new InvalidArgumentException("[kirby-imagex] {$label} must be a boolean. Got: " . get_debug_type($value));
		}

		return $value;
	}

	/**
	 * Resolves the `nonce` option, set per image or globally: a nonce string,
	 * `true` for Kirby's nonce (`$kirby->nonce()`), or `false` for none.
	 *
	 * @param array $options The options with defaults applied.
	 * @param App $kirby The Kirby instance to read the global option and nonce from.
	 * @return string|null The nonce, or null for none.
	 * @throws InvalidArgumentException If it's neither a non-empty string nor a boolean.
	 */
	private static function resolveNonce(array $options, App $kirby): string|null
	{
		[$nonce, $label] = self::resolveGlobalOption($options, 'nonce', $kirby);

		return match (true) {
			$nonce === null, $nonce === false => null,
			$nonce === true => $kirby->nonce(),
			is_string($nonce) && $nonce !== '' => $nonce,
			default => throw new InvalidArgumentException("[kirby-imagex] {$label} must be a non-empty string, true for Kirby's nonce (\$kirby->nonce()) or false. Got: " . (is_string($nonce) ? "''" : get_debug_type($nonce))),
		};
	}

	/**
	 * Validates the `stack` plugin option: the name of a Kirby template stack.
	 *
	 * @param mixed $stack The option value.
	 * @return string|null The stack name, or null if none is configured.
	 * @throws InvalidArgumentException If it's neither null nor a non-empty string.
	 */
	private static function resolveStack(mixed $stack): string|null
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
	private static function validateAttributes(mixed $attributes): array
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
	 * @param File $mainImage The main image, used by entries without their own.
	 * @return array The validated artDirection sources, with `ratio` defaulting to 'intrinsic' (not the main
	 *               ratio) and `attributes` normalized to the shared/eager/lazy structure.
	 * @throws InvalidArgumentException If an entry is malformed.
	 */
	private static function validateArtDirection(mixed $artDirection, File $mainImage): array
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
			$sourceImage = $source['image'] ?? $mainImage;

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
	 * in configured order, plus 'original' if addOriginalFormatAsSource is set.
	 * 'originalformat', the old name of 'original', still works, with a deprecation
	 * warning in debug mode.
	 *
	 * @param mixed $configFormats Formats from the snippet option or the plugin config.
	 * @param string $label Name of the option for error messages.
	 * @param bool $addOriginalFormatAsSource Whether to append 'original'.
	 * @return array List of format names.
	 * @throws InvalidArgumentException If it isn't an array of non-empty strings.
	 */
	private static function resolveFormats(mixed $configFormats, string $label, bool $addOriginalFormatAsSource): array
	{
		$isFormatName = fn ($format) => is_string($format) && $format !== '';

		if (!is_array($configFormats) || !A::every($configFormats, $isFormatName)) {
			throw new InvalidArgumentException("[kirby-imagex] {$label} must be an array of format names (e.g. ['avif', 'webp']).");
		}

		$formats = array_map(normalizeFormat(...), $configFormats);

		if (in_array('originalformat', $formats, true)) {
			Helpers::deprecated("[kirby-imagex] The format 'originalformat' is deprecated. Use 'original' instead.");
			$formats = array_map(fn (string $format) => $format === 'originalformat' ? 'original' : $format, $formats);
		}

		if ($addOriginalFormatAsSource) {
			$formats[] = 'original';
		}

		return array_values(array_unique($formats));
	}

	/**
	 * Resolves and validates the base srcset preset (used by the <img>) and the
	 * preset of every active format, e.g. 'my-srcset', 'my-srcset-webp', 'my-srcset-avif'.
	 *
	 * Keyed by preset name, not format: the <img> always uses the base preset, even
	 * if the image's own format (e.g. a WebP upload) is also an active format.
	 *
	 * Runs on construction, so misconfiguration is caught immediately
	 * with a helpful error message rather than during rendering.
	 *
	 * @param mixed $allPresets The 'thumbs.srcsets' option.
	 * @param string $preset The base preset name.
	 * @param array $formats The resolved formats.
	 * @return array Normalized srcset presets keyed by preset name.
	 * @throws InvalidArgumentException If presets are missing or malformed.
	 */
	private static function resolveSrcsetPresets(mixed $allPresets, string $preset, array $formats): array
	{
		if (!is_array($allPresets) || empty($allPresets)) {
			throw new InvalidArgumentException('[kirby-imagex] No srcset presets found. Please configure "thumbs.srcsets" in your config.');
		}

		$available = implode(', ', array_keys($allPresets));

		if (!isset($allPresets[$preset])) {
			throw new InvalidArgumentException("[kirby-imagex] Srcset preset '{$preset}' not found in 'thumbs.srcsets'. Available: {$available}");
		}

		$presetNames = array_map(fn (string $format) => self::presetNameFor($preset, $format), $formats);
		$missing = array_filter($presetNames, fn ($name) => !isset($allPresets[$name]));

		if (!empty($missing)) {
			$missingList = implode(', ', array_map(fn ($name) => "'{$name}'", $missing));

			throw new InvalidArgumentException("[kirby-imagex] Missing srcset preset(s) for active formats: {$missingList}. Add them to 'thumbs.srcsets' in config.php, or remove the corresponding format from the 'formats' option. Available presets: {$available}");
		}

		$normalize = fn (string $name) => is_array($allPresets[$name])
			? normalizeSrcsetPreset($allPresets[$name], $name)
			: throw new InvalidArgumentException("[kirby-imagex] Srcset preset '{$name}' must be an array.");

		$presets = [];

		// 'original' shares the base preset
		foreach ([$preset, ...$presetNames] as $name) {
			$presets[$name] ??= $normalize($name);
		}

		return $presets;
	}
}
