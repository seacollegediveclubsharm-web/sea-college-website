<?php
/**
 * Sea College Dive Club — Admin CMS API Module: Media, WebP Optimizer & Galleries (`media.*`).
 *
 * Handles:
 * - Secure JPG/PNG/WebP uploads to `assets/images/uploads/` with strict double-extension,
 *   `finfo` real MIME, `getimagesize()` dimension/type, path-traversal, and null-byte guards.
 * - EXIF `Orientation` auto-rotation (orientations 2..8, including `Orientation=6` 90° CW portrait)
 *   and clean PHP GD WebP re-encoding (`.webp` + `-480w.webp` responsive sibling for `sc_picture()`),
 *   stripping any embedded EXIF/COM PHP polyglot bytes and preserving RGBA PNG/WebP alpha.
 * - Fleet & Dive Center album collections (`oceano`, `nizar`, `omar4`, `speedboats`, `dive-center`),
 *   underwater/general `media` (preserving safe `media[9]` indexing for `about.php`), and 8-language
 *   instructor `team` showcase (`gallery_team` namespace).
 * - Per-item photo & video (`{src, poster, dur}`) galleries (`item_galleries` namespace) and
 *   hero image assignment to catalog items or guides.
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Resize/re-encode a GD image resource to WebP with full alpha-channel preservation.
 */
function sc_media_write_webp(\GdImage $src, string $destPath, int $targetW, int $targetH, int $quality = 84): bool
{
    $srcW = imagesx($src);
    $srcH = imagesy($src);
    if ($srcW <= 0 || $srcH <= 0 || $targetW <= 0 || $targetH <= 0) {
        return false;
    }

    $canvas = imagecreatetruecolor($targetW, $targetH);
    if (!$canvas instanceof \GdImage) {
        return false;
    }

    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
    if ($transparent !== false) {
        imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $transparent);
    }

    if ($srcW === $targetW && $srcH === $targetH) {
        $copied = imagecopy($canvas, $src, 0, 0, 0, 0, $srcW, $srcH);
    } else {
        $copied = imagecopyresampled($canvas, $src, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);
    }
    if (!$copied) {
        imagedestroy($canvas);
        return false;
    }

    $tmpPath = $destPath . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
    $ok = @imagewebp($canvas, $tmpPath, $quality);
    imagedestroy($canvas);

    if (!$ok || !is_file($tmpPath) || (int) @filesize($tmpPath) <= 0) {
        @unlink($tmpPath);
        return false;
    }
    @chmod($tmpPath, 0644);
    if (!@rename($tmpPath, $destPath)) {
        @unlink($tmpPath);
        return false;
    }
    return true;
}

/**
 * Apply EXIF Orientation (2..8) to a GD image loaded from JPEG.
 */
