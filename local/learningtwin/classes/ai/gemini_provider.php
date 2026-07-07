<?php
namespace local_learningtwin\ai;
defined('MOODLE_INTERNAL') || die();

class gemini_provider implements provider_interface {
    private string $api_key;
    private string $model;

    public function __construct(string $api_key, string $model = 'gemini-1.5-flash') {
        $this->api_key = $api_key;
        $this->model   = $model;
    }
    public function get_name(): string { return 'gemini'; }
    public function is_available(): bool { return !empty(trim($this->api_key)); }

    public function generate(string $prompt): string {
        if (!$this->is_available()) { return ''; }
        $start   = microtime(true);
        $url     = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key={$this->api_key}";
        $payload = json_encode([
            'contents'         => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['maxOutputTokens' => 300, 'temperature' => 0.5],
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ]);
        $response  = curl_exec($ch);
        $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $latency   = (int)((microtime(true) - $start) * 1000);
        curl_close($ch);
        $ok = ($http_code === 200 && $response);
        $this->log($ok, $latency, $ok ? '' : (string)$response, $prompt);
        if (!$ok) { return ''; }
        $data = json_decode($response, true);
        return trim($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
    }

    private function log(bool $ok, int $ms, string $err, string $prompt): void {
        global $DB;
        try {
            $r = new \stdClass();
            $r->provider    = $this->get_name();
            $r->prompt_hash = hash('sha256', $prompt);
            $r->success     = $ok ? 1 : 0;
            $r->error       = $err ?: null;
            $r->latency_ms  = $ms;
            $r->timecreated = time();
            $DB->insert_record('learningtwin_ai_log', $r, false);
        } catch (\Throwable $e) {}
    }
}
