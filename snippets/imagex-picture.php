<?php

declare(strict_types = 1);

use TimNarr\Imagex;

// The instance echoed via $file->imagex(), or one built from the snippet's options (Imagex applies the defaults)
$imagex = Imagex::fromSnippetData(get_defined_vars());

$pictureAttributes = $imagex->getPictureAttributes();
$pictureSources = $imagex->getPictureSources();
$imgAttributes = $imagex->getImgAttributes();
$artDirectionStyles = $imagex->getArtDirectionStyles();
$preloadLinks = $imagex->getPreloadLinks();
$styleElement = $artDirectionStyles !== ''
	? '<style' . attr(['nonce' => $imagex->getNonce()], ' ') . '>' . $artDirectionStyles . '</style>'
	: null;

// Head elements go into template stacks, which Kirby renders in the <head>. There's no
// fallback if a stack isn't output: Kirby opens a stack context for every snippet, so a
// missing stack can't be detected here. One <style> element per image instead of a shared
// one, since a shared one would stay empty in the <head> when no image has styles.
foreach ($preloadLinks as $link) {
	push(Imagex::PRELOAD_STACK, '<link ' . attr($link) . '>', unique: true);
}

// Unless rendered inline, the <style> element goes into the stack as well
if ($styleElement !== null && !$imagex->rendersStylesInline()) {
	push(Imagex::STYLE_STACK, $styleElement);
	$styleElement = null;
}
?>

<?php if ($styleElement !== null): ?>
	<?= $styleElement ?>
<?php endif; ?>

<picture <?= attr($pictureAttributes) ?>>
	<?php foreach ($pictureSources as $source): ?>
		<source <?= attr($source) ?> />
	<?php endforeach; ?>

	<img <?= attr($imgAttributes) ?>>
</picture>
