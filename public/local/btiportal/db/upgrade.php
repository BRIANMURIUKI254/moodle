<?php
defined('MOODLE_INTERNAL') || die();

/**
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_btiportal_upgrade($oldversion) {
    global $DB, $CFG;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026071601) {
        $fn = 'local_btiportal_authorize_portal_user';
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        if ($service
            && $DB->record_exists('external_functions', ['name' => $fn])
            && !$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])
        ) {
            $DB->insert_record('external_services_functions', (object) [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ]);
        }

        upgrade_plugin_savepoint(true, 2026071601, 'local', 'btiportal');
    }

    if ($oldversion < 2026071701) {
        // 1) local_btiportal_unit mapping table.
        $table = $CFG->prefix . 'local_btiportal_unit';
        $exists = $DB->record_exists_sql(
            'SELECT 1
               FROM information_schema.tables
              WHERE table_schema = DATABASE()
                AND table_name = ?',
            [$table]
        );

        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    courseid INT NOT NULL,
                    sectionid INT NOT NULL,
                    teacheruserid INT NOT NULL,
                    timecreated INT NOT NULL,
                    UNIQUE KEY unit_course_section (courseid, sectionid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        // 2) Ensure unit mapping function is on the main bti_portal_api service.
        $fn = 'local_btiportal_ensure_unit_teacher';
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        if ($service
            && $DB->record_exists('external_functions', ['name' => $fn])
            && !$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])
        ) {
            $DB->insert_record('external_services_functions', (object) [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ]);
        }

        upgrade_plugin_savepoint(true, 2026071701, 'local', 'btiportal');
    }

    if ($oldversion < 2026071801) {
        $fn = 'local_btiportal_ensure_unit_teacher';
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        if ($service
            && !$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])
        ) {
            $DB->insert_record('external_services_functions', (object) [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ]);
        }

        upgrade_plugin_savepoint(true, 2026071801, 'local', 'btiportal');
    }

    if ($oldversion < 2026071901) {
        $fns = [
            'local_btiportal_get_unit_teachers',
            'local_btiportal_get_my_teaching_sections',
        ];
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        if ($service) {
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026071901, 'local', 'btiportal');
    }

    if ($oldversion < 2026071902) {
        $fn = 'local_btiportal_change_own_password';
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        if ($service
            && !$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])
        ) {
            $DB->insert_record('external_services_functions', (object) [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ]);
        }

        upgrade_plugin_savepoint(true, 2026071902, 'local', 'btiportal');
    }

    if ($oldversion < 2026072017) {
        // Register new unit management WS functions on the portal API service.
        // Version bumps 2026072014–2016 shipped code + services.php entries but
        // never ran an upgrade step, so external_functions / bti_portal_api were
        // out of sync and calls failed with "Can't find data record in database".
        $fns = [
            'local_btiportal_remove_unit_teacher',
            'local_btiportal_delete_course_unit',
            'local_btiportal_create_course_unit',
        ];
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        if ($service) {
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        // Also attach to the plugin's own service if present (shortname is bti_portal_api).
        $localservice = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        if ($localservice) {
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $localservice->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $localservice->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026072017, 'local', 'btiportal');
    }

    if ($oldversion < 2026072018) {
        $fns = [
            'local_btiportal_get_password_policy',
            'local_btiportal_change_own_password',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026072018, 'local', 'btiportal');
    }

    if ($oldversion < 2026072019) {
        $announcements = $CFG->prefix . 'local_btiportal_announcement';
        $recordings = $CFG->prefix . 'local_btiportal_recording';

        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$announcements]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$announcements} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    courseid BIGINT NOT NULL,
                    authorid BIGINT NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    body LONGTEXT NOT NULL,
                    eventid BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    KEY courseid_idx (courseid),
                    KEY authorid_idx (authorid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$recordings]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$recordings} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    courseid BIGINT NOT NULL,
                    authorid BIGINT NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    type VARCHAR(20) NOT NULL DEFAULT 'class',
                    sessiondate VARCHAR(32) NOT NULL,
                    description LONGTEXT NOT NULL,
                    link LONGTEXT,
                    filename VARCHAR(255),
                    timecreated BIGINT NOT NULL,
                    KEY courseid_idx (courseid),
                    KEY authorid_idx (authorid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $fns = [
            'local_btiportal_create_course_calendar_events',
            'local_btiportal_publish_announcement',
            'local_btiportal_get_announcements',
            'local_btiportal_publish_recording',
            'local_btiportal_get_recordings',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026072019, 'local', 'btiportal');
    }

    if ($oldversion < 2026072020) {
        $events = $CFG->prefix . 'local_btiportal_event';
        $resources = $CFG->prefix . 'local_btiportal_resource';
        $completions = $CFG->prefix . 'local_btiportal_resource_completion';

        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$events]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$events} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    courseid BIGINT NOT NULL,
                    authorid BIGINT NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    body LONGTEXT NOT NULL,
                    timestart BIGINT NOT NULL,
                    timeduration BIGINT NOT NULL DEFAULT 0,
                    eventid BIGINT NOT NULL DEFAULT 0,
                    imageurl LONGTEXT,
                    filename VARCHAR(255),
                    timecreated BIGINT NOT NULL,
                    KEY courseid_idx (courseid),
                    KEY timestart_idx (timestart)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$resources]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$resources} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    courseid BIGINT NOT NULL,
                    sectionid BIGINT NOT NULL DEFAULT 0,
                    authorid BIGINT NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    description LONGTEXT,
                    link LONGTEXT,
                    filename VARCHAR(255),
                    timecreated BIGINT NOT NULL,
                    KEY courseid_idx (courseid),
                    KEY sectionid_idx (sectionid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$completions]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$completions} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    resourceid BIGINT NOT NULL,
                    userid BIGINT NOT NULL,
                    timecreated BIGINT NOT NULL,
                    UNIQUE KEY resource_user_uq (resourceid, userid),
                    KEY userid_idx (userid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $fns = [
            'local_btiportal_publish_event',
            'local_btiportal_get_events',
            'local_btiportal_publish_resource',
            'local_btiportal_get_resources',
            'local_btiportal_set_resource_completion',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026072020, 'local', 'btiportal');
    }

    if ($oldversion < 2026072021) {
        $certs = $CFG->prefix . 'local_btiportal_certificate';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$certs]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$certs} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    userid BIGINT NOT NULL,
                    courseid BIGINT NOT NULL,
                    studentname VARCHAR(255) NOT NULL,
                    coursename VARCHAR(255) NOT NULL,
                    coursecode VARCHAR(100) NOT NULL DEFAULT '',
                    completedat BIGINT NOT NULL,
                    fileurl LONGTEXT,
                    filename VARCHAR(255),
                    timecreated BIGINT NOT NULL,
                    UNIQUE KEY user_course_uq (userid, courseid),
                    KEY courseid_idx (courseid),
                    KEY userid_idx (userid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $fns = [
            'local_btiportal_get_certificates',
            'local_btiportal_ensure_certificate',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026072021, 'local', 'btiportal');
    }

    if ($oldversion < 2026072200) {
        $table = $CFG->prefix . 'local_btiportal_unit';
        $col = $DB->get_records_sql("SHOW COLUMNS FROM {$table} LIKE 'zoomcmid'");
        if (!$col) {
            $DB->execute("ALTER TABLE {$table} ADD COLUMN zoomcmid BIGINT NOT NULL DEFAULT 0 AFTER teacheruserid");
        }

        external_update_descriptions('local_btiportal');

        $fn = 'local_btiportal_set_unit_zoom_cmid';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])) {
                $DB->insert_record('external_services_functions', (object) [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ]);
            }
        }

        upgrade_plugin_savepoint(true, 2026072200, 'local', 'btiportal');
    }

    if ($oldversion < 2026072300) {
        $table = $CFG->prefix . 'local_btiportal_unit_gradeitem';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    courseid BIGINT NOT NULL,
                    unitid BIGINT NOT NULL,
                    gradeitemid BIGINT NOT NULL,
                    itemmodule VARCHAR(100) NOT NULL DEFAULT '',
                    itemtype VARCHAR(30) NOT NULL DEFAULT '',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY course_unit_item_uq (courseid, unitid, gradeitemid),
                    KEY courseid_idx (courseid),
                    KEY unitid_idx (unitid),
                    KEY gradeitemid_idx (gradeitemid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        external_update_descriptions('local_btiportal');

        $fns = [
            'local_btiportal_get_unit_gradebook',
            'local_btiportal_submit_unit_grade',
            'local_btiportal_map_unit_grade_item',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026072300, 'local', 'btiportal');
    }

    if ($oldversion < 2026072301) {
        external_update_descriptions('local_btiportal');

        $fn = 'local_btiportal_create_document_assignment';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])) {
                $DB->insert_record('external_services_functions', (object) [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ]);
            }
        }

        upgrade_plugin_savepoint(true, 2026072301, 'local', 'btiportal');
    }

    if ($oldversion < 2026072302) {
        // Refresh the web-service definition for the online-text assignment flow.
        external_update_descriptions('local_btiportal');
        upgrade_plugin_savepoint(true, 2026072302, 'local', 'btiportal');
    }

    if ($oldversion < 2026072303) {
        $table = $CFG->prefix . 'local_btiportal_assignment_meta';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    assignmentid BIGINT NOT NULL,
                    courseid BIGINT NOT NULL,
                    unitid BIGINT NOT NULL,
                    category VARCHAR(20) NOT NULL,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY assignmentid_uq (assignmentid),
                    KEY courseid_idx (courseid),
                    KEY unitid_idx (unitid),
                    KEY category_idx (category)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        external_update_descriptions('local_btiportal');

        $fns = [
            'local_btiportal_get_assignment_meta',
            'local_btiportal_create_document_assignment',
            'local_btiportal_get_unit_gradebook',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026072303, 'local', 'btiportal');
    }

    if ($oldversion < 2026072304) {
        // Refresh get_unit_gradebook returns: groups + combinedaverages.
        external_update_descriptions('local_btiportal');
        upgrade_plugin_savepoint(true, 2026072304, 'local', 'btiportal');
    }

    if ($oldversion < 2026072500) {
        external_update_descriptions('local_btiportal');
        $fns = ['local_btiportal_save_portal_image'];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026072500, 'local', 'btiportal');
    }

    if ($oldversion < 2026072700) {
        // Register course_deleted observer (events.php) — no schema change.
        upgrade_plugin_savepoint(true, 2026072700, 'local', 'btiportal');
    }

    if ($oldversion < 2026072701) {
        // Premium certificate PDF renderer (certificate_pdf_helper) — no schema change.
        upgrade_plugin_savepoint(true, 2026072701, 'local', 'btiportal');
    }

    if ($oldversion < 2026072702) {
        // Certificate QR → portal /verify/certificate with real logo PDF.
        upgrade_plugin_savepoint(true, 2026072702, 'local', 'btiportal');
    }

    if ($oldversion < 2026072703) {
        $fn = 'local_btiportal_email_temporary_password';
        if (!$DB->record_exists('external_functions', ['name' => $fn])) {
            // services.php is re-read on upgrade; ensure function is linked to our service.
        }
        // btiportal_local was the old shortname; the canonical shortname is bti_portal_api.
        $apiservice = $DB->get_record('external_services', ['shortname' => 'bti_portal_api']);
        if ($apiservice && !$DB->record_exists('external_services_functions', [
            'externalserviceid' => $apiservice->id,
            'functionname' => $fn,
        ])) {
            $DB->insert_record('external_services_functions', (object) [
                'externalserviceid' => $apiservice->id,
                'functionname' => $fn,
            ]);
        }
        upgrade_plugin_savepoint(true, 2026072703, 'local', 'btiportal');
    }

    if ($oldversion < 2026072800) {
        $table = $CFG->prefix . 'local_btiportal_inactive_alert';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    courseid BIGINT NOT NULL,
                    userid BIGINT NOT NULL,
                    lastaccess BIGINT NOT NULL,
                    timenotified BIGINT NOT NULL,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY course_user_uq (courseid, userid),
                    KEY userid_idx (userid),
                    KEY lastaccess_idx (lastaccess)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        upgrade_plugin_savepoint(true, 2026072800, 'local', 'btiportal');
    }

    // ===== Phase 2 academic course data model (1.2.0) =====

    if ($oldversion < 2026080201) {
        $table = $CFG->prefix . 'local_btiportal_programme';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    code VARCHAR(50) NOT NULL,
                    name VARCHAR(255) NOT NULL,
                    description LONGTEXT,
                    departmentid BIGINT NOT NULL DEFAULT 0,
                    moodlecategoryid BIGINT NOT NULL DEFAULT 0,
                    status VARCHAR(20) NOT NULL DEFAULT 'active',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY programme_code_uq (code),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $table = $CFG->prefix . 'local_btiportal_curriculum';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    programmeid BIGINT NOT NULL,
                    code VARCHAR(50) NOT NULL,
                    name VARCHAR(255) NOT NULL,
                    version VARCHAR(50) NOT NULL,
                    description LONGTEXT,
                    status VARCHAR(20) NOT NULL DEFAULT 'draft',
                    effectivefrom BIGINT NOT NULL DEFAULT 0,
                    effectiveto BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY curriculum_prog_version_uq (programmeid, version),
                    KEY programmeid_idx (programmeid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        upgrade_plugin_savepoint(true, 2026080201, 'local', 'btiportal');
    }

    if ($oldversion < 2026080202) {
        $table = $CFG->prefix . 'local_btiportal_academic_year';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(100) NOT NULL,
                    code VARCHAR(50) NOT NULL,
                    startdate BIGINT NOT NULL,
                    enddate BIGINT NOT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'upcoming',
                    iscurrent TINYINT(1) NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY academic_year_name_uq (name),
                    KEY code_idx (code),
                    KEY iscurrent_idx (iscurrent),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $table = $CFG->prefix . 'local_btiportal_semester';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    academicyearid BIGINT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    code VARCHAR(50) NOT NULL,
                    sequence INT NOT NULL,
                    startdate BIGINT NOT NULL,
                    enddate BIGINT NOT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'upcoming',
                    iscurrent TINYINT(1) NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY semester_year_sequence_uq (academicyearid, sequence),
                    KEY academicyearid_idx (academicyearid),
                    KEY iscurrent_idx (iscurrent),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        upgrade_plugin_savepoint(true, 2026080202, 'local', 'btiportal');
    }

    if ($oldversion < 2026080203) {
        $table = $CFG->prefix . 'local_btiportal_course_unit';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    code VARCHAR(50) NOT NULL,
                    name VARCHAR(255) NOT NULL,
                    description LONGTEXT,
                    programmeid BIGINT NOT NULL,
                    curriculumid BIGINT NOT NULL,
                    yearofstudy INT NOT NULL,
                    semestersequence INT NOT NULL,
                    courseid BIGINT NOT NULL,
                    sectionid BIGINT NOT NULL,
                    credithours DECIMAL(6,2) NOT NULL,
                    unittype VARCHAR(20) NOT NULL DEFAULT 'core',
                    status VARCHAR(20) NOT NULL DEFAULT 'draft',
                    isrequired TINYINT(1) NOT NULL DEFAULT 1,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    createdby BIGINT NOT NULL DEFAULT 0,
                    modifiedby BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY course_unit_map_uq (curriculumid, courseid, sectionid),
                    UNIQUE KEY course_unit_code_uq (curriculumid, code),
                    KEY programmeid_idx (programmeid),
                    KEY courseid_idx (courseid),
                    KEY sectionid_idx (sectionid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        upgrade_plugin_savepoint(true, 2026080203, 'local', 'btiportal');
    }

    if ($oldversion < 2026080204) {
        $table = $CFG->prefix . 'local_btiportal_course_unit_prerequisite';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    courseunitid BIGINT NOT NULL,
                    prerequisitecourseunitid BIGINT NOT NULL,
                    timecreated BIGINT NOT NULL,
                    createdby BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY course_unit_prereq_uq (courseunitid, prerequisitecourseunitid),
                    KEY courseunitid_idx (courseunitid),
                    KEY prerequisitecourseunitid_idx (prerequisitecourseunitid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $table = $CFG->prefix . 'local_btiportal_course_unit_teacher';
        $exists = $DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        if (!$exists) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    courseunitid BIGINT NOT NULL,
                    userid BIGINT NOT NULL,
                    teachingrole VARCHAR(40) NOT NULL,
                    isprimary TINYINT(1) NOT NULL DEFAULT 0,
                    status VARCHAR(20) NOT NULL DEFAULT 'active',
                    assignedby BIGINT NOT NULL DEFAULT 0,
                    timeassigned BIGINT NOT NULL,
                    timeremoved BIGINT NOT NULL DEFAULT 0,
                    KEY courseunitid_idx (courseunitid),
                    KEY userid_idx (userid),
                    KEY status_idx (status),
                    KEY teachingrole_idx (teachingrole)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        upgrade_plugin_savepoint(true, 2026080204, 'local', 'btiportal');
    }

    if ($oldversion < 2026080205) {
        external_update_descriptions('local_btiportal');

        $fns = [
            'local_btiportal_create_programme',
            'local_btiportal_update_programme',
            'local_btiportal_get_programme',
            'local_btiportal_list_programmes',
            'local_btiportal_create_curriculum',
            'local_btiportal_update_curriculum',
            'local_btiportal_get_curriculum',
            'local_btiportal_list_curricula',
            'local_btiportal_create_academic_year',
            'local_btiportal_update_academic_year',
            'local_btiportal_get_academic_year',
            'local_btiportal_list_academic_years',
            'local_btiportal_create_semester',
            'local_btiportal_update_semester',
            'local_btiportal_get_semester',
            'local_btiportal_list_semesters',
            'local_btiportal_create_academic_course_unit',
            'local_btiportal_update_academic_course_unit',
            'local_btiportal_get_academic_course_unit',
            'local_btiportal_get_course_units_by_moodle_course',
            'local_btiportal_archive_academic_course_unit',
            'local_btiportal_add_course_unit_prerequisite',
            'local_btiportal_remove_course_unit_prerequisite',
            'local_btiportal_get_course_unit_prerequisites',
            'local_btiportal_assign_course_unit_teacher',
            'local_btiportal_update_course_unit_teacher',
            'local_btiportal_remove_course_unit_teacher',
            'local_btiportal_get_course_unit_teachers',
            'local_btiportal_set_primary_course_unit_teacher',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080205, 'local', 'btiportal');
    }

    // ===== Phase 3 academic catalogue (1.3.0) =====

    if ($oldversion < 2026080301) {
        $tableexists = function (string $table) use ($DB): bool {
            return (bool)$DB->record_exists_sql(
                'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            );
        };
        $columnexists = function (string $table, string $column) use ($DB): bool {
            return (bool)$DB->record_exists_sql(
                'SELECT 1 FROM information_schema.columns
                  WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                [$table, $column]
            );
        };

        $table = $CFG->prefix . 'local_btiportal_school';
        if (!$tableexists($table)) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    code VARCHAR(64) NOT NULL,
                    name VARCHAR(255) NOT NULL,
                    description LONGTEXT,
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY school_code_uq (code),
                    KEY code_idx (code),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $table = $CFG->prefix . 'local_btiportal_department';
        if (!$tableexists($table)) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    schoolid BIGINT NOT NULL,
                    code VARCHAR(64) NOT NULL,
                    name VARCHAR(255) NOT NULL,
                    description LONGTEXT,
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY department_code_uq (code),
                    KEY schoolid_idx (schoolid),
                    KEY code_idx (code),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        // Additive programme columns; existing Phase 2 rows keep their data.
        $table = $CFG->prefix . 'local_btiportal_programme';
        if ($tableexists($table)) {
            if (!$columnexists($table, 'awardtype')) {
                $DB->execute("ALTER TABLE {$table} ADD COLUMN awardtype VARCHAR(32) NOT NULL DEFAULT 'bachelor'");
            }
            if (!$columnexists($table, 'duration')) {
                $DB->execute("ALTER TABLE {$table} ADD COLUMN duration DECIMAL(5,1) NOT NULL DEFAULT 0");
            }
            if (!$columnexists($table, 'durationunit')) {
                $DB->execute("ALTER TABLE {$table} ADD COLUMN durationunit VARCHAR(16) NOT NULL DEFAULT 'years'");
            }
            if (!$columnexists($table, 'usermodified')) {
                $DB->execute("ALTER TABLE {$table} ADD COLUMN usermodified BIGINT NOT NULL DEFAULT 0");
            }
        }

        $table = $CFG->prefix . 'local_btiportal_curriculum_year';
        if (!$tableexists($table)) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    curriculumid BIGINT NOT NULL,
                    yearnumber INT NOT NULL,
                    name VARCHAR(255) NOT NULL,
                    description LONGTEXT,
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY curriculum_year_uq (curriculumid, yearnumber),
                    KEY curriculumid_idx (curriculumid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $table = $CFG->prefix . 'local_btiportal_curriculum_semester';
        if (!$tableexists($table)) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    curriculumyearid BIGINT NOT NULL,
                    semesternumber INT NOT NULL,
                    name VARCHAR(255) NOT NULL,
                    creditrequirement DECIMAL(6,2) NOT NULL DEFAULT 0,
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY curriculum_semester_uq (curriculumyearid, semesternumber),
                    KEY curriculumyearid_idx (curriculumyearid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $table = $CFG->prefix . 'local_btiportal_lecturer_dept';
        if (!$tableexists($table)) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    userid BIGINT NOT NULL,
                    departmentid BIGINT NOT NULL,
                    membershiprole VARCHAR(64) NOT NULL DEFAULT 'member',
                    isprimary TINYINT(1) NOT NULL DEFAULT 0,
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY lecturer_dept_uq (userid, departmentid),
                    KEY userid_idx (userid),
                    KEY departmentid_idx (departmentid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $table = $CFG->prefix . 'local_btiportal_student_profile';
        if (!$tableexists($table)) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    userid BIGINT NOT NULL,
                    schoolid BIGINT NOT NULL DEFAULT 0,
                    departmentid BIGINT NOT NULL DEFAULT 0,
                    programmeid BIGINT NOT NULL,
                    curriculumid BIGINT NOT NULL,
                    curriculumyearid BIGINT NOT NULL DEFAULT 0,
                    curriculumsemesterid BIGINT NOT NULL DEFAULT 0,
                    academicyearid BIGINT NOT NULL DEFAULT 0,
                    semesterid BIGINT NOT NULL DEFAULT 0,
                    admissiondate BIGINT NOT NULL DEFAULT 0,
                    admissionstatus VARCHAR(32) NOT NULL DEFAULT 'active',
                    academicstatus VARCHAR(32) NOT NULL DEFAULT 'active',
                    expectedcompletion BIGINT NOT NULL DEFAULT 0,
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY student_profile_user_uq (userid),
                    KEY programmeid_idx (programmeid),
                    KEY curriculumid_idx (curriculumid),
                    KEY academicyearid_idx (academicyearid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $table = $CFG->prefix . 'local_btiportal_staff_org';
        if (!$tableexists($table)) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    userid BIGINT NOT NULL,
                    schoolid BIGINT NOT NULL DEFAULT 0,
                    departmentid BIGINT NOT NULL DEFAULT 0,
                    isprimary TINYINT(1) NOT NULL DEFAULT 0,
                    jobtitle VARCHAR(255) NOT NULL DEFAULT '',
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    UNIQUE KEY staff_org_uq (userid, departmentid),
                    KEY userid_idx (userid),
                    KEY departmentid_idx (departmentid),
                    KEY schoolid_idx (schoolid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        external_update_descriptions('local_btiportal');

        $fns = [
            'local_btiportal_list_schools',
            'local_btiportal_get_school',
            'local_btiportal_create_school',
            'local_btiportal_update_school',
            'local_btiportal_list_departments',
            'local_btiportal_get_department',
            'local_btiportal_create_department',
            'local_btiportal_update_department',
            'local_btiportal_list_curriculum_years',
            'local_btiportal_create_curriculum_year',
            'local_btiportal_update_curriculum_year',
            'local_btiportal_list_curriculum_semesters',
            'local_btiportal_create_curriculum_semester',
            'local_btiportal_update_curriculum_semester',
            'local_btiportal_list_lecturer_departments',
            'local_btiportal_assign_lecturer_department',
            'local_btiportal_update_lecturer_department',
            'local_btiportal_remove_lecturer_department',
            'local_btiportal_get_student_academic_profile',
            'local_btiportal_set_student_academic_profile',
            'local_btiportal_list_programme_students',
            'local_btiportal_list_staff_org_assignments',
            'local_btiportal_assign_staff_org',
            'local_btiportal_update_staff_org',
            'local_btiportal_remove_staff_org',
            'local_btiportal_get_admin_academic_dashboard',
            'local_btiportal_list_academic_course_units',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080301, 'local', 'btiportal');
    }

    if ($oldversion < 2026080302) {
        // Refresh external service descriptions after academic dashboard / calendar integrity updates.
        external_update_descriptions('local_btiportal');
        upgrade_plugin_savepoint(true, 2026080302, 'local', 'btiportal');
    }

    if ($oldversion < 2026080303) {
        // Phase 25: student academic lifecycle history (placement transitions only; identity stays in Moodle).
        $tableexists = function (string $table) use ($DB): bool {
            return (bool)$DB->record_exists_sql(
                'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            );
        };

        $table = $CFG->prefix . 'local_btiportal_student_acad_hist';
        if (!$tableexists($table)) {
            $DB->execute("
                CREATE TABLE {$table} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    userid BIGINT NOT NULL,
                    actiontype VARCHAR(40) NOT NULL,
                    prevschoolid BIGINT NOT NULL DEFAULT 0,
                    prevdepartmentid BIGINT NOT NULL DEFAULT 0,
                    prevprogrammeid BIGINT NOT NULL DEFAULT 0,
                    prevcurriculumid BIGINT NOT NULL DEFAULT 0,
                    prevcurriculumyearid BIGINT NOT NULL DEFAULT 0,
                    prevcurriculumsemesterid BIGINT NOT NULL DEFAULT 0,
                    prevacademicyearid BIGINT NOT NULL DEFAULT 0,
                    prevsemesterid BIGINT NOT NULL DEFAULT 0,
                    prevacademicstatus VARCHAR(32) NOT NULL DEFAULT '',
                    newschoolid BIGINT NOT NULL DEFAULT 0,
                    newdepartmentid BIGINT NOT NULL DEFAULT 0,
                    newprogrammeid BIGINT NOT NULL DEFAULT 0,
                    newcurriculumid BIGINT NOT NULL DEFAULT 0,
                    newcurriculumyearid BIGINT NOT NULL DEFAULT 0,
                    newcurriculumsemesterid BIGINT NOT NULL DEFAULT 0,
                    newacademicyearid BIGINT NOT NULL DEFAULT 0,
                    newsemesterid BIGINT NOT NULL DEFAULT 0,
                    newacademicstatus VARCHAR(32) NOT NULL DEFAULT '',
                    effectivedate BIGINT NOT NULL DEFAULT 0,
                    expectedreturndate BIGINT NOT NULL DEFAULT 0,
                    reason TEXT,
                    notes TEXT,
                    approvalstatus VARCHAR(32) NOT NULL DEFAULT 'recorded',
                    approvedby BIGINT NOT NULL DEFAULT 0,
                    enrolmentpolicy VARCHAR(40) NOT NULL DEFAULT 'preserve',
                    enrolmentresult TEXT,
                    createdby BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    KEY userid_idx (userid),
                    KEY actiontype_idx (actiontype),
                    KEY effectivedate_idx (effectivedate),
                    KEY userid_action_idx (userid, actiontype)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        external_update_descriptions('local_btiportal');

        $fns = [
            'local_btiportal_get_student_academic_history',
            'local_btiportal_update_student_academic_placement',
            'local_btiportal_defer_student',
            'local_btiportal_return_student_from_deferral',
            'local_btiportal_transfer_student_programme',
            'local_btiportal_change_student_programme',
            'local_btiportal_withdraw_student',
            'local_btiportal_readmit_student',
            'local_btiportal_preview_enrolment_transition',
            'local_btiportal_list_lecturer_course_units',
            'local_btiportal_assign_lecturer_course_unit',
            'local_btiportal_update_lecturer_course_unit',
            'local_btiportal_remove_lecturer_course_unit',
            'local_btiportal_get_lecturer_workload',
            'local_btiportal_list_lecturer_moodle_courses',
            'local_btiportal_assign_lecturer_moodle_course',
            'local_btiportal_remove_lecturer_moodle_course',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080303, 'local', 'btiportal');
    }

    if ($oldversion < 2026080304) {
        // Phase 26: period fields on course unit teachers + enrolment operation history.
        $tableexists = function (string $table) use ($DB): bool {
            return (bool)$DB->record_exists_sql(
                'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            );
        };
        $columnexists = function (string $table, string $column) use ($DB): bool {
            return (bool)$DB->record_exists_sql(
                'SELECT 1 FROM information_schema.columns
                  WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                [$table, $column]
            );
        };

        $teachertable = $CFG->prefix . 'local_btiportal_course_unit_teacher';
        if ($tableexists($teachertable) && !$columnexists($teachertable, 'academicyearid')) {
            $DB->execute("ALTER TABLE {$teachertable}
                ADD COLUMN academicyearid BIGINT NOT NULL DEFAULT 0 AFTER status,
                ADD COLUMN semesterid BIGINT NOT NULL DEFAULT 0 AFTER academicyearid,
                ADD KEY academicyearid_idx (academicyearid),
                ADD KEY semesterid_idx (semesterid)");
        }

        $opstable = $CFG->prefix . 'local_btiportal_enrol_ops';
        if (!$tableexists($opstable)) {
            $DB->execute("
                CREATE TABLE {$opstable} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    userid BIGINT NOT NULL,
                    academicyearid BIGINT NOT NULL DEFAULT 0,
                    semesterid BIGINT NOT NULL DEFAULT 0,
                    operationtype VARCHAR(64) NOT NULL,
                    status VARCHAR(32) NOT NULL DEFAULT 'previewed',
                    summary LONGTEXT,
                    initiatedby BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    KEY userid_idx (userid),
                    KEY operationtype_idx (operationtype),
                    KEY academicyearid_idx (academicyearid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        external_update_descriptions('local_btiportal');

        $fns = [
            'local_btiportal_get_curriculum_delivery',
            'local_btiportal_list_curriculum_course_units',
            'local_btiportal_map_course_unit_moodle_course',
            'local_btiportal_remove_course_unit_moodle_course',
            'local_btiportal_get_student_delivery_plan',
            'local_btiportal_preview_student_academic_enrolment',
            'local_btiportal_execute_student_academic_enrolment',
            'local_btiportal_preview_student_semester_progression',
            'local_btiportal_progress_student_semester',
            'local_btiportal_preview_student_promotion',
            'local_btiportal_promote_student',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080304, 'local', 'btiportal');
    }

    if ($oldversion < 2026080305) {
        // Phase 27: elective groups/selections, progression rules, WS registration.
        $tableexists = function (string $table) use ($DB): bool {
            return (bool)$DB->record_exists_sql(
                'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            );
        };

        $grouptable = $CFG->prefix . 'local_btiportal_elective_group';
        if (!$tableexists($grouptable)) {
            $DB->execute("
                CREATE TABLE {$grouptable} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    curriculumid BIGINT NOT NULL,
                    yearofstudy BIGINT NOT NULL DEFAULT 0,
                    semestersequence BIGINT NOT NULL DEFAULT 0,
                    code VARCHAR(64) NOT NULL,
                    name VARCHAR(255) NOT NULL,
                    description LONGTEXT,
                    minselect BIGINT NOT NULL DEFAULT 1,
                    maxselect BIGINT NOT NULL DEFAULT 1,
                    mincredits DECIMAL(10,2) NOT NULL DEFAULT 0,
                    maxcredits DECIMAL(10,2) NOT NULL DEFAULT 0,
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY elective_group_code_uq (curriculumid, yearofstudy, semestersequence, code),
                    KEY curriculumid_idx (curriculumid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $groupunit = $CFG->prefix . 'local_btiportal_elective_group_unit';
        if (!$tableexists($groupunit)) {
            $DB->execute("
                CREATE TABLE {$groupunit} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    electivegroupid BIGINT NOT NULL,
                    courseunitid BIGINT NOT NULL,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY elective_group_unit_uq (electivegroupid, courseunitid),
                    KEY electivegroupid_idx (electivegroupid),
                    KEY courseunitid_idx (courseunitid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $seltables = $CFG->prefix . 'local_btiportal_student_elective_sel';
        if (!$tableexists($seltables)) {
            $DB->execute("
                CREATE TABLE {$seltables} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    userid BIGINT NOT NULL,
                    electivegroupid BIGINT NOT NULL,
                    courseunitid BIGINT NOT NULL,
                    academicyearid BIGINT NOT NULL DEFAULT 0,
                    semesterid BIGINT NOT NULL DEFAULT 0,
                    status VARCHAR(32) NOT NULL DEFAULT 'selected',
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY student_elective_sel_uq (userid, electivegroupid, courseunitid, academicyearid, semesterid),
                    KEY userid_idx (userid),
                    KEY electivegroupid_idx (electivegroupid),
                    KEY status_idx (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $ruletable = $CFG->prefix . 'local_btiportal_progression_rule';
        if (!$tableexists($ruletable)) {
            $DB->execute("
                CREATE TABLE {$ruletable} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    curriculumid BIGINT NOT NULL,
                    programmeid BIGINT NOT NULL DEFAULT 0,
                    academicyearid BIGINT NOT NULL DEFAULT 0,
                    curriculumyearid BIGINT NOT NULL DEFAULT 0,
                    curriculumsemesterid BIGINT NOT NULL DEFAULT 0,
                    actiontype VARCHAR(64) NOT NULL,
                    mincompletedunits BIGINT NOT NULL DEFAULT 0,
                    maxfailedunits BIGINT NOT NULL DEFAULT 999,
                    requiremanualapproval TINYINT NOT NULL DEFAULT 1,
                    status VARCHAR(32) NOT NULL DEFAULT 'active',
                    version BIGINT NOT NULL DEFAULT 1,
                    notes LONGTEXT,
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    KEY curriculumid_idx (curriculumid),
                    KEY actiontype_idx (actiontype),
                    KEY status_idx (status),
                    KEY version_idx (version)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        external_update_descriptions('local_btiportal');

        $fns = [
            'local_btiportal_list_elective_groups',
            'local_btiportal_create_elective_group',
            'local_btiportal_update_elective_group',
            'local_btiportal_add_elective_group_unit',
            'local_btiportal_remove_elective_group_unit',
            'local_btiportal_save_student_elective_selections',
            'local_btiportal_list_student_elective_selections',
            'local_btiportal_preview_delivery_for_placement',
            'local_btiportal_compare_academic_delivery',
            'local_btiportal_reconcile_student_enrolments',
            'local_btiportal_execute_enrolment_reconciliation',
            'local_btiportal_get_progression_eligibility',
            'local_btiportal_create_progression_rule',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080305, 'local', 'btiportal');
    }

    if ($oldversion < 2026080306) {
        // Phase 27 operational management: Department Leader fields, timetable, notifications, audit.
        $tableexists = function (string $table) use ($DB): bool {
            return (bool)$DB->record_exists_sql(
                'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            );
        };
        $columnexists = function (string $table, string $column) use ($DB): bool {
            return (bool)$DB->record_exists_sql(
                'SELECT 1 FROM information_schema.columns
                  WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                [$table, $column]
            );
        };

        $lectable = $CFG->prefix . 'local_btiportal_lecturer_dept';
        if ($tableexists($lectable) && !$columnexists($lectable, 'isdepartmentleader')) {
            $DB->execute("ALTER TABLE {$lectable}
                ADD COLUMN isdepartmentleader TINYINT(1) NOT NULL DEFAULT 0 AFTER isprimary,
                ADD COLUMN timestart BIGINT NOT NULL DEFAULT 0 AFTER isdepartmentleader,
                ADD COLUMN timeend BIGINT NOT NULL DEFAULT 0 AFTER timestart,
                ADD KEY isdepartmentleader_idx (isdepartmentleader)");
            // Backfill leadership from existing head/deputy_head membership roles.
            $DB->execute("UPDATE {$lectable}
                SET isdepartmentleader = 1, timestart = CASE WHEN timestart = 0 THEN timecreated ELSE timestart END
                WHERE status = 'active' AND membershiprole IN ('head', 'deputy_head')");
        }

        $titable = $CFG->prefix . 'local_btiportal_timetable';
        if (!$tableexists($titable)) {
            $DB->execute("
                CREATE TABLE {$titable} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    departmentid BIGINT NOT NULL,
                    programmeid BIGINT NOT NULL DEFAULT 0,
                    courseunitid BIGINT NOT NULL DEFAULT 0,
                    moodlecourseid BIGINT NOT NULL DEFAULT 0,
                    lecturerid BIGINT NOT NULL DEFAULT 0,
                    academicyearid BIGINT NOT NULL DEFAULT 0,
                    semesterid BIGINT NOT NULL DEFAULT 0,
                    sessiondate BIGINT NOT NULL,
                    starttime BIGINT NOT NULL,
                    endtime BIGINT NOT NULL,
                    room VARCHAR(128) NOT NULL DEFAULT '',
                    deliverymode VARCHAR(32) NOT NULL DEFAULT 'on_campus',
                    recurrence VARCHAR(64) NOT NULL DEFAULT '',
                    status VARCHAR(32) NOT NULL DEFAULT 'draft',
                    notes LONGTEXT,
                    eventid BIGINT NOT NULL DEFAULT 0,
                    overrideby BIGINT NOT NULL DEFAULT 0,
                    overridetime BIGINT NOT NULL DEFAULT 0,
                    overridereason VARCHAR(255) NOT NULL DEFAULT '',
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    KEY departmentid_idx (departmentid),
                    KEY lecturerid_idx (lecturerid),
                    KEY courseunitid_idx (courseunitid),
                    KEY sessiondate_idx (sessiondate),
                    KEY status_idx (status),
                    KEY moodlecourseid_idx (moodlecourseid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $notiftable = $CFG->prefix . 'local_btiportal_notification';
        if (!$tableexists($notiftable)) {
            $DB->execute("
                CREATE TABLE {$notiftable} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    authorid BIGINT NOT NULL DEFAULT 0,
                    title VARCHAR(255) NOT NULL,
                    body LONGTEXT,
                    scope VARCHAR(64) NOT NULL DEFAULT 'department',
                    departmentid BIGINT NOT NULL DEFAULT 0,
                    schoolid BIGINT NOT NULL DEFAULT 0,
                    programmeid BIGINT NOT NULL DEFAULT 0,
                    courseunitid BIGINT NOT NULL DEFAULT 0,
                    moodlecourseid BIGINT NOT NULL DEFAULT 0,
                    targetjson LONGTEXT,
                    status VARCHAR(32) NOT NULL DEFAULT 'draft',
                    timescheduled BIGINT NOT NULL DEFAULT 0,
                    timesent BIGINT NOT NULL DEFAULT 0,
                    deliverystatus VARCHAR(64) NOT NULL DEFAULT 'not_available',
                    deliverydetail VARCHAR(255) NOT NULL DEFAULT '',
                    usermodified BIGINT NOT NULL DEFAULT 0,
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    KEY departmentid_idx (departmentid),
                    KEY status_idx (status),
                    KEY authorid_idx (authorid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $auditable = $CFG->prefix . 'local_btiportal_op_audit';
        if (!$tableexists($auditable)) {
            $DB->execute("
                CREATE TABLE {$auditable} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    actorid BIGINT NOT NULL DEFAULT 0,
                    actorrole VARCHAR(64) NOT NULL DEFAULT '',
                    action VARCHAR(64) NOT NULL,
                    entitytype VARCHAR(64) NOT NULL DEFAULT '',
                    entityid BIGINT NOT NULL DEFAULT 0,
                    departmentid BIGINT NOT NULL DEFAULT 0,
                    beforestate LONGTEXT,
                    afterstate LONGTEXT,
                    result VARCHAR(32) NOT NULL DEFAULT 'success',
                    failurereason VARCHAR(255) NOT NULL DEFAULT '',
                    sourcemodule VARCHAR(64) NOT NULL DEFAULT 'local_btiportal',
                    timecreated BIGINT NOT NULL,
                    KEY actorid_idx (actorid),
                    KEY action_idx (action),
                    KEY departmentid_idx (departmentid),
                    KEY entity_idx (entitytype, entityid),
                    KEY timecreated_idx (timecreated)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        // Optional department scope on existing portal events/announcements.
        $eventtable = $CFG->prefix . 'local_btiportal_event';
        if ($tableexists($eventtable) && !$columnexists($eventtable, 'departmentid')) {
            $DB->execute("ALTER TABLE {$eventtable}
                ADD COLUMN departmentid BIGINT NOT NULL DEFAULT 0 AFTER courseid,
                ADD COLUMN scope VARCHAR(32) NOT NULL DEFAULT 'course' AFTER departmentid,
                ADD COLUMN status VARCHAR(32) NOT NULL DEFAULT 'published' AFTER scope,
                ADD KEY departmentid_idx (departmentid)");
        }
        $anntable = $CFG->prefix . 'local_btiportal_announcement';
        if ($tableexists($anntable) && !$columnexists($anntable, 'departmentid')) {
            $DB->execute("ALTER TABLE {$anntable}
                ADD COLUMN departmentid BIGINT NOT NULL DEFAULT 0 AFTER courseid,
                ADD COLUMN scope VARCHAR(32) NOT NULL DEFAULT 'course' AFTER departmentid,
                ADD COLUMN status VARCHAR(32) NOT NULL DEFAULT 'published' AFTER scope,
                ADD COLUMN timepublish BIGINT NOT NULL DEFAULT 0 AFTER status,
                ADD COLUMN timeexpire BIGINT NOT NULL DEFAULT 0 AFTER timepublish,
                ADD KEY departmentid_idx (departmentid)");
        }

        update_capabilities('local_btiportal');
        external_update_descriptions('local_btiportal');

        $fns = [
            'local_btiportal_list_timetable_entries',
            'local_btiportal_create_timetable_entry',
            'local_btiportal_update_timetable_entry',
            'local_btiportal_cancel_timetable_entry',
            'local_btiportal_list_operational_audit',
            'local_btiportal_get_operational_reports',
            'local_btiportal_list_operational_notifications',
            'local_btiportal_create_operational_notification',
            'local_btiportal_send_operational_notification',
            'local_btiportal_cancel_operational_notification',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080306, 'local', 'btiportal');
    }

    if ($oldversion < 2026080307) {
        $fns = ['local_btiportal_delete_moodle_course'];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080307, 'local', 'btiportal');
    }

    if ($oldversion < 2026080501) {
        $fns = [
            'local_btiportal_get_my_lecturer_workspace',
            'local_btiportal_list_my_timetable_entries',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080501, 'local', 'btiportal');
    }

    if ($oldversion < 2026080502) {
        // Lecturer self-read WS must not require system viewacademic (course teachers lack it).
        $fns = [
            'local_btiportal_get_my_lecturer_workspace',
            'local_btiportal_list_my_timetable_entries',
        ];
        foreach ($fns as $fn) {
            if ($DB->record_exists('external_functions', ['name' => $fn])) {
                $DB->set_field('external_functions', 'capabilities', '', ['name' => $fn]);
            }
        }

        upgrade_plugin_savepoint(true, 2026080502, 'local', 'btiportal');
    }

    if ($oldversion < 2026080503) {
        // Student Portal self-scoped web services (no system viewacademic required).
        $fns = [
            'local_btiportal_get_my_student_workspace',
            'local_btiportal_get_my_student_academic_profile',
            'local_btiportal_get_my_student_delivery_plan',
            'local_btiportal_get_my_student_academic_history',
            'local_btiportal_get_my_progression_eligibility',
            'local_btiportal_list_my_elective_groups',
            'local_btiportal_list_my_student_elective_selections',
            'local_btiportal_save_my_student_elective_selections',
            'local_btiportal_list_my_student_timetable_entries',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        foreach ($fns as $fn) {
            if ($DB->record_exists('external_functions', ['name' => $fn])) {
                $DB->set_field('external_functions', 'capabilities', '', ['name' => $fn]);
            }
        }

        upgrade_plugin_savepoint(true, 2026080503, 'local', 'btiportal');
    }

    if ($oldversion < 2026080504) {
        $tableexists = static function (string $table) use ($DB): bool {
            return $DB->record_exists_sql(
                'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            );
        };
        $titable = $CFG->prefix . 'local_btiportal_timetable';
        if ($tableexists($titable)) {
            $col = $DB->get_records_sql("SHOW COLUMNS FROM {$titable} LIKE 'meetinglink'");
            if (!$col) {
                $DB->execute("ALTER TABLE {$titable} ADD COLUMN meetinglink VARCHAR(512) NOT NULL DEFAULT '' AFTER notes");
            }
        }
        upgrade_plugin_savepoint(true, 2026080504, 'local', 'btiportal');
    }

    if ($oldversion < 2026080505) {
        $fns = [
            'local_btiportal_delete_school',
            'local_btiportal_delete_department',
            'local_btiportal_delete_programme',
            'local_btiportal_delete_curriculum',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026080505, 'local', 'btiportal');
    }

    if ($oldversion < 2026080601) {
        $fns = [
            'local_btiportal_lookup_university_identity',
            'local_btiportal_ensure_force_password_change',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026080601, 'local', 'btiportal');
    }

    if ($oldversion < 2026080602) {
        $table = $CFG->prefix . 'local_btiportal_student_profile';
        $columns = [
            'entrytype' => "VARCHAR(32) DEFAULT ''",
            'studymode' => "VARCHAR(32) DEFAULT ''",
            'deliverymode' => "VARCHAR(32) DEFAULT ''",
            'campus' => "VARCHAR(128) DEFAULT ''",
            'intake' => "VARCHAR(128) DEFAULT ''",
            'scholarship' => "VARCHAR(255) DEFAULT ''",
            'sponsor' => "VARCHAR(255) DEFAULT ''",
        ];
        $after = 'status';
        foreach ($columns as $name => $definition) {
            $col = $DB->get_records_sql("SHOW COLUMNS FROM {$table} LIKE '{$name}'");
            if (!$col) {
                $DB->execute("ALTER TABLE {$table} ADD COLUMN {$name} {$definition} AFTER {$after}");
            }
            $after = $name;
        }

        external_update_descriptions('local_btiportal');

        $fn = 'local_btiportal_save_student_registry_details';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])) {
                $DB->insert_record('external_services_functions', (object) [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ]);
            }
        }

        upgrade_plugin_savepoint(true, 2026080602, 'local', 'btiportal');
    }

    if ($oldversion < 2026080603) {
        external_update_descriptions('local_btiportal');
        $fn = 'local_btiportal_get_student_registry_details';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])) {
                $DB->insert_record('external_services_functions', (object) [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ]);
            }
        }
        upgrade_plugin_savepoint(true, 2026080603, 'local', 'btiportal');
    }

    if ($oldversion < 2026080604) {
        // Seed default progression rules for curricula that have none (clears rules_not_configured).
        if ($DB->get_manager()->table_exists('local_btiportal_progression_rule')
            && $DB->get_manager()->table_exists('local_btiportal_curriculum')) {
            $curricula = $DB->get_records('local_btiportal_curriculum', null, '', 'id, programmeid');
            foreach ($curricula as $curriculum) {
                foreach (['semester_progression', 'promotion'] as $actiontype) {
                    $exists = $DB->record_exists('local_btiportal_progression_rule', [
                        'curriculumid' => (int)$curriculum->id,
                        'actiontype' => $actiontype,
                        'status' => 'active',
                    ]);
                    if ($exists) {
                        continue;
                    }
                    $now = time();
                    $DB->insert_record('local_btiportal_progression_rule', (object)[
                        'curriculumid' => (int)$curriculum->id,
                        'programmeid' => (int)$curriculum->programmeid,
                        'academicyearid' => 0,
                        'curriculumyearid' => 0,
                        'curriculumsemesterid' => 0,
                        'actiontype' => $actiontype,
                        'mincompletedunits' => 0,
                        'maxfailedunits' => 999,
                        'requiremanualapproval' => 0,
                        'status' => 'active',
                        'version' => 1,
                        'notes' => 'Default rule seeded by upgrade 1.9.6',
                        'usermodified' => 0,
                        'timecreated' => $now,
                        'timemodified' => $now,
                    ]);
                }
            }
        }

        // Backfill missing curriculum/institutional semesters on student profiles.
        if ($DB->get_manager()->table_exists('local_btiportal_student_profile')) {
            $profiles = $DB->get_records_select(
                'local_btiportal_student_profile',
                '(curriculumyearid > 0 AND curriculumsemesterid = 0) OR (academicyearid > 0 AND semesterid = 0)'
            );
            foreach ($profiles as $profile) {
                $arr = (array)$profile;
                $resolved = \local_btiportal\student_delivery_plan_helper::resolve_placement_gaps($arr, true);
                unset($resolved);
            }
        }

        upgrade_plugin_savepoint(true, 2026080604, 'local', 'btiportal');
    }

    if ($oldversion < 2026080605) {
        $dbman = $DB->get_manager();

        if ($dbman->table_exists('local_btiportal_programme')) {
            $table = new xmldb_table('local_btiportal_programme');
            $field = new xmldb_field('imageurl', XMLDB_TYPE_CHAR, '500', null, XMLDB_NOTNULL, null, '', 'durationunit');
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        if ($dbman->table_exists('local_btiportal_course_unit')) {
            $table = new xmldb_table('local_btiportal_course_unit');
            $field = new xmldb_field('imageurl', XMLDB_TYPE_CHAR, '500', null, XMLDB_NOTNULL, null, '', 'isrequired');
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $table = new xmldb_table('local_btiportal_course_request');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('requesttype', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'deferral');
            $table->add_field('fromprogrammeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('targetprogrammeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('reason', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('paymentconfirmed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('status', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'submitted');
            $table->add_field('adminnotes', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('reviewedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timereviewed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('userid_status', XMLDB_INDEX_NOTUNIQUE, ['userid', 'status']);
            $dbman->create_table($table);
        }

        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_save_catalogue_image',
            'local_btiportal_delete_academic_course_unit',
            'local_btiportal_create_my_course_request',
            'local_btiportal_list_my_course_requests',
            'local_btiportal_confirm_my_course_request_payment',
            'local_btiportal_list_course_requests',
            'local_btiportal_review_course_request',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026080605, 'local', 'btiportal');
    }

    if ($oldversion < 2026080606) {
        // 1.9.8 — get_unit_teachers merges academic teachers; create_course_unit reuses topics by name.
        upgrade_plugin_savepoint(true, 2026080606, 'local', 'btiportal');
    }

    if ($oldversion < 2026080607) {
        // 1.9.9 — semester auto-unlock + student unit pathway on workspace.
        upgrade_plugin_savepoint(true, 2026080607, 'local', 'btiportal');
    }

    if ($oldversion < 2026081101) {
        // 1.9.10 — expose saved course/unit cover images to the portal (get_portal_images).
        external_update_descriptions('local_btiportal');
        $fns = ['local_btiportal_get_portal_images'];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026081101, 'local', 'btiportal');
    }

    if ($oldversion < 2026081300) {
        $dbman = $DB->get_manager();
        $tt = new xmldb_table('local_btiportal_timetable');
        if ($dbman->table_exists($tt)) {
            $field = new xmldb_field('zoommeetingid', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, '');
            if (!$dbman->field_exists($tt, $field)) {
                $dbman->add_field($tt, $field);
            }
            $field = new xmldb_field('zoomcmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            if (!$dbman->field_exists($tt, $field)) {
                $dbman->add_field($tt, $field);
            }
            $field = new xmldb_field('zoomstatus', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'none');
            if (!$dbman->field_exists($tt, $field)) {
                $dbman->add_field($tt, $field);
            }
        }

        $cu = new xmldb_table('local_btiportal_course_unit');
        if ($dbman->table_exists($cu)) {
            $index = new xmldb_index('course_unit_map_uq', XMLDB_INDEX_UNIQUE, ['curriculumid', 'courseid', 'sectionid']);
            if ($dbman->index_exists($cu, $index)) {
                $dbman->drop_index($cu, $index);
            }
        }

        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_get_course_unit_moodle_diagnostics',
            'local_btiportal_sync_academic_course_unit_moodle',
            'local_btiportal_list_staff_message_contacts',
            'local_btiportal_assert_staff_can_message',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026081300, 'local', 'btiportal');
    }

    if ($oldversion < 2026081301) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_preview_academic_course_unit_moodle',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026081301, 'local', 'btiportal');
    }

    if ($oldversion < 2026081302) {
        $dbman = $DB->get_manager();
        $cu = new xmldb_table('local_btiportal_course_unit');
        if ($dbman->table_exists($cu)) {
            $field = new xmldb_field('moodleverifiedat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'timemodified');
            if (!$dbman->field_exists($cu, $field)) {
                $dbman->add_field($cu, $field);
            }
        }
        external_update_descriptions('local_btiportal');
        upgrade_plugin_savepoint(true, 2026081302, 'local', 'btiportal');
    }

    if ($oldversion < 2026081303) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_btiportal_curriculum_unit');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('curriculumid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('courseunitid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('yearofstudy', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, 1);
            $table->add_field('semestersequence', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, 1);
            $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('unittype', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'core');
            $table->add_field('isrequired', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 1);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('curr_unit_uq', XMLDB_INDEX_UNIQUE, ['curriculumid', 'courseunitid']);
            $table->add_index('curr_unit_curr', XMLDB_INDEX_NOTUNIQUE, ['curriculumid']);
            $table->add_index('curr_unit_unit', XMLDB_INDEX_NOTUNIQUE, ['courseunitid']);
            $dbman->create_table($table);
        }
        \local_btiportal\curriculum_unit_helper::migrate_from_course_units();
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_list_curriculum_unit_assignments',
            'local_btiportal_save_curriculum_unit_assignments',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026081303, 'local', 'btiportal');
    }

    if ($oldversion < 2026081304) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_audit_student_moodle_enrolments',
            'local_btiportal_remove_student_legacy_enrolment',
            'local_btiportal_reconcile_lecturer_moodle_enrolments',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026081304, 'local', 'btiportal');
    }

    if ($oldversion < 2026081305) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_ensure_my_pathway_enrolments',
            'local_btiportal_get_my_course_access',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026081305, 'local', 'btiportal');
    }

    if ($oldversion < 2026081401) {
        $meta = $CFG->prefix . 'local_btiportal_assessment_meta';
        if (!$DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$meta]
        )) {
            $DB->execute("
                CREATE TABLE {$meta} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    cmid BIGINT NOT NULL,
                    courseid BIGINT NOT NULL,
                    unitid BIGINT NOT NULL,
                    module VARCHAR(20) NOT NULL,
                    instanceid BIGINT NOT NULL,
                    assessmenttype VARCHAR(32) NOT NULL,
                    passmark DECIMAL(10,2) NOT NULL DEFAULT 0,
                    requirefullscreen TINYINT NOT NULL DEFAULT 0,
                    maxwarnings INT NOT NULL DEFAULT 3,
                    warningaction VARCHAR(20) NOT NULL DEFAULT 'flag',
                    timecreated BIGINT NOT NULL,
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY cmid_uq (cmid),
                    KEY courseid_idx (courseid),
                    KEY instance_idx (module, instanceid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $events = $CFG->prefix . 'local_btiportal_exam_event';
        if (!$DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$events]
        )) {
            $DB->execute("
                CREATE TABLE {$events} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    quizid BIGINT NOT NULL,
                    cmid BIGINT NOT NULL,
                    courseid BIGINT NOT NULL,
                    attemptid BIGINT NOT NULL DEFAULT 0,
                    userid BIGINT NOT NULL,
                    eventtype VARCHAR(40) NOT NULL,
                    warningcount INT NOT NULL DEFAULT 0,
                    details VARCHAR(500) NOT NULL DEFAULT '',
                    timecreated BIGINT NOT NULL,
                    KEY quizid_idx (quizid),
                    KEY attemptid_idx (attemptid),
                    KEY userid_idx (userid),
                    KEY courseid_idx (courseid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $flags = $CFG->prefix . 'local_btiportal_exam_flag';
        if (!$DB->record_exists_sql(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$flags]
        )) {
            $DB->execute("
                CREATE TABLE {$flags} (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    quizid BIGINT NOT NULL,
                    attemptid BIGINT NOT NULL,
                    userid BIGINT NOT NULL,
                    warningcount INT NOT NULL DEFAULT 0,
                    flagged TINYINT NOT NULL DEFAULT 0,
                    autosubmitted TINYINT NOT NULL DEFAULT 0,
                    lastaction VARCHAR(20) NOT NULL DEFAULT '',
                    timemodified BIGINT NOT NULL,
                    UNIQUE KEY attemptid_uq (attemptid),
                    KEY quizid_idx (quizid),
                    KEY userid_idx (userid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_create_quiz_assessment',
            'local_btiportal_get_assessments',
            'local_btiportal_update_assessment',
            'local_btiportal_set_assessment_visibility',
            'local_btiportal_delete_assessment',
            'local_btiportal_duplicate_assessment',
            'local_btiportal_get_assessment_results',
            'local_btiportal_get_quiz_questions',
            'local_btiportal_get_attempt_questions',
            'local_btiportal_log_exam_event',
            'local_btiportal_get_exam_events',
            'local_btiportal_apply_exam_warning',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026081401, 'local', 'btiportal');
    }

    if ($oldversion < 2026081402) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_list_student_directory',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026081402, 'local', 'btiportal');
    }

    if ($oldversion < 2026081403) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_ensure_my_teaching_access',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026081403, 'local', 'btiportal');
    }

    if ($oldversion < 2026081404) {
        // Recurring weekday timetable rules reuse the existing recurrence column
        // (e.g. "Mon,Wed,Fri"). No schema change — refresh WS descriptions only.
        external_update_descriptions('local_btiportal');
        upgrade_plugin_savepoint(true, 2026081404, 'local', 'btiportal');
    }

    if ($oldversion < 2026081801) {
        // Site Administrator portal login: attach user-context WS, then pre-create
        // a permanent bti_portal_api token so login/token.php can return it.
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_get_current_user_context',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        \local_btiportal\service_auth_helper::ensure_site_admins_can_login();
        upgrade_plugin_savepoint(true, 2026081801, 'local', 'btiportal');
    }

    if ($oldversion < 2026081901) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_get_my_portal_role',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026081901, 'local', 'btiportal');
    }

    if ($oldversion < 2026081902) {
        // Defensive migration hardening: some installs may not have legacy course_unit.
        upgrade_plugin_savepoint(true, 2026081902, 'local', 'btiportal');
    }

    if ($oldversion < 2026081903) {
        // Fix shortname mismatch: db/services.php declared 'btiportal_local' but the canonical
        // service shortname used by the frontend and service_auth_helper is 'bti_portal_api'.
        // Rename the service record if the wrong shortname still exists in the database.
        $wrong = $DB->get_record('external_services', ['shortname' => 'btiportal_local'], '*', IGNORE_MISSING);
        $correct = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        if ($wrong && !$correct) {
            // Rename it in-place — all existing tokens/functions linked to the service id are preserved.
            $DB->set_field('external_services', 'shortname', 'bti_portal_api', ['id' => $wrong->id]);
        }
        upgrade_plugin_savepoint(true, 2026081903, 'local', 'btiportal');
    }

    if ($oldversion < 2026081904) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_send_admission_welcome_email',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026081904, 'local', 'btiportal');
    }

    if ($oldversion < 2026082000) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_send_admission_welcome_email',
            'local_btiportal_preview_admission_number',
            'local_btiportal_create_student_account',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026082000, 'local', 'btiportal');
    }

    if ($oldversion < 2026082100) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_get_my_enrolled_programme_courses',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026082100, 'local', 'btiportal');
    }

    if ($oldversion < 2026082400) {
        // Align local_btiportal_unit.timecreated with Moodle convention (NOT NULL DEFAULT 0).
        // Does not backfill existing rows; new inserts that omit the column will no longer fail.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_btiportal_unit');
        if ($dbman->table_exists($table)) {
            $field = new xmldb_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            if ($dbman->field_exists($table, $field)) {
                $dbman->change_field_default($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026082400, 'local', 'btiportal');
    }

    if ($oldversion < 2026101500) {
        // Apply the corrected attempt-question state handling in assessment_helper.
        upgrade_plugin_savepoint(true, 2026101500, 'local', 'btiportal');
    }

    if ($oldversion < 2026102900) {
        external_update_descriptions('local_btiportal');
        $fn = 'local_btiportal_get_my_final_exam_attempt_status';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])) {
                $DB->insert_record('external_services_functions', (object) [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ]);
            }
        }
        upgrade_plugin_savepoint(true, 2026102900, 'local', 'btiportal');
    }

    if ($oldversion < 2026102901) {
        if ($DB->get_manager()->table_exists('local_btiportal_assessment_meta')) {
            $cms = $DB->get_records_sql(
                "SELECT cm.id AS cmid, cm.course, cm.instance, cm.idnumber
                   FROM {course_modules} cm
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                  WHERE cm.idnumber LIKE 'bti-final-%'",
                []
            );
            foreach ($cms as $cm) {
                $courseid = (int)$cm->course;
                $quizid = (int)$cm->instance;
                $cmid = (int)$cm->cmid;
                if ($courseid <= SITEID || $quizid <= 0 || $cmid <= 0) {
                    continue;
                }
                if (!$DB->record_exists('quiz', ['id' => $quizid, 'course' => $courseid])) {
                    continue;
                }

                $meta = $DB->get_record(
                    'local_btiportal_assessment_meta',
                    ['cmid' => $cmid],
                    'id,cmid,courseid,unitid,module,instanceid,assessmenttype,passmark,requirefullscreen,maxwarnings,warningaction',
                    IGNORE_MISSING
                );
                $now = time();
                if ($meta) {
                    $meta->courseid = $courseid;
                    $meta->unitid = 0;
                    $meta->module = 'quiz';
                    $meta->instanceid = $quizid;
                    $meta->assessmenttype = 'final';
                    $meta->timemodified = $now;
                    $DB->update_record('local_btiportal_assessment_meta', $meta);
                } else {
                    $DB->insert_record('local_btiportal_assessment_meta', (object)[
                        'cmid' => $cmid,
                        'courseid' => $courseid,
                        'unitid' => 0,
                        'module' => 'quiz',
                        'instanceid' => $quizid,
                        'assessmenttype' => 'final',
                        'passmark' => 0,
                        'requirefullscreen' => 0,
                        'maxwarnings' => 3,
                        'warningaction' => 'flag',
                        'timecreated' => $now,
                        'timemodified' => $now,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026102901, 'local', 'btiportal');
    }

    if ($oldversion < 2026103001) {
        external_update_descriptions('local_btiportal');
        $fn = 'local_btiportal_launch_quiz_attempt';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])) {
                $DB->insert_record('external_services_functions', (object) [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ]);
            }
        }
        upgrade_plugin_savepoint(true, 2026103001, 'local', 'btiportal');
    }

    if ($oldversion < 2026103002) {
        external_update_descriptions('local_btiportal');
        $fn = 'local_btiportal_get_assessment_access';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])) {
                $DB->insert_record('external_services_functions', (object) [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ]);
            }
        }
        upgrade_plugin_savepoint(true, 2026103002, 'local', 'btiportal');
    }

    if ($oldversion < 2026103003) {
        external_update_descriptions('local_btiportal');
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026103003, 'local', 'btiportal');
    }

    if ($oldversion < 2026110201) {
        // Register the Moodle-native quiz grading external functions.
        external_update_descriptions('local_btiportal');

        $gradingfunctions = [
            'local_btiportal_get_quiz_grading_queue',
            'local_btiportal_get_quiz_attempt_for_grading',
            'local_btiportal_save_quiz_manual_grade',
        ];

        // Add the functions to the existing BTI web service.
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record(
                'external_services',
                ['shortname' => $shortname],
                '*',
                IGNORE_MISSING
            );

            if (!$service) {
                continue;
            }

            foreach ($gradingfunctions as $functionname) {
                if ($DB->record_exists('external_functions', ['name' => $functionname])
                        && !$DB->record_exists('external_services_functions', [
                            'externalserviceid' => $service->id,
                            'functionname' => $functionname,
                        ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $functionname,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026110201, 'local', 'btiportal');
    }

    if ($oldversion < 2026110202) {
        external_update_descriptions('local_btiportal');
        $functionname = 'local_btiportal_get_my_gradebook';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service || !$DB->record_exists('external_functions', ['name' => $functionname])
                    || $DB->record_exists('external_services_functions', [
                        'externalserviceid' => $service->id,
                        'functionname' => $functionname,
                    ])) {
                continue;
            }
            $DB->insert_record('external_services_functions', (object)[
                'externalserviceid' => $service->id,
                'functionname' => $functionname,
            ]);
        }
        upgrade_plugin_savepoint(true, 2026110202, 'local', 'btiportal');
    }

    if ($oldversion < 2026111201) {
        external_update_descriptions('local_btiportal');
        $fn = 'local_btiportal_get_assessment_access';
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ])) {
                $DB->insert_record('external_services_functions', (object) [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ]);
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111201, 'local', 'btiportal');
    }

    if ($oldversion < 2026111301) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_btiportal_programme');
        $field = new xmldb_field('containercourseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'moodlecategoryid');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('containercourseid_idx', XMLDB_INDEX_NOTUNIQUE, ['containercourseid']);
        if ($dbman->table_exists($table) && !$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        \local_btiportal\programme_container_helper::populate_unambiguous();

        external_update_descriptions('local_btiportal');
        foreach ([
            'local_btiportal_set_programme_container_course',
            'local_btiportal_get_programme_container_mappings',
        ] as $fn) {
            foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
                $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
                if (!$service) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111301, 'local', 'btiportal');
    }

    if ($oldversion < 2026111401) {
        external_update_descriptions('local_btiportal');
        foreach ([
            'local_btiportal_get_quiz_grading_queue',
            'local_btiportal_get_quiz_attempt_for_grading',
            'local_btiportal_save_quiz_manual_grade',
            'local_btiportal_bulk_mark_assignment',
            'local_btiportal_release_assignment_grades',
        ] as $fn) {
            foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
                $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
                if (!$service || !$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object) [
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111401, 'local', 'btiportal');
    }

    if ($oldversion < 2026111402) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_btiportal_quiz_user');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('requirefullscreen', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('maxwarnings', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '3');
            $table->add_field('warningaction', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'flag');
            $table->add_field('latestgrade', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('flagged', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('gradefromattempt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('quizuserid_uq', XMLDB_INDEX_UNIQUE, ['quizid', 'userid']);
            $dbman->create_table($table);
        }

        external_update_descriptions('local_btiportal');
        foreach ([
            'local_btiportal_get_quiz_student_settings',
            'local_btiportal_reopen_quiz_for_student',
        ] as $fn) {
            foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
                $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
                if (!$service || !$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111402, 'local', 'btiportal');
    }

    if ($oldversion < 2026111403) {
        if (!get_config('local_btiportal', 'portalurl')) {
            set_config('portalurl', 'https://lms.bticollege.ac.ke', 'local_btiportal');
        }
        external_update_descriptions('local_btiportal');
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service || !$DB->record_exists('external_functions', ['name' => 'local_btiportal_complete_password_reset'])) {
                continue;
            }
            if (!$DB->record_exists('external_services_functions', [
                'externalserviceid' => $service->id,
                'functionname' => 'local_btiportal_complete_password_reset',
            ])) {
                $DB->insert_record('external_services_functions', (object)[
                    'externalserviceid' => $service->id,
                    'functionname' => 'local_btiportal_complete_password_reset',
                ]);
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111403, 'local', 'btiportal');
    }

    if ($oldversion < 2026111501) {
        $dbman = $DB->get_manager();

        $table = new xmldb_table('local_btiportal_student_fees');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'unpaid');
            $table->add_field('paid_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('source', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, '');
            $table->add_field('reference', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $table->add_field('recordedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('userid_uq', XMLDB_INDEX_UNIQUE, ['userid']);
            $dbman->create_table($table);
        }

        $profiletable = new xmldb_table('local_btiportal_student_profile');
        $field = new xmldb_field('advisoruserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->table_exists($profiletable) && !$dbman->field_exists($profiletable, $field)) {
            $dbman->add_field($profiletable, $field);
        }

        if (!get_config('local_btiportal', 'feesgate_enabled')) {
            set_config('feesgate_enabled', 0, 'local_btiportal');
        }

        upgrade_plugin_savepoint(true, 2026111501, 'local', 'btiportal');
    }

    if ($oldversion < 2026111502) {
        require_once($CFG->dirroot . '/local/btiportal/classes/student_fees_helper.php');
        \local_btiportal\student_fees_helper::backfill_migration_paid();

        $fns = [
            'local_btiportal_get_student_context',
            'local_btiportal_upsert_student',
            'local_btiportal_set_fees_paid',
            'local_btiportal_list_fees_message_contacts',
            'local_btiportal_send_fees_message',
        ];
        external_update_descriptions('local_btiportal');
        foreach ($fns as $fn) {
            foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
                $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
                if (!$service || !$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111502, 'local', 'btiportal');
    }

    if ($oldversion < 2026111503) {
        $dbman = $DB->get_manager();

        $progtable = new xmldb_table('local_btiportal_programme');
        $amountfield = new xmldb_field('tuitionfeeamount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $currencyfield = new xmldb_field('tuitionfeecurrency', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'NGN');
        if ($dbman->table_exists($progtable)) {
            if (!$dbman->field_exists($progtable, $amountfield)) {
                $dbman->add_field($progtable, $amountfield);
            }
            if (!$dbman->field_exists($progtable, $currencyfield)) {
                $dbman->add_field($progtable, $currencyfield);
            }
        }

        $ptable = new xmldb_table('local_btiportal_fees_payment_attempt');
        if (!$dbman->table_exists($ptable)) {
            $ptable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $ptable->add_field('reference', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
            $ptable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ptable->add_field('programmeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ptable->add_field('amount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ptable->add_field('currency', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL);
            $ptable->add_field('status', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'pending');
            $ptable->add_field('paystackref', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, '');
            $ptable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ptable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ptable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $ptable->add_index('reference_uq', XMLDB_INDEX_UNIQUE, ['reference']);
            $ptable->add_index('userid_ix', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($ptable);
        }

        if (!get_config('local_btiportal', 'portalurl')) {
            set_config('portalurl', 'http://localhost:8080', 'local_btiportal');
        }

        external_update_descriptions('local_btiportal');
        foreach ([
            'local_btiportal_initialize_fees_payment',
            'local_btiportal_verify_fees_payment',
        ] as $fn) {
            foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
                $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
                if (!$service || !$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111503, 'local', 'btiportal');
    }

    if ($oldversion < 2026111504) {
        $dbman = $DB->get_manager();

        $ftable = new xmldb_table('local_btiportal_semester_fee');
        if (!$dbman->table_exists($ftable)) {
            $ftable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $ftable->add_field('programmeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ftable->add_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ftable->add_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ftable->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ftable->add_field('amount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ftable->add_field('currency', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'KES');
            $ftable->add_field('due_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $ftable->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'draft');
            $ftable->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $ftable->add_field('modifiedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $ftable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ftable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ftable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $ftable->add_index('semester_fee_uq', XMLDB_INDEX_UNIQUE, ['programmeid', 'academicyearid', 'semesterid', 'courseid']);
            $ftable->add_index('semester_fee_pub_ix', XMLDB_INDEX_NOTUNIQUE, ['programmeid', 'academicyearid', 'semesterid', 'status']);
            $dbman->create_table($ftable);
        }

        $stable = new xmldb_table('local_btiportal_student_semester_fees');
        if (!$dbman->table_exists($stable)) {
            $stable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $stable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('programmeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'unpaid');
            $stable->add_field('amount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $stable->add_field('currency', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'KES');
            $stable->add_field('due_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $stable->add_field('paid_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $stable->add_field('source', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, '');
            $stable->add_field('reference', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $stable->add_field('recordedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $stable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $stable->add_index('student_semester_uq', XMLDB_INDEX_UNIQUE, ['userid', 'academicyearid', 'semesterid']);
            $stable->add_index('student_semester_prog_ix', XMLDB_INDEX_NOTUNIQUE, ['programmeid', 'semesterid', 'status']);
            $dbman->create_table($stable);
        }

        $ctable = new xmldb_table('local_btiportal_student_card');
        if (!$dbman->table_exists($ctable)) {
            $ctable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $ctable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ctable->add_field('authorization_code', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
            $ctable->add_field('brand', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, '');
            $ctable->add_field('last4', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, '');
            $ctable->add_field('exp_month', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $ctable->add_field('exp_year', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '0');
            $ctable->add_field('reusable', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $ctable->add_field('isdefault', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $ctable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ctable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $ctable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $ctable->add_index('student_card_uq', XMLDB_INDEX_UNIQUE, ['userid', 'authorization_code']);
            $ctable->add_index('student_card_user_ix', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($ctable);
        }

        $ptable = new xmldb_table('local_btiportal_fees_payment_attempt');
        if ($dbman->table_exists($ptable)) {
            $field = new xmldb_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            if (!$dbman->field_exists($ptable, $field)) {
                $dbman->add_field($ptable, $field);
            }
            $field = new xmldb_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            if (!$dbman->field_exists($ptable, $field)) {
                $dbman->add_field($ptable, $field);
            }
            $field = new xmldb_field('savecard', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            if (!$dbman->field_exists($ptable, $field)) {
                $dbman->add_field($ptable, $field);
            }
        }

        require_once($CFG->dirroot . '/local/btiportal/classes/student_semester_fees_helper.php');
        \local_btiportal\student_semester_fees_helper::migrate_legacy_paid_rows();

        $newfns = [
            'local_btiportal_get_my_fees_checkout',
            'local_btiportal_list_my_cards',
            'local_btiportal_remove_my_card',
            'local_btiportal_pay_with_saved_card',
            'local_btiportal_list_admin_semester_fees',
            'local_btiportal_upsert_admin_semester_fee',
            'local_btiportal_publish_semester_fees',
        ];
        external_update_descriptions('local_btiportal');
        foreach ($newfns as $fn) {
            foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
                $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
                if (!$service || !$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111504, 'local', 'btiportal');
    }

    if ($oldversion < 2026111505) {
        $dbman = $DB->get_manager();

        $stable = new xmldb_table('local_btiportal_semester_fee_schedule');
        if (!$dbman->table_exists($stable)) {
            $stable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $stable->add_field('programmeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('amount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('currency', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'USD');
            $stable->add_field('due_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $stable->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'draft');
            $stable->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $stable->add_field('modifiedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $stable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $stable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $stable->add_index('semester_schedule_uq', XMLDB_INDEX_UNIQUE, ['programmeid', 'academicyearid', 'semesterid']);
            $dbman->create_table($stable);
        }

        if ($dbman->table_exists('local_btiportal_semester_fee')) {
            $sql = "SELECT programmeid, academicyearid, semesterid,
                           SUM(amount) AS total, MAX(due_at) AS due_at
                      FROM {local_btiportal_semester_fee}
                     WHERE status = 'published'
                  GROUP BY programmeid, academicyearid, semesterid";
            $groups = $DB->get_records_sql($sql);
            $now = time();
            foreach ($groups as $g) {
                $exists = $DB->record_exists('local_btiportal_semester_fee_schedule', [
                    'programmeid' => (int)$g->programmeid,
                    'academicyearid' => (int)$g->academicyearid,
                    'semesterid' => (int)$g->semesterid,
                ]);
                if ($exists) {
                    continue;
                }
                $DB->insert_record('local_btiportal_semester_fee_schedule', (object) [
                    'programmeid' => (int)$g->programmeid,
                    'academicyearid' => (int)$g->academicyearid,
                    'semesterid' => (int)$g->semesterid,
                    'amount' => max(0, (int)$g->total),
                    'currency' => 'USD',
                    'due_at' => max(0, (int)$g->due_at),
                    'status' => 'published',
                    'createdby' => 0,
                    'modifiedby' => 0,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            }
        }

        external_update_descriptions('local_btiportal');
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111505, 'local', 'btiportal');
    }

    if ($oldversion < 2026111506) {
        require_once($CFG->dirroot . '/local/btiportal/classes/webservice_register_helper.php');
        \local_btiportal\webservice_register_helper::ensure_portal_functions(
            \local_btiportal\webservice_register_helper::SEMESTER_FEES_FUNCTIONS
        );
        external_update_descriptions('local_btiportal');
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026111506, 'local', 'btiportal');
    }

    if ($oldversion < 2026112401) {
        require_once($CFG->dirroot . '/local/btiportal/classes/webservice_register_helper.php');
        external_update_descriptions('local_btiportal');
        \local_btiportal\webservice_register_helper::ensure_portal_functions(
            \local_btiportal\webservice_register_helper::SEMESTER_FEES_FUNCTIONS
        );
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112401, 'local', 'btiportal');
    }

    if ($oldversion < 2026112402) {
        require_once($CFG->dirroot . '/local/btiportal/classes/webservice_register_helper.php');
        external_update_descriptions('local_btiportal');
        \local_btiportal\webservice_register_helper::ensure_portal_functions(
            \local_btiportal\webservice_register_helper::SEMESTER_FEES_FUNCTIONS
        );
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112402, 'local', 'btiportal');
    }

    if ($oldversion < 2026112403) {
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112403, 'local', 'btiportal');
    }

    if ($oldversion < 2026112404) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_list_course_unit_curriculum_placements',
            'local_btiportal_assign_course_unit_to_curriculum',
            'local_btiportal_remove_course_unit_curriculum_placement',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112404, 'local', 'btiportal');
    }

    if ($oldversion < 2026112405) {
        external_update_descriptions('local_btiportal');
        foreach (['local_btiportal_list_assignable_programme_moodle_courses'] as $fn) {
            foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
                $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
                if (!$service) {
                    continue;
                }
                if (!$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112405, 'local', 'btiportal');
    }

    if ($oldversion < 2026112407) {
        $dbman = $DB->get_manager();

        $progtable = new xmldb_table('local_btiportal_programme');
        foreach ([
            ['registrationfeeamount', XMLDB_TYPE_INTEGER, '10', '0'],
            ['initialcoursefeeamount', XMLDB_TYPE_INTEGER, '10', '0'],
        ] as $spec) {
            $field = new xmldb_field($spec[0], $spec[1], $spec[2], null, XMLDB_NOTNULL, null, $spec[3]);
            if ($dbman->table_exists($progtable) && !$dbman->field_exists($progtable, $field)) {
                $dbman->add_field($progtable, $field);
            }
        }
        $textfield = new xmldb_field('paymentarrangement', XMLDB_TYPE_TEXT, null, null, null, null, null);
        if ($dbman->table_exists($progtable) && !$dbman->field_exists($progtable, $textfield)) {
            $dbman->add_field($progtable, $textfield);
        }

        $cohorttable = new xmldb_table('local_btiportal_programme_cohort');
        if (!$dbman->table_exists($cohorttable)) {
            $cohorttable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $cohorttable->add_field('programmeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $cohorttable->add_field('moodlecohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $cohorttable->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $cohorttable->add_field('startdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $cohorttable->add_field('enddate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $cohorttable->add_field('status', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'open');
            $cohorttable->add_field('registrationfeeamount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $cohorttable->add_field('initialcoursefeeamount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $cohorttable->add_field('paymentarrangement', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $cohorttable->add_field('deliverymode', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, '');
            $cohorttable->add_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $cohorttable->add_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $cohorttable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $cohorttable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $cohorttable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $cohorttable->add_index('programme_ix', XMLDB_INDEX_NOTUNIQUE, ['programmeid']);
            $cohorttable->add_index('moodlecohort_ix', XMLDB_INDEX_NOTUNIQUE, ['moodlecohortid']);
            $dbman->create_table($cohorttable);
        }

        $apptable = new xmldb_table('local_btiportal_admissions_application');
        if (!$dbman->table_exists($apptable)) {
            $apptable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $apptable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $apptable->add_field('applicationreference', XMLDB_TYPE_CHAR, '128', null, XMLDB_NOTNULL);
            $apptable->add_field('programmeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $apptable->add_field('requestedcohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('assignedcohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('registrationpaid', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('coursepaid', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('registrationpaidat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('coursepaidat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $apptable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $apptable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $apptable->add_index('applicationref_uq', XMLDB_INDEX_UNIQUE, ['applicationreference']);
            $apptable->add_index('userid_ix', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($apptable);
        }

        $ptable = new xmldb_table('local_btiportal_fees_payment_attempt');
        if ($dbman->table_exists($ptable)) {
            $fields = [
                new xmldb_field('feetype', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, ''),
                new xmldb_field('applicationreference', XMLDB_TYPE_CHAR, '128', null, XMLDB_NOTNULL, null, ''),
                new xmldb_field('cohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'),
                new xmldb_field('expiretime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'),
            ];
            foreach ($fields as $field) {
                if (!$dbman->field_exists($ptable, $field)) {
                    $dbman->add_field($ptable, $field);
                }
            }
        }

        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_list_programmes_for_website',
            'local_btiportal_initialize_admissions_fee_payment',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112407, 'local', 'btiportal');
    }

    if ($oldversion < 2026112408) {
        $dbman = $DB->get_manager();
        $apptable = new xmldb_table('local_btiportal_admissions_application');
        $field = new xmldb_field('intakefinalizedat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->table_exists($apptable) && !$dbman->field_exists($apptable, $field)) {
            $dbman->add_field($apptable, $field);
        }

        external_update_descriptions('local_btiportal');
        $fns = ['local_btiportal_finalize_admissions_intake'];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }

        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112408, 'local', 'btiportal');
    }

    if ($oldversion < 2026112409) {
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112409, 'local', 'btiportal');
    }

    if ($oldversion < 2026112410) {
        external_update_descriptions('local_btiportal');
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112410, 'local', 'btiportal');
    }

    if ($oldversion < 2026112411) {
        external_update_descriptions('local_btiportal');
        $fns = [
            'local_btiportal_get_admissions_programme_setup',
            'local_btiportal_upsert_admissions_programme_fees',
            'local_btiportal_upsert_admissions_intake',
            'local_btiportal_delete_admissions_intake',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($fns as $fn) {
                if (!$DB->record_exists('external_functions', ['name' => $fn])) {
                    continue;
                }
                if (!$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $fn,
                ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $fn,
                    ]);
                }
            }
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112411, 'local', 'btiportal');
    }

    if ($oldversion < 2026112416) {
        $dbman = $DB->get_manager();

        $profiletable = new xmldb_table('local_btiportal_student_profile');
        $pcfield = new xmldb_field('programmecohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->table_exists($profiletable) && !$dbman->field_exists($profiletable, $pcfield)) {
            $dbman->add_field($profiletable, $pcfield);
        }

        $cohorttable = new xmldb_table('local_btiportal_programme_cohort');
        $currfield = new xmldb_field('curriculumid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->table_exists($cohorttable) && !$dbman->field_exists($cohorttable, $currfield)) {
            $dbman->add_field($cohorttable, $currfield);
        }

        $ttable = new xmldb_table('local_btiportal_timetable');
        $ttfield = new xmldb_field('programmecohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->table_exists($ttable) && !$dbman->field_exists($ttable, $ttfield)) {
            $dbman->add_field($ttable, $ttfield);
            $idx = new xmldb_index('programmecohort_ix', XMLDB_INDEX_NOTUNIQUE, ['programmecohortid']);
            if (!$dbman->index_exists($ttable, $idx)) {
                $dbman->add_index($ttable, $idx);
            }
        }

        external_update_descriptions('local_btiportal');
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112416, 'local', 'btiportal');
    }

    if ($oldversion < 2026112417) {
        require_once($CFG->libdir . '/externallib.php');
        external_update_descriptions('local_btiportal');
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', MUST_EXIST);
        $fn = 'local_btiportal_verify_admissions_fee_payment';
        if (!$DB->record_exists('external_services_functions', [
            'externalserviceid' => $service->id,
            'functionname' => $fn,
        ])) {
            $ef = $DB->get_record('external_functions', ['name' => $fn], '*', MUST_EXIST);
            $rec = (object)[
                'externalserviceid' => $service->id,
                'functionname' => $fn,
            ];
            $DB->insert_record('external_services_functions', $rec);
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026112417, 'local', 'btiportal');
    }

    if ($oldversion < 2026121700) {
        // Intake-owned teaching periods. Keep the existing intake dates and
        // global academic calendar intact; these rows are the authoritative
        // schedule for each independently running intake.
        $table = new xmldb_table('local_btiportal_intake_period');
        if (!$DB->get_manager()->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('programmecohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('yearofstudy', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('semestersequence', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('startdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('enddate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('intake_period_uq', XMLDB_INDEX_UNIQUE, ['programmecohortid', 'yearofstudy', 'semestersequence']);
            $table->add_index('intake_period_dates_ix', XMLDB_INDEX_NOTUNIQUE, ['startdate', 'enddate']);
            $DB->get_manager()->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121700, 'local', 'btiportal');
    }

    if ($oldversion < 2026121701) {
        $dbman = $DB->get_manager();
        $periodtable = new xmldb_table('local_btiportal_intake_period');
        foreach ([
            new xmldb_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'semestersequence'),
            new xmldb_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'academicyearid'),
        ] as $field) {
            if ($dbman->table_exists($periodtable) && !$dbman->field_exists($periodtable, $field)) {
                $dbman->add_field($periodtable, $field);
            }
        }

        $overrides = new xmldb_table('local_btiportal_period_override');
        if (!$dbman->table_exists($overrides)) {
            $overrides->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $overrides->add_field('scope', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL);
            $overrides->add_field('scopeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $overrides->add_field('yearofstudy', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL);
            $overrides->add_field('semestersequence', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL);
            $overrides->add_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $overrides->add_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $overrides->add_field('startdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $overrides->add_field('enddate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $overrides->add_field('active', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $overrides->add_field('reason', XMLDB_TYPE_TEXT, null, null, null);
            $overrides->add_field('modifiedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $overrides->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $overrides->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $overrides->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $overrides->add_index('period_override_uq', XMLDB_INDEX_UNIQUE, ['scope', 'scopeid']);
            $overrides->add_index('period_override_active_ix', XMLDB_INDEX_NOTUNIQUE, ['active', 'scope']);
            $dbman->create_table($overrides);
        }
        upgrade_plugin_savepoint(true, 2026121701, 'local', 'btiportal');
    }

    if ($oldversion < 2026121702) {
        $dbman = $DB->get_manager();
        $periodtable = new xmldb_table('local_btiportal_intake_period');
        $source = new xmldb_field('source', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'manual', 'enddate');
        if ($dbman->table_exists($periodtable) && !$dbman->field_exists($periodtable, $source)) {
            // Existing schedule rows are preserved and treated as manually managed.
            $dbman->add_field($periodtable, $source);
        }
        upgrade_plugin_savepoint(true, 2026121702, 'local', 'btiportal');
    }

    if ($oldversion < 2026121800) {
        $table = new xmldb_table('local_btiportal_registration_fee_audit');
        if (!$DB->get_manager()->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('applicationreference', XMLDB_TYPE_CHAR, '128', null, XMLDB_NOTNULL);
            $table->add_field('eventtype', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL);
            $table->add_field('amount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('currency', XMLDB_TYPE_CHAR, '3', null, XMLDB_NOTNULL, null, 'KES');
            $table->add_field('method', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, '');
            $table->add_field('reference', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $table->add_field('note', XMLDB_TYPE_TEXT, null, null, null);
            $table->add_field('source', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'admin');
            $table->add_field('idempotencykey', XMLDB_TYPE_CHAR, '128', null, XMLDB_NOTNULL);
            $table->add_field('relatedeventid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('recordedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('idempotency_uq', XMLDB_INDEX_UNIQUE, ['idempotencykey']);
            $table->add_index('app_events_ix', XMLDB_INDEX_NOTUNIQUE, ['applicationreference', 'timecreated']);
            $DB->get_manager()->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121800, 'local', 'btiportal');
    }

    if ($oldversion < 2026121801) {
        $table = new xmldb_table('local_btiportal_short_course_run');
        if (!$DB->get_manager()->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('programmecohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('totalfeeamount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('depositamount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('currency', XMLDB_TYPE_CHAR, '3', null, XMLDB_NOTNULL, null, 'KES');
            $table->add_field('mastercourseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('short_run_intake_uq', XMLDB_INDEX_UNIQUE, ['programmecohortid']);
            $table->add_index('short_run_course_ix', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
            $DB->get_manager()->create_table($table);
        }
        $dbman = $DB->get_manager();
        $attempttable = new xmldb_table('local_btiportal_fees_payment_attempt');
        $authorizationurl = new xmldb_field('authorizationurl', XMLDB_TYPE_TEXT, null, null, null, null, null, 'paystackref');
        if ($dbman->table_exists($attempttable) && !$dbman->field_exists($attempttable, $authorizationurl)) {
            $dbman->add_field($attempttable, $authorizationurl);
        }
        upgrade_plugin_savepoint(true, 2026121801, 'local', 'btiportal');
    }

    if ($oldversion < 2026121802) {
        $dbman = $DB->get_manager();
        $attempttable = new xmldb_table('local_btiportal_fees_payment_attempt');
        $callbackfields = [
            new xmldb_field('admissionscallbackstatus', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'idle', 'authorizationurl'),
            new xmldb_field('admissionscallbackattempts', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'admissionscallbackstatus'),
            new xmldb_field('admissionscallbacknextattempt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'admissionscallbackattempts'),
        ];
        if ($dbman->table_exists($attempttable)) {
            foreach ($callbackfields as $field) {
                if (!$dbman->field_exists($attempttable, $field)) {
                    $dbman->add_field($attempttable, $field);
                }
            }
        }
        require_once($CFG->libdir . '/externallib.php');
        external_update_descriptions('local_btiportal');
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        $functionname = 'local_btiportal_provision_short_course_run';
        if ($service && $DB->record_exists('external_functions', ['name' => $functionname])
                && !$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id,
                    'functionname' => $functionname,
                ])) {
            $DB->insert_record('external_services_functions', (object)[
                'externalserviceid' => $service->id,
                'functionname' => $functionname,
            ]);
        }
        upgrade_plugin_savepoint(true, 2026121802, 'local', 'btiportal');
    }

    if ($oldversion < 2026121803) {
        require_once($CFG->libdir . '/externallib.php');
        external_update_descriptions('local_btiportal');
        $functionnames = [
            'local_btiportal_initialize_my_short_course_payment',
            'local_btiportal_provision_short_course_run',
        ];
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach ($functionnames as $functionname) {
                if ($DB->record_exists('external_functions', ['name' => $functionname])
                        && !$DB->record_exists('external_services_functions', [
                            'externalserviceid' => $service->id,
                            'functionname' => $functionname,
                        ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $functionname,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026121803, 'local', 'btiportal');
    }

    if ($oldversion < 2026121804) {
        $table = new xmldb_table('local_btiportal_programme');
        $field = new xmldb_field('accreditation', XMLDB_TYPE_TEXT, null, null, null, null, null, 'description');
        if ($DB->get_manager()->table_exists($table)
                && !$DB->get_manager()->field_exists($table, $field)) {
            // Nullable text keeps all existing programme records unchanged.
            $DB->get_manager()->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121804, 'local', 'btiportal');
    }

    if ($oldversion < 2026121806) {
        $dbman = $DB->get_manager();
        $offering = new xmldb_table('local_btiportal_intake_offering');
        if (!$dbman->table_exists($offering)) {
            $offering->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $offering->add_field('programmeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $offering->add_field('programmecohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $offering->add_field('courseunitid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $offering->add_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $offering->add_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $offering->add_field('mastercourseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $offering->add_field('moodlecourseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $offering->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $offering->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'active');
            $offering->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $offering->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $offering->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $offering->add_index('intake_unit_sem_uq', XMLDB_INDEX_UNIQUE, ['programmecohortid', 'courseunitid', 'semesterid']);
            $offering->add_index('offer_course_ix', XMLDB_INDEX_NOTUNIQUE, ['moodlecourseid']);
            $offering->add_index('offer_unit_ix', XMLDB_INDEX_NOTUNIQUE, ['courseunitid']);
            $dbman->create_table($offering);
        }

        // Keep legacy rows intact and unassigned until an admin maps them explicitly.
        $columnChanges = [
            'local_btiportal_course_unit_teacher' => [
                ['offeringid', XMLDB_TYPE_INTEGER, '10', XMLDB_NOTNULL, '0', 'courseunitid'],
            ],
            'local_btiportal_timetable' => [
                ['offeringid', XMLDB_TYPE_INTEGER, '10', XMLDB_NOTNULL, '0', 'courseunitid'],
                ['startdate', XMLDB_TYPE_INTEGER, '10', XMLDB_NOTNULL, '0', 'sessiondate'],
                ['enddate', XMLDB_TYPE_INTEGER, '10', XMLDB_NOTNULL, '0', 'startdate'],
            ],
            'local_btiportal_assessment_meta' => [
                ['offeringid', XMLDB_TYPE_INTEGER, '10', XMLDB_NOTNULL, '0', 'unitid'],
            ],
            'local_btiportal_exam_event' => [
                ['offeringid', XMLDB_TYPE_INTEGER, '10', XMLDB_NOTNULL, '0', 'courseid'],
            ],
            'local_btiportal_exam_flag' => [
                ['offeringid', XMLDB_TYPE_INTEGER, '10', XMLDB_NOTNULL, '0', 'quizid'],
            ],
            'local_btiportal_certificate' => [
                ['offeringid', XMLDB_TYPE_INTEGER, '10', XMLDB_NOTNULL, '0', 'courseid'],
            ],
        ];
        foreach ($columnChanges as $tablename => $fields) {
            $table = new xmldb_table($tablename);
            if (!$dbman->table_exists($table)) {
                continue;
            }
            foreach ($fields as [$name, $type, $length, $notnull, $default, $after]) {
                $field = new xmldb_field($name, $type, $length, null, $notnull, null, $default, $after);
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }

        // Legacy timetable entries had only one scheduled date. Preserve that date as a
        // one-day range until an administrator supplies an explicit recurring range.
        if ($dbman->table_exists('local_btiportal_timetable')) {
            $DB->execute("UPDATE {local_btiportal_timetable} SET startdate = sessiondate WHERE startdate = 0");
            $DB->execute("UPDATE {local_btiportal_timetable} SET enddate = sessiondate WHERE enddate = 0");
        }

        $timetable = new xmldb_table('local_btiportal_timetable');
        if ($dbman->table_exists($timetable)) {
            $idx = new xmldb_index('timetable_offering_ix', XMLDB_INDEX_NOTUNIQUE, ['offeringid']);
            if (!$dbman->index_exists($timetable, $idx)) {
                $dbman->add_index($timetable, $idx);
            }
        }
        $certtable = new xmldb_table('local_btiportal_certificate');
        if ($dbman->table_exists($certtable)) {
            $oldindex = new xmldb_index('user_course_uq', XMLDB_INDEX_UNIQUE, ['userid', 'courseid']);
            if ($dbman->index_exists($certtable, $oldindex)) {
                $dbman->drop_index($certtable, $oldindex);
            }
            $newindex = new xmldb_index('user_course_offering_uq', XMLDB_INDEX_UNIQUE, ['userid', 'courseid', 'offeringid']);
            if (!$dbman->index_exists($certtable, $newindex)) {
                $dbman->add_index($certtable, $newindex);
            }
        }
        require_once($CFG->libdir . '/externallib.php');
        external_update_descriptions('local_btiportal');
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            if (!$service) {
                continue;
            }
            foreach (['local_btiportal_create_intake_offering', 'local_btiportal_list_intake_offerings'] as $functionname) {
                if ($DB->record_exists('external_functions', ['name' => $functionname])
                        && !$DB->record_exists('external_services_functions', [
                            'externalserviceid' => $service->id,
                            'functionname' => $functionname,
                        ])) {
                    $DB->insert_record('external_services_functions', (object)[
                        'externalserviceid' => $service->id,
                        'functionname' => $functionname,
                    ]);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026121806, 'local', 'btiportal');
    }

    if ($oldversion < 2026121807) {
        $dbman = $DB->get_manager();
        $shared = new xmldb_table('local_btiportal_shared_intake');
        if (!$dbman->table_exists($shared)) {
            $shared->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $shared->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
            $shared->add_field('startdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $shared->add_field('enddate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $shared->add_field('status', XMLDB_TYPE_CHAR, '24', null, XMLDB_NOTNULL, null, 'open');
            $shared->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $shared->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $shared->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $shared->add_index('shared_intake_name_ix', XMLDB_INDEX_NOTUNIQUE, ['name']);
            $dbman->create_table($shared);
        }

        $cohorts = new xmldb_table('local_btiportal_programme_cohort');
        if ($dbman->table_exists($cohorts)) {
            $field = new xmldb_field('sharedintakeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'programmeid');
            if (!$dbman->field_exists($cohorts, $field)) {
                $dbman->add_field($cohorts, $field);
            }
            // Preserve every existing programme intake as its own shared calendar record.
            // Existing associations, student placements, fees and schedules keep their IDs.
            $rows = $DB->get_records('local_btiportal_programme_cohort', ['sharedintakeid' => 0], 'id ASC');
            foreach ($rows as $row) {
                $matching = $DB->get_records('local_btiportal_shared_intake', [
                    'name' => (string)$row->name,
                    'startdate' => (int)$row->startdate,
                    'enddate' => (int)$row->enddate,
                    'status' => (string)$row->status,
                ], 'id ASC', '*', 0, 1);
                $sharedrow = $matching ? reset($matching) : false;
                if (!$sharedrow) {
                    $sharedrow = (object)[
                        'name' => (string)$row->name,
                        'startdate' => (int)$row->startdate,
                        'enddate' => (int)$row->enddate,
                        'status' => (string)$row->status,
                        'timecreated' => (int)($row->timecreated ?? 0),
                        'timemodified' => (int)($row->timemodified ?? 0),
                    ];
                    $sharedrow->id = $DB->insert_record('local_btiportal_shared_intake', $sharedrow);
                }
                $sharedid = (int)$sharedrow->id;
                $DB->set_field('local_btiportal_programme_cohort', 'sharedintakeid', $sharedid, ['id' => $row->id]);
            }
            $idx = new xmldb_index('cohort_shared_intake_ix', XMLDB_INDEX_NOTUNIQUE, ['sharedintakeid']);
            if (!$dbman->index_exists($cohorts, $idx)) {
                $dbman->add_index($cohorts, $idx);
            }
        }
        require_once($CFG->libdir . '/externallib.php');
        external_update_descriptions('local_btiportal');
        upgrade_plugin_savepoint(true, 2026121807, 'local', 'btiportal');
    }

    if ($oldversion < 2026121808) {
        // Repair: recreate plugin tables missing from the database (e.g. after a restore).
        $dbman = $DB->get_manager();
        $xmlfile = core_component::get_component_directory('local_btiportal') . '/db/install.xml';
        foreach (['local_btiportal_short_course_run', 'local_btiportal_registration_fee_audit'] as $tablename) {
            if (!$dbman->table_exists($tablename)) {
                $dbman->install_one_table_from_xmldb_file($xmlfile, $tablename);
            }
        }
        upgrade_plugin_savepoint(true, 2026121808, 'local', 'btiportal');
    }

    if ($oldversion < 2026122000) {
        upgrade_plugin_savepoint(true, 2026122000, 'local', 'btiportal');
    }

    if ($oldversion < 2026122001) {
        upgrade_plugin_savepoint(true, 2026122001, 'local', 'btiportal');
    }

    if ($oldversion < 2026122002) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_btiportal_programme_cohort');
        if ($dbman->table_exists($table)) {
            $sequence = new xmldb_field('cohortsequence', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $code = new xmldb_field('cohortcode', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            if (!$dbman->field_exists($table, $sequence)) {
                $dbman->add_field($table, $sequence);
            }
            if (!$dbman->field_exists($table, $code)) {
                $dbman->add_field($table, $code);
            }
            // Keep previously assigned numbers when resuming an interrupted upgrade.
            $rows = $DB->get_records('local_btiportal_programme_cohort', null, 'programmeid ASC, startdate ASC, id ASC');
            $counts = [];
            foreach ($rows as $row) {
                $pid = (int)$row->programmeid;
                $counts[$pid] = max($counts[$pid] ?? 0, (int)$row->cohortsequence);
            }
            $rows = $DB->get_records('local_btiportal_programme_cohort', ['cohortsequence' => 0],
                'programmeid ASC, startdate ASC, id ASC');
            foreach ($rows as $row) {
                $pid = (int)$row->programmeid;
                $programme = $DB->get_record('local_btiportal_programme', ['id' => $pid], 'id,code', IGNORE_MISSING);
                $number = ($counts[$pid] ?? 0) + 1;
                $counts[$pid] = $number;
                $DB->update_record('local_btiportal_programme_cohort', (object)[
                    'id' => $row->id, 'cohortsequence' => $number,
                    'cohortcode' => \local_btiportal\cohort_code_helper::make(
                        (string)($programme->code ?? ''), $pid, (int)$row->startdate, $number
                    ),
                ]);
            }
            $index = new xmldb_index('programme_cohort_seq_uq', XMLDB_INDEX_UNIQUE, ['programmeid', 'cohortsequence']);
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }
        upgrade_plugin_savepoint(true, 2026122002, 'local', 'btiportal');
    }

    if ($oldversion < 2026122003) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_btiportal_fees_payment_attempt');
        if ($dbman->table_exists($table)) {
            $fields = [
                new xmldb_field('creditamount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'),
                new xmldb_field('creditcurrency', XMLDB_TYPE_CHAR, '8', null, null, null, null),
            ];
            foreach ($fields as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026122003, 'local', 'btiportal');
    }

    if ($oldversion < 2026122004) {
        require_once($CFG->dirroot . '/local/btiportal/classes/webservice_register_helper.php');
        \local_btiportal\webservice_register_helper::ensure_portal_functions([
            'local_btiportal_assign_lecturer_intake',
        ]);
        external_update_descriptions('local_btiportal');
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026122004, 'local', 'btiportal');
    }

    if ($oldversion < 2026122005) {
        require_once($CFG->dirroot . '/local/btiportal/classes/webservice_register_helper.php');
        external_update_descriptions('local_btiportal');
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026122005, 'local', 'btiportal');
    }

    if ($oldversion < 2026122100) {
        $dbman = $DB->get_manager();
        $event = new xmldb_table('local_btiportal_lecture_event');
        $event->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $event->add_field('timetableid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $event->add_field('occurrencedate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $event->add_field('eventid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $event->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $event->add_index('lecture_event_uq', XMLDB_INDEX_UNIQUE, ['timetableid', 'occurrencedate']);
        if (!$dbman->table_exists($event)) {
            $dbman->create_table($event);
        }
        $attendance = new xmldb_table('local_btiportal_lecture_attendance');
        $attendance->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $attendance->add_field('timetableid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $attendance->add_field('occurrencedate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $attendance->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $attendance->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL);
        $attendance->add_field('markedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $attendance->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $attendance->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $attendance->add_index('lecture_attend_uq', XMLDB_INDEX_UNIQUE, ['timetableid', 'occurrencedate', 'userid']);
        if (!$dbman->table_exists($attendance)) {
            $dbman->create_table($attendance);
        }
        upgrade_plugin_savepoint(true, 2026122100, 'local', 'btiportal');
    }

    if ($oldversion < 2026122101) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_btiportal_grad_delivery');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        foreach (['historyid', 'userid', 'intakeid'] as $field) {
            $table->add_field($field, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        }
        $table->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'pending');
        foreach (['attempts', 'lastattempt', 'sentat'] as $field) {
            $table->add_field($field, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        }
        $table->add_field('lasterror', XMLDB_TYPE_TEXT, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('grad_history_uq', XMLDB_INDEX_UNIQUE, ['historyid']);
        $table->add_index('grad_intake_ix', XMLDB_INDEX_NOTUNIQUE, ['intakeid', 'status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122101, 'local', 'btiportal');
    }
    if ($oldversion < 2026122102) {
        \local_btiportal\webservice_register_helper::ensure_portal_functions(['local_btiportal_academic_delivery']);
        upgrade_plugin_savepoint(true, 2026122102, 'local', 'btiportal');
    }
    if ($oldversion < 2026122104) {
        \local_btiportal\webservice_register_helper::ensure_portal_functions([
            'local_btiportal_assign_lecturer_intake',
        ]);
        external_update_descriptions('local_btiportal');
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026122104, 'local', 'btiportal');
    }

    if ($oldversion < 2026122200) {
        // The portal was rebuilt after the data reset, while its manually-created
        // external service retained only a small subset of function links. Sync
        // every BTI function plus the Moodle functions used by the portal.
        // Calls still run under each token user's own Moodle permissions.
        if (core_component::get_plugin_directory('local', 'btizoomapi')) {
            external_update_descriptions('local_btizoomapi');
        }
        \local_btiportal\webservice_register_helper::ensure_all_portal_functions([
            'core_calendar_create_calendar_events',
            'core_calendar_delete_calendar_events',
            'core_calendar_get_calendar_events',
            'core_course_create_courses',
            'core_course_get_categories',
            'core_course_get_contents',
            'core_course_get_courses_by_field',
            'core_course_update_courses',
            'core_enrol_get_enrolled_users',
            'core_enrol_get_users_courses',
            'core_message_get_conversation_messages',
            'core_message_get_conversations',
            'core_message_get_unread_conversations_count',
            'core_message_get_unread_notification_count',
            'core_message_mark_all_conversation_messages_as_read',
            'core_message_mark_notification_read',
            'core_message_search_contacts',
            'core_message_send_instant_messages',
            'core_role_assign_roles',
            'core_user_create_users',
            'core_user_delete_users',
            'core_user_get_users',
            'core_user_get_users_by_field',
            'core_user_update_picture',
            'core_user_update_users',
            'core_webservice_get_site_info',
            'enrol_manual_enrol_users',
            'message_popup_get_popup_notifications',
            'message_popup_get_unread_popup_notification_count',
            'mod_assign_get_assignments',
            'mod_assign_get_grades',
            'mod_assign_get_submission_status',
            'mod_assign_get_submissions',
            'mod_assign_save_submission',
            'mod_assign_submit_for_grading',
            'mod_forum_add_discussion',
            'mod_forum_add_discussion_post',
            'mod_forum_get_discussion_posts',
            'mod_forum_get_forum_discussions',
            'mod_forum_get_forums_by_courses',
            'mod_quiz_get_attempt_access_information',
            'mod_quiz_get_attempt_review',
            'mod_quiz_get_quiz_access_information',
            'mod_quiz_get_user_best_grade',
            'mod_quiz_get_user_quiz_attempts',
            'mod_quiz_process_attempt',
            'mod_quiz_save_attempt',
            'mod_quiz_start_attempt',
            'local_btizoomapi_ensure_zoom_link',
            'local_btizoomapi_get_zoom_link',
        ]);
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026122200, 'local', 'btiportal');
    }
    if ($oldversion < 2026122201) {
        // Portal image uploads use webservice/upload.php and public catalogue
        // images use webservice/pluginfile.php. Both are disabled by default
        // when the custom service is created, so enable them for the portal API.
        $service = $DB->get_record(
            'external_services',
            ['shortname' => 'bti_portal_api'],
            '*',
            IGNORE_MISSING
        );
        if ($service) {
            $service->uploadfiles = 1;
            $service->downloadfiles = 1;
            $DB->update_record('external_services', $service);
        }
        \local_btiportal\plugin_build_helper::refresh_git_sha();
        upgrade_plugin_savepoint(true, 2026122201, 'local', 'btiportal');
    }
    if ($oldversion < 2026122400) {
        // Legacy Course Units stored Year/Semester numbers on the unit record,
        // but some installations have curriculum assignments without the
        // curriculum_year / curriculum_semester rows required by delivery trees.
        // This idempotently creates only missing structure and preserves units.
        \local_btiportal\curriculum_unit_helper::migrate_from_course_units();
        upgrade_plugin_savepoint(true, 2026122400, 'local', 'btiportal');
    }
    if ($oldversion < 2026122401) {
        // Certificate issuance and student gradebook responses now include
        // programme-level awards and curriculum unit ids; no schema change.
        upgrade_plugin_savepoint(true, 2026122401, 'local', 'btiportal');
    }
    if ($oldversion < 2026122404) {
        // Immutable manual semester payment and reversal ledger for finance staff.
        $table = new xmldb_table('local_btiportal_semester_payment');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('programmeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('academicyearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('semesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('eventtype', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
            $table->add_field('amount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('currency', XMLDB_TYPE_CHAR, '3', null, XMLDB_NOTNULL, null, null);
            $table->add_field('method', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $table->add_field('reference', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $table->add_field('note', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('relatedpaymentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('idempotencykey', XMLDB_TYPE_CHAR, '128', null, XMLDB_NOTNULL, null, null);
            $table->add_field('recordedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('paidat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('semester_payment_idem_uq', XMLDB_INDEX_UNIQUE, ['idempotencykey']);
            $table->add_index('semester_payment_user_ix', XMLDB_INDEX_NOTUNIQUE,
                ['userid', 'academicyearid', 'semesterid', 'timecreated']);
            $table->add_index('semester_payment_related_ix', XMLDB_INDEX_NOTUNIQUE, ['relatedpaymentid']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122404, 'local', 'btiportal');
    }
    if ($oldversion < 2026122405) {
        // Student-specific semester bills may be settled through the manual payment ledger.
        upgrade_plugin_savepoint(true, 2026122405, 'local', 'btiportal');
    }
    if ($oldversion < 2026122406) {
        // Certificate artwork and award names use the programme name.
        upgrade_plugin_savepoint(true, 2026122406, 'local', 'btiportal');
    }
    if ($oldversion < 2026122407) {
        $table = new xmldb_table('local_btiportal_short_payment');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            foreach (['userid', 'programmeid', 'intakeid'] as $field) {
                $table->add_field($field, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            }
            $table->add_field('eventtype', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
            $table->add_field('amount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('currency', XMLDB_TYPE_CHAR, '3', null, XMLDB_NOTNULL, null, null);
            $table->add_field('method', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $table->add_field('reference', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $table->add_field('note', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('relatedpaymentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('idempotencykey', XMLDB_TYPE_CHAR, '128', null, XMLDB_NOTNULL, null, null);
            foreach (['recordedby', 'paidat', 'timecreated'] as $field) {
                $table->add_field($field, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            }
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('short_payment_idem_uq', XMLDB_INDEX_UNIQUE, ['idempotencykey']);
            $table->add_index('short_payment_user_ix', XMLDB_INDEX_NOTUNIQUE, ['userid', 'intakeid']);
            $table->add_index('short_payment_related_ix', XMLDB_INDEX_NOTUNIQUE, ['relatedpaymentid']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122407, 'local', 'btiportal');
    }
    if ($oldversion < 2026122408) {
        $service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
        $functionname = 'local_btiportal_exam_draft_file';
        if ($service && $DB->record_exists('external_functions', ['name' => $functionname])
                && !$DB->record_exists('external_services_functions', [
                    'externalserviceid' => $service->id, 'functionname' => $functionname,
                ])) {
            $DB->insert_record('external_services_functions', (object)[
                'externalserviceid' => $service->id, 'functionname' => $functionname,
            ]);
        }
        upgrade_plugin_savepoint(true, 2026122408, 'local', 'btiportal');
    }
    if ($oldversion < 2026122409) {
        $table = new xmldb_table('local_btiportal_bill_audit');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            foreach (['userid', 'programmeid', 'academicyearid', 'semesterid', 'billid'] as $field) {
                $table->add_field($field, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            }
            $table->add_field('action', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
            $table->add_field('beforedata', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('afterdata', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('reason', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('recordedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('studentperiod', XMLDB_INDEX_NOTUNIQUE, ['userid', 'academicyearid', 'semesterid']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122409, 'local', 'btiportal');
    }
    if ($oldversion < 2027010200) {
        // Short-course payments can be recorded from the portal.
        require_once($CFG->libdir . '/externallib.php');
        external_update_descriptions('local_btiportal');
        foreach (['bti_portal_api', 'btiportal_local'] as $shortname) {
            $service = $DB->get_record('external_services', ['shortname' => $shortname], '*', IGNORE_MISSING);
            foreach (['get_short_course_payments', 'record_short_course_payment', 'reverse_short_course_payment'] as $name) {
                $link = ['externalserviceid' => (int)($service->id ?? 0), 'functionname' => 'local_btiportal_' . $name];
                if ($service && !$DB->record_exists('external_services_functions', $link)) {
                    $DB->insert_record('external_services_functions', (object)$link);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2027010200, 'local', 'btiportal');
    }
    return true;
}
