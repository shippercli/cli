# Shipper Configuration Guide

This guide explains how to configure Shipper for your deployments using the `shipper.yml` file.

## Overview

Shipper uses a declarative YAML configuration file (`shipper.yml`) that should be placed in the root of your repository. This file defines:
- Provider credentials and settings
- Projects to deploy
- Deployment profiles (production, staging, preview)
- Site and database configurations

## Boolean options

Use unquoted YAML `true` or `false` for project boolean options. Strings (including
`"false"`), numbers, null, and collections are rejected with a field-specific error.
Environment interpolation produces strings, so `${FLAG}` cannot supply these options.

| Project option | Default when omitted |
| --- | --- |
| `ssl.enabled` | `false` |
| `ssl.force_https` | `false` |
| `queues.<name>.enabled` | `false` |
| `queues.<name>.restart_on_deploy` | `true` |
| `cron.<name>.enabled` | `true` |
| `daemons.<name>.enabled` | `true` |
| `redirects.<name>.enabled` | `true` |

Provider-specific profile settings retain their YAML types and are validated by the
provider. This loader check covers the project options listed above.

## Configuration File Structure

```yaml
providers:
  <provider_name>:
    # Provider-specific configuration
    
projects:
  <project_name>:
    # Project configuration
    profiles:
      <profile_name>:
        # Profile-specific configuration
```

## Provider Configuration

