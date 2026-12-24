<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

\test('an unknown command is named and similar commands are suggested', function (string $command, string $expected): void {
    $process = new Process([PHP_BINARY, \base_path('shipper'), $command, '--no-ansi']);
    $process->run();
    $output = $process->getOutput().$process->getErrorOutput();

    \expect($process->getExitCode())->toBe(1);
    \expect($output)->toContain("Command \"{$command}\" is not defined")
        ->toContain($expected);
    \expect(\str_contains($output, 'getName'))->toBeFalse();
})->with([
    'no similar command' => ['frobnicate', 'not defined'],
    'misspelled command' => ['validtae', 'validate'],
]);

\test('shipper without a command lists the commands', function (): void {
    $process = new Process([PHP_BINARY, \base_path('shipper'), '--no-ansi']);
    $process->run();

    \expect($process->getExitCode())->toBe(0);
    \expect($process->getOutput())->toContain('validate');
});
