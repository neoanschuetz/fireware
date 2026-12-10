<?php
// Liest ein hochgeladenes Bild und stellt es so hin, wie es aufgenommen wurde. Handyfotos stehen oft nur laut EXIF aufrecht.
// Beim Neuschreiben mit GD fällt diese Angabe weg, deshalb wird hier gedreht bzw. gespiegelt. Bei Fehlern kommt null zurück.
function fw_image_read(string $path): ?GdImage {
    $img = @imagecreatefromstring((string) file_get_contents($path));
    if (!$img) return null;
    $o = function_exists('exif_read_data') ? (int) (@exif_read_data($path)['Orientation'] ?? 1) : 1;
    if (in_array($o, [3, 4], true)) $img = imagerotate($img, 180, 0);
    elseif (in_array($o, [5, 6], true)) $img = imagerotate($img, -90, 0);
    elseif (in_array($o, [7, 8], true)) $img = imagerotate($img, 90, 0);
    if (in_array($o, [2, 4, 5, 7], true)) imageflip($img, IMG_FLIP_HORIZONTAL);
    return $img;
}
