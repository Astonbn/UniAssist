<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;

/** Private upload handling for application documents (stored outside the public pages, served only through portal/document.php). */
class Documents
{
    const MAX_BYTES = 3145728;   // 3 MB
    const MAX_PER_APPLICATION = 12;
    const TYPES = array('pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png');

    public static function dir()
    {
        $d = UMS_ROOT . '/storage/private_documents/applications';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        return $d;
    }

    public static function path($storedName)
    {
        return self::dir() . '/' . basename($storedName);
    }

    /** @return array(ok, message) */
    public static function save($appId, $docType, $file)
    {
        if (!isset(Admissions::DOC_TYPES[$docType])) {
            return array(false, 'Choose the type of document.');
        }
        if (!is_array($file) || !isset($file['error']) || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return array(false, 'Choose a file to upload.');
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > self::MAX_BYTES) {
            return array(false, 'The file is too large. The maximum is 3 MB.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return array(false, 'The upload failed. Please try again.');
        }
        $count = db()->prepare('SELECT COUNT(*) FROM application_documents WHERE application_id = ?');
        $count->execute(array((int) $appId));
        if ((int) $count->fetchColumn() >= self::MAX_PER_APPLICATION) {
            return array(false, 'You can upload at most ' . self::MAX_PER_APPLICATION . ' documents. Delete one first.');
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            return array(false, 'Only PDF, JPG and PNG files are accepted.');
        }
        $fi = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $fi->file($file['tmp_name']);
        if ($mime !== self::TYPES[$ext]) {
            return array(false, 'The file content does not match its extension. Only genuine PDF, JPG and PNG files are accepted.');
        }
        if ($mime !== 'application/pdf' && @getimagesize($file['tmp_name']) === false) {
            return array(false, 'The image is not valid.');
        }
        if ($mime === 'application/pdf' && strncmp((string) file_get_contents($file['tmp_name'], false, null, 0, 5), '%PDF-', 5) !== 0) {
            return array(false, 'The PDF is not valid.');
        }
        $stored = bin2hex(random_bytes(20)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        if (!move_uploaded_file($file['tmp_name'], self::path($stored))) {
            return array(false, 'The file could not be saved. Please try again.');
        }
        @chmod(self::path($stored), 0640);
        $name = preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', basename((string) $file['name']));
        db()->prepare('INSERT INTO application_documents (application_id, doc_type, original_name, stored_name, mime_type, file_size) VALUES (?,?,?,?,?,?)')
            ->execute(array((int) $appId, $docType, mb_substr($name, 0, 190), $stored, $mime, (int) $file['size']));
        Audit::log('application.document_added', 'application', (string) $appId, $docType);
        return array(true, 'Document uploaded.');
    }

    public static function delete($appId, $docId)
    {
        $st = db()->prepare('SELECT stored_name FROM application_documents WHERE id = ? AND application_id = ?');
        $st->execute(array((int) $docId, (int) $appId));
        $name = $st->fetchColumn();
        if ($name === false) {
            return false;
        }
        db()->prepare('DELETE FROM application_documents WHERE id = ? AND application_id = ?')->execute(array((int) $docId, (int) $appId));
        @unlink(self::path($name));
        Audit::log('application.document_deleted', 'application', (string) $appId, (string) $docId);
        return true;
    }
}
