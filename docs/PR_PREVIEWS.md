# PR Preview Deployments Guide

This guide explains how to set up and use PR preview deployments with Shipper.

## Overview

PR preview deployments can create temporary environments when a deployment and
cleanup workflow is configured, allowing you to:
- Test changes before merging
- Share work-in-progress with stakeholders
- Catch integration issues early
- Review UI/UX changes in a real environment

## How It Works

1. A pull request is opened against `main` or `develop` branch
2. A configured GitHub Actions workflow can run Shipper for a preview profile
3. The installed provider handles supported site and optional server operations
4. Database creation, connection setup, and ownership behavior depend on that provider
5. The workflow may publish deployment status and links
6. A separate cleanup workflow must be configured to run on PR close; cleanup
   only removes resources the provider can safely identify as managed

## Configuration

### 1. Configure Preview Profile in shipper.yml

Add a `preview` profile to your projects:

```yaml
projects:
  api:
    provider: ploi
    path: ./api
    repository:
      provider: github
      name: shippercli/cli
    databases:
      main:
        name: "shipper_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}"
        user: "shipper_${PROJECT_NAME}_${PROFILE}_${GITHUB_PR_NUMBER}"
        type: mysql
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
```

**Key Points:**
- `branch`: Use `${GITHUB_HEAD_REF}` to deploy the PR branch
- `domain`: Use `${GITHUB_PR_NUMBER}` to create unique domains
- `databases`: Use `${GITHUB_PR_NUMBER}` for PR-specific databases
- `infrastructure.server.mode: create`: Provision preview infrastructure before site creation
- `cleanup: destroy`: Remove managed preview infrastructure during cleanup

### Dry run preview planning

Preview infrastructure participates in the normal plan/apply flow:

```bash
./shipper plan api --profile=preview
./shipper apply api --profile=preview --force
```

Plan output should clearly show whether Shipper will:

- use an existing server
- create a managed preview server
- apply cleanup policy for that preview infrastructure

### 2. Create Preview Deployment Workflow

These workflows install the cPanel provider. Replace the `providers` package and
the secrets with those of the provider selected in `shipper.yml`.

Create `.github/workflows/deploy-preview.yml`:

```yaml
name: Deploy Preview

on:
  pull_request:
    branches:
      - main
      - develop

permissions:
  contents: read
  pull-requests: write

jobs:
  deploy:
    runs-on: ubuntu-latest
    
    strategy:
      matrix:
        project: [api, frontend]
    
    name: Deploy ${{ matrix.project }} Preview
    
    steps:
      - name: Checkout code
        uses: actions/checkout@v4
      
      - name: Deploy preview
        uses: shippercli/actions/.github/actions/shipper@92aa9fcfd445ca39548b99f07d4f096f6b07074f
        with:
          command: apply
          project: ${{ matrix.project }}
          profile: preview
          force: true
          providers: |
            shippercli/provider-cpanel:^1.0
        env:
          CPANEL_USERNAME: ${{ secrets.CPANEL_USERNAME }}
          CPANEL_API_TOKEN: ${{ secrets.CPANEL_API_TOKEN }}
          GITHUB_HEAD_REF: ${{ github.head_ref }}
          GITHUB_PR_NUMBER: ${{ github.event.pull_request.number }}
      
      - name: Comment PR
        uses: actions/github-script@v7
        with:
          script: |
            const domain = '${{ matrix.project }}' === 'api' 
              ? 'api-preview-${{ github.event.pull_request.number }}.example.com'
              : 'preview-${{ github.event.pull_request.number }}.example.com';
            github.rest.issues.createComment({
              issue_number: context.issue.number,
              owner: context.repo.owner,
              repo: context.repo.repo,
              body: `🚀 Preview deployed for **${{ matrix.project }}**!\n\n**URL:** https://${domain}\n**Branch:** \`${context.payload.pull_request.head.ref}\`\n**Profile:** preview`
            })
```

### 3. Create Cleanup Workflow

Create `.github/workflows/cleanup-preview.yml`:

```yaml
name: Cleanup Preview

on:
  pull_request:
    types: [closed]

