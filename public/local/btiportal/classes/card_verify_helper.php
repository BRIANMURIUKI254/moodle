<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Codes that let anyone holding a digital ID card confirm it against Moodle.
 *
 * The answer always reflects the person's status now, so a card stops passing
 * when they leave, however old the picture or printout of it is.
 */
class card_verify_helper {
    private static function data(int $userid): string {
        return 'card|' . $userid;
    }

    public static function code(int $userid): string {
        return $userid . '-' . certificate_verify_helper::sign(self::data($userid), true);
    }

    /** The account behind a code, or null when the code or the account is not valid. */
    public static function find(string $code): ?\stdClass {
        global $DB;
        [$userid, $given] = certificate_verify_helper::parse($code);
        if ($userid <= 0 || !certificate_verify_helper::matches(self::data($userid), $given)) {
            return null;
        }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
        return $user && !isguestuser($user) ? $user : null;
    }

    /**
     * What a stranger may see: enough to match the card, no contact details, and
     * no reason when the person is not current.
     *
     * @return array{name:string,idnumber:string,role:string,current:bool,photo:bool}
     */
    public static function details(\stdClass $user): array {
        $role = portal_role_helper::resolve_for_user((int)$user->id)['portalrole'];
        $idnumber = trim((string)$user->idnumber);
        return [
            'name' => fullname($user),
            // Same rule as the card: generated MDL-1 style numbers are not shown.
            'idnumber' => $idnumber !== '' && !preg_match('/^MDL-\d+$/i', $idnumber) ? $idnumber : (string)$user->username,
            'role' => $role,
            'current' => $role !== 'student' || self::is_current_student((int)$user->id),
            'photo' => self::photo($user) !== null,
        ];
    }

    private static function is_current_student(int $userid): bool {
        $profile = student_profile_helper::get_by_userid($userid);
        if (!$profile) {
            return student_profile_helper::has_course_student_role($userid);
        }
        return $profile['status'] === 'active'
            && in_array($profile['academicstatus'], ['active', 'probation'], true)
            && !in_array($profile['admissionstatus'], ['pending', 'deferred', 'withdrawn', 'completed'], true);
    }

    /** Uploaded profile picture, or null when there is only the default one. */
    public static function photo(\stdClass $user): ?\stored_file {
        if ((int)$user->picture <= 0) {
            return null;
        }
        $context = \context_user::instance((int)$user->id, IGNORE_MISSING);
        if (!$context) {
            return null;
        }
        foreach (['f3.jpg', 'f3.png', 'f1.jpg', 'f1.png'] as $name) {
            $file = get_file_storage()->get_file($context->id, 'user', 'icon', 0, '/', $name);
            if ($file && !$file->is_directory()) {
                return $file;
            }
        }
        return null;
    }
}
