<?php
namespace UniAssist\Core;

/** Optional profile photo. Stored privately in storage/avatars/<user id>.jpg after re-encoding; served only through portal/avatar.php. */
class Avatar
{
    const MAX_BYTES = 2097152;

    public static function path($uid)
    {
        return UMS_ROOT . '/storage/avatars/' . (int) $uid . '.jpg';
    }

    public static function exists($uid)
    {
        return is_file(self::path($uid));
    }

    public static function delete($uid)
    {
        if (self::exists($uid)) {
            @unlink(self::path($uid));
        }
    }

    /** Validate and store an uploaded image. Returns null on success or an error message. */
    public static function saveUpload(array $file, $uid)
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return 'Photo upload needs the PHP GD extension.';
        }
        if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return 'Choose a photo first.';
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return 'The photo is larger than 2 MB.';
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return 'The upload failed. Please try again.';
        }
        if ($file['size'] > self::MAX_BYTES) {
            return 'The photo is larger than 2 MB.';
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG), true)) {
            return 'Use a JPG or PNG photo.';
        }
        if ($info[0] * $info[1] > 25000000) {
            return 'The photo is too large in pixels.';
        }
        $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if (!$src) {
            return 'That file could not be read as a photo.';
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor(400, 400);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), 400, 400, $side, $side);   // centred square crop; re-encoding strips metadata and any hidden content
        $ok = imagejpeg($dst, self::path($uid), 85);
        imagedestroy($src);
        imagedestroy($dst);
        return $ok ? null : 'The photo could not be saved.';
    }

    /** May $viewer see the photo of $ownerId? Own photo, or staff who manage users or view students. */
    public static function canView($viewerId, $ownerId)
    {
        return (int) $viewerId === (int) $ownerId || Permission::can('users.manage', (int) $viewerId) || Permission::can('students.view', (int) $viewerId);
    }

    /** Small <img> or the initial letter, for the portal header. */
    public static function badge($uid, $name)
    {
        if (self::exists($uid)) {
            return '<img class="avatar avatar-img" src="' . e(url('portal/avatar.php?id=' . (int) $uid . '&v=' . filemtime(self::path($uid)))) . '" alt="" width="40" height="40">';
        }
        return '<span class="avatar" aria-hidden="true">' . e(mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1))) . '</span>';
    }
}
