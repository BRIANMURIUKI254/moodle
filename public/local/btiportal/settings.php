<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig && isset($ADMIN) && $ADMIN->fulltree && isset($settings) && $settings) {
    $settings->add(new admin_setting_configtextarea(
        'local_btiportal/inactivealertadminemails',
        get_string('inactivealertadminemails', 'local_btiportal'),
        get_string('inactivealertadminemails_desc', 'local_btiportal'),
        '',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configtext(
        'local_btiportal/portalurl',
        get_string('portalurl', 'local_btiportal'),
        get_string('portalurl_desc', 'local_btiportal'),
        'https://lms.bticollege.ac.ke',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_btiportal/feesgate_enabled',
        get_string('feesgate_enabled', 'local_btiportal'),
        get_string('feesgate_enabled_desc', 'local_btiportal'),
        0
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'local_btiportal/paystack_secret_key',
        get_string('paystack_secret_key', 'local_btiportal'),
        get_string('paystack_secret_key_desc', 'local_btiportal'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'local_btiportal/paystack_public_key',
        get_string('paystack_public_key', 'local_btiportal'),
        get_string('paystack_public_key_desc', 'local_btiportal'),
        '',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configtext(
        'local_btiportal/paystack_collection_currency',
        get_string('paystack_collection_currency', 'local_btiportal'),
        get_string('paystack_collection_currency_desc', 'local_btiportal'),
        'KES',
        PARAM_ALPHANUMEXT
    ));
    $settings->add(new admin_setting_configtext(
        'local_btiportal/fx_usd_kes_rate',
        get_string('fx_usd_kes_rate', 'local_btiportal'),
        get_string('fx_usd_kes_rate_desc', 'local_btiportal'),
        '129.50',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_btiportal/fx_live_enabled',
        get_string('fx_live_enabled', 'local_btiportal'),
        get_string('fx_live_enabled_desc', 'local_btiportal'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'local_btiportal/fx_cache_hours',
        get_string('fx_cache_hours', 'local_btiportal'),
        get_string('fx_cache_hours_desc', 'local_btiportal'),
        '24',
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'local_btiportal/paystack_channels',
        get_string('paystack_channels', 'local_btiportal'),
        get_string('paystack_channels_desc', 'local_btiportal'),
        'auto',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configtext(
        'local_btiportal/admissions_fees_callback_url',
        get_string('admissions_fees_callback_url', 'local_btiportal'),
        get_string('admissions_fees_callback_url_desc', 'local_btiportal'),
        \local_btiportal\admissions_callback_defaults::FEES_CALLBACK_URL,
        PARAM_URL
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'local_btiportal/admissions_fees_callback_secret',
        get_string('admissions_fees_callback_secret', 'local_btiportal'),
        get_string('admissions_fees_callback_secret_desc', 'local_btiportal'),
        \local_btiportal\admissions_callback_defaults::FEES_CALLBACK_SECRET
    ));
    $settings->add(new admin_setting_configtext(
        'local_btiportal/admissions_checkout_return_url',
        get_string('admissions_checkout_return_url', 'local_btiportal'),
        get_string('admissions_checkout_return_url_desc', 'local_btiportal'),
        'https://bti.ac.ke/apply/status',
        PARAM_URL
    ));
}

if ($hassiteconfig && isset($ADMIN)) {
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_intake_timetable',
        'Intake timetable',
        new moodle_url('/local/btiportal/intake_timetable.php'),
        'local/btiportal:managetimetable'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_progression',
        'Student progression',
        new moodle_url('/local/btiportal/student_progression.php'),
        'local/btiportal:manageacademic'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_cohorts',
        'Programme cohorts',
        new moodle_url('/local/btiportal/cohort_directory.php'),
        'local/btiportal:manageacademic'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_graduation',
        'Student graduation',
        new moodle_url('/local/btiportal/student_graduation.php'),
        'local/btiportal:manageacademic'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_cohort_graduation',
        'Cohort graduation and delivery',
        new moodle_url('/local/btiportal/cohort_graduation.php'),
        'local/btiportal:manageacademic'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_programmeaccreditation',
        get_string('programme_accreditation_admin', 'local_btiportal'),
        new moodle_url('/local/btiportal/programme_accreditation.php'),
        'local/btiportal:manageacademic'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_academicperiods',
        'Intake academic periods',
        new moodle_url('/local/btiportal/academic_periods.php'),
        'local/btiportal:manageacademic'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_admissionsfees',
        get_string('admissions_fees_admin', 'local_btiportal'),
        new moodle_url('/local/btiportal/admissions_fees.php'),
        'local/btiportal:manageacademic'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_shortfeeledger',
        'Short-course fee ledger',
        new moodle_url('/local/btiportal/short_fee_ledger.php'),
        'local/btiportal:managestudentfees'
    ));
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_btiportal_feeledger',
        'Student fee ledger',
        new moodle_url('/local/btiportal/fee_ledger.php'),
        'local/btiportal:managestudentfees'
    ));
}
