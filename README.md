# X-CHASE Integration Workbench

Working demo platform with a PHP backend. You push it once; your client then just opens the link. No accounts, no settings.

```
public/index.html   Front end (the website)
api/index.php       PHP backend (runs on Vercel as /api/...)
vercel.json         Tells Vercel to run the PHP file
router.php          Only for testing on your own computer (optional)
```

## Put it online (about 5 minutes, all in the browser)

**A. GitHub**
1. Unzip `xchase-workbench.zip`.
2. On github.com click **New repository**, name it, keep it **Private**, click **Create repository**.
3. Click **uploading an existing file**, then drag in everything *inside* the unzipped folder (`api`, `public`, `vercel.json`, `README.md`, `router.php`, `.gitignore`). Not the zip, not the outer folder.
4. Click **Commit changes**. `vercel.json` must be at the top level of the repository.

**B. Vercel**
1. On vercel.com sign in with GitHub, click **Add New > Project**, import the repository.
2. Framework Preset: **Other**. Leave every other box empty. Click **Deploy**.
3. Send the address Vercel gives you (for example `https://your-project.vercel.app`) to your client. That is all.

Quick check: `https://your-project.vercel.app/api/health` should show `"ok":true`.

## What your client sees

- The site opens straight away. There is no sign-in and no demo password.
- Every client gets **their own private sandbox**, so one person's clicking never changes another person's view. Every feature works: all screens, incidents, run history, transform lab, exports, role switcher, command palette (Ctrl+K).
- The role switcher in the top bar shows how Viewer and Reviewer access differs from the Integration Lead.
- "Reset demo data" on the Workspace screen gives them a clean start.

## Optional extras (skip these unless you need them)

**Keep data on the server and open the same workspace on another device.** Without this step each visitor's work is saved in their own browser, which is enough for a review. To store it on the server instead:
1. In the Vercel project open **Storage** and create an **Upstash Redis** database (free plan). Connect it to the project. Vercel adds the connection variables itself.
2. **Redeploy** the project (Deployments, three dots, Redeploy).
3. `/api/health` now says `"storage":"redis"`. A **Share** button appears in the top bar; it copies a link that opens the same workspace anywhere. Workspaces are deleted after 60 days.

**Require sign-in for a real team.** In Vercel go to **Settings > Environment Variables**, add `APP_USERS` and redeploy. Roles are `Integration Lead`, `Reviewer` and `Viewer`, enforced by the server. Everyone then shares one workspace. Example (one line):

```
[{"email":"you@company.com","password":"a-long-unique-password","role":"Integration Lead","name":"Your Name"},{"email":"client@company.com","password":"another-strong-one","role":"Viewer","name":"Client"}]
```

Passwords beginning `$2y$` are treated as bcrypt hashes. Optionally add `APP_SECRET` (long random text); if you leave it out, one is derived from `APP_USERS`.

## Good to know

- If the PHP part fails to start on Vercel, the site still opens and saves in the browser, so the client can still review it. To fix the PHP part, open the project's Deployments > Functions logs.
- The PHP runtime (`vercel-php@0.7.1`) is a community runtime, not made by Vercel.
- Vendor systems, test runs and latency figures are simulated. Nothing connects to real vendors.
- Prototype for X-CHASE. Not a licensed or operating financial platform.

## Test on your own computer (optional)

With PHP installed: `php -S localhost:8000 router.php`, then open http://localhost:8000.
