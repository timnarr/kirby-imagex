<?php

declare(strict_types = 1);

namespace TimNarr;

use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Filesystem\Dir;

class ImagexPreloadTest extends ImagexTestCase
{
	/** One art-directed source that changes the ratio, so the image gets a <style> element. */
	private const ART_DIRECTION = [['media' => '(width >= 800px)', 'ratio' => '1/1']];

	/**
	 * Writes a snippet with the given code and renders it with `$data`.
	 */
	private function renderSnippet(string $code, array $data): string
	{
		Dir::make($this->root . '/site/snippets');
		file_put_contents($this->root . '/site/snippets/test-page.php', $code);

		return snippet('test-page', $data, return: true);
	}

	/**
	 * Renders a page with the head stacks, like a real template would.
	 * Every entry of `$images` renders one imagex-picture snippet.
	 */
	private function renderWithHeadStacks(array ...$images): string
	{
		return $this->renderSnippet(
			'<head><?php stack(\'imagex-preloads\') ?><?php stack(\'imagex-styles\') ?></head><body><?php foreach ($images as $data) snippet(\'imagex-picture\', $data) ?></body>',
			['images' => array_map(fn ($data) => ['image' => $this->image(), ...$data], $images)],
		);
	}

	public function testPreloadLinksAreEmptyWithoutPreload()
	{
		$this->assertSame([], $this->imagex(['loading' => 'eager'])->getPreloadLinks());
	}

	public function testPreloadLinksReuseTheBuiltSourcesAndImg()
	{
		$thumbs = 0;
		$version = App::instance()->component('file::version');
		$this->app(components: ['file::version' => function (...$args) use ($version, &$thumbs) {
			$thumbs++;

			return $version(...$args);
		}]);

		$imagex = $this->imagex(['loading' => 'eager', 'preload' => true]);
		$imagex->getPictureSources();
		$imagex->getImgAttributes();
		$calls = $thumbs;
		$imagex->getPreloadLinks();

		// Every thumb() call costs Kirby filename building and file_exists() checks
		$this->assertGreaterThan(0, $calls);
		$this->assertSame($calls, $thumbs);
	}

	public function testPreloadLinkUsesOnlyTheFirstFormat()
	{
		$links = $this->imagex([
			'loading' => 'eager',
			'preload' => true,
			'attributes' => ['sources' => ['sizes' => '50vw']],
		])->getPreloadLinks();

		$this->assertCount(1, $links);
		$this->assertSame('preload', $links[0]['rel']);
		$this->assertSame('image', $links[0]['as']);
		$this->assertSame('image/avif', $links[0]['type']);
		$this->assertSame('50vw', $links[0]['imagesizes']);
		$this->assertSame('high', $links[0]['fetchpriority']);
		$this->assertNull($links[0]['href']);
		$this->assertNull($links[0]['media']);
		$this->assertStringContainsString('400w', $links[0]['imagesrcset']);
		$this->assertStringContainsString('.avif', $links[0]['imagesrcset']);
	}

	public function testPreloadLinksMakeArtDirectionMediaExclusive()
	{
		$links = $this->imagex([
			'loading' => 'eager',
			'preload' => true,
			'artDirection' => [
				['media' => '(width >= 1200px)', 'ratio' => '21/9'],
				['media' => '(width >= 600px)', 'ratio' => '4/3'],
			],
		])->getPreloadLinks();

		$this->assertSame([
			'(width >= 1200px)',
			'(width >= 600px) and (width < 1200px)',
			'(width < 1200px) and (width < 600px)',
		], array_column($links, 'media'));
		$this->assertSame(['image/avif', 'image/avif', 'image/avif'], array_column($links, 'type'));
	}

	public function testPreloadLinkFollowsCompareFormats()
	{
		$links = $this->pinnedImagex(['image.jpg' => 'webp'], ['loading' => 'eager', 'preload' => true])->getPreloadLinks();

		$this->assertSame(['image/webp'], array_column($links, 'type'));
	}

