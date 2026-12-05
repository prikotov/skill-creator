<?php
/**
 * skill-creator: тест свежей сессией — порог готовности навыка.
 *
 *   php scripts/test-session.php --skill /path/to/skill --project /path/to/project \
 *       --task "типовая задача" --label typical --criterion "что считать успехом" \
 *       --task "пограничная" --label boundary --criterion "..." \
 *       --task "неуместная" --label inappropriate --criterion "..."
 *
 * Запускает `pi -a -p "<задача>"` в каталоге проекта (чистый контекст, скиллы грузятся),
 * сохраняет вывод каждой задачи в <skill>/tests/fresh-session/<label>.txt и пишет
 * <skill>/tests/fresh-session.md с таблицей задач/критериев/выводов и плейсхолдерами
 * вердиктов {{VERDICT_<label>}}. Агент сверяет вывод с критерием и заполняет вердикт
 * PASS/FAIL. Навык не «готов», пока в fresh-session.md есть {{…}} или вердикт не PASS.
 * stdout — JSON. Код выхода 0/1.
 */
declare(strict_types=1);

/** Разбор аргументов: повторяемые --key собираются в массив. */
function argv(array $argv): array
{
    $opt = [];
    $n = count($argv);
    for ($i = 1; $i < $n; $i++) {
        if (str_starts_with($argv[$i], '--') && isset($argv[$i + 1]) && !str_starts_with($argv[$i + 1], '--')) {
            $k = substr($argv[$i], 2);
            if (isset($opt[$k])) {
                $opt[$k] = is_array($opt[$k]) ? $opt[$k] : [$opt[$k]];
                $opt[$k][] = $argv[++$i];
            } else {
                $opt[$k] = $argv[++$i];
            }
        }
    }
    return $opt;
}

function fail(string $msg): never
{
    fwrite(STDERR, $msg . "\n");
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE), "\n";
    exit(1);
}

function asArray(mixed $v): array
{
    if ($v === null) {
        return [];
    }
    return is_array($v) ? $v : [$v];
}

$opt = argv($argv);
$skill = $opt['skill'] ?? '';
$project = $opt['project'] ?? getcwd();
$tasks = asArray($opt['task'] ?? null);
$labels = asArray($opt['label'] ?? null);
$criteria = asArray($opt['criterion'] ?? null);
$timeout = (int)($opt['timeout'] ?? 280);

if ($skill === '' || !is_dir($skill)) {
    fail('usage: --skill /path/to/skill (каталог навыка) --project /path/to/project --task "..." [--label ..] [--criterion ..]');
}
if ($tasks === []) {
    fail('нужна хотя бы одна --task "задача для свежей сессии"');
}
if (!is_dir($project)) {
    fail("--project: каталог не существует: {$project}");
}
$pi = trim((string)shell_exec('command -v pi 2>/dev/null'));
if ($pi === '') {
    fail('pi не найден в PATH — тест свежей сессии требует pi CLI');
}

$outDir = $skill . '/tests/fresh-session';
if (!is_dir($outDir) && !@mkdir($outDir, 0777, true)) {
    fail("каталог не создать: {$outDir}");
}

$rows = [];
$ran = [];
foreach ($tasks as $i => $task) {
    $label = $labels[$i] ?? ('task-' . ($i + 1));
    $label = preg_replace('~[^a-z0-9_-]+~i', '-', $label);
    $criterion = $criteria[$i] ?? '';
    $outFile = $outDir . '/' . $label . '.txt';
    $cmd = 'cd ' . escapeshellarg($project) . ' && timeout ' . $timeout . ' pi -a -p ' . escapeshellarg($task) . ' > ' . escapeshellarg($outFile) . ' 2>&1';
    exec($cmd, $unused, $rc);
    $ran[] = ['label' => $label, 'exit' => $rc, 'output' => $outFile];
    $excerpt = trim((string)@file_get_contents($outFile));
    $excerpt = mb_substr($excerpt, 0, 400);
    $rows[] = '| ' . $label . ' | ' . str_replace(['|', "\n"], ['/', ' '], $task) . ' | '
        . str_replace(['|', "\n"], ['/', ' '], $criterion) . ' | `tests/fresh-session/' . $label . '.txt` | {{VERDICT_' . $label . '}} |';
}

$md = "# Тест свежей сессией — " . basename($skill) . "\n\n"
    . "Порог готовности: навык не «готов», пока вердикты не PASS и есть `{{…}}`.\n"
    . "Проект: `{$project}`. Запуск: `pi -a -p` (чистый контекст). Выводы — в `tests/fresh-session/`.\n\n"
    . "| Задача | Промпт | Критерий | Вывод | Вердикт |\n|---|---|---|---|---|\n"
    . implode("\n", $rows) . "\n\n"
    . "Сверь вывод каждой задачи с критерием и замени `{{VERDICT_*}}` на PASS/FAIL (+ почему).\n";
file_put_contents($skill . '/tests/fresh-session.md', $md);

echo json_encode([
    'ok' => true,
    'skill' => $skill,
    'project' => $project,
    'ran' => $ran,
    'artifact' => $skill . '/tests/fresh-session.md',
    'next' => 'сверь выводы с критериями, заполни вердикты PASS/FAIL; навык готов только без {{…}} и с PASS',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";