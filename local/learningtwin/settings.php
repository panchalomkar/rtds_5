<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_learningtwin',
        get_string('pluginname', 'local_learningtwin')
    );

    $ADMIN->add('localplugins', $settings);

    // General.
    $settings->add(new admin_setting_heading(
        'local_learningtwin/general_heading',
        get_string('settings_general', 'local_learningtwin'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_learningtwin/enabled',
        get_string('settings_enabled', 'local_learningtwin'),
        get_string('settings_enabled_desc', 'local_learningtwin'),
        1
    ));

    // AI Provider.
    $settings->add(new admin_setting_heading(
        'local_learningtwin/ai_heading',
        get_string('settings_ai', 'local_learningtwin'),
        get_string('settings_ai_desc', 'local_learningtwin')
    ));

    $settings->add(new admin_setting_configselect(
        'local_learningtwin/ai_provider',
        get_string('settings_ai_provider', 'local_learningtwin'),
        get_string('settings_ai_provider_desc', 'local_learningtwin'),
        'disabled',
        [
            'disabled' => get_string('ai_disabled', 'local_learningtwin'),
            'openai'   => 'OpenAI',
            'gemini'   => 'Google Gemini',
            'auto'     => get_string('ai_auto', 'local_learningtwin'),
        ]
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'local_learningtwin/openai_api_key',
        get_string('settings_openai_key', 'local_learningtwin'),
        get_string('settings_openai_key_desc', 'local_learningtwin'),
        ''
    ));

    $settings->add(new admin_setting_configselect(
        'local_learningtwin/openai_model',
        get_string('settings_openai_model', 'local_learningtwin'),
        '',
        'gpt-4o-mini',
        [
            'gpt-4o-mini'    => 'GPT-4o Mini (fast, cost-effective)',
            'gpt-4o'         => 'GPT-4o (most capable)',
            'gpt-3.5-turbo'  => 'GPT-3.5 Turbo (legacy)',
        ]
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'local_learningtwin/gemini_api_key',
        get_string('settings_gemini_key', 'local_learningtwin'),
        get_string('settings_gemini_key_desc', 'local_learningtwin'),
        ''
    ));

    $settings->add(new admin_setting_configselect(
        'local_learningtwin/gemini_model',
        get_string('settings_gemini_model', 'local_learningtwin'),
        '',
        'gemini-1.5-flash',
        [
            'gemini-1.5-flash' => 'Gemini 1.5 Flash (fast)',
            'gemini-1.5-pro'   => 'Gemini 1.5 Pro (powerful)',
        ]
    ));

    // Manager mapping.
    $settings->add(new admin_setting_heading(
        'local_learningtwin/mapping_heading',
        get_string('settings_mapping', 'local_learningtwin'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_learningtwin/manager_field_shortname',
        get_string('settings_manager_field', 'local_learningtwin'),
        get_string('settings_manager_field_desc', 'local_learningtwin'),
        'reporting_manager',
        PARAM_ALPHANUMEXT
    ));

    // Performance.
    $settings->add(new admin_setting_heading(
        'local_learningtwin/perf_heading',
        get_string('settings_performance', 'local_learningtwin'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_learningtwin/cache_ttl',
        get_string('settings_cache_ttl', 'local_learningtwin'),
        get_string('settings_cache_ttl_desc', 'local_learningtwin'),
        '300',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'local_learningtwin/batch_size',
        get_string('settings_batch_size', 'local_learningtwin'),
        get_string('settings_batch_size_desc', 'local_learningtwin'),
        '500',
        PARAM_INT
    ));
}
