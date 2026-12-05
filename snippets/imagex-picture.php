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

// Head elements go into template stacks, which Kirby renders in the <head>
foreach ($preloadLinks as $link) {
	push(Imagex::PRELOAD_STACK, '<link ' . attr($link) . '>', unique: true);
}

if ($artDirectionStyles !== '') {
	push(Imagex::STYLE_STACK, '<style' . attr(['nonce' => $imagex->getNonce()], ' ') . '>' . $artDirectionStyles . '</style>');
}
?>

<picture <?= attr($pictureAttributes) ?>>
	<?php foreach ($pictureSources as $source): ?>
		<source <?= attr($source) ?> />
	<?php endforeach; ?>

	<img <?= attr($imgAttributes) ?>>
</picture>
