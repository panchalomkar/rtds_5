<?php
namespace local_learningtwin\ai;
defined('MOODLE_INTERNAL') || die();

interface provider_interface {
    public function generate(string $prompt): string;
    public function is_available(): bool;
    public function get_name(): string;
}
