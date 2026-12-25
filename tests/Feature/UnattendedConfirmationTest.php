<?php

declare(strict_types=1);

use App\Actions\GetOpenPullRequestsAction;
use App\Deployment\ProviderRegistry;
use App\Flows\CleanupOrphanedSitesFlow;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Fixtures\TestContractProvider;
use Tests\Fixtures\TestShipperPlugin;

/**
 * Laravel's artisan() helper answers prompts itself, so drive the kernel directly.
 *
 * @param array<string, mixed> $arguments
 *
 * @return array{int, string}
 */
function runUnattended(array $arguments, string $typed = ''): array
{
    $stream = \fopen('php://memory', 'r+');
    \assert(\is_resource($stream));
    \fwrite($stream, $typed);
    \rewind($stream);
    $input = new ArrayInput($arguments);
    $input->setStream($stream);
    $output = new BufferedOutput;

    return [\app(Kernel::class)->handle($input, $output), $output->fetch()];
}

\beforeEach(function (): void {
    ProviderRegistry::registerPlugin(new TestShipperPlugin);
});

\test('unattended commands fail without --force instead of reporting success', function (string $command, string $cancelled, array $options): void {
    [$exitCode, $output] = \runUnattended([
        'command' => $command, 'project' => 'app',
        '--config' => __DIR__.'/../Fixtures/provider-operations-config.yml',
    ] + $options);

    \expect($exitCode)->toBe(1)
        ->and($output)->toContain($cancelled)->toContain('use --force to proceed')
        ->and(\str_contains($output, 'successfully'))->toBeFalse();
})->with([
    'apply' => ['apply', 'Deployment cancelled.'],
    'destroy' => ['destroy', 'Destroy cancelled.'],
    'rollback' => ['rollback', 'Rollback cancelled.'],
])->with([
    'end of input' => [[]],
    'no interaction' => [['--no-interaction' => true]],
]);

\test('a typed refusal is still a successful cancellation', function (string $command, string $cancelled): void {
    [$exitCode, $output] = \runUnattended([
        'command' => $command, 'project' => 'app',
        '--config' => __DIR__.'/../Fixtures/provider-operations-config.yml',
    ], "no\n");

    \expect($exitCode)->toBe(0)->and($output)->toContain($cancelled)
        ->and(\str_contains($output, '--force'))->toBeFalse();
})->with([
    ['apply', 'Deployment cancelled.'],
    ['destroy', 'Destroy cancelled.'],
    ['rollback', 'Rollback cancelled.'],
]);

\test('unattended cleanup fails without --force and deletes nothing', function (): void {
    TestContractProvider::$cleanupDeletions = 0;
    $client = new Client(['handler' => HandlerStack::create(new MockHandler([new Response(200, [], '[]')]))]);
    \app()->instance(CleanupOrphanedSitesFlow::class, new CleanupOrphanedSitesFlow(new GetOpenPullRequestsAction(client: $client)));
    $config = \tempnam(\sys_get_temp_dir(), 'shipper-unattended-');
    \assert(\is_string($config));
    \file_put_contents($config, \json_encode([
        'providers' => ['contract-test' => []],
        'projects' => ['api' => [
            'provider' => 'contract-test', 'path' => '.',
            'repository' => ['provider' => 'github', 'name' => 'owner/repo'],
            'profiles' => ['preview' => ['branch' => 'main', 'domain' => '${GITHUB_PR_NUMBER}.preview.example.com']],
        ]],
    ], JSON_THROW_ON_ERROR));
    \putenv('GITHUB_TOKEN=token');
    \putenv('GITHUB_REPOSITORY=owner/repo');

    try {
        [$exitCode, $output] = \runUnattended(['command' => 'cleanup-orphaned', '--config' => $config]);
    } finally {
        \putenv('GITHUB_TOKEN');
        \putenv('GITHUB_REPOSITORY');
        @\unlink($config);
    }

    \expect($exitCode)->toBe(1)
        ->and($output)->toContain('Cleanup cancelled.')->toContain('use --force to proceed')
        ->and(TestContractProvider::$cleanupDeletions)->toBe(0);
});