Install the package for each provider you use. The options under a provider name
belong to that package. See the [provider list](../README.md#providers).

### Ploi Provider

```yaml
providers:
  ploi:
    api_key: "${PLOI_API_KEY}"
    api_url: "https://ploi.io/api"
    server_id: "999999999" # Example placeholder; use your Ploi server ID
    deployment_timeout: 60
```

**Configuration Options:**

- `api_key` (required): Your Ploi API key. Use environment variables for security (e.g., `${PLOI_API_KEY}`)
- `api_url` (required): Ploi API endpoint URL (default: `https://ploi.io/api`)
- `server_id` (required): The ID of your Ploi server where sites will be deployed
- `deployment_timeout` (optional): Maximum time in seconds to wait for deployment completion (default: 60)

`server_id` is the default target for existing-server deployments. A profile can override this with `infrastructure.server` if it needs server lifecycle behavior such as create-on-demand preview infrastructure.

**Getting Your Ploi API Key:**
1. Log in to your Ploi account
2. Navigate to Settings → API
3. Generate a new API token
4. Store it as a secret in your GitHub repository or environment

**Finding Your Server ID:**
1. Log in to Ploi
2. Navigate to your server
3. The server ID is in the URL: `https://ploi.io/servers/{server_id}`

## Project Configuration

Each project represents an application you want to deploy.

```yaml
projects:
  api:
    provider: ploi
    path: ./examples/api
    repository:
      provider: github
      name: shippercli/cli
    web_directory: /public
    project_root: /
    databases:
      main:
        name: "myapp_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}"
        user: "myapp_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}"
        type: mysql
    profiles:
      production:
        branch: main
        domain: api.example.com
      staging:
        branch: develop
        domain: api-staging.example.com
      preview:
        branch: "${GITHUB_HEAD_REF}"
        domain: "api-preview-${GITHUB_PR_NUMBER}.example.com"
```

**Project Options:**

- `provider` (required): Which provider to use (e.g., `ploi`)
- `path` (required): Path to the project directory relative to repository root
- `repository` (required): Repository configuration
  - `provider`: Git provider (`github`, `gitlab`, `bitbucket`, or `custom`)
  - `name`: Repository in format `username/repository`
- `web_directory` (optional): Web root directory (default: `/public` for Laravel)
- `project_root` (optional): Project root directory (default: `/`)
- `databases` (optional): Database configurations (see Database Configuration section)
- `profiles` (required): Deployment profiles (see Profile Configuration section)

## Profile Configuration

Profiles define different deployment environments (production, staging, preview).

```yaml
profiles:
  production:
    branch: main
    domain: api.example.com
  staging:
    branch: develop
    domain: api-staging.example.com
  preview:
    branch: "${GITHUB_HEAD_REF}"
    domain: "api-preview-${GITHUB_PR_NUMBER}.example.com"
```

**Profile Options:**

- `branch` (required): Git branch to deploy from
- `domain` (required): Domain name for the site

### Server Lifecycle

Profiles can optionally describe how their target server is resolved.

Use an existing server:

```yaml
profiles:
  production:
    branch: main
    domain: api.example.com
    infrastructure:
      server:
        mode: existing
        id: "123456"
```

Create a managed server on demand:

```yaml
profiles:
  preview:
    branch: "${GITHUB_HEAD_REF}"
    domain: "api-preview-${GITHUB_PR_NUMBER}.example.com"
    infrastructure:
      server:
        mode: create
        cleanup: destroy
        ttl: 72h
        spec:
          name: "api-pr-${GITHUB_PR_NUMBER}"
          credential: "42"
          region: "fra1"
          plan: "vc2-1c-2gb"
          php_version: "8.3"
```

**Server lifecycle fields:**

- `mode`: `existing` or `create`
- `id`: required for `existing`
- `cleanup`: `destroy`, `retain`, or `manual`
- `ttl`: optional metadata for temporary environments
- `spec`: provider-specific creation details

**Ploi create-mode requirements:**

- `spec.name`
- `spec.credential` or `spec.provider_id` or `spec.provider`
- `spec.region`
- `spec.plan` or `spec.size`

See [Server Lifecycle](./SERVER_LIFECYCLE.md) for ownership and cleanup rules.

**Variable Interpolation:**

You can use environment variables in profile configuration:
- `${GITHUB_HEAD_REF}`: Branch name from GitHub PR
- `${GITHUB_PR_NUMBER}`: Pull request number
- Any custom environment variable

## Database Configuration

Database lifecycle behavior depends on the installed provider and plugin version.
Consult that provider's documentation before relying on creation, reuse,
credential delivery, or deletion. The following configuration shape is generic;
it does not guarantee those operations are supported by every provider.

```yaml
databases:
  main:
    name: "myapp_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}"
    user: "myapp_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}"
    type: mysql
  cache:
    name: "myapp_cache_${PROFILE}"
    user: "myapp_cache_${PROFILE}"
    type: mysql
```

**Database Options:**

- `name` (required): Database name (supports variable interpolation)
- `user` (required): Database user name (supports variable interpolation)
- `type`: Database type; accepted values depend on the provider and installed
  version (the example uses `mysql`)

**Variable Interpolation:**

Database names and users support the following variables:
- `${PROJECT_NAME}`: Project name from configuration (e.g., `api`)
- `${PROFILE}`: Deployment profile (e.g., `production`, `staging`, `preview`)
- `${GITHUB_PR_NUMBER}`: Pull request number (for PR previews)
- Any environment variable

**Variable Handling:**
- Shipper resolves environment variables. The provider resolves
  `${PROJECT_NAME}` and `${PROFILE}`
- A variable that is not set stays in the name as `${NAME}`. Ploi stops with an
  error in that case; check the behavior of other providers
- A variable set to an empty value is replaced with nothing. Underscores are kept
- If a name uses `${GITHUB_PR_NUMBER}`, set that variable for every profile. An
  empty value works outside pull requests

**Examples:**

For project "api" with profile "production":
- Pattern: `myapp_${PROJECT_NAME}_${PROFILE}`
- Result: `myapp_api_production`

For project "api" with profile "preview" and PR #123:
- Pattern: `myapp_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}`
- Result: `myapp_api_preview_123`

**Database Management:**

- Providers may create a database when it is missing, subject to their
  ownership and adoption rules.
- Password generation, persistence, and delivery to the application are
  provider-specific. Do not assume a generated password is recoverable later.
- Existing databases may require explicit adoption and may be reusable only
  when already associated with the target site. Shipper does not assume an
  attach-existing operation exists.
- Destroy removes only resources the installed provider identifies as owned
  and safe to delete. It does not generally unlink existing databases or remove
  shared users.

For current Ploi behavior and its existing-database attachment limitation, see
the [database management guide](./DATABASES.md) and [CLI issue #134](https://github.com/shippercli/cli/issues/134).

## Environment Variables

Shipper supports environment variable interpolation throughout the configuration file using the `${VARIABLE_NAME}` syntax.

**Common Variables:**

- `${PLOI_API_KEY}`: Ploi API key (required)
- `${GITHUB_HEAD_REF}`: PR branch name (for preview deployments)
- `${GITHUB_PR_NUMBER}`: PR number (for preview deployments)
- `${PROJECT_NAME}` and `${PROFILE}`: available in database names and users only

Names may contain uppercase letters, digits, and underscores. Other placeholders
are left unchanged.

**Setting Environment Variables:**

**Locally:**
```bash
export PLOI_API_KEY="your-api-key"
./shipper apply api --profile=production
```

**In GitHub Actions:**
```yaml
env:
  PLOI_API_KEY: ${{ secrets.PLOI_API_KEY }}
  GITHUB_HEAD_REF: ${{ github.head_ref }}
  GITHUB_PR_NUMBER: ${{ github.event.pull_request.number }}
```

## Complete Example

Here's a complete `shipper.yml` example:

```yaml
# Provider configuration
providers:
  ploi:
    api_key: "${PLOI_API_KEY}"
    api_url: "https://ploi.io/api"
    server_id: "123456"
    deployment_timeout: 60

# Projects
projects:
  # Laravel API
  api:
    provider: ploi
    path: ./api
    repository:
      provider: github
      name: shippercli/cli
    web_directory: /public
    project_root: /
    databases:
      main:
        name: "shipper_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}"
        user: "shipper_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}"
        type: mysql
    profiles:
      production:
        branch: main
        domain: api.example.com
        infrastructure:
          server:
            mode: existing
            id: "123456"
      staging:
        branch: develop
        domain: api-staging.example.com
      preview:
        branch: "${GITHUB_HEAD_REF}"
        domain: "api-preview-${GITHUB_PR_NUMBER}.example.com"
        infrastructure:
          server:
            mode: create
            cleanup: destroy
            ttl: 72h
            spec:
              name: "api-pr-${GITHUB_PR_NUMBER}"
              credential: "42"
              region: "fra1"
              plan: "vc2-1c-2gb"
              php_version: "8.3"
  
  # Frontend Application
  frontend:
    provider: ploi
    path: ./frontend
    repository:
      provider: github
      name: shippercli/cli
    web_directory: /public
    project_root: /
    profiles:
      production:
        branch: main
        domain: www.example.com
      staging:
        branch: develop
        domain: staging.example.com
      preview:
        branch: "${GITHUB_HEAD_REF}"
        domain: "preview-${GITHUB_PR_NUMBER}.example.com"
```

## Validation

Always validate your configuration before deploying:

```bash
./shipper validate
```

This will check:
- Configuration file syntax
- Required fields are present
- Provider credentials are accessible
- Variables can be resolved

## Best Practices

1. **Use Environment Variables for Secrets**: Never commit API keys or passwords to your repository
2. **Consistent Naming**: Use consistent patterns for database names and domains
3. **Profile Structure**: Use standard profile names (production, staging, preview)
4. **Domain Strategy**: Use subdomains for different environments
5. **Database Cleanup**: Ensure preview databases are cleaned up (see PR Preview guide)
6. **Validate First**: Always run `shipper validate` before deploying

## Troubleshooting

**Issue**: "Failed to load configuration"
- **Solution**: Check that `shipper.yml` exists and has valid YAML syntax

**Issue**: "Provider credentials invalid"
- **Solution**: Verify `PLOI_API_KEY` environment variable is set correctly

**Issue**: "Server not found"
- **Solution**: Check that `server_id` matches your Ploi server ID

**Issue**: "Domain already exists"
- **Solution**: Domains must be unique. Check if the domain is already used by another site

**Issue**: "Database name contains invalid characters"
- **Solution**: Database names can only contain letters, numbers, and underscores

## Next Steps

- [PR Preview Deployments](./PR_PREVIEWS.md) - Learn how to set up PR preview environments
- [Sites Management](./SITES.md) - Learn about site configuration and management
- [Database Management](./DATABASES.md) - Deep dive into database features
- [GitHub Actions Setup](./GITHUB_ACTIONS.md) - Set up automated deployments