jobs:
  cleanup:
    runs-on: ubuntu-latest
    
    strategy:
      matrix:
        project: [api, frontend]
    
    name: Cleanup ${{ matrix.project }} Preview
    
    steps:
      - name: Checkout code
        uses: actions/checkout@v4
      
      - name: Destroy preview
        uses: shippercli/actions/.github/actions/shipper@92aa9fcfd445ca39548b99f07d4f096f6b07074f
        with:
          command: destroy
          project: ${{ matrix.project }}
          profile: preview
          force: true
          providers: |
            shippercli/provider-cpanel:^1.0
        env:
          CPANEL_USERNAME: ${{ secrets.CPANEL_USERNAME }}
          CPANEL_API_TOKEN: ${{ secrets.CPANEL_API_TOKEN }}
          GITHUB_HEAD_REF: ${{ github.event.pull_request.head.ref }}
          GITHUB_PR_NUMBER: ${{ github.event.pull_request.number }}
      
      - name: Comment PR
        uses: actions/github-script@v7
        with:
          script: |
            github.rest.issues.createComment({
              issue_number: context.issue.number,
              owner: context.repo.owner,
              repo: context.repo.repo,
              body: `🧹 Preview environment for **${{ matrix.project }}** has been cleaned up.`
            })
```

## Using the GitHub Action

Alternatively, use the Shipper GitHub Action for simpler configuration:

```yaml
name: Deploy Preview

on:
  pull_request:
    branches: [main, develop]

permissions:
  contents: read
  pull-requests: write

jobs:
  deploy:
    runs-on: ubuntu-latest
    strategy:
      matrix:
        project: [api, frontend]
    
    steps:
      - uses: actions/checkout@v4
      
      - name: Deploy Preview
        uses: shippercli/actions/.github/actions/shipper@92aa9fcfd445ca39548b99f07d4f096f6b07074f
        with:
          command: apply
          project: ${{ matrix.project }}
          profile: preview
          force: true
          providers: |
            shippercli/provider-cpanel:^1.0
        env:
          CPANEL_API_TOKEN: ${{ secrets.CPANEL_API_TOKEN }}
          GITHUB_PR_NUMBER: ${{ github.event.pull_request.number }}
          GITHUB_HEAD_REF: ${{ github.head_ref }}
```

## Environment Variables

Required environment variables for PR previews:

- `CPANEL_API_TOKEN`: Your cPanel API token (from GitHub secrets)
- `GITHUB_HEAD_REF`: PR branch name (automatically available)
- `GITHUB_PR_NUMBER`: PR number (automatically available)

Set the cPanel API token in your repository secrets:
1. Go to Settings → Secrets and variables → Actions
2. Click "New repository secret"
3. Name: `CPANEL_API_TOKEN`
4. Value: Your cPanel API token

## Preview Domain Strategy

### Subdomain Pattern

Use a consistent pattern for preview domains:
```yaml
domain: "api-preview-${GITHUB_PR_NUMBER}.example.com"
```

This creates domains like:
- `api-preview-123.example.com` for PR #123
- `api-preview-456.example.com` for PR #456

### Wildcard DNS

Configure a wildcard DNS record for your preview domains:

**DNS Record:**
```
Type: A or CNAME
Name: *.example.com
Value: [Your server IP or hostname]
```

This allows any subdomain to automatically resolve to your server.

### SSL Certificates

Ploi automatically provisions SSL certificates via Let's Encrypt for preview domains.

## Database Management

### Example Configuration

Use a unique name per preview if the installed provider supports database
creation for the configured profile:
```yaml
databases:
  main:
    name: "shipper_${PROJECT_NAME}_preview_${GITHUB_PR_NUMBER}"
    user: "shipper_${PROJECT_NAME}_preview_${GITHUB_PR_NUMBER}"
    type: mysql
```

### Cleanup behavior

When the configured cleanup workflow runs, `destroy` follows the installed
provider's ownership rules. It does not guarantee that an associated database
or user will be deleted. Verify provider behavior and retained resources before
depending on PR-close cleanup. If the preview profile uses
`infrastructure.server.mode: create`, server cleanup also depends on the
provider's ownership and cleanup support.

### Data Seeding

To seed preview databases with test data, add a deploy script:

**In your Laravel project:**
```bash
# .ploi/deploy.sh
php artisan migrate --force
php artisan db:seed --force
```

## Commenting on Pull Requests

The workflow automatically comments on PRs with deployment status:

**Success Comment:**
```
🚀 Preview deployed for **api**!

