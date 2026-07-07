<?php
namespace local_learningtwin\ai;
defined('MOODLE_INTERNAL') || die();

class fallback_provider implements provider_interface {
    public function get_name(): string { return 'rule_based'; }
    public function is_available(): bool { return true; }

    public function generate(string $prompt): string {
        $p = strtolower($prompt);
        if (strpos($p, 'risk') !== false) {
            if (strpos($p, 'high') !== false) {
                return 'Immediate attention is needed. Low engagement, below-average success rates, and extended inactivity are creating significant completion risk. Schedule dedicated study time this week.';
            }
            if (strpos($p, 'medium') !== false) {
                return 'Moderate risk detected. Inconsistent engagement recently. Setting a regular study schedule and completing recommended activities should bring progress back on track.';
            }
            return 'Low risk. You are progressing well. Maintain your current study pattern to stay on track.';
        }
        if (strpos($p, 'recommend') !== false || strpos($p, 'suggest') !== false) {
            return 'This activity is recommended because it directly addresses a knowledge gap in your current skill profile. Completing it will boost your mastery score for this topic.';
        }
        if (strpos($p, 'topic') !== false || strpos($p, 'weak') !== false) {
            return 'Your skill profile shows an opportunity for growth here. Focused practice on the recommended activities will help close this gap quickly.';
        }
        return 'Continue engaging with course materials regularly. Focus on areas where your success rate is below 60% and revisit completed activities to reinforce your knowledge.';
    }
}
