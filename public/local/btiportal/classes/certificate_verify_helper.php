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

    private static function hash(\stdClass $record, string $secret): string {
        $data = implode('|', [(int)$record->id, (int)$record->userid, (int)$record->courseid, (int)$record->timecreated]);
        return strtoupper(substr(hash_hmac('sha256', $data, $secret), 0, self::LENGTH));
    }

    /** Code printed on the certificate, e.g. 12-A1B2-C3D4-E5F6. */
    public static function code(\stdClass $record): string {
        return (int)$record->id . '-' . implode('-', str_split(self::hash($record, self::secret(true)), 4));
    }

    public static function url(string $code, string $portalbaseurl = ''): string {
        $base = trim($portalbaseurl) ?: (string)get_config('local_btiportal', 'portalbaseurl');
        $base = rtrim($base ?: 'https://lms.bticollege.ac.ke', '/');
        return $base . '/verify/certificate?c=' . rawurlencode($code);
    }

    /** The certificate record for a code, or null when the code is not genuine. */
    public static function find(string $code): ?\stdClass {
        global $DB;
        if (!preg_match('/^\s*(\d{1,10})\s*-([0-9A-F\s-]{1,40})$/i', $code, $m)) {
            return null;
        }
        $given = strtoupper((string)preg_replace('/[^0-9A-F]/i', '', $m[2]));
        $secret = self::secret(false);
        if ($secret === '' || strlen($given) !== self::LENGTH) {
            return null;
        }
        $record = $DB->get_record('local_btiportal_certificate', ['id' => (int)$m[1]]);
        return $record && hash_equals(self::hash($record, $secret), $given) ? $record : null;
    }
}
