<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Finds configuration that ConfigLoader would otherwise skip or replace with a default.
 */
final class ConfigStructureInspector
{
    /** Key used for errors that belong to a project rather than one of its profiles. */
    public const string PROJECT_KEY = '_project';

    private const array NAMED_SECTIONS = ['databases', 'queues', 'cron', 'daemons', 'network_rules', 'redirects'];

    private const array STRING_OPTIONS = ['provider', 'path', 'web_directory', 'project_root', 'deploy_script', 'nginx_config'];

    /**
     * @param array<mixed, mixed> $data
     *
     * @return array<string, array<string, array<int, string>>>
     */
    public function inspect(array $data): array
    {
        $projects = $data['projects'] ?? null;

        if (! \is_array($projects) || $projects === [] || ! $this->hasOnlyStringKeys($projects)) {
            throw new \RuntimeException('Config must define at least one project as a name under "projects"');
        }

        $errors = [];

        foreach ($projects as $projectName => $project) {
            $projectErrors = \is_array($project)
                ? $this->inspectProject($project)
                : [self::PROJECT_KEY => ['Project must be a mapping of options']];

            if ($projectErrors !== []) {
                $errors[(string) $projectName] = $projectErrors;
            }
        }

        return $errors;
    }

    /**
     * @param array<mixed, mixed> $project
     *
     * @return array<string, array<int, string>>
     */
    private function inspectProject(array $project): array
    {
        $projectErrors = [
            ...$this->stringOptionErrors($project, self::STRING_OPTIONS),
            ...$this->mappingErrors($project, ['repository', 'ssl']),
            ...$this->environmentErrors($project),
        ];

        foreach (self::NAMED_SECTIONS as $section) {
            $entries = $project[$section] ?? [];

            if (! \is_array($entries) || ! $this->hasOnlyStringKeys($entries)) {
                $projectErrors[] = "{$section} must map names to settings";

                continue;
            }

            foreach ($entries as $entryName => $entry) {
                if (! \is_array($entry)) {
                    $projectErrors[] = "{$section}.{$entryName} must be a mapping of settings";
                }
            }
        }

        $errors = [];
        $profiles = $project['profiles'] ?? null;

        if (! \is_array($profiles) || $profiles === [] || ! $this->hasOnlyStringKeys($profiles)) {
            $projectErrors[] = 'At least one profile must be defined as a name under "profiles"';
        } else {
            foreach ($profiles as $profileName => $profile) {
                $profileErrors = \is_array($profile)
                    ? [
                        ...$this->stringOptionErrors($profile, ['branch', 'deploy_script']),
                        ...$this->environmentErrors($profile),
                    ]
                    : ['Profile must be a mapping of options'];

                if ($profileErrors !== []) {
                    $errors[(string) $profileName] = $profileErrors;
                }
            }
        }

        return $projectErrors === [] ? $errors : [self::PROJECT_KEY => $projectErrors, ...$errors];
    }

    /**
     * @param array<mixed, mixed> $data
     * @param list<string> $options
     *
     * @return list<string>
     */
    private function stringOptionErrors(array $data, array $options): array
    {
        $errors = [];

        foreach ($options as $option) {
            if (isset($data[$option]) && ! \is_string($data[$option])) {
                $errors[] = "{$option} must be a string; quote values that look like numbers, dates, or booleans";
            }
        }

        return $errors;
    }

    /**
     * @param array<mixed, mixed> $data
     * @param list<string> $options
     *
     * @return list<string>
     */
    private function mappingErrors(array $data, array $options): array
    {
        $errors = [];

        foreach ($options as $option) {
            $value = $data[$option] ?? [];

            if (! \is_array($value) || ! $this->hasOnlyStringKeys($value)) {
                $errors[] = "{$option} must be a mapping of options";
            }
        }

        return $errors;
    }

    /**
     * @param array<mixed, mixed> $data
     *
     * @return list<string>
     */
    private function environmentErrors(array $data): array
    {
        $environment = $data['environment'] ?? [];

        if ($environment === []) {
            return [];
        }

        if (! \is_array($environment) || ! \array_key_exists('variables', $environment)) {
            return ['environment must place its values under "variables"'];
        }

        $variables = $environment['variables'] ?? [];

        if (! \is_array($variables) || ! $this->hasOnlyStringKeys($variables)) {
            return ['environment.variables must map names to values'];
        }

        $errors = [];

        foreach ($variables as $name => $value) {
            if (! \is_scalar($value)) {
                $errors[] = "environment.variables.{$name} must have a single value";
            }
        }

        return $errors;
    }

    /** @param array<mixed, mixed> $values */
    private function hasOnlyStringKeys(array $values): bool
    {
        return \array_filter(\array_keys($values), '\is_int') === [];
    }
}
