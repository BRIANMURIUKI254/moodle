<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Built-in admissions CMS callback targets (used when plugin config and env are empty).
 */
class admissions_callback_defaults {
    public const FEES_CALLBACK_URL = 'https://api.bti.ac.ke/applications/fees-callback';

    /** Same value as CMS LMS_FEES_CALLBACK_SECRET. */
    public const FEES_CALLBACK_SECRET =
        'b11c74db6ec8531da61fce19f737952d9e6422b40be7c24725a8fcdfbd628fa2';
}