function sc_media_apply_exif_orientation(\GdImage $img, string $jpegFilePath): \GdImage
{
    if (!function_exists('exif_read_data')) {
        return $img;
    }
    $exif = @exif_read_data($jpegFilePath);
    if (!is_array($exif)) {
        return $img;
    }
    $ort = isset($exif['Orientation']) && is_numeric($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
    if ($ort <= 1 || $ort > 8) {
        return $img;
    }

    // Orientations 2, 4, 5, 7 include a mirror flip before rotation
    if (in_array($ort, [2, 5, 7], true) && function_exists('imageflip')) {
        @imageflip($img, IMG_FLIP_HORIZONTAL);
    } elseif ($ort === 4 && function_exists('imageflip')) {
        @imageflip($img, IMG_FLIP_VERTICAL);
    }

    // GD imagerotate() rotates counter-clockwise: -90 (or 270) = 90° clockwise
    $angle = match ($ort) {
        3 => 180,
        6, 5 => -90,
        8, 7 => 90,
        default => 0,
    };

    if ($angle !== 0) {
        $rotated = @imagerotate($img, $angle, 0);
        if ($rotated instanceof \GdImage) {
            imagedestroy($img);
            imagealphablending($rotated, false);
            imagesavealpha($rotated, true);
            return $rotated;
        }
    }
    return $img;
}

/**
 * Strict security validation & filename sanitizer for uploaded image files.
 * Rejects `.php`, `.jpg.php` double extensions, null bytes, path traversal, and dangerous stems.
 */
function sc_media_validate_and_sanitize_stem(string $rawFilename): string
{
    if ($rawFilename === '' || str_contains($rawFilename, "\0")) {
        sc_admin_error('Invalid filename.', 400);
    }

    // Extract basename after normalizing directory separators so `../../../config/foo.png` cannot traverse
    $normSlashes = str_replace('\\', '/', $rawFilename);
    $base = trim(basename($normSlashes));
    if ($base === '' || $base === '.' || $base === '..' || $base[0] === '.') {
        sc_admin_error('Invalid upload filename.', 400);
    }

    $parts = explode('.', $base);
    if (count($parts) < 2) {
        sc_admin_error('Uploaded image must have a valid .jpg, .jpeg, .png, or .webp extension.', 400);
    }

    $finalExt = strtolower((string) array_pop($parts));
    if (!in_array($finalExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        sc_admin_error("Unsupported file extension '.{$finalExt}'. Only JPG, PNG, and WebP images are permitted.", 400);
    }

    // Block double-extension attacks (e.g. `shell.php.jpg`, `exploit.phtml.png`, `payload.phar.webp`)
    $forbiddenTokens = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'pgif',
        'shtml', 'htaccess', 'htpasswd', 'ini', 'cgi', 'pl', 'py', 'sh', 'bash', 'asp', 'aspx',
        'jsp', 'jspx', 'exe', 'dll', 'bat', 'cmd', 'com', 'scr', 'msi', 'vbs', 'js', 'mjs',
        'svg', 'svgz', 'html', 'htm', 'xhtml', 'xml', 'swf',
    ];
    foreach ($parts as $seg) {
        $lowSeg = strtolower(trim($seg));
        if ($lowSeg !== '' && in_array($lowSeg, $forbiddenTokens, true)) {
            sc_admin_error('Double-extension or executable filenames are strictly forbidden.', 400);
        }
    }

    $rawStem = implode('-', $parts);
    // Keep only ASCII lowercase letters, digits, underscores, and hyphens (preserving `e2e_upload_<id>_` prefix)
    $sanitized = strtolower($rawStem);
    $sanitized = (string) preg_replace('/[^a-z0-9_\-]+/', '-', $sanitized);
    $sanitized = (string) preg_replace('/-+/', '-', $sanitized);
    $sanitized = trim($sanitized, '-._');

    if ($sanitized === '') {
        $sanitized = 'media-' . gmdate('Ymd-His');
    }
    if (strlen($sanitized) > 80) {
        $sanitized = rtrim(substr($sanitized, 0, 80), '-._');
    }
    return $sanitized;
}

/**
 * Load current overlaid `gallery_team` baseline + CMS state (with `SC_CMS_ADMIN_RAW === true`).
 *
 * @return array<string,mixed>
 */
function sc_media_load_full_gallery_team(): array
{
    $gal = require ROOT_DIR . '/data/gallery_team.php';
    return is_array($gal) ? $gal : ['collections' => [], 'media' => [], 'team' => []];
}

/* =========================================================================
 * 1. GET Endpoints: Media Library, Fleet Collections, Team & Item Galleries
 * ======================================================================= */
if (in_array($subAction, ['list', 'init', 'get', 'get_gallery', 'gallery', 'get_collections'], true)) {
    sc_admin_require_method('GET');

    $library = sc_admin_scan_media_library($params);
    $gal = sc_media_load_full_gallery_team();
    $itemGalleries = is_file(ROOT_DIR . '/data/item_galleries.php') ? (require ROOT_DIR . '/data/item_galleries.php') : [];
    if (!is_array($itemGalleries)) {
        $itemGalleries = [];
    }

    // Build compact catalog items & guides lists for quick hero/gallery assignment
    $catalog = require ROOT_DIR . '/data/catalog.php';
    $catalogItems = [];
    if (is_array($catalog)) {
        foreach ($catalog as $catKey => $cat) {
            foreach (($cat['groups'] ?? []) as $grp) {
                foreach (($grp['items'] ?? []) as $it) {
                    if (!is_array($it) || empty($it['id'])) {
                        continue;
                    }
                    $id = (string) $it['id'];
                    $catalogItems[] = [
                        'id'       => $id,
                        'name'     => sc_cms_str($it['name'] ?? $id),
                        'category' => (string) $catKey,
                        'section'  => sc_cms_str($it['section'] ?? 'tours'),
                        'slug'     => sc_cms_str($it['slug'] ?? ''),
                        'img'      => sc_cms_str($it['img'] ?? ''),
                        'hidden'   => !empty($it['hidden']),
                    ];
                }
            }
        }
    }

    $rawGuides = is_file(ROOT_DIR . '/data/guides.php') ? (require ROOT_DIR . '/data/guides.php') : [];
    $guidesList = [];
    if (is_array($rawGuides)) {
        foreach ($rawGuides as $gSlug => $g) {
            if (!is_array($g)) {
                continue;
            }
            $s = sc_cms_str($g['slug'] ?? (is_string($gSlug) ? $gSlug : ''));
            if ($s === '') {
                continue;
            }
            $enBlock = is_array($g['en'] ?? null) ? $g['en'] : [];
            $guidesList[] = [
                'slug'  => $s,
                'title' => sc_cms_str($enBlock['title'] ?? $s),
                'img'   => sc_cms_str($g['img'] ?? 'images/hero.jpg'),
            ];
        }
    }

    $collectionsList = array_values(is_array($gal['collections'] ?? null) ? $gal['collections'] : []);
    $collectionsById = [];
    foreach ($collectionsList as $col) {
        if (is_array($col) && !empty($col['id'])) {
            $collectionsById[(string) $col['id']] = $col;
        }
    }

    sc_admin_json([
        'items'             => $library['items'],
        'folders'           => $library['folders'],
        'collections'       => $collectionsList,
        'collections_by_id' => $collectionsById,
        'media'             => is_array($gal['media'] ?? null) ? $gal['media'] : [],
        'team'              => array_values(is_array($gal['team'] ?? null) ? $gal['team'] : []),
        'gallery'           => [
            'ui'          => is_array($gal['ui'] ?? null) ? $gal['ui'] : [],
            'filters'     => is_array($gal['filters'] ?? null) ? $gal['filters'] : [],
            'collections' => $collectionsList,
            'media'       => is_array($gal['media'] ?? null) ? $gal['media'] : [],
            'team'        => array_values(is_array($gal['team'] ?? null) ? $gal['team'] : []),
        ],
        'item_galleries'    => $itemGalleries,
        'catalog_items'     => $catalogItems,
        'guides'            => $guidesList,
    ]);
}

/* =========================================================================
 * 2. POST Upload Endpoint (`media.upload` / `media.upload_image` / `media.add`)
 * ======================================================================= */
if (in_array($subAction, ['upload', 'upload_image', 'add'], true)) {
    sc_admin_require_method('POST');

    if (!function_exists('imagewebp') || !function_exists('imagecreatetruecolor')) {
        sc_admin_error('PHP GD WebP support is required on the server.', 500);
    }

    $fileEntry = null;
    foreach (['file', 'image', 'upload', 'media'] as $fk) {
        if (isset($_FILES[$fk]) && is_array($_FILES[$fk])) {
            // Support single file or first item of `files[]` array
            if (is_array($_FILES[$fk]['tmp_name'] ?? null)) {
                $fileEntry = [
                    'name'     => $_FILES[$fk]['name'][0] ?? '',
                    'type'     => $_FILES[$fk]['type'][0] ?? '',
                    'tmp_name' => $_FILES[$fk]['tmp_name'][0] ?? '',
                    'error'    => $_FILES[$fk]['error'][0] ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $_FILES[$fk]['size'][0] ?? 0,
                ];
            } else {
                $fileEntry = $_FILES[$fk];
            }
            break;
        }
    }

    if ($fileEntry === null || ($fileEntry['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        sc_admin_error('No file uploaded. Please select an image file.', 400);
    }

    $upErr = (int) ($fileEntry['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($upErr !== UPLOAD_ERR_OK) {
        sc_admin_error("File upload failed with PHP upload error code {$upErr}.", 400);
    }

    $tmpPath = is_string($fileEntry['tmp_name'] ?? null) ? $fileEntry['tmp_name'] : '';
    if ($tmpPath === '' || !is_uploaded_file($tmpPath) || !is_file($tmpPath)) {
        sc_admin_error('Invalid or untrusted upload temporary file.', 400);
    }

    $byteSize = (int) @filesize($tmpPath);
    if ($byteSize <= 0) {
        sc_admin_error('Uploaded image file is empty (0 bytes).', 400);
    }
    if ($byteSize > 20 * 1024 * 1024) {
        sc_admin_error('Uploaded image exceeds maximum allowed size of 20 MB.', 413);
    }

    $rawName = is_string($fileEntry['name'] ?? null) ? $fileEntry['name'] : '';
    $stem = sc_media_validate_and_sanitize_stem($rawName);

    // Inspect actual file bytes via finfo (never trust browser Content-Type!)
    if (!function_exists('finfo_open')) {
        sc_admin_error('PHP fileinfo extension is required for MIME verification.', 500);
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo !== false ? strtolower((string) finfo_file($finfo, $tmpPath)) : '';
    if ($finfo !== false) {
        finfo_close($finfo);
    }
    if (!in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        sc_admin_error("Rejected non-image payload (detected MIME: {$detectedMime}). Only real JPG, PNG, and WebP images are permitted.", 400);
    }

    $imgInfo = @getimagesize($tmpPath);
    if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1]) || empty($imgInfo[2])) {
        sc_admin_error('Corrupted or invalid image binary header.', 400);
    }
    $rawW = (int) $imgInfo[0];
    $rawH = (int) $imgInfo[1];
    $imgType = (int) $imgInfo[2];

    if ($rawW < 1 || $rawH < 1 || $rawW > 12000 || $rawH > 12000) {
        sc_admin_error('Image dimensions out of supported range (1x1 to 12000x12000).', 400);
    }
    if (($rawW * $rawH) > 40000000) {
        sc_admin_error('Image pixel count exceeds safety limit (40 MP).', 400);
    }

    $gdImg = match ($imgType) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($tmpPath),
        IMAGETYPE_PNG  => @imagecreatefrompng($tmpPath),
        IMAGETYPE_WEBP => @imagecreatefromwebp($tmpPath),
        default        => false,
    };
    if (!$gdImg instanceof \GdImage) {
        sc_admin_error('Failed to decode image pixels via PHP GD.', 400);
    }

    if (function_exists('imagepalettetotruecolor') && !imageistruecolor($gdImg)) {
        @imagepalettetotruecolor($gdImg);
    }
    imagealphablending($gdImg, false);
    imagesavealpha($gdImg, true);

    if ($imgType === IMAGETYPE_JPEG) {
        $gdImg = sc_media_apply_exif_orientation($gdImg, $tmpPath);
    }

    $orientedW = imagesx($gdImg);
    $orientedH = imagesy($gdImg);

    // Cap full WebP max dimension at 1920px while keeping <= 1920px images (e.g. 1200x800, 600x800) exact
    $maxFullDim = 1920;
    $fullW = $orientedW;
    $fullH = $orientedH;
    if ($fullW > $maxFullDim || $fullH > $maxFullDim) {
        $ratio = min($maxFullDim / $fullW, $maxFullDim / $fullH);
        $fullW = max(1, (int) round($fullW * $ratio));
        $fullH = max(1, (int) round($fullH * $ratio));
    }

    // Compute responsive `-480w.webp` sibling dimensions
    if ($orientedW > 480) {
        $w480 = 480;
        $h480 = max(1, (int) round($orientedH * (480.0 / $orientedW)));
    } else {
        $w480 = $orientedW;
        $h480 = $orientedH;
    }

    $uploadsDir = ROOT_DIR . '/assets/images/uploads';
    if (!is_dir($uploadsDir) && !@mkdir($uploadsDir, 0755, true)) {
        imagedestroy($gdImg);
        sc_admin_error('Unable to initialize assets/images/uploads directory.', 500);
    }
    $realUploadsDir = realpath($uploadsDir);
    if ($realUploadsDir === false) {
        imagedestroy($gdImg);
        sc_admin_error('Unable to resolve uploads directory realpath.', 500);
    }

    $finalStem = $stem;
    if (is_file($realUploadsDir . '/' . $finalStem . '.webp') || is_file($realUploadsDir . '/' . $finalStem . '-480w.webp')) {
        $finalStem = $stem . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    }

    $destFull = $realUploadsDir . '/' . $finalStem . '.webp';
    $dest480  = $realUploadsDir . '/' . $finalStem . '-480w.webp';

    // Strict directory containment assertion
    if (!str_starts_with($destFull, $realUploadsDir . '/') || !str_starts_with($dest480, $realUploadsDir . '/')) {
        imagedestroy($gdImg);
        sc_admin_error('Upload destination failed containment check.', 400);
    }

    $wroteFull = sc_media_write_webp($gdImg, $destFull, $fullW, $fullH, 84);
    $wrote480  = $wroteFull ? sc_media_write_webp($gdImg, $dest480, $w480, $h480, 80) : false;
    imagedestroy($gdImg);

    if (!$wroteFull || !$wrote480) {
        @unlink($destFull);
        @unlink($dest480);
        sc_admin_error('Failed to encode WebP derivatives on disk.', 500);
    }

    $filename = $finalStem . '.webp';
    $catalogImgRel = 'uploads/' . $filename;
    $assetsRel = 'images/uploads/' . $filename;
    $assets480Rel = 'images/uploads/' . $finalStem . '-480w.webp';

    sc_cms_audit('media.upload', 'media', "Uploaded & optimized {$filename} ({$fullW}x{$fullH} + {$w480}x{$h480} WebP)");
    $purge = sc_cms_purge_cache([], true);

    $itemMeta = [
        'path'       => $assetsRel,
        'catalogImg' => $catalogImgRel,
        'rel_path'   => $assetsRel,
        'img'        => $catalogImgRel,
        'src'        => $assetsRel,
        'url'        => '/assets/' . $assetsRel,
        'webp'       => '/assets/' . $assetsRel,
        'webp_480w'  => '/assets/' . $assets480Rel,
        'filename'   => $filename,
        'folder'     => 'uploads',
        'type'       => 'image',
        'ext'        => 'webp',
        'width'      => $fullW,
        'height'     => $fullH,
        'width_480'  => $w480,
        'height_480' => $h480,
        'size'       => (int) @filesize($destFull),
        'size_480w'  => (int) @filesize($dest480),
        'mtime'      => (int) @filemtime($destFull),
        'hasWebp'    => true,
        'has480w'    => true,
    ];

    sc_admin_json([
        'item'      => $itemMeta,
        'file'      => $itemMeta,
        'media'     => $itemMeta,
        'path'      => $assetsRel,
        'catalogImg'=> $catalogImgRel,
        'url'       => '/assets/' . $assetsRel,
        'webp_480w' => '/assets/' . $assets480Rel,
        'filename'  => $filename,
        'purged_at' => $purge['purged_at'],
    ], 200, true);
}

/* =========================================================================
 * 3. POST Delete Uploaded File (`media.delete` / `media.delete_file`)
 * ======================================================================= */
if (in_array($subAction, ['delete', 'delete_file'], true)) {
    sc_admin_require_method('POST');

    $rawTarget = sc_cms_str($body['path'] ?? ($body['filename'] ?? ($body['src'] ?? '')));
    $base = basename(str_replace('\\', '/', $rawTarget));
    if ($base === '' || $base[0] === '.' || !preg_match('/^[a-zA-Z0-9_\-]+\.(webp|jpg|jpeg|png)$/i', $base)) {
        sc_admin_error('Only uploaded files inside assets/images/uploads/ can be deleted.', 400);
    }

    $uploadsDir = realpath(ROOT_DIR . '/assets/images/uploads');
    if ($uploadsDir === false) {
        sc_admin_error('Uploads directory not found.', 404);
    }
    $targetAbs = $uploadsDir . '/' . $base;
    if (!is_file($targetAbs) || realpath(dirname($targetAbs)) !== $uploadsDir) {
        sc_admin_error('Uploaded media file not found.', 404);
    }

    $dotPos = strrpos($base, '.');
    $stem = $dotPos !== false ? substr($base, 0, $dotPos) : $base;
    @unlink($targetAbs);
    @unlink($uploadsDir . '/' . $stem . '.webp');
    @unlink($uploadsDir . '/' . $stem . '-320w.webp');
    @unlink($uploadsDir . '/' . $stem . '-480w.webp');
    @unlink($uploadsDir . '/' . $stem . '-640w.webp');

    sc_cms_audit('media.delete', 'media', "Deleted uploaded asset {$base}");
    sc_cms_purge_cache();

    sc_admin_json(['deleted' => $base]);
}

/* =========================================================================
 * 4. Helper Functions for `item_galleries`, `gallery_team` & Hero Assignment
 * ======================================================================= */
$saveItemGalleryPayload = static function (array $payload): array {
    $itemId = trim(sc_cms_str($payload['item_id'] ?? ($payload['id'] ?? '')));
    if ($itemId === '' || !preg_match('/^[a-zA-Z0-9_\-]+$/', $itemId)) {
        sc_admin_error('Valid catalog item_id is required to save item gallery.', 400);
    }

    $cmsGals = sc_cms_get('item_galleries', []);
    if (!isset($cmsGals['items']) || !is_array($cmsGals['items'])) {
        $existingFlat = $cmsGals;
        $cmsGals = ['items' => is_array($existingFlat) ? $existingFlat : []];
    }

    $allBaseGals = is_file(ROOT_DIR . '/data/item_galleries.php') ? (require ROOT_DIR . '/data/item_galleries.php') : [];
    $curEntry = is_array($cmsGals['items'][$itemId] ?? null)
        ? $cmsGals['items'][$itemId]
        : (is_array($allBaseGals[$itemId] ?? null) ? $allBaseGals[$itemId] : ['photos' => []]);

    if (array_key_exists('photos', $payload) && is_array($payload['photos'])) {
        $cleanPhotos = [];
        foreach ($payload['photos'] as $p) {
            $rawSrc = is_array($p) ? sc_cms_str($p['src'] ?? '') : sc_cms_str($p);
            $norm = sc_cms_norm_asset_rel($rawSrc);
            if ($norm !== '' && !in_array($norm, $cleanPhotos, true)) {
                $cleanPhotos[] = $norm;
            }
        }
        $curEntry['photos'] = $cleanPhotos;
    } elseif (!empty($payload['add_photo'])) {
        $normAdd = sc_cms_norm_asset_rel(sc_cms_str($payload['add_photo']));
        $existingPhotos = is_array($curEntry['photos'] ?? null) ? $curEntry['photos'] : [];
        if ($normAdd !== '' && !in_array($normAdd, $existingPhotos, true)) {
            $existingPhotos[] = $normAdd;
        }
        $curEntry['photos'] = array_values($existingPhotos);
    }

    if (array_key_exists('video', $payload)) {
        $vRaw = $payload['video'];
        if ($vRaw === null || $vRaw === false || (is_array($vRaw) && trim(sc_cms_str($vRaw['src'] ?? '')) === '')) {
            $curEntry['video'] = null;
        } elseif (is_array($vRaw)) {
            $vSrc = sc_cms_norm_asset_rel(sc_cms_str($vRaw['src'] ?? ''));
            if ($vSrc !== '') {
                $rawPoster = sc_cms_str($vRaw['poster'] ?? '');
                $normPoster = $rawPoster !== '' ? sc_cms_norm_asset_rel($rawPoster) : 'images/hero.jpg';
                if ($normPoster === '' || str_starts_with($normPoster, 'videos/')) {
                    $normPoster = 'images/hero.jpg';
                }
                $dur = trim(sc_cms_str($vRaw['dur'] ?? '0:20')) ?: '0:20';
                $curEntry['video'] = [
                    'src'    => $vSrc,
                    'poster' => $normPoster,
                    'dur'    => $dur,
                ];
            }
        }
    }

    unset($curEntry['deleted']);
    $cmsGals['items'][$itemId] = $curEntry;
    if (!sc_cms_save('item_galleries', $cmsGals, "Updated item gallery for {$itemId}")) {
        sc_admin_error('Failed to persist item_galleries.', 500);
    }

    // Optional simultaneous hero assignment to catalog item
    if (!empty($payload['hero_img']) && is_string($payload['hero_img'])) {
        $normCatImg = sc_cms_norm_catalog_img($payload['hero_img']);
        if ($normCatImg !== '') {
            $cmsCat = sc_cms_get('catalog', []);
            if (!isset($cmsCat['items']) || !is_array($cmsCat['items'])) {
                $cmsCat['items'] = [];
            }
            $itOv = is_array($cmsCat['items'][$itemId] ?? null) ? $cmsCat['items'][$itemId] : ['id' => $itemId];
            $itOv['img'] = $normCatImg;
            $cmsCat['items'][$itemId] = $itOv;
            sc_cms_save('catalog', $cmsCat, "Assigned hero image for {$itemId}");
        }
    }

    return ['item_id' => $itemId, 'gallery' => $curEntry];
};

$upsertTeamMemberInCms = static function (array &$cmsGal, array $fullGal, array $member, ?int $targetIdx = null): void {
    $currentTeam = array_values(is_array($fullGal['team'] ?? null) ? $fullGal['team'] : []);
    if (!isset($cmsGal['team']) || !is_array($cmsGal['team'])) {
        $cmsGal['team'] = $currentTeam;
    } else {
        // Ensure all baseline indices exist so sparse overrides never lose untouched baseline instructors
        foreach ($currentTeam as $idx => $baseMember) {
            if (!isset($cmsGal['team'][$idx])) {
                $cmsGal['team'][$idx] = $baseMember;
            }
        }
    }

    $memberName = trim(sc_cms_str(is_array($member['name'] ?? null) ? ($member['name']['en'] ?? '') : ($member['name'] ?? '')));
    if ($targetIdx === null && isset($member['index']) && is_numeric($member['index'])) {
        $candIdx = (int) $member['index'];
        if ($candIdx >= 0 && isset($cmsGal['team'][$candIdx])) {
            $targetIdx = $candIdx;
        }
    }
    if ($targetIdx === null && $memberName !== '') {
        foreach ($cmsGal['team'] as $idx => $existing) {
            if (!is_array($existing)) {
                continue;
            }
            $exName = trim(sc_cms_str($existing['name'] ?? ''));
            if ($exName !== '' && mb_strtolower($exName, 'UTF-8') === mb_strtolower($memberName, 'UTF-8')) {
                $targetIdx = (int) $idx;
                break;
            }
        }
    }

    if ($targetIdx !== null && isset($cmsGal['team'][$targetIdx]) && is_array($cmsGal['team'][$targetIdx])) {
        $cmsGal['team'][$targetIdx] = array_replace($cmsGal['team'][$targetIdx], $member);
    } else {
        $cmsGal['team'][] = $member;
    }
};

/* =========================================================================
 * 5. POST Item Gallery & Hero Assignment Endpoints
 * ======================================================================= */
if (in_array($subAction, ['save_item_gallery', 'item_gallery_save', 'assign_item_media', 'assign'], true)) {
    sc_admin_require_method('POST');

    $targetType = strtolower(trim(sc_cms_str($body['target_type'] ?? '')));
    if ($targetType === 'guide' || (!empty($body['guide_slug']) && empty($body['photos']) && !array_key_exists('video', $body))) {
        $gSlug = strtolower(trim(sc_cms_str($body['guide_slug'] ?? ($body['slug'] ?? ($body['id'] ?? '')))));
        $gSlug = (string) preg_replace('/[^a-z0-9\-]/', '-', $gSlug);
        $rawImg = sc_cms_str($body['img'] ?? ($body['hero_img'] ?? ($body['src'] ?? ($body['path'] ?? ''))));
        $normImg = sc_cms_norm_asset_rel($rawImg);
        if ($gSlug === '' || $normImg === '') {
            sc_admin_error('Guide slug and image path are required.', 400);
        }
        $cmsGuides = sc_cms_get('guides', []);
        if (!isset($cmsGuides['guides']) || !is_array($cmsGuides['guides'])) {
            $cmsGuides = ['guides' => is_array($cmsGuides) ? $cmsGuides : []];
        }
        $curG = is_array($cmsGuides['guides'][$gSlug] ?? null) ? $cmsGuides['guides'][$gSlug] : ['slug' => $gSlug];
        $curG['img'] = $normImg;
        $cmsGuides['guides'][$gSlug] = $curG;
        sc_cms_save('guides', $cmsGuides, "Assigned hero image to guide {$gSlug}");
        sc_admin_json(['guide_slug' => $gSlug, 'img' => $normImg]);
    }

    if ($targetType === 'catalog_hero' || (!empty($body['hero_only']) && !empty($body['item_id']))) {
        $itemId = trim(sc_cms_str($body['item_id'] ?? ($body['id'] ?? '')));
        $rawImg = sc_cms_str($body['img'] ?? ($body['hero_img'] ?? ($body['src'] ?? ($body['path'] ?? ''))));
        $normCatImg = sc_cms_norm_catalog_img($rawImg);
        if ($itemId === '' || $normCatImg === '') {
            sc_admin_error('Catalog item_id and image path are required.', 400);
        }
        $cmsCat = sc_cms_get('catalog', []);
        if (!isset($cmsCat['items']) || !is_array($cmsCat['items'])) {
            $cmsCat['items'] = [];
        }
        $itOv = is_array($cmsCat['items'][$itemId] ?? null) ? $cmsCat['items'][$itemId] : ['id' => $itemId];
        $itOv['img'] = $normCatImg;
        $cmsCat['items'][$itemId] = $itOv;
        sc_cms_save('catalog', $cmsCat, "Assigned hero image to catalog item {$itemId}");
        sc_admin_json(['item_id' => $itemId, 'img' => $normCatImg]);
    }

    $res = $saveItemGalleryPayload($body);
    sc_admin_json($res);
}

/* =========================================================================
 * 6. POST Fleet/Center Collections, General Media & Instructor Team Endpoints
 * ======================================================================= */
if (in_array($subAction, [
    'add_collection_photo',
    'add_gallery_photo',
    'add_gallery_item',
    'save_collection',
    'save_gallery_item',
    'save_album',
    'save_gallery_team',
    'save_gallery',
    'gallery_save',
    'delete_collection_photo',
    'add_team_member',
    'save_team_member',
    'save_team',
    'delete_team_member',
    'save_general_media',
    'delete_general_media',
    'save',
], true)) {
    sc_admin_require_method('POST');

    // If catch-all `media.save` was invoked with an `item_id` + `photos`/`video` (and no collection/team keys), route to item_galleries
    if ($subAction === 'save'
        && (!empty($body['item_id']) || (!empty($body['id']) && (isset($body['photos']) || array_key_exists('video', $body))))
        && empty($body['collection'])
        && empty($body['collection_id'])
        && empty($body['collections'])
        && empty($body['album'])
        && empty($body['vessel'])
        && empty($body['team'])
        && empty($body['team_member'])
    ) {
        $res = $saveItemGalleryPayload($body);
        sc_admin_json($res);
    }

    $fullGal = sc_media_load_full_gallery_team();
    $cmsGal = sc_cms_get('gallery_team', []);
    if (!isset($cmsGal['collections']) || !is_array($cmsGal['collections'])) {
        $cmsGal['collections'] = [];
    }

    // Index full baseline + CMS collections by ID so partial edits never clobber existing collection photos
    $fullColsById = [];
    foreach (($fullGal['collections'] ?? []) as $cItem) {
        if (is_array($cItem) && !empty($cItem['id'])) {
            $fullColsById[(string) $cItem['id']] = $cItem;
        }
    }

    // Handle deleting a single photo from a collection
    if ($subAction === 'delete_collection_photo') {
        $cid = trim(sc_cms_str($body['collection_id'] ?? ($body['collection'] ?? ($body['id'] ?? ''))));
        if ($cid === '' || !isset($fullColsById[$cid])) {
            sc_admin_error('Valid collection_id is required.', 400);
        }
        $curCol = is_array($cmsGal['collections'][$cid] ?? null)
            ? array_replace($fullColsById[$cid], $cmsGal['collections'][$cid])
            : $fullColsById[$cid];
        $photos = array_values(is_array($curCol['photos'] ?? null) ? $curCol['photos'] : []);
        $delIdx = isset($body['photo_index']) && is_numeric($body['photo_index']) ? (int) $body['photo_index'] : -1;
        $delSrc = sc_cms_norm_asset_rel(sc_cms_str($body['src'] ?? ''));
        if ($delIdx >= 0 && isset($photos[$delIdx])) {
            array_splice($photos, $delIdx, 1);
        } elseif ($delSrc !== '') {
            $photos = array_values(array_filter(
                $photos,
                static fn($p): bool => is_array($p) && sc_cms_norm_asset_rel(sc_cms_str($p['src'] ?? '')) !== $delSrc
            ));
        }
        $curCol['photos'] = $photos;
        $curCol['_replace_photos'] = true;
        $cmsGal['collections'][$cid] = $curCol;
        sc_cms_save('gallery_team', $cmsGal, "Removed photo from collection {$cid}");
        sc_admin_json(['collection_id' => $cid, 'photos_count' => count($photos)]);
    }

    // Handle deleting a team member
    if ($subAction === 'delete_team_member') {
        $currentTeam = array_values(is_array($fullGal['team'] ?? null) ? $fullGal['team'] : []);
        $delIdx = isset($body['index']) && is_numeric($body['index']) ? (int) $body['index'] : -1;
        $delName = trim(sc_cms_str($body['name'] ?? ''));
        if ($delIdx >= 0 && isset($currentTeam[$delIdx])) {
            array_splice($currentTeam, $delIdx, 1);
        } elseif ($delName !== '') {
            $currentTeam = array_values(array_filter(
                $currentTeam,
                static fn($t): bool => is_array($t) && mb_strtolower(trim(sc_cms_str($t['name'] ?? '')), 'UTF-8') !== mb_strtolower($delName, 'UTF-8')
            ));
        }
        $cmsGal['team'] = $currentTeam;
        $cmsGal['replace_team'] = true;
        sc_cms_save('gallery_team', $cmsGal, 'Removed team member');
        sc_admin_json(['team' => $currentTeam]);
    }

    // Handle deleting a general media item (NEVER allowing deletion of index 9 used by about.php!)
    if ($subAction === 'delete_general_media') {
        $mKey = $body['media_key'] ?? ($body['key'] ?? null);
        if ($mKey === null || (string) $mKey === '9') {
            sc_admin_error('Media index 9 is protected for About Us beachfront base gallery; edit its photo/caption instead.', 400);
        }
        if (!isset($cmsGal['media']) || !is_array($cmsGal['media'])) {
            $cmsGal['media'] = [];
        }
        $cmsGal['media'][$mKey] = ['deleted' => true];
        sc_cms_save('gallery_team', $cmsGal, "Deleted general gallery media #{$mKey}");
        sc_admin_json(['deleted_key' => $mKey]);
    }

    // 1) Process `collections` map or single `collection` / `collection_id` / `album` / `vessel`
    $incomingCols = [];
    if (isset($body['collections']) && is_array($body['collections'])) {
        foreach ($body['collections'] as $k => $cVal) {
            if (!is_array($cVal)) {
                continue;
            }
            $cid = trim(sc_cms_str($cVal['id'] ?? (is_string($k) ? $k : '')));
            if ($cid !== '') {
                $incomingCols[$cid] = $cVal;
            }
        }
    }

    $singleColId = trim(sc_cms_str(
        $body['collection_id']
            ?? ($body['collection'] ?? ($body['album'] ?? ($body['vessel'] ?? '')))
    ));
    if ($singleColId === '' && empty($incomingCols) && !empty($body['id']) && (isset($body['photos']) || isset($body['photo']) || isset($body['media_item']) || isset($body['title']))) {
        $candId = trim(sc_cms_str($body['id']));
        if (isset($fullColsById[$candId]) || in_array($subAction, ['add_collection_photo', 'save_collection', 'save_album'], true)) {
            $singleColId = $candId;
        }
    }

    if ($singleColId !== '' && !isset($incomingCols[$singleColId])) {
        $singleSpec = ['id' => $singleColId];
        foreach (['cat', 'group', 'icon', 'item_id', 'hidden', 'badge', 'title', 'name', 'specs', 'desc', 'cta_book', 'i18n'] as $cf) {
            if (array_key_exists($cf, $body)) {
                $singleSpec[$cf] = $body[$cf];
            }
        }
        if (isset($body['photos']) && is_array($body['photos'])) {
            $singleSpec['photos'] = $body['photos'];
            $singleSpec['_replace_photos'] = !empty($body['_replace_photos']);
        }
        $incomingCols[$singleColId] = $singleSpec;
    }

    $singlePhoto = null;
    foreach (['photo', 'media_item', 'item'] as $pk) {
        if (isset($body[$pk]) && is_array($body[$pk]) && !empty($body[$pk]['src'])) {
            $singlePhoto = $body[$pk];
            break;
        }
    }

    foreach ($incomingCols as $cid => $cOv) {
        $cidClean = (string) preg_replace('/[^a-z0-9_\-]/i', '-', strtolower($cid));
        if ($cidClean === '') {
            continue;
        }
        $baseCol = $fullColsById[$cidClean] ?? ($cmsGal['collections'][$cidClean] ?? ['id' => $cidClean, 'photos' => []]);
        $mergedCol = is_array($cmsGal['collections'][$cidClean] ?? null)
            ? array_replace($baseCol, $cmsGal['collections'][$cidClean])
            : $baseCol;
        $mergedCol['id'] = $cidClean;

        foreach (['cat', 'group', 'icon', 'item_id', 'hidden', 'badge', 'title', 'name', 'specs', 'desc', 'cta_book', 'i18n', '_replace_photos'] as $cf) {
            if (array_key_exists($cf, $cOv)) {
                $mergedCol[$cf] = $cOv[$cf];
            }
        }

        $curPhotos = array_values(is_array($baseCol['photos'] ?? null) ? $baseCol['photos'] : []);
        if (isset($cOv['photos']) && is_array($cOv['photos'])) {
            $curPhotos = array_values(array_filter($cOv['photos'], 'is_array'));
        }
        if ($singlePhoto !== null && ($singleColId === '' || strtolower($singleColId) === $cidClean)) {
            $newNormSrc = sc_cms_norm_asset_rel(sc_cms_str($singlePhoto['src'] ?? ''));
            if ($newNormSrc !== '') {
                $replaced = false;
                foreach ($curPhotos as $pIdx => $existingP) {
                    if (is_array($existingP) && sc_cms_norm_asset_rel(sc_cms_str($existingP['src'] ?? '')) === $newNormSrc) {
                        $curPhotos[$pIdx] = array_replace($existingP, $singlePhoto, ['src' => $newNormSrc]);
                        $replaced = true;
                        break;
                    }
                }
                if (!$replaced) {
                    $singlePhoto['src'] = $newNormSrc;
                    $curPhotos[] = $singlePhoto;
                }
            }
        }
        $mergedCol['photos'] = $curPhotos;
        $cmsGal['collections'][$cidClean] = $mergedCol;
    }

    // 2) Process general underwater/center `media` entry or map (safely preserving sparse keys & index 9!)
    if ($subAction === 'save_general_media' || isset($body['media_entry']) || isset($body['media'])) {
        if (!isset($cmsGal['media']) || !is_array($cmsGal['media'])) {
            $cmsGal['media'] = [];
        }
        if (isset($body['media']) && is_array($body['media'])) {
            foreach ($body['media'] as $mk => $mv) {
                if (!is_array($mv)) {
                    continue;
                }
                if ((string) $mk === '9' && !empty($mv['deleted'])) {
                    continue; // Protect media[9] from deletion
                }
                $cmsGal['media'][$mk] = $mv;
            }
        }
        if (isset($body['media_entry']) && is_array($body['media_entry'])) {
            $entry = $body['media_entry'];
            $targetKey = $body['media_key'] ?? null;
            if ($targetKey !== null && $targetKey !== '') {
                $cmsGal['media'][$targetKey] = $entry;
            } else {
                $allMediaKeys = array_keys(is_array($fullGal['media'] ?? null) ? $fullGal['media'] : []);
                $maxInt = 10;
                foreach ($allMediaKeys as $ak) {
                    if (is_int($ak) || ctype_digit((string) $ak)) {
                        $maxInt = max($maxInt, (int) $ak);
                    }
                }
                $cmsGal['media'][$maxInt + 1] = $entry;
            }
        }
    }

    // 3) Process `team` list or single `member` / `team_member`
    if (isset($body['team']) && is_array($body['team'])) {
        $cmsGal['team'] = array_values(array_filter($body['team'], 'is_array'));
        if (!empty($body['replace_team'])) {
            $cmsGal['replace_team'] = true;
        }
    }
    $singleMember = null;
    if (isset($body['team_member']) && is_array($body['team_member'])) {
        $singleMember = $body['team_member'];
    } elseif (isset($body['member']) && is_array($body['member'])) {
        $singleMember = $body['member'];
    } elseif (in_array($subAction, ['add_team_member', 'save_team_member'], true) && !empty($body['name'])) {
        $singleMember = $body;
        unset($singleMember['action'], $singleMember['csrf_token']);
    }
    if ($singleMember !== null) {
        $idxParam = isset($body['index']) && is_numeric($body['index']) ? (int) $body['index'] : null;
        $upsertTeamMemberInCms($cmsGal, $fullGal, $singleMember, $idxParam);
    }

    // 4) Optional UI / filter 8-language label overrides
    foreach (['ui', 'filters'] as $sec) {
        if (isset($body[$sec]) && is_array($body[$sec])) {
            $cmsGal[$sec] = array_replace_recursive(is_array($cmsGal[$sec] ?? null) ? $cmsGal[$sec] : [], $body[$sec]);
        }
    }

    if (!sc_cms_save('gallery_team', $cmsGal, 'Updated gallery, fleet albums & instructor team')) {
        sc_admin_error('Failed to persist gallery_team.', 500);
    }

    $updatedGal = sc_media_load_full_gallery_team();
    sc_admin_json([
        'collections' => array_values(is_array($updatedGal['collections'] ?? null) ? $updatedGal['collections'] : []),
        'media'       => is_array($updatedGal['media'] ?? null) ? $updatedGal['media'] : [],
        'team'        => array_values(is_array($updatedGal['team'] ?? null) ? $updatedGal['team'] : []),
    ]);
}

sc_admin_error("Unknown media action '{$action}'.", 404);
