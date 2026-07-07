<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname']               = 'Learning Twin Intelligence';
$string['pluginname_short']         = 'Learning Twin';

// Navigation.
$string['learner_dashboard']        = 'My Learning Twin';
$string['manager_dashboard']        = 'Team Overview';
$string['admin_dashboard']          = 'Platform Analytics';
$string['my_dashboard']             = 'My Dashboard';
$string['team_overview']            = 'Team Overview';
$string['what_if_simulation']       = 'What-If Simulation';
$string['manage_topics']            = 'Manage Topic Mapping';

// KPI labels.
$string['twin_score']               = 'Twin Score';
$string['confidence_score']         = 'Confidence Score';
$string['completion_probability']   = 'Completion Probability';
$string['predicted_score']          = 'Predicted Score';
$string['risk_level']               = 'Risk Level';
$string['avg_score']                = 'Avg Score';
$string['courses_completed']        = 'Courses Completed';
$string['total_enrolled']           = 'total enrolled';
$string['time_invested']            = 'Time Invested';
$string['total_learning_time']      = 'total learning time';
$string['out_of_100']               = '/ 100';
$string['predicted']                = 'predicted';
$string['based_on_activity']        = 'based on recent activity';
$string['across_all_courses']       = 'across all courses';

// Profile.
$string['learning_twin_profile']    = 'Learning Twin Profile';
$string['learning_profile']         = 'Learning Profile';
$string['learning_pattern']         = 'Learning Pattern';
$string['engagement_pattern']       = 'Engagement Pattern';
$string['skill_vector']             = 'Topic Mastery';
$string['topic_mastery']            = 'Topic mastery';
$string['weak_topics']              = 'Weak Topics';

// Charts.
$string['engagement_trend']         = 'Engagement Trend';
$string['engagement_trends']        = 'Engagement Trends';
$string['last_30_days']             = 'Last 30 days';
$string['predicted_vs_actual']      = 'Predicted vs Actual';

// Recommendations.
$string['recommended_path']         = 'Recommended Learning Path';
$string['recommendations']          = 'Recommendations';
$string['next_action']              = 'Next Best Action';
$string['personalised']             = 'Personalised';
$string['start']                    = 'Start';
$string['dismiss']                  = 'Dismiss';
$string['no_recommendations']       = 'No recommendations right now.';
$string['keep_learning']            = 'Keep engaging with your courses — recommendations will appear as your profile builds.';
$string['start_now']                = 'Start Now';

// States.
$string['low']                      = 'Low';
$string['medium']                   = 'Medium';
$string['high']                     = 'High';
$string['pending']                  = 'Pending';
$string['completed']                = 'Completed';
$string['no_topics_yet']            = 'No topic data yet.';
$string['complete_activities']      = 'Complete some activities to build your skill vector.';
$string['no_predictions_yet']       = 'Predictions will appear once cron has run.';
$string['no_data_yet']              = 'No data yet — run cron tasks to generate insights.';

// Manager.
$string['team_subtitle']            = 'Insights across your direct reports';
$string['team_size']                = 'Team Size';
$string['active_learners']          = 'active learners';
$string['avg_completion_prob']      = 'Avg Completion Prob';
$string['team_average']             = 'team average';
$string['at_risk']                  = 'At Risk';
$string['high_risk_learners']       = 'high-risk learners';
$string['medium_risk']              = 'Medium Risk';
$string['need_attention']           = 'need attention';
$string['risk_distribution']        = 'Risk Distribution';
$string['course_effectiveness']     = 'Course Effectiveness';
$string['team_members']             = 'Team Members';
$string['search_members']           = 'Search members\u2026';
$string['name']                     = 'Name';
$string['completion_prob']          = 'Completion Prob';
$string['pattern']                  = 'Pattern';
$string['courses']                  = 'Courses';
$string['no_team_members']          = 'No team members found.';
$string['setup_team_mapping']       = 'Set the reporting_manager custom field or configure manual mapping.';
$string['risk_heatmap']             = 'Risk Heatmap';
$string['user_vs_topic']            = 'User × Topic mastery';
$string['interventions']            = 'Recommended Interventions';
$string['no_interventions']         = 'No interventions needed.';
$string['team_on_track']            = 'Your team is performing well — no urgent interventions required.';
$string['export']                   = 'Export';
$string['high_risk_platform']       = 'high-risk platform-wide';

// Admin.
$string['platform_analytics_subtitle'] = 'Platform-wide learning intelligence metrics';
$string['total_users']              = 'Total Users';
$string['tracked']                  = 'tracked';
$string['total_events']             = 'Total Events';
$string['raw_activity_records']     = 'raw activity records';
$string['avg_twin_score']           = 'Avg Twin Score';
$string['platform_wide']            = 'platform-wide';
$string['prediction_accuracy']      = 'Prediction Accuracy';
$string['evaluated']                = 'evaluated';
$string['ai_success_rate']          = 'AI Success Rate';
$string['api_calls']                = 'API calls';
$string['course_effectiveness_ranking'] = 'Course Effectiveness Ranking';
$string['course']                   = 'Course';
$string['learners']                 = 'Learners';
$string['effectiveness_bar']        = 'Effectiveness';
$string['export_data']              = 'Export Data';

