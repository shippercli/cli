<?php

declare(strict_types=1);

use App\Deployment\ProviderRegistry;
use Illuminate\Support\Facades\Artisan;
use Tests\Fixtures\TestMarkupProvider;

/**
 * @param array<string, mixed> $providerConfig
 *
 * @return array{int, string}
 */
function runWithMarkupProvider(string $command, array $providerConfig = []): array
{
    ProviderRegistry::register('markup-test', TestMarkupProvider::class);
    $config = \tempnam(\sys_get_temp_dir(), 'shipper-output-');
    \assert(\is_string($config));

    try {
        \file_put_contents($config, \json_encode([
            'providers' => ['markup-test' => $providerConfig],
            'projects' => ['api' => ['provider' => 'markup-test', 'path' => '.', 'profiles' => ['production' => ['branch' => 'main']]]],
        ], JSON_THROW_ON_ERROR));

        $arguments = ['--config' => $config];
        if ($command !== 'validate') {
            $arguments['project'] = 'api';
        }
        if (\in_array($command, ['apply', 'destroy'], true)) {
            $arguments['--force'] = true;
        }

        return [Artisan::call($command, $arguments), Artisan::output()];
    } finally {
        \unlink($config);
    }
}

\test('provider text that resembles console markup is printed unchanged', function (string $command): void {
    [$exitCode, $output] = \runWithMarkupProvider($command);

    \expect($exitCode)->toBe(0)->and($output)->toContain(TestMarkupProvider::TEXT);
})->with(['logs', 'plan']);

\test('status JSON keeps values that resemble console markup', function (): void {
    [$exitCode, $output] = \runWithMarkupProvider('status');

    \expect($exitCode)->toBe(0)
        ->and(\json_decode($output, true, flags: JSON_THROW_ON_ERROR))->toBe(['message' => TestMarkupProvider::TEXT]);
});

\test('a PHP error in a provider is reported without URL credentials', function (string $command): void {
    [$exitCode, $output] = \runWithMarkupProvider($command, ['error_in' => $command]);

    \expect($exitCode)->toBe(1)
        ->and($output)->toContain('Broken request to https://[redacted]@example.test/repo.git');
})->with(['validate', 'plan', 'apply', 'destroy']);
