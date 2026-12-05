<?php

declare(strict_types = 1);

namespace TimNarr;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Content\Field;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\A;

use function TimNarr\Imagex\getAspectRatio;

class ImagexTest extends ImagexTestCase
{
	public function testArtDirectionStylesAreEmptyWithoutArtDirection()
	{
		$this->assertSame('', $this->imagex()->getArtDirectionStyles());
	}

	public function testArtDirectionStylesAreEmptyWhenNoSourceChangesAnything()
	{
		$imagex = $this->imagex(['artDirection' => [
			['media' => '(width >= 800px)', 'ratio' => '16/9'],
		]]);

		$this->assertSame('', $imagex->getArtDirectionStyles());
		$this->assertNull($imagex->getImgAttributes()['id'] ?? null);
	}

	public function testArtDirectionStylesLetTheFirstMatchingSourceWin()
	{
		// <picture> picks the first matching <source>; CSS applies the last matching
		// rule. With both queries matching (>= 1200px), 21/9 must win.
		$css = $this->imagex(['artDirection' => [
			['media' => '(width >= 1200px)', 'ratio' => '21/9'],
			['media' => '(width >= 600px)', 'ratio' => '4/3'],
		]])->getArtDirectionStyles();

		$this->assertMatchesRegularExpression('/width >= 600px.*aspect-ratio: 4 \/ 3.*width >= 1200px.*aspect-ratio: 21 \/ 9/', $css);
	}

	public function testArtDirectionStylesResetRatioForEarlierSourceMatchingTheDefault()
	{
		// The 1200px source uses the default ratio, but must still get a rule —
		// otherwise the also-matching 600px rule would apply 4/3 to it.
		$css = $this->imagex(['artDirection' => [
			['media' => '(width >= 1200px)', 'ratio' => '16/9'],
			['media' => '(width >= 600px)', 'ratio' => '4/3'],
		]])->getArtDirectionStyles();

		$this->assertMatchesRegularExpression('/width >= 600px.*aspect-ratio: 4 \/ 3.*width >= 1200px.*aspect-ratio: 16 \/ 9/', $css);
	}

	public function testArtDirectionStylesUseSourceImageRatioForIntrinsic()
	{
		$css = $this->imagex(['artDirection' => [
			['media' => '(width >= 800px)', 'image' => $this->image('landscape.jpg')],
		]])->getArtDirectionStyles();

		$this->assertStringContainsString('aspect-ratio: 7 / 3 !important;', $css);
	}

	public function testArtDirectionStylesTargetTheImgId()
	{
		$imagex = $this->imagex(['artDirection' => [
			['media' => '(width >= 800px)', 'ratio' => '1/1'],
		]]);
		$id = $imagex->getImgAttributes()['id'];

		$this->assertStringContainsString('#' . $id . ' {', $imagex->getArtDirectionStyles());
	}

	public function testEagerImgKeepsSrcWithCustomLazyloading()
	{
		$this->app(['timnarr.imagex.customLazyLoading' => true]);
		$attributes = $this->imagex(['loading' => 'eager', 'srcsetInImg' => true])->getImgAttributes();

		$this->assertStringContainsString('image-400x225', $attributes['src']);
		$this->assertStringContainsString('800w', $attributes['srcset']);
		$this->assertNull($attributes['data-src'] ?? null);
	}

	public function testEagerImgKeepsSrcWithCustomLazyLoadingWithoutSrcsetInImg()
	{
		$this->app([
			'timnarr.imagex.customLazyLoading' => true,
			'timnarr.imagex.srcsetInImg' => false,
		]);
		$attributes = $this->imagex(['loading' => 'eager'])->getImgAttributes();

		$this->assertStringContainsString('image-400x225', $attributes['src']);
		$this->assertNull($attributes['srcset'] ?? null);
	}

	public function testLazyImgMovesSrcToDataSrcWithCustomLazyloading()
	{
		$this->app(['timnarr.imagex.customLazyLoading' => true]);
		$attributes = $this->imagex(['srcsetInImg' => true])->getImgAttributes();

		$this->assertNull($attributes['src']);
		$this->assertNull($attributes['srcset']);
		$this->assertNull($attributes['loading']);
		$this->assertStringContainsString('image-400x225', $attributes['data-src']);
		$this->assertStringContainsString('800w', $attributes['data-srcset']);
	}

