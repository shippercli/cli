# Shipper CLI

[![CI](https://github.com/shippercli/cli/actions/workflows/ci.yml/badge.svg)](https://github.com/shippercli/cli/actions)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%209-brightgreen)](https://phpstan.org/)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777bb4)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-MIT-blue)](LICENSE)

Declarative application deployments through a built-in provider and Composer
provider plugins.

Shipper reads `shipper.yml`, validates the selected project and profile, shows
the planned operations, and delegates deployment work to the installed
provider package.

## Install

Install globally with Composer:

### Deployment Features
- ✅ Declarative YAML configuration (`shipper.yml`)
- ✅ Multiple projects and deployment profiles (production, staging, preview)
- ✅ Composer-discovered provider plugins through `shippercli/contracts`
- ✅ Plan/apply workflow for safe deployments
- ✅ Configuration validation
- ✅ GitHub Actions workflows for CI/CD
- ✅ Database configuration and automatic provisioning
- ✅ Database lifecycle management (create, link, destroy)
```bash
composer global require shippercli/cli
```

Or work from source:

```bash
composer install
./shipper list
```

Prebuilt PHAR binaries are published on the
[releases page](https://github.com/shippercli/cli/releases).

## Providers

Provider availability and lifecycle support currently differ by distribution:

| Provider | Distribution | Registered | Validate / plan | Apply | Destroy | Status / logs / rollback |
| --- | --- | --- | --- | --- | --- | --- |
| Ploi | `shippercli/provider-ploi` from tagged GitHub releases | When installed | Yes | Yes | Yes | Status and logs; no rollback |
| cPanel | `shippercli/provider-cpanel` on Packagist | When installed | Yes | Yes | Yes | Yes |
| EasyPanel | `shippercli/provider-easypanel` 2.x on Packagist | When installed | Yes | Yes | Yes | Status and logs; no rollback |
| Forge | `shippercli/provider-forge` from tagged GitHub releases | When installed | Yes | Yes | Yes | Status and logs; no rollback |
| Coolify | `shippercli/provider-coolify` from tagged GitHub releases | When installed | Yes | Yes | Yes | Yes |
| Railway, Cloudflare Pages, Hostinger, Portainer | Source only | No by default | Experimental | Unavailable by default | Unavailable by default | See provider source |

See the [provider capability matrix](https://github.com/shippercli/provider-gap-matrix)
for the scope of live deployment verification.

Incomplete in-tree providers are deliberately not registered. Calling an
unimplemented lifecycle operation directly returns failure with a clear
`not implemented` error rather than reporting a successful deployment.

For local global use, install the CLI and providers into the same Composer
home, then run Composer's global `vendor/bin/shipper`:

```bash
composer global require shippercli/cli shippercli/provider-cpanel shippercli/provider-easypanel
```

Existing EasyPanel 1.x deployments require a separate cutover before adopting
2.x. See the [EasyPanel upgrade instructions](https://github.com/shippercli/provider-easypanel/blob/v2.0.0/README.md#upgrading-from-version-1).

For Forge, Ploi, and Coolify, register the GitHub repositories for the
providers you need in the same Composer home before installing them. For
example, to install all three:

```bash
composer global config repositories.shipper-forge git https://github.com/shippercli/provider-forge.git
composer global config repositories.shipper-ploi git https://github.com/shippercli/provider-ploi.git
composer global config repositories.shipper-coolify git https://github.com/shippercli/provider-coolify.git
composer global require shippercli/cli shippercli/provider-forge shippercli/provider-ploi shippercli/provider-coolify
```

Shipper discovers packages with Composer's runtime plugin metadata. Provider
credentials, platform features, and configuration options belong to each
provider's documentation rather than the core CLI.

The release PHAR has its own dependencies and cannot discover separately
installed provider packages. For CI, use
`shippercli/actions/.github/actions/shipper@92aa9fcfd445ca39548b99f07d4f096f6b07074f`,
which installs the CLI and providers together in an isolated Composer
directory. For Forge, Ploi, and Coolify, register the provider repositories
in a Composer home shared with the Action. The
[GitHub Actions example](https://github.com/shippercli/actions/blob/eb6450cd437914a6169acda5a8129e458a1e5c7e/.github/workflows/ci.yml)
shows how to install the tagged providers and validate a configuration.

## Configure

Create `shipper.yml` in the application repository:

```yaml
providers:
  provider_name:
    api_token: "${PROVIDER_API_TOKEN}"

projects:
  backend:
    provider: provider_name
    path: "."
    web_directory: /public
    profiles:
      production:
        branch: main
        domain: "api.example.com"
      staging:
        branch: develop
        domain: "api.example-test.com"
```

`provider_name` is the slug registered by the installed package. Profiles can
override provider-supported runtime, database, domain, environment, and
lifecycle options.

Environment placeholders use `${NAME}` syntax and are resolved at runtime.
Keep credentials in the shell, CI secrets, or another secret manager.

## Commands

```bash
# Validate all configured projects and profiles.
shipper validate

# Preview provider operations without changing remote state.
shipper plan backend --profile=production

# Apply a deployment. --force skips the confirmation prompt.
shipper apply backend --profile=production --force

# Inspect provider-defined deployment and resource state.
shipper status backend --profile=production

# Read recent provider or application log lines.
shipper logs backend --profile=production --lines=100

# Restore the latest or a named provider-managed release.
shipper rollback backend --profile=production
shipper rollback backend --profile=production --release=release-id

# Remove only resources the provider identifies as Shipper-managed.
shipper destroy backend --profile=preview --force
```

`apply`, `destroy`, `rollback`, and `cleanup-orphaned` ask for confirmation.
Without a terminal, such as in a CI job, nobody can answer: the command changes
nothing and fails with exit code 1 unless `--force` is set. Declining a prompt
in a terminal exits with 0.

`status`, `logs`, and `rollback` are optional provider capabilities. Shipper
returns a clear error when the selected provider does not implement one.

## Provider contracts

Every provider implements validation, planning, apply, destroy, name, and
error-reporting methods from `shippercli/contracts`.

Optional contracts add:

- deployment status
- recent logs
- release rollback
- server provisioning and cleanup

The CLI adapts installed contract providers to its internal flows. New
providers are Composer plugins and are discovered from their package metadata.

## GitHub Actions

A minimal deployment workflow installs Shipper and its provider packages in an
isolated tool directory through the composite action:

```yaml
name: Deploy

on:
  push:
    branches: [main]

permissions:
  contents: read

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - name: Deploy with Shipper
        uses: shippercli/actions/.github/actions/shipper@c2c276e12f831ba2c3377a063d579fede5cc5ecc
        with:
          command: apply
          project: backend
          profile: production
          force: true
          providers: |
            shippercli/provider-cpanel:^1.0
        env:
          CPANEL_USERNAME: ${{ secrets.CPANEL_USERNAME }}
          CPANEL_API_TOKEN: ${{ secrets.CPANEL_API_TOKEN }}
```

See [GitHub Actions](docs/GITHUB_ACTIONS.md) for production, staging, preview,
cleanup, and reusable-action patterns.

## Documentation

- [Documentation index](docs/README.md)
- [Configuration](docs/CONFIGURATION.md)
- [Provider operations](docs/PROVIDER_OPERATIONS.md)
- [Server lifecycle](docs/SERVER_LIFECYCLE.md)
- [Sites](docs/SITES.md)
- [Databases](docs/DATABASES.md)
- [PR previews](docs/PR_PREVIEWS.md)
- [GitHub Actions](docs/GITHUB_ACTIONS.md)
- [Build and releases](docs/BUILD_SYSTEM.md)

- **[Configuration Guide](./docs/CONFIGURATION.md)** - Complete shipper.yml configuration reference
- **[Server Lifecycle](./docs/SERVER_LIFECYCLE.md)** - Existing servers, managed preview servers, and cleanup rules
- **[PR Previews](./docs/PR_PREVIEWS.md)** - Set up preview environments for pull requests
- **[Sites Management](./docs/SITES.md)** - Managing site lifecycle and deployment
- **[Database Management](./docs/DATABASES.md)** - Database configuration and operations
- **[GitHub Actions Setup](./docs/GITHUB_ACTIONS.md)** - Automated deployments with GitHub Actions
- **[GitHub Action Usage](./docs/GITHUB_ACTIONS.md)** - Using Shipper as a reusable GitHub Action
- **[Build System](./docs/BUILD_SYSTEM.md)** - Understanding the build and release process
- **[Strict Standards](./docs/STRICT_STANDARDS.md)** - Code quality and type safety standards
- **[Roadmap](./ROADMAP.md)** - Planned features and Ploi.io configurations not yet supported
## Development

```bash
composer format
composer format:check
composer analyse
XDEBUG_MODE=coverage composer test
composer build
```

The codebase targets PHP 8.3+, Laravel Pint, PHPStan level 9, and Pest.

## Orphan preview cleanup

`cleanup-orphaned` uses `GITHUB_TOKEN` and `GITHUB_REPOSITORY` (`owner/repo`) to
read open PRs. It considers only projects whose `repository.provider` is `github`
and whose `repository.name` matches that repository. Names may use `owner/repo`,
`https://github.com/owner/repo.git`, or `git@github.com:owner/repo.git`; matching
is case insensitive. Projects with missing or different repository metadata are
excluded, so a PR list from one repository cannot authorize another's cleanup.

Only the `preview` profile is enumerated. Its domain must contain exactly one
`${GITHUB_PR_NUMBER}` placeholder. Cleanup requires a positive PR number and
the provider's ownership checks. Malformed or incomplete GitHub inventories stop
cleanup; a fetch failure after confirmation also returns a failure exit status.
Use `--dry-run` to inspect candidates before deletion.

## Release

Tags build and publish the PHAR through GitHub Actions:

```bash
git tag v1.0.0
git push origin v1.0.0
```

## URL credentials in command output

Command lines, including provider plan fields, logs, status JSON and error
messages, redact the user information in HTTP(S) URLs before display. For
example, `https://user:password@example.com/repo.git` is displayed as
`https://[redacted]@example.com/repo.git`. Provider execution receives the
original configuration. This covers URL user information only; providers remain
responsible for redacting tokens, query parameters, environment values and
other secret forms from their output.

## License

MIT
