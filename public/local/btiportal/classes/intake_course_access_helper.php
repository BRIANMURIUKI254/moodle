<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Cohort-based Moodle course access and per-intake course groups for shared unit shells.
 */
class intake_course_access_helper {
  /**
   * Add user to a Moodle cohort when configured on the admissions intake.
   */
  public static function ensure_moodle_cohort_membership(int $userid, int $moodlecohortid): void {
    global $DB, $CFG;

    if ($userid <= 0 || $moodlecohortid <= 0) {
      return;
    }
    require_once($CFG->dirroot . '/cohort/lib.php');
    if (!$DB->record_exists('cohort', ['id' => $moodlecohortid])) {
      return;
    }
    if (!cohort_is_member($moodlecohortid, $userid)) {
      cohort_add_member($moodlecohortid, $userid);
    }
  }

  /**
   * After pathway enrolment: cohort sync instances on unit courses, Moodle group membership.
   *
   * @return array{cohortsynced:int,groupsjoined:int,courses:list}
   */
  public static function sync_for_student(int $userid): array {
    global $CFG;

    if ($userid <= 0) {
      return ['cohortsynced' => 0, 'groupsjoined' => 0, 'courses' => []];
    }
    if (fees_gate_helper::is_enabled()
      && fees_gate_helper::is_subject_to_gate($userid)
      && !student_fees_helper::is_paid($userid)) {
      return ['cohortsynced' => 0, 'groupsjoined' => 0, 'courses' => []];
    }

    $profile = student_profile_helper::get_by_userid($userid);
    if (!$profile) {
      return ['cohortsynced' => 0, 'groupsjoined' => 0, 'courses' => []];
    }

    $intakeid = student_intake_helper::resolve_programme_cohort_id($userid, $profile);
    if ($intakeid <= 0) {
      return ['cohortsynced' => 0, 'groupsjoined' => 0, 'courses' => []];
    }
    $intake = programme_cohort_helper::get($intakeid);
    if (!$intake) {
      return ['cohortsynced' => 0, 'groupsjoined' => 0, 'courses' => []];
    }

    $moodlecohortid = (int)($intake['moodlecohortid'] ?? 0);
    if ($moodlecohortid > 0) {
      self::ensure_moodle_cohort_membership($userid, $moodlecohortid);
    }

    $courseidmap = [];
    foreach (student_assessment_entitlement_helper::entitled_course_ids($userid) as $cid) {
      $cid = (int)$cid;
      if ($cid > 1) {
        $courseidmap[$cid] = true;
      }
    }
    foreach (student_course_access_helper::pathway_units($userid) as $unit) {
      $cid = (int)($unit['moodlecourseid'] ?? 0);
      if ($cid > 1) {
        $courseidmap[$cid] = true;
      }
    }

    $cohortsynced = 0;
    $groupsjoined = 0;
    $touched = [];
    foreach (array_keys($courseidmap) as $courseid) {
      $courseid = (int)$courseid;
      if ($courseid <= 1) {
        continue;
      }
      if ($moodlecohortid > 0 && self::ensure_cohort_sync_enrolment($courseid, $moodlecohortid)) {
        $cohortsynced++;
      }
      if (self::ensure_intake_group_membership($userid, $courseid, $intakeid, (string)$intake['name'])) {
        $groupsjoined++;
      }
      $touched[] = $courseid;
    }

    require_once($CFG->dirroot . '/enrol/cohort/locallib.php');
    if ($moodlecohortid > 0 && function_exists('enrol_cohort_sync')) {
      $existingue = self::list_cohort_user_enrolment_ids($userid, $moodlecohortid);
      $trace = new \null_progress_trace();
      foreach ($touched as $courseid) {
          \enrol_cohort_sync($trace, (int)$courseid);
      }
      $trace->finished();
      $intakestart = (int)($intake['startdate'] ?? 0);
      if ($intakestart > 0) {
        self::apply_intake_start_to_new_cohort_enrolments($userid, $moodlecohortid, $intakestart, $existingue);
      }
    }

    return [
      'cohortsynced' => $cohortsynced,
      'groupsjoined' => $groupsjoined,
      'courses' => $touched,
    ];
  }