// Simulation.
$string['simulation_tool']          = 'What-If Simulation';
$string['simulation_subtitle']      = 'Predict the impact of course design changes on learner outcomes';
$string['select_course']            = 'Select a Course';
$string['load']                     = 'Load';
$string['scenario']                 = 'Scenario';
$string['scenario_type']            = 'Scenario Type';
$string['sim_duration']             = 'Duration Change';
$string['sim_duration_desc']        = 'Add or remove content hours';
$string['sim_module_removal']       = 'Remove a Module';
$string['sim_removal_desc']         = 'Simulate removing a specific activity';
$string['sim_reorder']              = 'Reorder Modules';
$string['sim_reorder_desc']         = 'Change the sequence of course content';
$string['sim_language']             = 'Language Change';
$string['sim_language_desc']        = 'Switch the delivery language';
$string['projected_impact']         = 'Projected Impact';
$string['select_scenario']          = 'Select a scenario and configure it on the left';
$string['run_simulation_hint']      = 'Configure the scenario, then click Run Simulation to see predicted impact.';
$string['run_simulation']           = 'Run Simulation';

// Settings.
$string['settings_general']         = 'General Settings';
$string['settings_enabled']         = 'Enable Learning Twin';
$string['settings_enabled_desc']    = 'Enable or disable the Learning Twin Intelligence layer globally.';
$string['settings_ai']              = 'AI Provider Configuration';
$string['settings_ai_desc']         = 'Configure AI providers for enhanced insights. The system works fully without AI keys.';
$string['settings_ai_provider']     = 'AI Provider';
$string['settings_ai_provider_desc'] = 'Select which AI provider to use. Set to Disabled to use rule-based insights only.';
$string['ai_disabled']              = 'Disabled (rule-based only)';
$string['ai_auto']                  = 'Auto (OpenAI \u2192 Gemini \u2192 fallback)';
$string['settings_openai_key']      = 'OpenAI API Key';
$string['settings_openai_key_desc'] = 'Your OpenAI API key. Stored encrypted.';
$string['settings_openai_model']    = 'OpenAI Model';
$string['settings_gemini_key']      = 'Google Gemini API Key';
$string['settings_gemini_key_desc'] = 'Your Google AI Studio API key. Stored encrypted.';
$string['settings_gemini_model']    = 'Gemini Model';
$string['settings_mapping']         = 'Manager Mapping';
$string['settings_manager_field']   = 'Reporting Manager Field Shortname';
$string['settings_manager_field_desc'] = 'Shortname of the custom user profile field containing the manager\'s Moodle username.';
$string['settings_performance']     = 'Performance';
$string['settings_cache_ttl']       = 'Dashboard Cache TTL (seconds)';
$string['settings_cache_ttl_desc']  = 'How long dashboard data is cached. Default: 300 (5 minutes).';
$string['settings_batch_size']      = 'Cron Batch Size';
$string['settings_batch_size_desc'] = 'Maximum users to process per cron run. Lower if timeouts occur.';
$string['settings_links']           = 'Quick Links';

// Cron tasks.
$string['task_calculate_metrics']        = 'Learning Twin: Calculate normalised metrics';
$string['task_update_predictions']       = 'Learning Twin: Update predictions';
$string['task_generate_recommendations'] = 'Learning Twin: Generate recommendations';
$string['task_update_team_cache']        = 'Learning Twin: Update team mapping cache';
$string['task_build_twin_profiles']      = 'Learning Twin: Build Learning Twin profiles';

// Privacy.
$string['privacy:metadata:learningtwin_events']             = 'Raw Moodle activity events captured by Learning Twin.';
$string['privacy:metadata:learningtwin_events:userid']      = 'The user ID of the learner.';
$string['privacy:metadata:learningtwin_events:eventname']   = 'The name of the Moodle event.';
$string['privacy:metadata:learningtwin_events:timecreated'] = 'When the event was triggered.';
$string['privacy:metadata:learningtwin_profile']            = 'The computed Learning Twin profile for a user.';
$string['privacy:metadata:learningtwin_profile:userid']     = 'The ID of the user this profile belongs to.';
$string['privacy:metadata:learningtwin_profile:skill_vector'] = 'JSON-encoded topic mastery scores.';
$string['privacy:metadata:learningtwin_profile:confidence_score'] = 'Computed confidence score (0-1).';
$string['privacy:metadata:learningtwin_profile:risk_score'] = 'Computed risk score (0-1).';
$string['privacy:metadata:learningtwin_profile:completion_probability'] = 'Predicted completion probability (0-1).';
