# Try the real PHP forum in your browser

You do not need a hosting account, a local PHP installation or the ChatGPT browser session. GitHub Codespaces runs a private development copy of this repository and gives you a normal browser URL. This is a temporary development environment, not production hosting.

## Launch

1. Sign into GitHub as an account that can access this private repository.
2. Open **Code → Codespaces → Create codespace on main**. Use the smallest offered machine (normally two cores).
3. Wait for the container to build. The demo starts automatically each time the codespace starts.
4. Open the **Ports** tab, find **Concourse forum demo / 8080**, and click **Open in Browser**. A browser may open automatically. Keep the port's visibility **Private**; GitHub sign-in protects it.
5. On the welcome page, choose a forum name and a temporary password of at least twelve characters. Your username is **DemoOwner**. Click **Open my admin panel**.

The demo uses the actual PHP application, a private SQLite database and the ordinary owner session. There is no shared/default administrator password. The first setup can only create a fresh installation; reopening it cannot reset an existing administrator. Normal production installation still uses the full setup wizard.

## What to try

- **Members → Manage:** inspect fictional members and their group/access settings.
- **Forums & access:** add a forum or adjust the permissions matrix.
- **Themes:** experiment with colours, typography, layout and branding.
- **Languages:** browse phrases and language-pack settings.
- Return to the forum to open a discussion, reply, explore clubs and view community pages.

Outgoing SMTP is disabled and registration starts disabled. The demo files stay in the ignored `.openai/codespaces/` directory, outside the public web root. Codespaces storage persists across stop/start, so your changes and password remain. If you sign out, use the ordinary forum sign-in screen with **DemoOwner** and your chosen password. There is no demo password-reset bypass.

## Free allowance and stopping

Personal GitHub accounts include a monthly Codespaces allowance. GitHub Free currently includes 120 core-hours (60 running hours on a two-core machine) and 15 GB-month storage; account usage elsewhere reduces what remains. Check **GitHub Settings → Billing and licensing** before creating the codespace. Without a payment method, GitHub blocks usage after the allowance is exhausted. If you already have a payment method, check your Codespaces budget and enable stopping usage at the limit. This repository cannot enforce your account's billing settings.

Stop the codespace from **github.com/codespaces → … → Stop codespace** when finished. Closing the forum browser tab alone does not stop it immediately. A stopped codespace still consumes storage; delete this disposable codespace when you no longer need its data. Creating/deleting Codespaces is left to you; no codespace or billing settings are created/changed by adding these files.

Official references: [included usage](https://docs.github.com/en/codespaces/troubleshooting/troubleshooting-included-usage), [billing](https://docs.github.com/en/billing/concepts/product-billing/github-codespaces), [forwarded ports](https://docs.github.com/en/codespaces/developing-in-a-codespace/forwarding-ports-in-your-codespace).

## Restart troubleshooting

Resume the same codespace from GitHub. If port 8080 does not respond, run `sh .devcontainer/start-demo.sh` in its terminal and inspect `.openai/codespaces/server.log`. The launcher refuses an unsupported/unpatched PHP version. Its built-in PHP server and root editor environment are for private trials only; use the standard Nginx/FPM production image for a public installation.

The launcher detaches PHP into its own process group and waits for port 8080 to listen before reporting success. A startup failure returns an error and identifies the log file. Stopping the entire Codespace still stops PHP; reopening it runs the startup hook again.

If the welcome page says **Incorrect demo host**, update the checkout with `git pull --ff-only`, then run the launcher with your full forwarded URL (replace the example):

```sh
CONCOURSE_DEMO_URL='https://YOUR-CODESPACE-8080.app.github.dev' sh .devcontainer/start-demo.sh
```

The launcher refreshes a private canonical-origin file even while its worker is running. This does not reset the database, owner password or installation key. Before installation, the demo recognises Codespaces' loopback proxy Host alias; a supplied forwarded hostname must match the configured browser origin exactly. Other remote/forwarded hosts are refused. Production Host checks and POST Origin/CSRF checks remain enforced. Once installed, the saved forum origin remains authoritative; use that same URL rather than changing origins on an existing installation.

The development router also handles Codespaces rewriting a same-origin form/API request's Origin to localhost. Only loopback proxy traffic for the configured Codespaces hostname and actual PHP listening port can receive this translation. External origins, incorrect ports, opaque `null` origins and missing/invalid CSRF tokens remain blocked. A local TLS reverse-proxy regression covers password setup, Secure session cookies, owner login and an admin settings write with this header rewrite. Use **Open in Browser** to open the forwarded URL in its own tab; an embedded preview may block frames or cookies.
