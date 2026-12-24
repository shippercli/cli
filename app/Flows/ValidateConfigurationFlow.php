<?php

declare(strict_types=1);

namespace App\Flows;

use App\Actions\LoadConfigurationAction;
use App\Actions\ValidateProjectAction;
use App\Config\ConfigLoader;
use App\Deployment\ProviderFactory;

final class ValidateConfigurationFlow
{
    /**
     * Validate entire configuration file.
     *
     * @return array{success: bool, errors: array<string, array<string, array<int, string>>>}
     */
    public function handle(string $configPath): array
    {
        $loadAction = new LoadConfigurationAction;
        $validateAction = new ValidateProjectAction;

        $config = $loadAction->handle($configPath);
        $allErrors = (new ConfigLoader($configPath))->structureErrors();
        $providerFactory = new ProviderFactory($config->providers());

        foreach ($config->projects() as $project) {
            $projectName = $project->name();
            $projectErrors = $allErrors[$projectName] ?? [];

            try {
                $provider = $providerFactory->create($project->provider());

                foreach ($project->profiles() as $profile) {
                    $profileName = $profile->name();
                    $errors = $validateAction->handle($provider, $project, $profile);

                    if ($errors !== []) {
                        $projectErrors[$profileName] = [...($projectErrors[$profileName] ?? []), ...$errors];
                    }
                }
            } catch (\InvalidArgumentException $e) {
                $projectErrors['_provider'] = [$e->getMessage()];
            }

            if ($projectErrors !== []) {
                $allErrors[$projectName] = $projectErrors;
            }
        }

        return [
            'success' => $allErrors === [],
            'errors' => $allErrors,
        ];
    }
}
