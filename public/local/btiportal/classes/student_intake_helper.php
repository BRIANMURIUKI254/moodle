<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Links admissions intakes (local_btiportal_programme_cohort) to student placement and delivery.
 */
class student_intake_helper {
  /**
   * programme_cohort row id stored on the student profile (0 = unset).
   */
  public static function resolve_programme_cohort_id(int $userid, ?array $profile = null): int {
    if ($profile === null) {
      $profile = student_profile_helper::get_by_userid($userid);
    }
    if (!$profile) {
      return 0;
    }
    $stored = (int)($profile['programmecohortid'] ?? 0);
    if ($stored > 0 && programme_cohort_helper::get($stored)) {
      return $stored;
    }
    return self::guess_programme_cohort_id_from_label($profile);
  }

  /**
   * @param array $profile formatted student profile
   */
  public static function guess_programme_cohort_id_from_label(array $profile): int {
    global $DB;

    $programmeid = (int)($profile['programmeid'] ?? 0);
    $label = trim((string)($profile['intake'] ?? ''));
    if ($programmeid <= 0 || $label === '' || !programme_cohort_helper::table_exists()) {
      return 0;
    }
    $rows = programme_cohort_helper::list_for_programme($programmeid, false);
    foreach ($rows as $row) {
      if (strcasecmp(trim((string)$row['name']), $label) === 0) {
        return (int)$row['id'];
      }
    }
    return 0;
  }

  /**
   * Curriculum used for delivery: intake override when configured, else profile curriculum.
   */
  public static function effective_curriculum_id(array $profile): int {
    $intakeid = (int)($profile['programmecohortid'] ?? 0);
    if ($intakeid <= 0) {
      $intakeid = self::guess_programme_cohort_id_from_label($profile);
    }
    if ($intakeid > 0) {
      global $DB;
      if (programme_cohort_helper::table_exists()
        && $DB->get_manager()->field_exists('local_btiportal_programme_cohort', 'curriculumid')) {
        $cid = (int)$DB->get_field('local_btiportal_programme_cohort', 'curriculumid', ['id' => $intakeid]);
        if ($cid > 0) {
          return $cid;
        }
      }
    }
    return (int)($profile['curriculumid'] ?? 0);
  }

  /**
   * Apply intake row defaults to a placement payload (profile create/update).
   *
   * @param array<string,mixed> $placement
   * @return array<string,mixed>
   */
  public static function merge_intake_into_placement(array $placement, int $programmecohortid): array {
    if ($programmecohortid <= 0) {
      return $placement;
    }
    $intake = programme_cohort_helper::get($programmecohortid);
    if (!$intake) {
      return $placement;
    }
    $programmeid = (int)($placement['programmeid'] ?? 0);
    if ($programmeid > 0 && (int)$intake['programmeid'] !== $programmeid) {
      return $placement;
    }

    $placement['programmecohortid'] = $programmecohortid;
    if (trim((string)($intake['name'] ?? '')) !== '') {
      $placement['intake'] = trim((string)$intake['name']);
    }
    if ((int)($placement['academicyearid'] ?? 0) <= 0 && (int)$intake['academicyearid'] > 0) {
      $placement['academicyearid'] = (int)$intake['academicyearid'];
    }
    if ((int)($placement['semesterid'] ?? 0) <= 0 && (int)$intake['semesterid'] > 0) {
      $placement['semesterid'] = (int)$intake['semesterid'];
    }
    if (trim((string)($placement['deliverymode'] ?? '')) === '' && trim((string)($intake['deliverymode'] ?? '')) !== '') {
      $placement['deliverymode'] = strtolower(trim((string)$intake['deliverymode']));
    }

    global $DB;
    if ($DB->get_manager()->field_exists('local_btiportal_programme_cohort', 'curriculumid')) {
      $curriculumid = (int)$DB->get_field('local_btiportal_programme_cohort', 'curriculumid', ['id' => $programmecohortid]);
      if ($curriculumid > 0) {
        $placement['curriculumid'] = $curriculumid;
      }
    }

    $curriculumyearid = (int)($placement['curriculumyearid'] ?? 0);
    if ($curriculumyearid > 0 && (int)($placement['curriculumsemesterid'] ?? 0) <= 0) {
      $initialsem = student_delivery_plan_helper::initial_curriculum_semester_id($curriculumyearid);
      if ($initialsem > 0) {
        $placement['curriculumsemesterid'] = $initialsem;
      }
    }

    $moodlecohortid = (int)($intake['moodlecohortid'] ?? 0);
    if ($moodlecohortid > 0 && !empty($placement['userid'])) {
      intake_course_access_helper::ensure_moodle_cohort_membership((int)$placement['userid'], $moodlecohortid);
    }

    return $placement;
  }