	public function testUserSrcOverridesLazyDefaultWithCustomLazyloading()
	{
		$this->app(['timnarr.imagex.customLazyLoading' => true]);
		$attributes = $this->imagex([
			'attributes' => ['img' => ['lazy' => ['src' => 'placeholder.svg']]],
		])->getImgAttributes();

		$this->assertSame('placeholder.svg', $attributes['src']);
	}

	public function testNativeLazyImgHasSrcAndSrcset()
	{
		$attributes = $this->imagex(['srcsetInImg' => true])->getImgAttributes();

		$this->assertSame('lazy', $attributes['loading']);
		$this->assertStringContainsString('image-400x225', $attributes['src']);
		$this->assertStringContainsString('800w', $attributes['srcset']);
	}

	public function testOnlyThePreloadedImgGetsHighFetchpriority()
	{
		$this->assertSame('high', $this->imagex(['preload' => true])->getImgAttributes()['fetchpriority']);
		$this->assertNull($this->imagex(['loading' => 'eager'])->getImgAttributes()['fetchpriority'] ?? null);
		$this->assertNull($this->imagex(['loading' => 'lazy'])->getImgAttributes()['fetchpriority'] ?? null);
	}

	public function testRelativeUrlsKeepSubfolderPath()
	{
		$this->app(['timnarr.imagex.relativeUrls' => true], 'https://example.com/blog');

		$attributes = $this->imagex(['srcsetInImg' => true])->getImgAttributes();

		$this->assertStringStartsWith('/blog/media/', $attributes['src']);
		$this->assertStringNotContainsString('https://', $attributes['srcset']);
	}

	public function testImgUsesBasePresetWhenImageFormatIsAlsoAConfiguredFormat()
	{
		// Regression test: for a WebP upload with 'webp' in formats, the 'default-webp'
		// preset overwrote the base preset used by the <img>
		$this->webpUploadWithQualityPreset();

		$imagex = $this->imagex(['image' => $this->image('image.webp'), 'srcsetInImg' => true]);
		$img = $imagex->getImgAttributes();
		$webpSource = A::first(array_filter($imagex->getPictureSources(), fn (array $source) => $source['type'] === 'image/webp'));

		$this->assertStringNotContainsString('-q50', $img['src']);
		$this->assertStringNotContainsString('-q50', $img['srcset']);
		$this->assertStringContainsString('-q50', $webpSource['srcset']);
	}

	public function testShorthandSrcsetPresetsAreSupported()
	{
		$this->app(['thumbs' => ['srcsets' => [
			'default' => [400, 800],
			'default-webp' => ['400w' => ['width' => 400, 'format' => 'webp']],
			'default-avif' => ['400w' => ['width' => 400, 'format' => 'avif']],
		]]]);

		$attributes = $this->imagex(['srcsetInImg' => true])->getImgAttributes();

		$this->assertSame(400, $attributes['width']);
		$this->assertSame(225, $attributes['height']);
		$this->assertStringContainsString('image-800x450-crop.jpg 800w', $attributes['srcset']);
	}

	public function testSrcsetPresetCropFalseIsReplacedWithTrueAndPositionsAreKept()
	{
		file_put_contents($this->root . '/content/test/image.jpg.txt', 'Focus: 20% 30%');
		$this->app(['thumbs' => ['srcsets' => [
			'default' => [
				'400w' => ['width' => 400, 'crop' => false],
				'800w' => ['width' => 800, 'crop' => 'top left'],
			],
		]]]);

		$srcset = $this->imagex(['formats' => [], 'srcsetInImg' => true])->getImgAttributes()['srcset'];

		// true anchors the crop at the focus point
		$this->assertStringContainsString('image-400x225-crop-20-30.jpg 400w', $srcset);
		$this->assertStringContainsString('image-800x450-crop-top-left.jpg 800w', $srcset);
	}

	public function testIntrinsicRatioThrowsForImageWithoutDimensions()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Cannot use ratio 'intrinsic' for 'test/logo.svg'");

