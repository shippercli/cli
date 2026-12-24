<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use ShipperCli\Contracts\DeploymentLogsProviderInterface;
use ShipperCli\Contracts\DeploymentProviderInterface;
use ShipperCli\Contracts\DeploymentStatusProviderInterface;

/** Returns text that looks like console markup, and raises the configured Error. */
final class TestMarkupProvider implements DeploymentLogsProviderInterface, DeploymentProviderInterface, DeploymentStatusProviderInterface
{
    public const string TEXT = '<info>ready</info> Collection<int> <fg=unknown>x</> C:\\';

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config = []) {}

    public function validate(object $project, object $profile): array
    {
        $this->failWhen('validate');

        return [];
    }

    public function plan(object $project, object $profile): array
    {
        $this->failWhen('plan');

        return ['actions' => [self::TEXT]];
    }

    public function apply(object $project, object $profile): bool
    {
        $this->failWhen('apply');

        return true;
    }

    public function destroy(object $project, object $profile): bool
    {
        $this->failWhen('destroy');

        return true;
    }

    public function getName(): string
    {
        return 'markup-test';
    }

    public function getLastError(): string
    {
        return '';
    }

    public function logs(object $project, object $profile, int $lines = 100): array
    {
        return [self::TEXT];
    }

    public function status(object $project, object $profile): array
    {
        return ['message' => self::TEXT];
    }

    private function failWhen(string $operation): void
    {
        if (($this->config['error_in'] ?? null) === $operation) {
            throw new \Error('Broken request to '.TestCredentialUrlProvider::URL);
        }
    }
}
