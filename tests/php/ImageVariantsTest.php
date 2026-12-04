<?php
use IqpBox\Services\ImageVariants;
$root = dirname(__DIR__, 2);
$mk = function (int $w, int $h) use ($root): string {
    @mkdir($root . '/uploads/t-variants', 0775, true);
    $f = $root . '/uploads/t-variants/pic-' . $w . '.jpg';
    $im = imagecreatetruecolor($w, $h);
    for ($i = 0; $i < 400; $i++) imagefilledellipse($im, random_int(0, $w), random_int(0, $h), 60, 60, imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
    imagejpeg($im, $f, 92); imagedestroy($im);
    return $f;
};
$clean = function () use ($root) { foreach (glob($root . '/uploads/t-variants/*') ?: [] as $f) @unlink($f); @rmdir($root . '/uploads/t-variants'); };
return [
    'makes 400 and 800 WebP for a 1000 px photo and does not upscale to 1200' => function () use ($mk, $clean) {
        $f = $mk(1000, 750);
        $made = ImageVariants::make($f);
        $base = substr($f, 0, -4);
        t_equal(array_keys($made), [400, 800], 'widths made');
        t_assert(is_file($base . '-400.webp') && is_file($base . '-800.webp') && !is_file($base . '-1200.webp'), 'files');
        [$w, $h] = getimagesize($base . '-400.webp');
        t_equal([$w, $h], [400, 300], 'keeps aspect ratio');
        t_assert(filesize($base . '-800.webp') < filesize($f), 'webp smaller than source');
        $clean();
    },
    'a photo smaller than 400 px still gets one WebP at its own width' => function () use ($mk, $clean) {
        $f = $mk(300, 200);
        t_equal(array_keys(ImageVariants::make($f)), [300], 'own width');
        $clean();
    },
    'srcset lists the files that exist with their real widths' => function () use ($mk, $clean) {
        $f = $mk(1300, 975);
        ImageVariants::make($f);
        t_equal(productImageSrcset('uploads/t-variants/pic-1300.jpg'),
            '/uploads/t-variants/pic-1300-400.webp 400w, /uploads/t-variants/pic-1300-800.webp 800w, /uploads/t-variants/pic-1300-1200.webp 1200w', 'srcset');
        t_equal(productImageSrcset('uploads/none.jpg'), null, 'no files, no srcset');
        $clean();
    },
    'not an image: nothing made, no error' => function () use ($root) {
        $f = $root . '/uploads/t-not-image.jpg'; file_put_contents($f, 'hello');
        t_equal(ImageVariants::make($f), [], 'nothing');
        @unlink($f);
    },
];
