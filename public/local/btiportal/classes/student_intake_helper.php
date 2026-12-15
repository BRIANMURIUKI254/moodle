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
}