**URL:** https://api-preview-123.example.com
**Branch:** `feature/new-feature`
**Profile:** preview
```

**Cleanup Comment:**
```
🧹 Preview environment for **api** has been cleaned up.
```

### Custom Comments

Customize the PR comment in the workflow:

```yaml
- name: Comment PR
  uses: actions/github-script@v7
  with:
    script: |
      const domain = 'api-preview-${{ github.event.pull_request.number }}.example.com';
      github.rest.issues.createComment({
        issue_number: context.issue.number,
        owner: context.repo.owner,
        repo: context.repo.repo,
        body: `## 🚀 Preview Deployment

          **URL:** https://${domain}
          **Branch:** \`${context.payload.pull_request.head.ref}\`
          **Commit:** ${{ github.sha }}

          ### Test Credentials
          - **Email:** test@example.com
          - **Password:** password

          This preview is scheduled for cleanup by the configured workflow when the PR is closed.`
      })
```

## Automatic Cleanup Strategies

### On PR Close (Recommended)

Clean up when PR is closed or merged:
```yaml
on:
  pull_request:
    types: [closed]
```

### Cleaning up missed previews

If a cleanup run is missed, `cleanup-orphaned` finds preview sites whose pull
request is closed:

```bash
export GITHUB_TOKEN="your-token"
export GITHUB_REPOSITORY="owner/repo"

./shipper cleanup-orphaned --dry-run
./shipper cleanup-orphaned --force
```

Leave `GITHUB_PR_NUMBER` unset for this command, because Shipper matches sites
against the `${GITHUB_PR_NUMBER}` placeholder in the preview domain. The provider
must support site cleanup; otherwise its projects are skipped. See
[orphan preview cleanup](../README.md#orphan-preview-cleanup) for the matching
rules.

## Troubleshooting

### Issue: Preview not deploying

**Check:**
1. Verify `CPANEL_API_TOKEN` is set in repository secrets
2. Check workflow run logs in Actions tab
3. Verify shipper.yml has preview profile configured
4. Ensure DNS wildcard is configured

### Issue: Domain not accessible

**Check:**
1. Verify DNS wildcard record is configured
2. Wait a few minutes for DNS propagation
3. Check Ploi dashboard for SSL certificate status
4. Verify site is deployed in Ploi

### Issue: Database connection errors

**Check:**
1. Verify database was created (check Ploi dashboard)
2. Check environment variables are set correctly
3. Verify database credentials in site environment variables

### Issue: Cleanup not working

**Check:**
1. Verify cleanup workflow is triggered on PR close
2. Check that `GITHUB_PR_NUMBER` is available in cleanup workflow
3. Verify Ploi API key has permissions to delete sites
4. If preview servers are created on demand, verify the managed preview server identity matches the created server

## Best Practices

1. **Use Consistent Naming**: Always include PR number in domain and database names
2. **Automate Cleanup**: Always configure automatic cleanup on PR close
3. **Test Before Merging**: Verify preview deployment before approving PR
4. **Seed Test Data**: Include data seeding in deploy scripts
5. **Share Credentials**: Include test credentials in PR comments if needed
6. **Monitor Costs**: Preview environments consume server resources
7. **Limit Preview Scope**: Only deploy what's necessary for testing
8. **Use Matrix Strategy**: Deploy multiple projects in parallel

## Managed preview server cleanup

When `infrastructure.server.mode` is `create`, Shipper treats the created server as Shipper-managed preview infrastructure.

Current Ploi behavior uses a deterministic managed name derived from:

- project name
- profile name
- configured preview server name

Cleanup only deletes servers that match that managed identity. If ownership cannot be proven, cleanup is refused instead of deleting unmanaged infrastructure.

## Security Considerations

1. **API Keys**: Store Ploi API key in GitHub secrets, never in code
2. **Preview Access**: Consider adding basic auth to preview sites
3. **Test Data**: Don't use production data in preview databases
4. **Cleanup**: Always clean up previews to prevent resource leaks
5. **Permissions**: Use minimal GitHub Actions permissions required

## Next Steps

- [Sites Management](./SITES.md) - Learn about site lifecycle management
- [Database Management](./DATABASES.md) - Deep dive into database features
- [GitHub Actions Setup](./GITHUB_ACTIONS.md) - Complete GitHub Actions guide
