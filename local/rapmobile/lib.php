<?php

/**
 * Hook called after every webservice response
 */
function local_rapmobile_after_execute_webservice($function, $params, $response) {
    global $CFG;

    if ($function === 'core_enrol_get_users_courses') {
        $wstoken = optional_param('wstoken', '', PARAM_ALPHANUM);

        if (is_array($response)) {
            foreach ($response as &$course) {
                if (!empty($course['courseimage'])) {
                    $course['courseimage'] = str_replace(
                        $CFG->wwwroot . '/pluginfile.php',
                        $CFG->wwwroot . '/webservice/pluginfile.php',
                        $course['courseimage']
                    ) . '?token=' . $wstoken;
                }
            }
        }
    }

    return $response;
}