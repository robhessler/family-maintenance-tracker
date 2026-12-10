# Deploying to Web Hosting Canada

Every merge to `main` runs the tests and, once switched on, copies the app to your hosting account over SSH and runs the database migrations. Nothing deploys until you finish the one-time setup below.

**What a deploy changes:** only the application files inside the app folder. Your `config/config.php`, and everything outside the app folder (data, uploads, keys, backups), is never touched.

## One-time setup (about 15 minutes)

You need: cPanel **Terminal** (or SSH), and the GitHub repository open in another tab.

### 1. Find your connection details

In cPanel, open **SSH Access** (or ask WHC support). Note:

| Detail | Where | Example |
|---|---|---|
| Host | Server hostname shown in cPanel's sidebar ("Server Name" / "Shared IP") | `server123.whc.ca` |
| Port | SSH Access page | `22` (WHC may use a different port) |
| User | Your cPanel username | `rob123` |
| App folder | Full path of the folder you extracted the app into | `/home/rob123/fmt` |
| PHP command | Usually `php`; run `php -v` in Terminal and check it says 8.4 | `php` |

### 2. Mark the app folder

In cPanel Terminal:

```bash
touch ~/fmt/.fmt-deploy-target
```

(Use your real folder.) A deploy refuses to run unless this file exists, so a typo in the folder name can never overwrite something else.

### 3. Create a deploy key

Still in Terminal:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_deploy -N "" -C "github-deploy"
cat ~/.ssh/github_deploy.pub >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys
cat ~/.ssh/github_deploy                      # copy ALL of this output for step 4
ssh-keyscan -p 22 YOUR-SERVER-HOSTNAME        # use your port and host; copy this output too
rm ~/.ssh/github_deploy                       # the private key only needs to live in GitHub
```

If cPanel's SSH Access page shows the new key as "not authorized", click **Manage → Authorize**.

### 4. Add the details to GitHub

In the repository: **Settings → Environments → New environment**, name it `production`, then under **Environment secrets** add:

| Secret | Value |
|---|---|
| `DEPLOY_HOST` | server hostname |
| `DEPLOY_PORT` | SSH port |
| `DEPLOY_USER` | cPanel username |
| `DEPLOY_PATH` | full app folder path, no trailing slash |
| `DEPLOY_PHP` | `php` (or the full path of PHP 8.4 if `php -v` showed another version) |
| `DEPLOY_SSH_KEY` | the whole private key from step 3, including the BEGIN and END lines |
| `DEPLOY_KNOWN_HOSTS` | the `ssh-keyscan` output from step 3 |

Then **Settings → Secrets and variables → Actions → Variables → New repository variable**: `DEPLOY_ENABLED` = `true`.

### 5. First deploy

**Actions → CI and deploy → Run workflow** (branch `main`). The deploy job uploads the files, runs migrations and prints the host check. Tell Claude if any step is red.

## Turning it off

Set `DEPLOY_ENABLED` to `false`. To revoke access completely, delete the `github-deploy` line from `~/.ssh/authorized_keys` (or the key in cPanel SSH Access).

## Rolling back

Revert the pull request on GitHub (**Revert** button on the merged PR) and merge the revert; the previous code deploys. Database migrations are not undone automatically. Until encrypted backups arrive (Stage 5), keep only synthetic test data on the server.

## Manual fallback (no SSH)

Open **Actions → CI and deploy**, pick the latest green run on `main`, and download the **family-maintenance-tracker-release** artifact (it includes the PHP libraries the app needs; the plain "Download ZIP" from the code page does not). Upload its contents with File Manager over the app folder (keep `config/config.php`), then run `php bin/migrate.php` in Terminal.
