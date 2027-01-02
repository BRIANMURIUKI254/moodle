<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Codes that let anyone holding a certificate confirm it against the college's records.
 *
 * A code is the record id plus a keyed hash, so codes cannot be made up or listed.
 */
class certificate_verify_helper {
    private const LENGTH = 12;

    /** Key kept in plugin config. Changing it invalidates every printed code. */
    private static function secret(bool $create): string {
        $secret = (string)get_config('local_btiportal', 'certificatesecret');
        if ($secret === '' && $create) {
            $secret = random_string(64);
            set_config('certificatesecret', $secret, 'local_btiportal');
        }
        return $secret;
    }

    /** Keyed hash of the data in groups of four, or empty when no key exists yet. */
    public static function sign(string $data, bool $create = false): string {
        $secret = self::secret($create);
        if ($secret === '') {
            return '';
        }
        $hash = strtoupper(substr(hash_hmac('sha256', $data, $secret), 0, self::LENGTH));
        return implode('-', str_split($hash, 4));
    }

    /** @return array{0:int,1:string} Record id and key from a typed code, or [0, '']. */
    public static function parse(string $code): array {
        if (!preg_match('/^\s*(\d{1,10})\s*-([0-9A-F\s-]{1,40})$/i', $code, $m)) {
            return [0, ''];
        }
        $key = strtoupper((string)preg_replace('/[^0-9A-F]/i', '', $m[2]));
        return strlen($key) === self::LENGTH ? [(int)$m[1], $key] : [0, ''];
    }

    public static function matches(string $data, string $key): bool {
        $expected = str_replace('-', '', self::sign($data));
        return $expected !== '' && hash_equals($expected, $key);
    }

    private static function data(\stdClass $record): string {
        return implode('|', [(int)$record->id, (int)$record->userid, (int)$record->courseid, (int)$record->timecreated]);
    }

    /** Code printed on the certificate, e.g. 12-A1B2-C3D4-E5F6. */
    public static function code(\stdClass $record): string {
        return (int)$record->id . '-' . self::sign(self::data($record), true);
    }

    public static function url(string $code, string $portalbaseurl = '', string $page = 'certificate'): string {
        $base = trim($portalbaseurl) ?: (string)get_config('local_btiportal', 'portalbaseurl');
        $base = rtrim($base ?: 'https://lms.bticollege.ac.ke', '/');
        return $base . '/verify/' . $page . '?c=' . rawurlencode($code);
    }

    /** The certificate record for a code, or null when the code is not genuine. */
    public static function find(string $code): ?\stdClass {
        global $DB;
        [$id, $key] = self::parse($code);
        $record = $id > 0 ? $DB->get_record('local_btiportal_certificate', ['id' => $id]) : false;
        return $record && self::matches(self::data($record), $key) ? $record : null;
    }
}
