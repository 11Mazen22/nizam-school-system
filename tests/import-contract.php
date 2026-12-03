<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Isolated regression checks: no school database or credentials required.
require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

$path = tempnam(sys_get_temp_dir(), 'school-import-');
$service = new App\Services\ImportService();
$checks = 0;
try {
    foreach ([
        ["Name,Name\nEnglish,Arabic\n", ['Name']],
        ["Name,\nEnglish,Arabic\n", ['Name']],
        ["Wrong\nValue\n", ['Name']],
        ["Name,Unexpected\nValue,Other\n", ['Name']],
    ] as [$csv, $headers]) {
        file_put_contents($path, $csv);
        try {
            $service->parseFile($path, $headers);
            throw new LogicException('Invalid headers accepted');
        } catch (RuntimeException $expected) {
            $checks++;
        }
    }
    file_put_contents($path, "Name (Arabic),Name (English)\nهضبة الأهرام,Hadaba\n");
    $rows = $service->parseFile($path, ['Name (English)', 'Name (Arabic)']);
    if ($rows !== [['Name (Arabic)' => 'هضبة الأهرام', 'Name (English)' => 'Hadaba']]) {
        throw new LogicException('Reordered bilingual headers mapped incorrectly');
    }
    $checks++;
    // Import never carries a password: the person chooses their own at
    // activation. The only pre-write password rule left is the shared policy
    // the activation screen uses, so prove it still rejects a weak choice.
    if (App\Services\PasswordPolicyService::validate('short', 'short', 'unused', 'Unused') !== App\Services\PasswordPolicyService::ERR_TOO_SHORT) {
        throw new LogicException('Short password accepted');
    }
    $checks++;
    if (App\Services\PasswordPolicyService::validate('Quiet-Harbor-7788!', 'Quiet-Harbor-7788!', 'unused', 'Unused') !== null) {
        throw new LogicException('Strong password rejected');
    }
    $checks++;
    echo "PASS: {$checks} import and pre-write validation checks\n";
} finally {
    unlink($path);
}
