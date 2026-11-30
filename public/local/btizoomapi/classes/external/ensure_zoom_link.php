<?php
namespace local_btizoomapi\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btizoomapi\zoom_link_helper;

/**
 * Ensure a Zoom join URL exists for a Moodle course section (portal course unit).
 * Creates a recurring no-fixed-time Zoom activity in that section when missing.
 */
class ensure_zoom_link extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Moodle course id'),
            'sectionid' => new external_value(
                PARAM_INT,
                'Moodle course section id (0 = auto: first topic, or General for programme courses)',
                VALUE_DEFAULT,
                0
            ),
            'name' => new external_value(
                PARAM_TEXT,
                'Optional Zoom activity display name (defaults to section / unit name)',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    public static function execute(int $courseid, int $sectionid, string $name = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'sectionid' => $sectionid,
            'name' => $name,
        ]);
        $courseid = (int) $params['courseid'];
        $sectionid = (int) $params['sectionid'];
        $name = (string) $params['name'];

        if (!isloggedin() || isguestuser()) {
            throw new \moodle_exception('noguest');
        }

        if ($courseid <= 1) {
            throw new \invalid_parameter_exception('courseid is required to generate a Zoom link');
        }
        if ($sectionid <= 0) {
            $sectionid = zoom_link_helper::resolve_section_for_zoom($courseid);
        }
        if ($sectionid <= 0) {
            throw new \invalid_parameter_exception('Could not resolve a Moodle section for this course');
        }

        $course = get_course($courseid);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        require_capability('local/btizoomapi:ensurezoomlink', $context);
        require_capability('mod/zoom:addinstance', $context);

        try {
            return zoom_link_helper::ensure($courseid, $sectionid, $name);
        } catch (\invalid_parameter_exception $e) {
            throw $e;
        } catch (\moodle_exception $e) {
            $msg = trim((string) $e->getMessage());
            throw new \invalid_parameter_exception(
                $msg !== '' && $msg !== 'Error occurred' ? $msg : 'Zoom could not be created. Check Zoom configuration in Moodle.'
            );
        } catch (\Throwable $e) {
            $msg = trim($e->getMessage());
            throw new \invalid_parameter_exception(
                $msg !== '' ? $msg : 'Unexpected error while creating Zoom.'
            );
        }
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure(zoom_link_helper::result_structure_keys());
    }
}
