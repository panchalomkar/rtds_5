<?php
namespace local_learningtwin\ai;
defined('MOODLE_INTERNAL') || die();

class ai_manager {
    private static ?provider_interface $instance = null;

    public static function get_provider(): provider_interface {
        if (self::$instance !== null) { return self::$instance; }

        $cfg          = get_config('local_learningtwin');
        $mode         = $cfg->ai_provider    ?? 'disabled';
        $openai_key   = $cfg->openai_api_key ?? '';
        $gemini_key   = $cfg->gemini_api_key ?? '';
        $openai_model = $cfg->openai_model   ?? 'gpt-4o-mini';
        $gemini_model = $cfg->gemini_model   ?? 'gemini-1.5-flash';

        switch ($mode) {
            case 'openai':
                $p = new openai_provider($openai_key, $openai_model);
                self::$instance = $p->is_available() ? $p : new fallback_provider();
                break;
            case 'gemini':
                $p = new gemini_provider($gemini_key, $gemini_model);
                self::$instance = $p->is_available() ? $p : new fallback_provider();
                break;
            case 'auto':
                $oa = new openai_provider($openai_key, $openai_model);
                if ($oa->is_available()) { self::$instance = $oa; break; }
                $gm = new gemini_provider($gemini_key, $gemini_model);
                if ($gm->is_available()) { self::$instance = $gm; break; }
                self::$instance = new fallback_provider();
                break;
            default:
                self::$instance = new fallback_provider();
        }

        return self::$instance;
    }

    public static function generate(string $prompt): string {
        try {
            return self::get_provider()->generate($prompt);
        } catch (\Throwable $e) {
            debugging('local_learningtwin AI error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return (new fallback_provider())->generate($prompt);
        }
    }

    public static function reset(): void { self::$instance = null; }
}
