<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Codes that let anyone holding a transcript confirm it. What was printed is kept, so the
 * answer can list the marks as issued and an altered copy shows up.
 */
class transcript_verify_helper {
    private const AREA = 'transcript';

    private static function data(\stored_file $file): string {
        return 'transcript|' . (int)$file->get_id() . '|' . $file->get_contenthash();
    }

    /** Keep a copy of the transcript and return its code. The same marks on the same day share one code. */
    public static function issue(int $userid, array $data): string {
        $copy = json_encode(transcript_helper::printed($data), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $record = ['contextid' => \context_system::instance()->id, 'component' => 'local_btiportal', 'filearea' => self::AREA,
            'itemid' => $userid, 'filepath' => '/', 'filename' => sha1($copy) . '.json'];
        $fs = get_file_storage();
        $file = $fs->get_file(...array_values($record))
            ?: $fs->create_file_from_string($record + ['userid' => $userid], $copy);
        return (int)$file->get_id() . '-' . certificate_verify_helper::sign(self::data($file), true);
    }

    /** What was printed on the transcript with this code, or null when the code is not genuine. */
    public static function find(string $code): ?array {
        [$id, $key] = certificate_verify_helper::parse($code);
        $file = $id > 0 ? get_file_storage()->get_file_by_id($id) : false;
        if (!$file || $file->get_component() !== 'local_btiportal' || $file->get_filearea() !== self::AREA
                || $file->is_directory() || !certificate_verify_helper::matches(self::data($file), $key)) {
            return null;
        }
        $copy = json_decode($file->get_content(), true);
        return is_array($copy) ? $copy : null;
    }
}
