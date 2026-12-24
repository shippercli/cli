<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Deployment\ProviderRegistry;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\TestShipperPlugin;
use Tests\TestCase;

final class ValidateCommandTest extends TestCase
{
    public function test_validate_shows_error_for_missing_config(): void
    {
        $exitCode = Artisan::call('validate', ['--config' => 'nonexistent.yml']);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Failed to load configuration: Config file not found: nonexistent.yml', Artisan::output());
    }

    public function test_validate_runs_successfully_with_valid_config(): void
    {
        $exitCode = Artisan::call('validate', ['--config' => __DIR__.'/../../test-validate.yml']);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('✓ Configuration is valid!', Artisan::output());
    }

    public function test_validate_reports_provider_and_profile_errors(): void
    {
        $exitCode = Artisan::call('validate', ['--config' => __DIR__.'/../Fixtures/invalid-validation-config.yml']);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Checking project: unknown', $output);
        $this->assertStringContainsString('✗ Unknown provider: not-registered', $output);
        $this->assertStringContainsString('Checking project: api', $output);
        $this->assertStringContainsString('Profile: production', $output);
        $this->assertStringContainsString('✗ Domain is required for profile', $output);
        $this->assertStringContainsString('Configuration validation failed!', $output);
    }

    /** @param list<string> $expected */
    #[DataProvider('ignoredConfiguration')]
    public function test_validate_rejects_configuration_that_would_be_ignored(string $yaml, array $expected): void
    {
        [$exitCode, $output] = $this->validateYaml($yaml);

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringNotContainsString('Configuration is valid', $output);

        foreach ($expected as $message) {
            $this->assertStringContainsString($message, $output);
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function ignoredConfiguration(): iterable
    {
        $noProjects = ['Failed to load configuration: Config must define at least one project as a name under "projects"'];
        $noProfiles = ['Checking project: api', 'At least one profile must be defined'];
        $options = static fn (string $yaml): string => "projects:\n  api:\n    provider: contract-test\n    path: .\n{$yaml}\n    profiles:\n      production:\n        branch: main\n";
        $profile = static fn (string $yaml): string => "projects:\n  api:\n    provider: contract-test\n    path: .\n    profiles:\n      production: {$yaml}\n";

        yield 'empty file' => ['', ['Failed to load configuration: Config file must contain a YAML mapping']];
        yield 'scalar file' => ['hello', ['Failed to load configuration: Config file must contain a YAML mapping']];
        yield 'missing projects' => ['providers: {}', $noProjects];
        yield 'misspelled projects' => ["project:\n  api: {}", $noProjects];
        yield 'project list' => ["projects:\n  - provider: contract-test", $noProjects];
        yield 'empty project' => ["projects:\n  api:", ['Checking project: api', 'Project must be a mapping of options']];
        yield 'missing profiles' => ["projects:\n  api:\n    provider: contract-test\n    path: .", $noProfiles];
        yield 'empty profile' => [$profile(''), ['Profile: production', 'Profile must be a mapping of options']];
        yield 'numeric branch' => [$profile('{branch: 2.10}'), ['Profile: production', 'branch must be a string']];
        yield 'flat profile environment' => [$profile('{branch: main, environment: {APP_ENV: production}}'), ['Profile: production', 'environment must place its values under "variables"']];
        yield 'flat project environment' => [$options('    environment: {APP_ENV: production}'), ['environment must place its values under "variables"']];
        yield 'nested environment value' => [$options('    environment: {variables: {APP_ENV: [production]}}'), ['environment.variables.APP_ENV must have a single value']];
        yield 'empty environment value' => [$options('    environment: {variables: {APP_ENV: }}'), ['environment.variables.APP_ENV must have a single value']];
        yield 'cron list' => [$options('    cron: [{command: php artisan schedule:run}]'), ['cron must map names to settings']];
        yield 'empty queue' => [$options('    queues: {default: }'), ['queues.default must be a mapping of settings']];
        yield 'short ssl' => [$options('    ssl: true'), ['ssl must be a mapping of options']];
        yield 'short repository' => [$options('    repository: owner/repo'), ['repository must be a mapping of options']];
    }

    public function test_validate_accepts_empty_optional_sections(): void
    {
        [$exitCode, $output] = $this->validateYaml(<<<'YAML'
            projects:
              api:
                provider: contract-test
                path: .
                ssl:
                environment: {variables: {}}
                databases:
                queues: {}
                cron: []
                profiles:
                  production: {branch: main, environment: }
            YAML);

        $this->assertSame(0, $exitCode, $output);
    }

    /** @return array{int, string} */
    private function validateYaml(string $yaml): array
    {
        ProviderRegistry::registerPlugin(new TestShipperPlugin);
        $config = \tempnam(\sys_get_temp_dir(), 'shipper-validate-');
        $this->assertIsString($config);

        try {
            \file_put_contents($config, $yaml);

            return [Artisan::call('validate', ['--config' => $config]), Artisan::output()];
        } finally {
            \unlink($config);
        }
    }
}
