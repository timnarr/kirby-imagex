<?php

declare(strict_types = 1);

namespace TimNarr;

use Kirby\Cms\App;
use Kirby\Content\Field;
use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use ReflectionProperty;
use TimNarr\Imagex\Options;

/**
 * Validation and resolution of the options (TimNarr\Imagex\Options), through the Imagex constructor.
 */
class OptionsTest extends ImagexTestCase
{
	/**
	 * The resolved options of an instance. Not public on Imagex: they're internal.
	 */
	private function options(Imagex $imagex): Options
	{
		return (new ReflectionProperty($imagex, 'options'))->getValue($imagex);
	}

	public function testArtDirectionSourceWithoutMediaThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("artDirection[0] is missing 'media'");

		$this->imagex(['artDirection' => [['ratio' => '1/1']]]);
	}

	public function testArtDirectionSourceWithUnknownKeyThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('artDirection[0] has unknown key(s): ratios');

		$this->imagex(['artDirection' => [['media' => '(width >= 800px)', 'ratios' => '1/1']]]);
	}

	public function testArtDirectionSourceWithInvalidImageThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("artDirection[0]: 'image' must be an instance of Kirby\\Cms\\File or null.");

		$this->imagex(['artDirection' => [['media' => '(width >= 800px)', 'image' => 'landscape.jpg']]]);
	}

	public function testArtDirectionSourceWithInvalidRatioThrowsOnConstruction()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("artDirection[0]: Invalid ratio format '16:9'");

		$this->imagex(['artDirection' => [['media' => '(width >= 800px)', 'ratio' => '16:9']]]);
	}

	public function testArtDirectionWithNonResizableImageThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("artDirection[1]: Kirby can't resize 'logo.svg'");

		$this->imagex(['artDirection' => [
			['media' => '(width >= 1200px)', 'ratio' => '1/1'],
			['media' => '(width >= 800px)', 'image' => $this->image('logo.svg')],
		]]);
	}

	public function testArtDirectionSourceWithNullImageFallsBackToMainImage()
	{
		$sources = $this->imagex(['artDirection' => [
			['media' => '(width >= 800px)', 'ratio' => '1/1', 'image' => null],
		]])->getPictureSources();

		$this->assertStringContainsString('image-400x400-crop', $sources[0]['srcset']);
	}

	public function testInvalidRatioThrowsOnConstruction()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Invalid ratio format '16:9'");

		$this->imagex(['ratio' => '16:9']);
	}

	public function testOnlyImageIsRequired()
	{
		$imagex = new Imagex(['image' => $this->image()]);
		$attributes = $imagex->getImgAttributes();

		// defaults: ratio 'intrinsic' (4/3 for the 1600x1200 fixture), srcset 'default', loading 'lazy'
		$this->assertSame(400, $attributes['width']);
		$this->assertSame(300, $attributes['height']);
		$this->assertSame('lazy', $attributes['loading']);
	}

	public function testNullOptionsFallBackToDefaults()
	{
		$imagex = new Imagex(['image' => $this->image(), 'ratio' => null, 'loading' => null, 'attributes' => null]);

		$this->assertSame(300, $imagex->getImgAttributes()['height']);
	}

	public function testUnknownOptionThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown option(s): ration. Allowed:');

		$this->imagex(['ration' => '1/1']);
	}

	public function testUnknownAttributesElementThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'attributes' has unknown key(s): image. Allowed: img, picture, sources");

		$this->imagex(['attributes' => ['image' => ['alt' => 'Alt']]]);
	}

	public function testNonArrayAttributesThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'attributes' must be an array with the keys: img, picture, sources");

		$this->imagex(['attributes' => 'my-class']);
	}

	public function testNonStringLoadingNamesType()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'loading' must be 'eager' or 'lazy'. Got: bool");

		$this->imagex(['loading' => true]);
	}

	public function testNonArrayAttributesElementThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'attributes.img' must be an array.");

		$this->imagex(['attributes' => ['img' => 'my-class']]);
	}

	public function testArtDirectionAcceptsFlatAttributes()
	{
		$sources = $this->imagex(['artDirection' => [
			['media' => '(width >= 800px)', 'attributes' => ['data-landscape' => 'true', 'class' => 'a b']],
		]])->getPictureSources();

		$this->assertSame('true', $sources[0]['data-landscape']);
		$this->assertSame(['a', 'b'], $sources[0]['class']);
	}

	public function testArtDirectionAcceptsClassStringInStructuredAttributes()
	{
		$sources = $this->imagex(['artDirection' => [
			['media' => '(width >= 800px)', 'attributes' => ['lazy' => ['class' => 'a b']]],
		]])->getPictureSources();

		$this->assertSame(['a', 'b'], $sources[0]['class']);
	}

	public function testInvalidAttributeTypeThrowsOnConstruction()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('attribute "class" in "shared" expected to be array, integer given.');

		$this->imagex(['attributes' => ['img' => ['class' => 42]]]);
	}

	public function testArtDirectionAttributeErrorsIncludeTheEntryIndex()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('artDirection[1]: Type mismatch detected: attribute "style" in "lazy" expected to be array, integer given.');

		$this->imagex(['artDirection' => [
			['media' => '(width >= 1200px)'],
			['media' => '(width >= 800px)', 'attributes' => ['lazy' => ['style' => 42]]],
		]]);
	}

	public function testArtDirectionRejectsMixedAttributes()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('artDirection[0]: Attributes mix flat keys');

		$this->imagex(['artDirection' => [
			['media' => '(width >= 800px)', 'attributes' => ['class' => 'a', 'lazy' => ['data-x' => 'y']]],
		]]);
	}

	public function testNonBooleanPluginOptionThrows()
	{
		$this->app(['timnarr.imagex.customLazyLoading' => 'yes']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'timnarr.imagex.customLazyLoading' must be a boolean. Got: string");

		$this->imagex();
	}

	public function testNonBooleanRelativeUrlsOptionThrowsOnConstruction()
	{
		// Regression test: under strict_types, a non-bool value (e.g. 1 or an env() string)
		// crashed with a TypeError in urlHandler() while rendering
		$this->app(['timnarr.imagex.relativeUrls' => 1]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'timnarr.imagex.relativeUrls' must be a boolean. Got: int");

		$this->imagex();
	}

	public function testInvalidCompareFormatsWeightsTypeThrows()
	{
		$this->app(['timnarr.imagex.compareFormatsWeights' => 5]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'timnarr.imagex.compareFormatsWeights' must be a preset name (mobile, desktop, balanced) or an array with 'small', 'medium' and 'large' weights. Got: int");

		$this->imagex();
	}

	public function testInvalidFormatsOptionThrows()
	{
		$this->app(['timnarr.imagex.formats' => 'avif']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'timnarr.imagex.formats' must be an array of format names");

		$this->imagex();
	}

	public function testNonArrayArtDirectionThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'artDirection' must be an array of sources.");

		$this->imagex(['artDirection' => '(width >= 800px)']);
	}

	public function testMissingSrcsetConfigThrowsOnConstruction()
	{
		$this->app(['thumbs' => []]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No srcset presets found');

		$this->imagex();
	}

	public function testMissingFormatPresetThrowsOnConstruction()
	{
		$this->app(['timnarr.imagex.formats' => ['avif', 'webp', 'png']]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Missing srcset preset(s) for active formats: 'default-png'");

		$this->imagex();
	}

	public function testCompareFormatsWithSingleFormatThrowsOnConstruction()
	{
		$this->app(['timnarr.imagex.formats' => ['webp']]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Not enough formats to determine the smallest');

		$this->imagex(['compareFormats' => true]);
	}

	public function testInvalidNonceThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'nonce' must be a non-empty string, true for Kirby's nonce (\$kirby->nonce()) or false. Got: ''");

		$this->imagex(['nonce' => '']);
	}

	public function testFormatsOptionOverridesGlobalFormats()
	{
		$sources = $this->imagex(['formats' => ['webp']])->getPictureSources();

		$this->assertSame(['image/webp'], array_column($sources, 'type'));
	}

	public function testEmptyFormatsOptionRendersOnlyTheImg()
	{
		$imagex = $this->imagex(['formats' => [], 'srcsetInImg' => true]);

		$this->assertSame([], $imagex->getPictureSources());
		$this->assertStringContainsString('800w', $imagex->getImgAttributes()['srcset']);
	}

	public function testImgHasNoSrcsetByDefault()
	{
		$img = $this->imagex()->getImgAttributes();

		$this->assertNull($img['srcset'] ?? null);
		$this->assertStringContainsString('image-400x225', $img['src']);
	}

	public function testNullFormatsOptionUsesGlobalFormats()
	{
		$this->assertSame(['image/avif', 'image/webp'], array_column($this->imagex(['formats' => null])->getPictureSources(), 'type'));
	}

	#[IgnoreDeprecations]
	public function testDeprecatedGlobalAddOriginalFormatAsSourceStillWorks()
	{
		$this->app(['debug' => true, 'timnarr.imagex.addOriginalFormatAsSource' => true]);

		$this->expectUserDeprecationMessage("[kirby-imagex] The option 'timnarr.imagex.addOriginalFormatAsSource' is deprecated. Add 'original' to 'formats' instead, e.g. ['avif', 'webp', 'original'].");

		// Also with the snippet option 'formats'
		$this->assertSame(['image/webp', 'image/jpeg'], array_column($this->imagex(['formats' => ['webp']])->getPictureSources(), 'type'));
	}

	public function testInvalidFormatsOptionNamesTheSnippetOption()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'formats' must be an array of format names");

		$this->imagex(['formats' => 'webp']);
	}

	public function testFormatsOptionWithoutPresetThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Missing srcset preset(s) for active formats: 'default-png'");

		$this->imagex(['formats' => ['png']]);
	}

	public function testCompareFormatsWithSingleSnippetFormatThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Not enough formats');

		$this->imagex(['formats' => ['webp'], 'compareFormats' => true]);
	}

	public function testCustomLazyLoadingOptionOverridesGlobalOption()
	{
		$this->assertArrayHasKey('data-src', array_filter($this->imagex(['customLazyLoading' => true])->getImgAttributes()));

		$this->app(['timnarr.imagex.customLazyLoading' => true]);
		$this->assertSame('lazy', $this->imagex(['customLazyLoading' => false])->getImgAttributes()['loading']);
	}

	public function testSrcsetInImgOptionOverridesGlobalOption()
	{
		$this->assertNull($this->imagex(['srcsetInImg' => false])->getImgAttributes()['srcset']);

		$this->app(['timnarr.imagex.srcsetInImg' => false]);
		$this->assertStringContainsString('800w', $this->imagex(['srcsetInImg' => true])->getImgAttributes()['srcset']);
	}

	public function testRelativeUrlsOptionOverridesGlobalOption()
	{
		$this->assertStringStartsWith('/media/', $this->imagex(['relativeUrls' => true])->getImgAttributes()['src']);
	}

	#[IgnoreDeprecations]
	public function testDeprecatedAddOriginalFormatAsSourceOptionStillWorks()
	{
		$this->app(['debug' => true]);

		$this->expectUserDeprecationMessage("[kirby-imagex] The option 'addOriginalFormatAsSource' is deprecated. Add 'original' to 'formats' instead, e.g. ['avif', 'webp', 'original'].");

		$sources = $this->imagex(['addOriginalFormatAsSource' => true])->getPictureSources();

		$this->assertSame(['image/avif', 'image/webp', 'image/jpeg'], array_column($sources, 'type'));
	}

	public function testAddOriginalFormatAsSourceIsOffWithoutDeprecationByDefault()
	{
		$this->app(['debug' => true]);

		$this->assertSame(['image/avif', 'image/webp'], array_column($this->imagex()->getPictureSources(), 'type'));
	}

	public function testInvalidCompareFormatsWeightsOptionNamesTheSnippetOption()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'compareFormatsWeights' must be a preset name");

		$this->imagex(['compareFormatsWeights' => 5]);
	}

	public function testCompareFormatsAcceptsAWeightsPreset()
	{
		$this->assertSame(['image/webp'], array_column($this->pinnedImagex(['image.jpg' => 'webp'], ['compareFormats' => 'desktop'])->getPictureSources(), 'type'));
	}

	public function testCompareFormatsResolvesTheWeights()
	{
		$weights = ['small' => 0.6, 'medium' => 0.3, 'large' => 0.1];
		$options = $this->options($this->imagex(['compareFormats' => $weights]));

		$this->assertTrue($options->compareFormats);
		$this->assertSame($weights, $options->compareFormatsWeights);
		$this->assertSame(['small' => 0.2, 'medium' => 0.3, 'large' => 0.5], $this->options($this->imagex(['compareFormats' => 'desktop']))->compareFormatsWeights);
	}

	public function testCompareFormatsTrueUsesTheGlobalWeights()
	{
		$this->app(['timnarr.imagex.compareFormatsWeights' => 'balanced']);

		$this->assertSame(['small' => 0.34, 'medium' => 0.33, 'large' => 0.33], $this->options($this->imagex(['compareFormats' => true]))->compareFormatsWeights);
	}

	public function testUnknownCompareFormatsPresetNamesTheOption()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'compareFormats' has an unknown weights preset 'mobil'");

		$this->imagex(['compareFormats' => 'mobil']);
	}

	public function testInvalidCompareFormatsTypeThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'compareFormats' must be a boolean, a weights preset name (mobile, desktop, balanced) or a weights array. Got: int");

		$this->imagex(['compareFormats' => 1]);
	}

	#[IgnoreDeprecations]
	public function testDeprecatedCompareFormatsWeightsOptionStillWorks()
	{
		$this->app(['debug' => true]);

		$this->expectUserDeprecationMessage("[kirby-imagex] The option 'compareFormatsWeights' is deprecated. Pass the weights to 'compareFormats' instead, e.g. 'compareFormats' => 'desktop'. The global option 'timnarr.imagex.compareFormatsWeights' stays.");

		$options = $this->options($this->imagex(['compareFormats' => true, 'compareFormatsWeights' => 'desktop']));

		$this->assertSame(['small' => 0.2, 'medium' => 0.3, 'large' => 0.5], $options->compareFormatsWeights);
	}

	public function testNonBooleanSnippetOptionNamesTheSnippetOption()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'srcsetInImg' must be a boolean. Got: string");

		$this->imagex(['srcsetInImg' => 'no']);
	}

	#[IgnoreDeprecations]
	public function testDeprecatedNoSrcsetInImgOptionStillWorks()
	{
		$this->app(['debug' => true, 'timnarr.imagex.noSrcsetInImg' => true]);

		$this->expectUserDeprecationMessage("[kirby-imagex] The option 'timnarr.imagex.noSrcsetInImg' is deprecated. Use 'timnarr.imagex.srcsetInImg' with the opposite value instead.");

		$this->assertNull($this->imagex()->getImgAttributes()['srcset']);
	}

	#[IgnoreDeprecations]
	public function testDeprecatedCustomLazyloadingOptionStillWorks()
	{
		$this->app(['debug' => true, 'timnarr.imagex.customLazyloading' => true]);

		$this->expectUserDeprecationMessage("[kirby-imagex] The option 'timnarr.imagex.customLazyloading' is deprecated. Use 'timnarr.imagex.customLazyLoading' instead.");

		$this->assertStringContainsString('image-400x225', $this->imagex()->getImgAttributes()['data-src']);
	}

	public function testNonBooleanDeprecatedOptionNamesTheDeprecatedOption()
	{
		$this->app(['timnarr.imagex.noSrcsetInImg' => 'yes']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'timnarr.imagex.noSrcsetInImg' must be a boolean. Got: string");

		$this->imagex();
	}

	#[IgnoreDeprecations]
	public function testDeprecatedOriginalformatStillWorks()
	{
		$this->app(['debug' => true]);

		$this->expectUserDeprecationMessage("[kirby-imagex] The format 'originalformat' is deprecated. Use 'original' instead.");

		$sources = $this->imagex(['formats' => ['webp', 'originalformat']])->getPictureSources();

		$this->assertSame(['image/webp', 'image/jpeg'], array_column($sources, 'type'));
	}

	public function testSizesOptionAcceptsAField()
	{
		$this->assertSame('100vw', $this->imagex(['sizes' => new Field(null, 'sizes', '100vw')])->getImgAttributes()['sizes']);
	}

	public function testInvalidSizesOptionThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'sizes' must be a non-empty string (e.g. '(width >= 800px) 50vw, 100vw') or null. Got: array");

		$this->imagex(['sizes' => ['100vw']]);
	}

	public function testNonceTrueUsesKirbysNonce()
	{
		$this->assertSame(App::instance()->nonce(), $this->imagex(['nonce' => true])->getNonce());
	}

	public function testGlobalNonceOption()
	{
		$this->app(['timnarr.imagex.nonce' => true]);
		$this->assertSame(App::instance()->nonce(), $this->imagex()->getNonce());
		$this->assertSame('abc123', $this->imagex(['nonce' => 'abc123'])->getNonce());
		$this->assertNull($this->imagex(['nonce' => false])->getNonce());
	}

	public function testNonceIsOffByDefault()
	{
		$this->assertNull($this->imagex()->getNonce());
	}

	public function testInvalidGlobalNonceNamesTheGlobalOption()
	{
		$this->app(['timnarr.imagex.nonce' => 1]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'timnarr.imagex.nonce' must be a non-empty string");

		$this->imagex();
	}

	public function testPresetOptionPicksTheSrcsetPreset()
	{
		$this->app(['thumbs' => ['srcsets' => ['small' => [200], 'default' => [400]]]]);

		$this->assertSame(200, $this->imagex(['preset' => 'small', 'formats' => []])->getImgAttributes()['width']);
	}

	#[IgnoreDeprecations]
	public function testDeprecatedSrcsetOptionStillWorks()
	{
		$this->app(['debug' => true, 'thumbs' => ['srcsets' => ['small' => [200], 'default' => [400]]]]);

		$this->expectUserDeprecationMessage("[kirby-imagex] The option 'srcset' is deprecated. Use 'preset' instead.");

		$this->assertSame(200, $this->imagex(['preset' => null, 'srcset' => 'small', 'formats' => []])->getImgAttributes()['width']);
	}

	public function testDeprecatedSrcsetOptionWorksInSnippets()
	{
		$this->app(['thumbs' => ['srcsets' => ['small' => [200], 'default' => [400]]]]);

		$html = snippet('imagex-picture', ['image' => $this->image(), 'srcset' => 'small', 'formats' => []], return: true);

		$this->assertMatchesRegularExpression('/<img [^>]*width="200"/', $html);
	}

	public function testNewNameOfARenamedOptionWins()
	{
		$this->app(['debug' => true, 'thumbs' => ['srcsets' => ['small' => [200], 'default' => [400]]]]);

		// No deprecation warning either: the old name is ignored
		$this->assertSame(400, $this->imagex(['preset' => 'default', 'srcset' => 'small', 'formats' => []])->getImgAttributes()['width']);
	}

	public function testControllerVariableWithAnOldOptionNameDoesNotBreakSnippets()
	{
		// Kirby passes controller data to every snippet
		App::instance()->data = ['focus' => 'not a boolean', 'srcset' => 'missing-preset'];

		$html = snippet('imagex-picture', ['image' => $this->image(), 'preset' => 'default', 'focusPoint' => false], return: true);

		$this->assertStringContainsString('<picture', $html);
	}

	#[IgnoreDeprecations]
	public function testDeprecatedFocusOptionStillWorks()
	{
		$this->app(['debug' => true]);

		$this->expectUserDeprecationMessage("[kirby-imagex] The option 'focus' is deprecated. Use 'focusPoint' instead.");

		$this->assertContains('object-fit: cover;', $this->imagex(['focus' => true])->getImgAttributes()['style']);
	}

	#[IgnoreDeprecations]
	public function testErrorsNameTheDeprecatedOptionAsPassed()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'focus' (now 'focusPoint') must be a boolean. Got: string");

		$this->imagex(['focus' => 'yes']);
	}

	public function testErrorsNameTheNewOption()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'preset' must be the name of a 'thumbs.srcsets' preset. Got: int");

		$this->imagex(['preset' => 5]);
	}
}