		getAspectRatio('intrinsic', App::instance()->page('test')->file('logo.svg'));
	}

	public function testArtDirectionStylesEscapeUserId()
	{
		$css = $this->imagex([
			'attributes' => ['img' => ['id' => '1-hero']],
			'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '1/1']],
		])->getArtDirectionStyles();

		$this->assertStringContainsString('#\31 -hero {', $css);
	}

	public function testArtDirectionStylesKeepAUserIdOfZero()
	{
		$imagex = $this->imagex([
			'attributes' => ['img' => ['id' => '0']],
			'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '1/1']],
		]);

		$this->assertSame('0', $imagex->getImgAttributes()['id']);
		$this->assertStringContainsString('#\\30  {', $imagex->getArtDirectionStyles());
	}

	public function testCompareFormatsKeepsAllFormatsWhenTheFirstIsSmallest()
	{
		$this->assertSame(['image/avif', 'image/webp'], array_column($this->pinnedImagex(['image.jpg' => 'avif'])->getPictureSources(), 'type'));
	}

	public function testCompareFormatsSkipsFormatsBeforeTheSmallest()
	{
		$this->assertSame(['image/webp'], array_column($this->pinnedImagex(['image.jpg' => 'webp'])->getPictureSources(), 'type'));
	}

	public function testCompareFormatsCanPickTheOriginalFormat()
	{
		$this->app([
			'timnarr.imagex.formats' => ['webp', 'original'],
		]);

		$this->assertSame(['image/jpeg'], array_column($this->pinnedImagex(['image.jpg' => 'original'])->getPictureSources(), 'type'));
	}

	public function testArtDirectedSourcesKeepTheirFormatsBeforeTheDefault()
	{
		// Regression: sources were grouped by format, so the default AVIF source
		// (no media, always matches) came before the art-directed WebP source,
		// and AVIF browsers never used the art-directed image.
		$sources = $this->pinnedImagex(['image.jpg' => 'avif', 'landscape.jpg' => 'webp'], [
			'artDirection' => [['media' => '(width >= 800px)', 'image' => $this->image('landscape.jpg')]],
		])->getPictureSources();

		$this->assertSame(['image/webp', 'image/avif', 'image/webp'], array_column($sources, 'type'));
		$this->assertSame(['(width >= 800px)', null, null], array_map(fn ($source) => $source['media'] ?? null, $sources));
	}

	public function testArtDirectedImageKeepsFormatsTheMainImageSkips()
	{
		$sources = $this->pinnedImagex(['image.jpg' => 'webp', 'landscape.jpg' => 'avif'], [
			'artDirection' => [['media' => '(width >= 800px)', 'image' => $this->image('landscape.jpg')]],
		])->getPictureSources();

		$this->assertSame(['image/avif', 'image/webp', 'image/webp'], array_column($sources, 'type'));
	}

	public function testArtDirectionWithoutImageFollowsTheMainImageFormats()
	{
		$sources = $this->pinnedImagex(['image.jpg' => 'webp'], [
			'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '1/1']],
		])->getPictureSources();

		$this->assertSame(['image/webp', 'image/webp'], array_column($sources, 'type'));
		$this->assertSame('(width >= 800px)', $sources[0]['media']);
	}

	public function testPictureSourcesAreBuiltOncePerInstance()
	{
		$imagex = $this->pinnedImagex(['image.jpg' => 'webp'], ['loading' => 'eager', 'preload' => true]);
		$imagex->getPictureSources();
		$calls = PinnedFormatsImagex::$calls;
		$imagex->getPictureSources();
		$imagex->getPreloadLinks();

		$this->assertSame($calls, PinnedFormatsImagex::$calls);
	}

	public function testRenderingDoesNotCacheSrcsetPresetsPersistently()
	{
		$imagex = $this->imagex(['artDirection' => [['media' => '(width >= 800px)', 'ratio' => '1/1']]]);
		$imagex->getPictureSources();
		$imagex->getImgAttributes();

		$this->assertSame([], $this->cacheFiles('srcset-config-'));
	}

	public function testCompareFormatsResultIsCachedPersistently()
	{
		$this->app([
			'timnarr.imagex.formats' => ['webp', 'original'],
		]);
		$this->imagex(['compareFormats' => true])->getPictureSources();

		$this->assertCount(1, $this->cacheFiles('compare-formats-'));
	}

	public function testCompareFormatsCacheIsInvalidatedWhenTheImageChanges()
	{
		$options = [
			'timnarr.imagex.formats' => ['webp', 'original'],
		];
		$this->app($options);
		$this->imagex(['compareFormats' => true])->getPictureSources();

		// A replaced file keeps its id, only the modification time changes
		touch($this->root . '/content/test/image.jpg', time() + 60);
		clearstatcache();
		$this->app($options);
		$this->imagex(['compareFormats' => true])->getPictureSources();

		$this->assertCount(2, $this->cacheFiles('compare-formats-'));
	}

	private function cacheFiles(string $prefix): array
	{
		$cacheRoot = App::instance()->root('cache');

		if (!is_dir($cacheRoot)) {
			return [];
		}

		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($cacheRoot, \FilesystemIterator::SKIP_DOTS));

		return array_values(array_filter(
			array_map(fn ($file) => $file->getFilename(), iterator_to_array($files, false)),
			fn ($name) => str_starts_with($name, $prefix)
		));
	}

	public function testPictureSnippetRenders()
	{
		$html = snippet('imagex-picture', [
			'image' => $this->image(),
			'ratio' => '16/9',
			'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '1/1']],
		], return: true);

		$this->assertStringContainsString('<picture', $html);
		$this->assertStringContainsString('<source', $html);
		$this->assertMatchesRegularExpression('/<img [^>]*height="225"[^>]*width="400"/', $html);
		$this->assertMatchesRegularExpression('/<img [^>]*id="(imagex-[0-9a-f]{8})"/', $html);

		// The styles go into the stack, not next to the <picture>
		$this->assertStringNotContainsString('<style', $html);

		preg_match('/<img [^>]*id="([^"]+)"/', $html, $matches);
		$this->assertStringStartsWith('<style>@media (width >= 800px) { #' . $matches[1] . ' {', stack('imagex-styles', return: true));
	}

	public function testGeneratedIdIsTheSameOnEveryRequest()
	{
		$artDirection = [['media' => '(width >= 800px)', 'ratio' => '1/1']];
		$id = $this->imagex(['artDirection' => $artDirection])->getImgAttributes()['id'];

		// A new Kirby instance is a new request
		$this->app();

		$this->assertMatchesRegularExpression('/^imagex-[0-9a-f]{8}$/', $id);
		$this->assertSame($id, $this->imagex(['artDirection' => $artDirection])->getImgAttributes()['id']);
	}

	public function testGeneratedIdChangesWhenTheImageChanges()
	{
		$artDirection = [['media' => '(width >= 800px)', 'ratio' => '1/1']];
		$id = $this->imagex(['artDirection' => $artDirection])->getImgAttributes()['id'];

		// A replaced image, in a new request
		touch($this->root . '/content/test/image.jpg', time() + 60);
		$this->app();

		$this->assertNotSame($id, $this->imagex(['artDirection' => $artDirection])->getImgAttributes()['id']);
	}

	public function testGeneratedIdsStayUniqueWithinARequest()
	{
		$artDirection = [['media' => '(width >= 800px)', 'ratio' => '1/1']];
		$first = $this->imagex(['artDirection' => $artDirection])->getImgAttributes()['id'];

		// The same image with the same options, e.g. in a slider
		$this->assertSame($first . '-2', $this->imagex(['artDirection' => $artDirection])->getImgAttributes()['id']);
		$this->assertSame($first . '-3', $this->imagex(['artDirection' => $artDirection])->getImgAttributes()['id']);

		// Other options
		$other = $this->imagex(['artDirection' => [['media' => '(width >= 800px)', 'ratio' => '2/1']]])->getImgAttributes()['id'];
		$this->assertMatchesRegularExpression('/^imagex-[0-9a-f]{8}$/', $other);
		$this->assertNotSame($first, $other);
	}

	public function testJsonSnippetRenders()
	{
		$json = snippet('imagex-picture-json', ['image' => $this->image(), 'ratio' => '16/9'], return: true);
		$data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

		$this->assertSame(400, $data['img']['width']);
		$this->assertSame(225, $data['img']['height']);
		$this->assertCount(2, $data['sources']);
	}

	public function testJsonSnippetAlwaysOutputsAllKeys()
	{
		$json = snippet('imagex-picture-json', ['image' => $this->image(), 'formats' => []], return: true);

		$this->assertSame(['picture', 'sources', 'img', 'artDirectionStyles', 'preloadLinks'], array_keys(json_decode($json, true)));
		// Attribute maps are objects even when empty, lists stay lists
		$this->assertStringStartsWith('{"picture":{},"sources":[],"img":{', $json);
		$this->assertStringEndsWith(',"artDirectionStyles":"","preloadLinks":[]}', $json);
	}

	public function testJsonSnippetSeparatesPictureAttributesFromSources()
	{
		$json = snippet('imagex-picture-json', ['image' => $this->image(), 'attributes' => ['picture' => ['class' => 'frame']]], return: true);
		$data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

		$this->assertSame(['class' => 'frame'], $data['picture']);
		$this->assertSame(['image/avif', 'image/webp'], array_column($data['sources'], 'type'));
	}

	public function testFileMethodReturnsAnImagexForTheFile()
	{
		$imagex = $this->image()->imagex(['ratio' => '16/9']);

		$this->assertInstanceOf(Imagex::class, $imagex);
		$this->assertSame(225, $imagex->getImgAttributes()['height']);
	}

	public function testFileMethodThrowsOnUnknownOptions()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown option(s): ration');

		$this->image()->imagex(['ration' => '16/9']);
	}

	public function testFileMethodThrowsOnImageOption()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("uses the file itself as 'image'");

		$this->image()->imagex(['image' => $this->image('landscape.jpg')]);
	}

	public function testFileMethodRendersThePictureSnippet()
	{
		$html = (string)$this->image()->imagex(['ratio' => '16/9', 'attributes' => ['img' => ['alt' => 'A cat']]]);

		$this->assertSame(snippet('imagex-picture', ['image' => $this->image(), 'ratio' => '16/9', 'attributes' => ['img' => ['alt' => 'A cat']]], return: true), $html);
	}

	public function testFileMethodIgnoresControllerData()
	{
		// What a page controller returning these variables puts into every snippet's scope
		App::instance()->data = ['ratio' => '1/1', 'loading' => 'eager'];

		$html = (string)$this->image()->imagex();

		$this->assertMatchesRegularExpression('/<img [^>]*height="300"/', $html);
		$this->assertStringContainsString('loading="lazy"', $html);
	}

	public function testSnippetIgnoresAControllerVariableNamedImagex()
	{
		App::instance()->data = ['imagex' => $this->image()->imagex(['ratio' => '1/1'])];

		$html = snippet('imagex-picture', ['image' => $this->image(), 'ratio' => '16/9'], return: true);

		$this->assertMatchesRegularExpression('/<img [^>]*height="225"/', $html);
	}

	public function testFileMethodEncodesAsTheJsonSnippet()
	{
		$json = snippet('imagex-picture-json', ['image' => $this->image(), 'ratio' => '16/9'], return: true);

		$this->assertSame($json, json_encode($this->image()->imagex(['ratio' => '16/9']), JSON_UNESCAPED_SLASHES));
	}

	public function testToArrayMatchesTheJsonSnippet()
	{
		$options = ['image' => $this->image(), 'ratio' => '16/9', 'attributes' => ['img' => ['class' => 'hero']]];
		$json = snippet('imagex-picture-json', $options, return: true);

		$this->assertSame(json_decode($json, true), (new Imagex($options))->toArray());
		$this->assertSame('hero', (new Imagex($options))->toArray()['img']['class']);
	}

	public function testJsonSnippetOutputsFieldsAsStrings()
	{
		$json = snippet('imagex-picture-json', [
			'image' => $this->image(),
			'attributes' => ['img' => ['alt' => new Field(null, 'alt', 'A cat'), 'class' => new Field(null, 'class', 'hero')]],
		], return: true);
		$data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

		$this->assertSame('A cat', $data['img']['alt']);
		$this->assertSame('hero', $data['img']['class']);
	}

	public function testJsonSnippetLeavesOutAttributesLikeTheHtmlSnippet()
	{
		$options = ['image' => $this->image(), 'attributes' => ['img' => ['alt' => '', 'decoding' => false, 'class' => null]]];
		$data = json_decode(snippet('imagex-picture-json', $options, return: true), true, flags: JSON_THROW_ON_ERROR);
		$html = snippet('imagex-picture', $options, return: true);

		$this->assertSame('', $data['img']['alt']);
		$this->assertStringContainsString('alt=""', $html);
		$this->assertArrayNotHasKey('decoding', $data['img']);
		$this->assertStringNotContainsString('decoding=', $html);
		$this->assertArrayNotHasKey('class', $data['img']);
		$this->assertStringNotContainsString('class=', $html);
	}

	public function testSnippetWithOnlyImageUsesClassDefaults()
	{
		$html = snippet('imagex-picture', ['image' => $this->image()], return: true);

		$this->assertMatchesRegularExpression('/<img [^>]*height="300"[^>]*loading="lazy"[^>]*width="400"/', $html);
	}

	public function testSnippetWithoutImageThrowsDescriptiveError()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Missing required option: image');

		snippet('imagex-picture', ['ratio' => '16/9'], return: true);
	}

	public function testFocusUsesStyleAttributeWithoutNonce()
	{
		$imagex = $this->imagex(['focusPoint' => true]);

		$this->assertSame(['object-fit: cover;', 'object-position: center;'], $imagex->getImgAttributes()['style']);
		$this->assertSame('', $imagex->getArtDirectionStyles());
	}

	public function testFocusMovesIntoStylesWithNonce()
	{
		$imagex = $this->imagex(['focusPoint' => true, 'nonce' => 'abc123']);
		$attributes = $imagex->getImgAttributes();

		$this->assertSame([], $attributes['style']);
		$this->assertSame('#' . $attributes['id'] . ' { object-fit: cover; object-position: center; }', $imagex->getArtDirectionStyles());
	}

	public function testNonceWithFocusAndArtDirectionKeepsBaseRuleFirst()
	{
		$css = $this->imagex([
			'focusPoint' => true,
			'nonce' => 'abc123',
			'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '1/1']],
		])->getArtDirectionStyles();

		$this->assertMatchesRegularExpression('/^#imagex-[0-9a-f]{8} \\{ object-fit: cover; object-position: center; \\} @media \\(width >= 800px\\)/', $css);
	}

	public function testNonceWithoutFocusOrArtDirectionGeneratesNoStyles()
	{
		$imagex = $this->imagex(['nonce' => 'abc123']);

		$this->assertSame('', $imagex->getArtDirectionStyles());
		$this->assertNull($imagex->getImgAttributes()['id']);
	}

	public function testPictureSnippetMovesFocusStylesIntoTheStackWithNonce()
	{
		$html = snippet('imagex-picture', [
			'image' => $this->image(),
			'focusPoint' => true,
			'nonce' => 'abc123',
		], return: true);

		$this->assertStringNotContainsString('style="', $html);
		$this->assertStringStartsWith('<style nonce="abc123">#imagex-', stack('imagex-styles', return: true));
	}

	public function testNonResizableImageRendersOnlyTheOriginalAsImg()
	{
		$imagex = $this->imagex(['image' => $this->image('icon.svg'), 'ratio' => 'intrinsic']);
		$img = $imagex->getImgAttributes();

		$this->assertSame([], $imagex->getPictureSources());
		$this->assertStringEndsWith('/icon.svg', $img['src']);
		$this->assertNull($img['srcset']);
		$this->assertSame(400, $img['width']);
		$this->assertSame(225, $img['height']);
	}

	public function testNonResizableImageSkipsCompareFormats()
	{
		$imagex = $this->imagex(['image' => $this->image('icon.svg'), 'compareFormats' => true]);

		$this->assertSame([], $imagex->getPictureSources());
		$this->assertSame([], $this->cacheFiles('compare-formats-'));
	}

	public function testNonResizableImageKeepsResizableArtDirectedSources()
	{
		$sources = $this->imagex([
			'image' => $this->image('icon.svg'),
			'artDirection' => [['media' => '(width >= 800px)', 'image' => $this->image('landscape.jpg')]],
		])->getPictureSources();

		$this->assertSame(['image/avif', 'image/webp'], array_column($sources, 'type'));
		$this->assertSame(['(width >= 800px)', '(width >= 800px)'], array_column($sources, 'media'));
	}

	public function testArtDirectionFallingBackToNonResizableMainImageThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("artDirection[0]: Kirby can't resize 'icon.svg'");

		$this->imagex([
			'image' => $this->image('icon.svg'),
			'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '1/1']],
		]);
	}

	public function testNonResizableImagePreloadLinkUsesHref()
	{
		$links = $this->imagex(['image' => $this->image('icon.svg'), 'loading' => 'eager', 'preload' => true])->getPreloadLinks();

		$this->assertCount(1, $links);
		$this->assertNull($links[0]['imagesrcset']);
		$this->assertNull($links[0]['type']);
		$this->assertStringEndsWith('/icon.svg', $links[0]['href']);
	}

	public function testPreloadLinkFallsBackToImgForNonResizableDefault()
	{
		$links = $this->imagex([
			'image' => $this->image('icon.svg'),
			'loading' => 'eager',
			'preload' => true,
			'artDirection' => [['media' => '(width >= 800px)', 'image' => $this->image('landscape.jpg')]],
		])->getPreloadLinks();

		$this->assertSame(['image/avif', null], array_column($links, 'type'));
		$this->assertSame(['(width >= 800px)', '(width < 800px)'], array_column($links, 'media'));
		$this->assertStringEndsWith('/icon.svg', $links[1]['href']);
	}

	public function testPictureSnippetRendersNonResizableImage()
	{
		$html = snippet('imagex-picture', ['image' => $this->image('icon.svg')], return: true);

		$this->assertStringNotContainsString('<source', $html);
		$this->assertStringNotContainsString('srcset', $html);
		$this->assertMatchesRegularExpression('/<img [^>]*height="225"[^>]*src="[^"]+\/icon\.svg"[^>]*width="400"/', $html);
	}

	public function testPictureSnippetForwardsFormatsOption()
	{
		$html = snippet('imagex-picture', ['image' => $this->image(), 'formats' => ['webp']], return: true);

		$this->assertStringContainsString('type="image/webp"', $html);
		$this->assertStringNotContainsString('image/avif', $html);
	}

	public function testOriginalInFormatsAddsTheImagesOwnFormat()
	{
		$sources = $this->imagex(['formats' => ['webp', 'original']])->getPictureSources();

		$this->assertSame(['image/webp', 'image/jpeg'], array_column($sources, 'type'));
	}

	public function testOriginalIsOnlyAddedOnce()
	{
		$sources = $this->imagex(['formats' => ['original', 'webp', 'original']])->getPictureSources();

		$this->assertSame(['image/jpeg', 'image/webp'], array_column($sources, 'type'));
	}

	public function testOriginalIsLeftOutWhenItMatchesAConfiguredFormat()
	{
		$this->webpUploadWithQualityPreset();

		$sources = $this->imagex(['image' => $this->image('image.webp'), 'formats' => ['avif', 'webp', 'original']])->getPictureSources();

		$this->assertSame(['image/avif', 'image/webp'], array_column($sources, 'type'));
		// The 'webp' source comes first, so its preset is kept, not the base preset of 'original'
		$this->assertStringContainsString('-q50', $sources[1]['srcset']);
	}

	public function testOriginalFirstWinsOverAMatchingConfiguredFormat()
	{
		$this->webpUploadWithQualityPreset();

		$sources = $this->imagex(['image' => $this->image('image.webp'), 'formats' => ['original', 'webp']])->getPictureSources();

		$this->assertSame(['image/webp'], array_column($sources, 'type'));
		$this->assertStringNotContainsString('-q50', $sources[0]['srcset']);
	}

	public function testOriginalOfAnArtDirectedImageIsLeftOutWhenItMatchesAConfiguredFormat()
	{
		$this->webpUploadWithQualityPreset();

		$sources = $this->imagex([
			'formats' => ['avif', 'webp', 'original'],
			'artDirection' => [['media' => '(width >= 800px)', 'image' => $this->image('image.webp')]],
		])->getPictureSources();

		// The art-directed WebP has no extra <source>, the JPEG main image keeps its own
		$this->assertSame(['image/avif', 'image/webp', 'image/avif', 'image/webp', 'image/jpeg'], array_column($sources, 'type'));
	}

	public function testCompareFormatsKeepsTheOriginalFormatWhenItMatchesASkippedFormat()
	{
		imagewebp(imagecreatetruecolor(1600, 1200), $this->root . '/content/test/image.webp');
		$sources = $this->pinnedImagex(['image.webp' => 'original'], ['image' => $this->image('image.webp'), 'formats' => ['avif', 'webp', 'original']])->getPictureSources();

		$this->assertSame(['image/webp'], array_column($sources, 'type'));
	}

	public function testPictureSnippetForwardsOverridableOptions()
	{
		$html = snippet('imagex-picture', ['image' => $this->image(), 'srcsetInImg' => false, 'relativeUrls' => true], return: true);

		$this->assertMatchesRegularExpression('/<img [^>]*src="\/media\//', $html);
		$this->assertDoesNotMatchRegularExpression('/<img [^>]*srcset=/', $html);
	}

	public function testSizesOptionAppliesToTheImgAndEverySource()
	{
		$imagex = $this->imagex([
			'sizes' => '(width >= 800px) 50vw, 100vw',
			'artDirection' => [['media' => '(width >= 800px)', 'ratio' => '1/1']],
		]);

		$this->assertSame('(width >= 800px) 50vw, 100vw', $imagex->getImgAttributes()['sizes']);
		$this->assertSame(array_fill(0, 4, '(width >= 800px) 50vw, 100vw'), array_column($imagex->getPictureSources(), 'sizes'));
	}

	public function testSizesAttributesOverrideTheSizesOption()
	{
		$imagex = $this->imagex([
			'sizes' => '100vw',
			'attributes' => ['img' => ['sizes' => '50vw'], 'sources' => ['lazy' => ['sizes' => '25vw']]],
			'artDirection' => [['media' => '(width >= 800px)', 'attributes' => ['sizes' => '10vw']]],
		]);

		$this->assertSame('50vw', $imagex->getImgAttributes()['sizes']);
		$this->assertSame(['10vw', '10vw', '25vw', '25vw'], array_column($imagex->getPictureSources(), 'sizes'));
	}

	public function testSizesOptionGoesIntoThePreloadLinks()
	{
		$links = $this->imagex(['preload' => true, 'sizes' => '100vw'])->getPreloadLinks();

		$this->assertSame('100vw', $links[0]['imagesizes']);
	}

	public function testWithoutSizesOptionLazyImagesGetAutoSizes()
	{
		$imagex = $this->imagex(['loading' => 'lazy']);

		$this->assertSame('auto, 100vw', $imagex->getImgAttributes()['sizes']);
		$this->assertSame(array_fill(0, 2, 'auto, 100vw'), array_column($imagex->getPictureSources(), 'sizes'));
	}

	public function testSourcesOnlyGetAutoSizesIfTheImgHasThem()
	{
		// 'auto' is only valid on a <source> if the <img> allows auto-sizes
		$imagex = $this->imagex(['loading' => 'lazy', 'attributes' => ['img' => ['sizes' => '50vw']]]);

		$this->assertSame('50vw', $imagex->getImgAttributes()['sizes']);
		$this->assertSame([], array_filter(array_column($imagex->getPictureSources(), 'sizes')));

		$imagex = $this->imagex(['loading' => 'lazy', 'attributes' => ['img' => ['sizes' => 'auto, 50vw']]]);

		$this->assertSame(array_fill(0, 2, 'auto, 100vw'), array_column($imagex->getPictureSources(), 'sizes'));
	}

	public function testWithoutSizesOptionEagerImagesGetNoSizes()
	{
		foreach ([['loading' => 'eager'], ['preload' => true]] as $options) {
			$imagex = $this->imagex($options);

			$this->assertNull($imagex->getImgAttributes()['sizes'] ?? null);
			$this->assertSame([], array_filter(array_column($imagex->getPictureSources(), 'sizes')));
			$this->assertSame([], array_filter(array_column($imagex->getPreloadLinks(), 'imagesizes')));
		}
	}

	public function testWithoutSizesOptionCustomLazyLoadingGetsNoAutoSizes()
	{
		$imagex = $this->imagex(['loading' => 'lazy', 'customLazyLoading' => true]);

		$this->assertNull($imagex->getImgAttributes()['sizes'] ?? null);
		$this->assertSame([], array_filter(array_column($imagex->getPictureSources(), 'sizes')));
	}

	/**
	 * Adds an image.webp upload and a 'default-webp' preset with quality 50, so its
	 * thumbs ('-q50') can be told apart from the base preset's.
	 */
	private function webpUploadWithQualityPreset(): void
	{
		imagewebp(imagecreatetruecolor(1600, 1200), $this->root . '/content/test/image.webp');
		$preset = fn (array $options = []) => [
			'400w' => ['width' => 400, ...$options],
			'800w' => ['width' => 800, ...$options],
		];
		$this->app(['thumbs' => ['srcsets' => [
			'default' => $preset(),
			'default-webp' => $preset(['format' => 'webp', 'quality' => 50]),
			'default-avif' => $preset(['format' => 'avif']),
		]]]);
	}
}