	public function testPreloadLinksUseTheFormatPictureUsesPerSource()
	{
		// Regression: the art-directed WebP was preloaded although AVIF browsers
		// used the default AVIF source at that width
		$links = $this->pinnedImagex(['image.jpg' => 'avif', 'landscape.jpg' => 'webp'], [
			'loading' => 'eager',
			'preload' => true,
			'artDirection' => [['media' => '(width >= 800px)', 'image' => $this->image('landscape.jpg')]],
		])->getPreloadLinks();

		$this->assertSame(['image/webp', 'image/avif'], array_column($links, 'type'));
		$this->assertSame(['(width >= 800px)', '(width < 800px)'], array_column($links, 'media'));
		$this->assertStringContainsString('landscape', $links[0]['imagesrcset']);
	}

	public function testPreloadLinksSkipUnreachableSourcesWithTheSameMedia()
	{
		$links = $this->imagex([
			'loading' => 'eager',
			'preload' => true,
			'artDirection' => [
				['media' => '(width >= 800px)', 'ratio' => '21/9'],
				['media' => '(width >= 800px)', 'ratio' => '1/1'],
			],
		])->getPreloadLinks();

		$this->assertSame(['(width >= 800px)', '(width < 800px)'], array_column($links, 'media'));
		$this->assertStringContainsString('400x171', $links[0]['imagesrcset']);
	}

	public function testPreloadLinkFallsBackToImgWithoutFormats()
	{
		// Nested: Kirby merges a flat 'timnarr.imagex.formats' => [] with the plugin default
		$this->app(['timnarr.imagex' => ['formats' => [], 'srcsetInImg' => true]]);
		$links = $this->imagex([
			'loading' => 'eager',
			'preload' => true,
			'attributes' => ['img' => ['sizes' => '100vw']],
		])->getPreloadLinks();

		$this->assertCount(1, $links);
		$this->assertNull($links[0]['type']);
		$this->assertNull($links[0]['href']);
		$this->assertSame('100vw', $links[0]['imagesizes']);
		$this->assertStringContainsString('800w', $links[0]['imagesrcset']);
	}

	public function testPreloadLinkUsesHrefWithoutImgSrcset()
	{
		$this->app(['timnarr.imagex' => ['formats' => [], 'srcsetInImg' => false]]);
		$links = $this->imagex(['loading' => 'eager', 'preload' => true])->getPreloadLinks();

		$this->assertNull($links[0]['imagesrcset']);
		$this->assertStringContainsString('.jpg', $links[0]['href']);
	}

	public function testPreloadMakesTheImageEager()
	{
		$img = $this->imagex(['preload' => true])->getImgAttributes();

		$this->assertSame('high', $img['fetchpriority']);
		$this->assertArrayNotHasKey('loading', array_filter($img));
	}

	public function testPreloadWithExplicitLazyLoadingThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'preload' can't be combined with 'loading' => 'lazy'");

