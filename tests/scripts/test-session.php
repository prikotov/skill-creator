<?php
/**
 * Тесты test-session: отказы входа (без сети/pi). Запуск: php tests/scripts/test-session.php. Код 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';

$root = dirname(__DIR__, 2);
check(lintOk($root . '/scripts/test-session.php'), 'php -l scripts/test-session.php');

$run = static function (string $args) use ($root): array {
    exec('php ' . escapeshellarg($root . '/scripts/test-session.php') . ' ' . $args . ' 2>/dev/null', $o, $rc);
    return [$rc, implode("\n", $o)];
};

// без --skill → отказ
[$rc, $out] = $run('');
$d = json_decode($out, true);
check($rc === 1 && ($d['ok'] ?? true) === false, 'test-session: без --skill — код 1');
// --skill есть, без --task → отказ
[$rc, $out] = $run('--skill ' . escapeshellarg(sys_get_temp_dir()));
check($rc === 1 && str_contains($out, '--task'), 'test-session: без --task — код 1');
// --project не существует → отказ
[$rc, $out] = $run('--skill ' . escapeshellarg(sys_get_temp_dir()) . ' --task x --project /nonexistent-dir-xyz');
check($rc === 1 && str_contains($out, '--project'), 'test-session: плохой --project — код 1');

testFinish('scripts/test-session');