  /**
   * Admissions intake start (unix). Returns 0 when profile programmecohortid is unset — no intake gating.
   */
  public static function get_class_start_for_student(int $userid): int {
    $profile = student_profile_helper::get_by_userid($userid);
    if (!$profile || (int)($profile['programmecohortid'] ?? 0) <= 0) {
      return 0;
    }
    $intake = programme_cohort_helper::get((int)$profile['programmecohortid']);
    if (!$intake) {
      return 0;
    }
    return (int)($intake['startdate'] ?? 0);
  }

  /**
   * Optional Moodle course start for a pathway/delivery unit row.
   */
  public static function unit_own_class_start(array $unit): int {
    global $DB;
    $courseid = (int)($unit['moodlecourseid'] ?? $unit['courseid'] ?? 0);
    if ($courseid <= 1) {
      return 0;
    }
    $start = (int)$DB->get_field('course', 'startdate', ['id' => $courseid]);
    return $start > 0 ? $start : 0;
  }

  /**
   * @return array{effective_start:int,not_started:int}
   */
  public static function class_start_fields_for_unit(int $userid, array $unit): array {
    $profile = student_profile_helper::get_by_userid($userid);
    if (!$profile || (int)($profile['programmecohortid'] ?? 0) <= 0) {
      return [];
    }
    $intakestart = self::get_class_start_for_student($userid);
    $ownstart = self::unit_own_class_start($unit);
    $effective = max($intakestart, $ownstart);
    if ($effective <= 0) {
      return [
        'effective_start' => 0,
        'not_started' => 0,
      ];
    }
    $now = time();
    return [
      'effective_start' => $effective,
      'not_started' => ($effective > $now) ? 1 : 0,
    ];
  }

  /**
   * Timetable session: honour unit effective start and block sessions before intake start.
   *
   * @param array $entry formatted timetable row
   */
  public static function annotate_timetable_entry_class_start(int $userid, array $entry): array {
    $unit = [
      'courseunitid' => (int)($entry['courseunitid'] ?? 0),
      'moodlecourseid' => (int)($entry['moodlecourseid'] ?? 0),
    ];
    $startfields = self::class_start_fields_for_unit($userid, $unit);
    if (!$startfields) {
      return $entry;
    }
    $entry = array_merge($entry, $startfields);
    $intakestart = self::get_class_start_for_student($userid);
    if ($intakestart > 0) {
      $sessiondate = (int)($entry['sessiondate'] ?? 0);
      if ($sessiondate > 0 && $sessiondate < $intakestart) {
        $entry['not_started'] = 1;
        $entry['sessiondate'] = $intakestart;
        if ((int)($entry['effective_start'] ?? 0) < $intakestart) {
          $entry['effective_start'] = $intakestart;
        }
      }
    }
    return $entry;
  }

  /**
   * @param list<array> $units
   * @return list<array>
   */
  public static function sort_units_by_effective_start(array $units): array {
    usort($units, static function (array $a, array $b): int {
      $ea = (int)($a['effective_start'] ?? 0);
      $eb = (int)($b['effective_start'] ?? 0);
      $oa = $ea > 0 ? $ea : PHP_INT_MAX;
      $ob = $eb > 0 ? $eb : PHP_INT_MAX;
      if ($oa !== $ob) {
        return $oa <=> $ob;
      }
      if ((int)($a['sessiondate'] ?? 0) !== (int)($b['sessiondate'] ?? 0)) {
        return (int)($a['sessiondate'] ?? 0) <=> (int)($b['sessiondate'] ?? 0);
      }
      if ((int)($a['starttime'] ?? 0) !== (int)($b['starttime'] ?? 0)) {
        return (int)($a['starttime'] ?? 0) <=> (int)($b['starttime'] ?? 0);
      }
      if (($a['yearofstudy'] ?? 0) !== ($b['yearofstudy'] ?? 0)) {
        return (int)($a['yearofstudy'] ?? 0) <=> (int)($b['yearofstudy'] ?? 0);
      }
      if (($a['semestersequence'] ?? 0) !== ($b['semestersequence'] ?? 0)) {
        return (int)($a['semestersequence'] ?? 0) <=> (int)($b['semestersequence'] ?? 0);
      }
      return strcmp((string)($a['code'] ?? ''), (string)($b['code'] ?? ''));
    });
    return $units;
  }

  /**
   * @return array<string,\core_external\external_value>
   */
  public static function class_start_structure_keys(): array {
    return [
      'effective_start' => new \core_external\external_value(PARAM_INT, 'Unix when the class becomes available', VALUE_OPTIONAL),
      'not_started' => new \core_external\external_value(PARAM_INT, '1 when effective_start is in the future', VALUE_OPTIONAL),
    ];
  }
}