  /**
   * Ensure a cohort-sync enrolment instance exists on the Moodle course.
   */
  public static function ensure_cohort_sync_enrolment(int $courseid, int $moodlecohortid): bool {
    global $DB, $CFG;

    if ($courseid <= 1 || $moodlecohortid <= 0) {
      return false;
    }
    if (!$DB->record_exists('course', ['id' => $courseid])) {
      return false;
    }

    require_once($CFG->dirroot . '/enrol/cohort/lib.php');
    $plugin = enrol_get_plugin('cohort');
    if (!$plugin) {
      return false;
    }

    $existing = $DB->get_record('enrol', [
      'courseid' => $courseid,
      'enrol' => 'cohort',
      'customint1' => $moodlecohortid,
    ]);
    if ($existing) {
      if ((int)$existing->status !== ENROL_INSTANCE_ENABLED) {
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['id' => (int)$existing->id]);
      }
      return true;
    }

    $role = $DB->get_record('role', ['shortname' => 'student']);
    $roleid = $role ? (int)$role->id : 0;
    $course = get_course($courseid);
    $plugin->add_instance($course, [
      'customint1' => $moodlecohortid,
      'roleid' => $roleid,
      'status' => ENROL_INSTANCE_ENABLED,
    ]);
    return true;
  }

  /**
   * Create/join a Moodle group per intake inside a shared unit course.
   */
  public static function ensure_intake_group_membership(
    int $userid,
    int $courseid,
    int $programmecohortid,
    string $intakename
  ): bool {
    global $DB, $CFG;

    if ($userid <= 0 || $courseid <= 1 || $programmecohortid <= 0) {
      return false;
    }
    if (!$DB->record_exists('course', ['id' => $courseid])) {
      return false;
    }

    require_once($CFG->dirroot . '/group/lib.php');
    $idnumber = 'btiportal:intake:' . $programmecohortid;
    $group = $DB->get_record('groups', ['courseid' => $courseid, 'idnumber' => $idnumber]);
    if (!$group) {
      $label = trim($intakename) !== '' ? trim($intakename) : ('Intake #' . $programmecohortid);
      $groupid = groups_create_group((object)[
        'courseid' => $courseid,
        'name' => substr($label, 0, 254),
        'idnumber' => $idnumber,
      ]);
    } else {
      $groupid = (int)$group->id;
    }
    if ($groupid <= 0) {
      return false;
    }
    if (!groups_is_member($groupid, $userid)) {
      groups_add_member($groupid, $userid);
    }
    return true;
  }

  /**
   * @return list<int> user_enrolments.id values for cohort-sync instances
   */
  private static function list_cohort_user_enrolment_ids(int $userid, int $moodlecohortid): array {
    global $DB;
    if ($userid <= 0 || $moodlecohortid <= 0) {
      return [];
    }
    $records = $DB->get_records_sql(
      "SELECT ue.id
         FROM {user_enrolments} ue
         JOIN {enrol} e ON e.id = ue.enrolid
        WHERE ue.userid = ?
          AND e.enrol = 'cohort'
          AND e.customint1 = ?",
      [$userid, $moodlecohortid]
    );
    return array_map(static fn($r) => (int)$r->id, $records);
  }

  /**
   * Set timestart on cohort enrolments created during sync only (does not alter existing rows).
   */
  private static function apply_intake_start_to_new_cohort_enrolments(
    int $userid,
    int $moodlecohortid,
    int $intakestart,
    array $existingenrolmentids
  ): void {
    global $DB, $CFG;

    if ($userid <= 0 || $moodlecohortid <= 0 || $intakestart <= 0) {
      return;
    }
    require_once($CFG->dirroot . '/enrol/cohort/lib.php');
    $plugin = enrol_get_plugin('cohort');
    if (!$plugin) {
      return;
    }

    $existing = array_flip(array_map('intval', $existingenrolmentids));
    $records = $DB->get_records_sql(
      "SELECT ue.id, ue.enrolid, ue.timestart, ue.timeend
         FROM {user_enrolments} ue
         JOIN {enrol} e ON e.id = ue.enrolid
        WHERE ue.userid = ?
          AND e.enrol = 'cohort'
          AND e.customint1 = ?",
      [$userid, $moodlecohortid]
    );
    foreach ($records as $ue) {
      $ueid = (int)$ue->id;
      if (isset($existing[$ueid])) {
        continue;
      }
      if ((int)$ue->timestart > 0) {
        continue;
      }
      $instance = $DB->get_record('enrol', ['id' => (int)$ue->enrolid]);
      if (!$instance) {
        continue;
      }
      $plugin->update_user_enrol(
        $instance,
        $userid,
        ENROL_USER_ACTIVE,
        $intakestart,
        (int)$ue->timeend
      );
    }
  }
}