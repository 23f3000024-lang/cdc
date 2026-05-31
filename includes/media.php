<?php
// ── includes/media.php ───────────────────────────────────────

function uploadDirPath(): string {
    return dirname(__DIR__) . '/uploads/questions';
}

function mediaUrl(?string $path): string {
    $path = trim((string)$path);
    return $path === '' ? '' : '/examportal/' . ltrim($path, '/');
}

function saveUploadedImage(string $field, ?int $index = null): string {
    if (!isset($_FILES[$field])) return '';

    $file = $_FILES[$field];
    if ($index === null) {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        $tmp = $file['tmp_name'] ?? '';
        $name = $file['name'] ?? '';
        $size = (int)($file['size'] ?? 0);
    } else {
        $error = $file['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        $tmp = $file['tmp_name'][$index] ?? '';
        $name = $file['name'][$index] ?? '';
        $size = (int)($file['size'][$index] ?? 0);
    }

    if ($error === UPLOAD_ERR_NO_FILE) return '';
    if ($error !== UPLOAD_ERR_OK || !$tmp) {
        throw new RuntimeException('Image upload failed. Please try again.');
    }
    if ($size > 3 * 1024 * 1024) {
        throw new RuntimeException('Images must be 3 MB or smaller.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
    if (!isset($extMap[$mime])) {
        throw new RuntimeException('Only JPG, PNG, GIF, and WebP images are allowed.');
    }

    $dir = uploadDirPath();
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Could not create upload directory.');
    }
    if (!is_writable($dir)) {
        @chmod($dir, 0777);
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('Upload folder is not writable. Please allow write access to uploads/questions.');
    }

    $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($name, PATHINFO_FILENAME));
    $safeBase = trim($safeBase, '-') ?: 'image';
    $filename = $safeBase . '-' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
    $dest = $dir . '/' . $filename;

    if (!move_uploaded_file($tmp, $dest) && !(is_uploaded_file($tmp) && @copy($tmp, $dest))) {
        throw new RuntimeException('Could not save uploaded image.');
    }
    @chmod($dest, 0644);

    return 'uploads/questions/' . $filename;
}

function deleteUploadedMedia(?string $path): void {
    $path = trim((string)$path);
    if ($path === '' || str_contains($path, '..')) return;

    $fullPath = dirname(__DIR__) . '/' . ltrim($path, '/');
    $uploadRoot = uploadDirPath();
    if (str_starts_with($fullPath, $uploadRoot) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}