		$this->imagex(['preload' => true, 'loading' => 'lazy']);
	}

	public function testNonBooleanPreloadThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'preload' must be a boolean. Got: string");

		$this->imagex(['loading' => 'eager', 'preload' => 'yes']);
	}

	public function testPreloadWithMediaTypeThrowsOnConstruction()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Media 'screen and (width >= 800px)' can't be used for preload links");

		$this->imagex([
			'loading' => 'eager',
			'preload' => true,
			'artDirection' => [['media' => 'screen and (width >= 800px)', 'ratio' => '1/1']],
		]);
	}

	public function testPictureSnippetPushesPreloadLinksAndStylesToTheirStacks()
	{
		$html = $this->renderWithHeadStacks([
			'ratio' => '16/9',
			'loading' => 'eager',
			'preload' => true,
			'artDirection' => self::ART_DIRECTION,
		]);

		[$head, $body] = explode('</head>', $html);

		$this->assertSame(2, substr_count($head, '<link '));
		$this->assertStringContainsString('<head><link as="image" fetchpriority="high" imagesrcset="', $head);
		$this->assertMatchesRegularExpression('/><style>@media \\(width >= 800px\\)[^<]*<\\/style><\\/head>$/', $head . '</head>');
		$this->assertStringNotContainsString('<style', $body);
		$this->assertStringNotContainsString('kirby-stack', $html);
	}

	public function testEveryImageGetsItsOwnStyleElement()
	{
		$html = $this->renderWithHeadStacks(
			['ratio' => '16/9', 'artDirection' => self::ART_DIRECTION],
			['ratio' => '4/3', 'artDirection' => self::ART_DIRECTION],
		);

		[$head, $body] = explode('</head>', $html);

		$this->assertSame(2, substr_count($head, '<style>@media (width >= 800px)'));
		$this->assertStringNotContainsString('<style', $body);
	}

	public function testStyleElementsUseTheNonceOfTheirImage()
	{
		$html = $this->renderWithHeadStacks(
			['focusPoint' => true, 'nonce' => 'abc123'],
			['focusPoint' => true, 'nonce' => 'def456'],
		);

		$this->assertMatchesRegularExpression('/<style nonce="abc123">#imagex-[0-9a-f]{8} \\{ object-fit: cover; object-position: center; \\}<\\/style>/', $html);
		$this->assertStringContainsString('<style nonce="def456">', $html);
	}

	public function testNoStylesLeaveTheStackEmpty()
	{
		$html = $this->renderWithHeadStacks(['ratio' => '16/9']);

		$this->assertStringContainsString('<head></head>', $html);
	}

	public function testInlineStylesRenderTheStyleElementNextToThePicture()
	{
		$html = $this->renderWithHeadStacks([
			'ratio' => '16/9',
			'focusPoint' => true,
			'nonce' => 'abc123',
			'inlineStyles' => true,
			'artDirection' => self::ART_DIRECTION,
		]);

		[$head, $body] = explode('</head>', $html);

		$this->assertSame('<head>', $head);
		$this->assertMatchesRegularExpression('/<style nonce="abc123">#imagex-[0-9a-f]{8} \\{[^<]*@media \\(width >= 800px\\)[^<]*<\\/style>\\s*<picture/', $body);
	}

	public function testInlineStylesWorkWithoutAHead()
	{
		// A fragment, e.g. returned by a route for "load more": no stack is ever output
		$html = snippet('imagex-picture', [
			'image' => $this->image(),
			'ratio' => '16/9',
			'inlineStyles' => true,
			'artDirection' => self::ART_DIRECTION,
		], return: true);

		$this->assertStringContainsString('<style>@media (width >= 800px)', $html);
		$this->assertSame('', stack('imagex-styles', return: true));
	}

	public function testStylesStackCanBeOutputInsideAFragment()
	{
		$html = $this->renderSnippet(
			'<?php snippet(\'imagex-picture\', $data) ?><?php stack(\'imagex-styles\') ?>',
			['data' => ['image' => $this->image(), 'ratio' => '16/9', 'artDirection' => self::ART_DIRECTION]],
		);

		$this->assertMatchesRegularExpression('/<\\/picture>\\s*<style>@media \\(width >= 800px\\)/', $html);
	}

	public function testInvalidInlineStylesThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Option 'inlineStyles' must be a boolean. Got: string");

		$this->imagex(['inlineStyles' => 'yes']);
	}

	public function testPictureSnippetDeduplicatesPreloadLinks()
	{
		$data = ['loading' => 'eager', 'preload' => true];
		$html = $this->renderWithHeadStacks($data, $data);

		$this->assertSame(1, substr_count($html, '<link '));
	}

	public function testJsonSnippetIncludesPreloadLinks()
	{
		$json = snippet('imagex-picture-json', ['image' => $this->image(), 'loading' => 'eager', 'preload' => true], return: true);
		$data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

		$this->assertSame('preload', $data['preloadLinks'][0]['rel']);
		$this->assertArrayNotHasKey('href', $data['preloadLinks'][0]);
	}

	public function testJsonSnippetOutputsEmptyPreloadLinks()
	{
		$json = snippet('imagex-picture-json', ['image' => $this->image()], return: true);

		$this->assertSame([], json_decode($json, true, flags: JSON_THROW_ON_ERROR)['preloadLinks']);
	}
}
