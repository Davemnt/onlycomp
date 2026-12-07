<?php
/**
 * Subida y procesamiento de imágenes de productos.
 *
 * - Valida que el archivo sea realmente una imagen (JPG, PNG o WEBP).
 * - Si el servidor tiene GD: corrige la rotación de fotos de celular, redimensiona
 *   (1600 px la grande, 600 px la miniatura) y re-codifica. Re-codificar descarta
 *   cualquier contenido extra escondido en el archivo original.
 * - Los nombres de archivo son aleatorios; nunca se usa el nombre que mandó el usuario.
 */
declare(strict_types=1);

const MAX_IMAGES_PER_PRODUCT = 10;
const MAX_IMAGE_BYTES = 10 * 1024 * 1024; // 10 MB por imagen
const IMG_FULL = 1600;
const IMG_THUMB = 600;

/** Convierte $_FILES['x'] (con name="x[]") en una lista de archivos individuales. */
function uploaded_files(string $field): array
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) {
        return [];
    }
    $f = $_FILES[$field];
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = [
            'name'     => (string)$name,
            'tmp_name' => $f['tmp_name'][$i],
            'error'    => $f['error'][$i],
            'size'     => $f['size'][$i],
        ];
    }
    return $out;
}

/**
 * Guarda una imagen subida. Devuelve ['filename' => ..., 'thumb' => ...].
 * Lanza RuntimeException con un mensaje apto para mostrar al usuario.
 */
function store_uploaded_image(array $file): array
{
    $label = '"' . mb_substr($file['name'], 0, 60) . '"';

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $why = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'es demasiado pesada (máx. ' . ini_get('upload_max_filesize') . ' en este servidor)'
            : 'no se pudo subir (código ' . $file['error'] . ')';
        throw new RuntimeException("$label $why.");
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException("$label no es una subida válida.");
    }
    if ($file['size'] > MAX_IMAGE_BYTES) {
        throw new RuntimeException("$label pesa más de 10 MB.");
    }

    $info = @getimagesize($file['tmp_name']);
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($allowed[$info[2]])) {
        throw new RuntimeException("$label no es una imagen JPG, PNG o WEBP.");
    }
    if ($info[0] * $info[1] > 40_000_000) {
        throw new RuntimeException("$label tiene una resolución demasiado grande.");
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        throw new RuntimeException('No se pudo crear la carpeta de imágenes en el servidor.');
    }

    $base = date('Ymd') . '-' . bin2hex(random_bytes(8));

    if (gd_available($info[2])) {
        return process_with_gd($file['tmp_name'], $info[2], $base, $label);
    }

    // Sin GD: se guarda el original tal cual (ya validado como imagen).
    $name = $base . '.' . $allowed[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException("$label no se pudo guardar en el servidor.");
    }
    @chmod(UPLOAD_DIR . '/' . $name, 0644);
    return ['filename' => $name, 'thumb' => $name];
}

function gd_available(int $type): bool
{
    if (!extension_loaded('gd')) {
        return false;
    }
    $reader = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$type];
    return function_exists($reader) && (function_exists('imagewebp') || function_exists('imagejpeg'));
}

function process_with_gd(string $tmp, int $type, string $base, string $label): array
{
    @ini_set('memory_limit', '512M');

    $src = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
        IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
        IMAGETYPE_WEBP => @imagecreatefromwebp($tmp),
    };
    if (!$src) {
        throw new RuntimeException("$label está dañada o no se pudo leer.");
    }

    // Fotos de celular: aplicar la orientación EXIF para que no queden giradas.
    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp) ?: [];
        $rot = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($rot) {
            $rotated = imagerotate($src, $rot, 0);
            if ($rotated) {
                imagedestroy($src);
                $src = $rotated;
            }
        }
    }

    $useWebp = function_exists('imagewebp');
    $ext = $useWebp ? 'webp' : 'jpg';
    $full = $base . '.' . $ext;
    $thumb = $base . '-t.' . $ext;

    try {
        save_resized($src, UPLOAD_DIR . '/' . $full, IMG_FULL, $useWebp, 82);
        save_resized($src, UPLOAD_DIR . '/' . $thumb, IMG_THUMB, $useWebp, 78);
    } catch (Throwable $ex) {
        @unlink(UPLOAD_DIR . '/' . $full);
        @unlink(UPLOAD_DIR . '/' . $thumb);
        error_log('Imagen: ' . $ex->getMessage());
        throw new RuntimeException("$label no se pudo procesar.");
    } finally {
        imagedestroy($src);
    }
    return ['filename' => $full, 'thumb' => $thumb];
}

function save_resized(GdImage $src, string $dest, int $max, bool $webp, int $quality): void
{
    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, $max / max($w, $h));
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));

    $dst = imagecreatetruecolor($nw, $nh);
    if ($webp) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        // JPG no tiene transparencia: fondo blanco.
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $ok = $webp ? imagewebp($dst, $dest, $quality) : imagejpeg($dst, $dest, $quality);
    imagedestroy($dst);
    if (!$ok) {
        throw new RuntimeException("No se pudo escribir $dest");
    }
    @chmod($dest, 0644);
}

/** Procesa una imagen que ya está en el servidor (no subida por formulario), por ejemplo las del sitio. */
function store_local_image(string $path): array
{
    $label = '"' . basename($path) . '"';
    $info = @getimagesize($path);
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($allowed[$info[2]])) {
        throw new RuntimeException("$label no es una imagen JPG, PNG o WEBP.");
    }
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        throw new RuntimeException('No se pudo crear la carpeta de imágenes en el servidor.');
    }
    $base = date('Ymd') . '-' . bin2hex(random_bytes(8));
    if (gd_available($info[2])) {
        return process_with_gd($path, $info[2], $base, $label);
    }
    $name = $base . '.' . $allowed[$info[2]];
    if (!copy($path, UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException("$label no se pudo copiar.");
    }
    return ['filename' => $name, 'thumb' => $name];
}

/** Borra del disco los archivos de una fila de product_images. */
function delete_image_files(array $img): void
{
    foreach (array_unique([$img['filename'], $img['thumb']]) as $f) {
        $path = UPLOAD_DIR . '/' . basename((string)$f);
        if ($f && is_file($path)) {
            @unlink($path);
        }
    }
}
