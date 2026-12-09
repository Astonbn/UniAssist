<?php
namespace UniAssist\Modules;

/**
 * Public-site photographs managed from the portal (Site photos page).
 * Files are re-encoded with GD (no original bytes are kept), cropped to the slot's shape and stored as assets/img/<slot>.jpg and .webp.
 * Alt text and credit/licence are stored in system_settings (photo_alt_<slot>, photo_credit_<slot>). Slots with no file show no image.
 */
class SitePhotos
{
    const MAX_BYTES = 6291456;

    /** slot => array(label, width, height, where it is used) */
    public static function slots()
    {
        return array(
            'hero'          => array('Home page banner', 1920, 1080, 'First picture of the home page banner; with slides 2 to 5 the banner rotates (keep the left third calm; text sits there)'),
            'hero2'         => array('Home page banner, slide 2', 1920, 1080, 'Second picture in the rotating home page banner (optional)'),
            'hero3'         => array('Home page banner, slide 3', 1920, 1080, 'Third picture in the rotating home page banner (optional)'),
            'hero4'         => array('Home page banner, slide 4', 1920, 1080, 'Fourth picture in the rotating home page banner (optional)'),
            'hero5'         => array('Home page banner, slide 5', 1920, 1080, 'Fifth picture in the rotating home page banner (optional)'),
            'about'         => array('About the university', 1600, 900, 'About page banner and introduction on the home page'),
            'campus'        => array('Campus buildings', 1200, 800, 'Home page student-experience section'),
            'library'       => array('Library', 1200, 800, 'Home page student-experience section'),
            'laboratory'    => array('Computer or science laboratory', 1200, 800, 'Home page student-experience section'),
            'lecture'       => array('Lecture hall or classroom', 1200, 800, 'Home page student-experience section'),
            'accommodation' => array('Accommodation', 1200, 800, 'Home page student-experience section'),
            'students'      => array('Students on campus', 1200, 800, 'Home page student-experience section, student services'),
            'graduation'    => array('Graduation ceremony', 1200, 800, 'News banner and home page'),
            'programmes'    => array('Programmes banner', 1600, 600, 'Programmes page banner'),
            'faculties'     => array('Faculties banner', 1600, 600, 'Faculties page banner'),
            'admissions'    => array('Admissions', 1600, 900, 'Admissions page and home page'),
            'contact'       => array('Contact page', 1600, 900, 'Contact page'),
            'news'          => array('News banner', 1200, 800, 'News page banner and news cards without their own photo'),
            'login'         => array('Login panel (tall)', 900, 1200, 'Side panel on the sign-in page'),
        );
    }

    public static function dir()
    {
        return UMS_ROOT . '/assets/img/';
    }

    public static function has($slot)
    {
        return is_file(self::dir() . $slot . '.jpg') || is_file(self::dir() . $slot . '.webp');
    }

    public static function alt($slot, $fallback)
    {
        $a = trim((string) setting('photo_alt_' . $slot, ''));
        return $a !== '' ? $a : $fallback;
    }

    public static function credit($slot)
    {
        return trim((string) setting('photo_credit_' . $slot, ''));
    }

    public static function delete($slot)
    {
        foreach (array('.jpg', '.webp') as $x) {
            if (is_file(self::dir() . $slot . $x)) {
                @unlink(self::dir() . $slot . $x);
            }
        }
    }

    /** Returns null on success or an error message. */
    public static function saveUpload($slot, array $file)
    {
        $slots = self::slots();
        if (!isset($slots[$slot])) {
            return 'Unknown photo slot.';
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return 'Photo upload needs the PHP GD extension (enabled by default in XAMPP).';
        }
        if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return 'Choose a photo first.';
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || (isset($file['size']) && $file['size'] > self::MAX_BYTES)) {
            return 'The photo is larger than 6 MB.';
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return 'The upload failed. Please try again.';
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP), true)) {
            return 'Use a JPG, PNG or WebP photograph.';
        }
        if ($info[0] * $info[1] > 40000000) {
            return 'The photo has too many pixels. Resize it to under 40 megapixels.';
        }
        if ($info[0] < 800 || $info[1] < 500) {
            return 'The photo is too small. Use at least 800 x 500 pixels.';
        }
        $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if (!$src) {
            return 'The file could not be read as an image.';
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $ex = @exif_read_data($file['tmp_name']);
            $o = is_array($ex) && isset($ex['Orientation']) ? (int) $ex['Orientation'] : 1;
            if ($o === 3) { $src = imagerotate($src, 180, 0); } elseif ($o === 6) { $src = imagerotate($src, -90, 0); } elseif ($o === 8) { $src = imagerotate($src, 90, 0); }
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $tw = $slots[$slot][1];
        $th = $slots[$slot][2];
        $scale = max($tw / $w, $th / $h);
        $cw = (int) round($tw / $scale);
        $ch = (int) round($th / $scale);
        $cx = (int) floor(($w - $cw) / 2);
        $cy = (int) floor(($h - $ch) / 2);
        $dst = imagecreatetruecolor($tw, $th);
        imagecopyresampled($dst, $src, 0, 0, $cx, $cy, $tw, $th, $cw, $ch);
        imagedestroy($src);
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0755, true);
        }
        $ok = false;
        $limit = 260 * 1024;
        for ($q = 84; $q >= 50; $q -= 6) {
            $ok = imagejpeg($dst, self::dir() . $slot . '.jpg', $q);
            if ($ok && filesize(self::dir() . $slot . '.jpg') <= $limit) {
                break;
            }
        }
        if (function_exists('imagewebp')) {
            for ($q = 82; $q >= 45; $q -= 6) {
                @imagewebp($dst, self::dir() . $slot . '.webp', $q);
                if (is_file(self::dir() . $slot . '.webp') && filesize(self::dir() . $slot . '.webp') <= $limit) {
                    break;
                }
            }
        }
        imagedestroy($dst);
        return $ok ? null : 'The photo could not be saved. Check that assets/img/ is writable.';
    }
}
