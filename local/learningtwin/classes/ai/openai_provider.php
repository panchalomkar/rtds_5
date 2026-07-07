<?php
namespace local_learningtwin\ai;
defined('MOODLE_INTERNAL') || die();

class openai_provider implements provider_interface {
    private string $api_key;
    private string $model;

    public function __construct(string $api_key, string $model = 'gpt-4o-mini') {
        $this->api_key = $api_key;
        $this->model   = $model;
    }
    public function get_name(): string { return 'openai'; }
    public function is_available(): bool { return !empty(trim($this->api_key)); }

    public function generate(string $prompt): string {
        if (!$this->is_available()) { return ''; }
        $start = microtime(true);
        $payload = json_encode([
            'model'       => $this->model,
            'messages'    => [['role' => 'user', 'content' => $prompt]],
            'max_tokens'  => 300,
            'temperature' => 0.5,
        ]);
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->api_key,
            ],
        ]);
        $response  = curl_exec($ch);
        $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $latency   = (int)((microtime(true) - $start) * 1000);
        curl_close($ch);
        $ok = ($http_code === 200 && $response);
        $this->log($ok, $latency, $ok ? '' : (string)$response, $prompt);
        if (!$ok) { return ''; }
        $data = json_decode($response, true);
        return trim($data['choices'][0]['message']['content'] ?? '');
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
