# Security review — 28 October 2026

This is a source review and repeatable adversarial test pass, not an independent penetration test or a guarantee that every vulnerability has been found. The GitHub Actions result for the exact deployed commit is the authoritative record of completed checks. Do not describe the application as vulnerability-free.

## Recent PHP advisories

PHP's [21 October security advisory](https://www.php.net/index.php) identifies CVE-2026-109618 and CVE-2026-109619, with unauthenticated code-execution risk that can occur before application code runs. The fixed upstream versions are **8.3.36, 8.4.27 and 8.5.12** for branches supported by Concourse. See [downloads](https://www.php.net/downloads.php) and [changelog](https://www.php.net/ChangeLog-8.php).

The application now refuses older/unreviewed runtime branches, Composer declares the patch floors, CI checks patched 8.3/8.4/8.5, and the supplied image starts from `php:8.4.27-fpm-alpine3.24`, with Nginx, startup hardening and OS packages updated during its build. This guard cannot stop a vulnerable PHP engine from being exploited before it reaches the guard. **Upgrade the actual web PHP runtime and restart every worker**, including FPM pools/Apache workers and all replicas. Checking CLI PHP alone is insufficient.

Load `deploy/php-security.ini` as startup configuration. In particular, `session.upload_progress.enabled=Off` must apply before request parsing; Concourse uses JSON uploads and can disable PHP multipart uploads. These are hardening settings, not substitutes for patching. Rebuild containers with `docker compose build --pull --no-cache`, then recreate them. Do not reuse an old image or an old running worker. Vendor-backported older version strings are conservatively refused because this application cannot attest that a vendor patch is present.

## Findings and fixes

| Finding | Impact | Fix and regression evidence |
| --- | --- | --- |
| Restricted administrator roles implicitly acted as moderators | Actions outside the delegated administrative capability; private forum exposure | Capabilities are independent; forum/content/member checks are distinct. All protected routes deny guests; staff/admin routes deny ordinary members; delegated-capability matrix is tested. |
| Forum-scoped moderators inherited global powers | Unrelated content moderation, warnings/suspensions and staff/audit visibility | Scoped moderators only receive assigned forum actions; global content/member powers and unrelated staff-only access are denied; logs/warnings are filtered. |
| Staff could republish another user's private upload by guessed ID | Private attachment disclosure | Publishing requires upload ownership or retention of an already-authorised attachment on the item being edited. Tests prove an inaccessible private upload cannot become a public download. |
| Password changes/reset left API tokens valid | A previously stolen token survived credential recovery | Password changes/reset revoke API tokens, existing sessions and outstanding account links; token creation is serialised against credential changes. |
| MFA changes retained old authentication, and setup could replace active MFA | Old sessions bypassed newly enabled MFA; reconfiguration lacked proof of the existing factor | Enabling/disabling MFA revokes other credentials and refreshes the current session. Replacing enabled MFA requires disabling it with the password and a valid factor first. |
| TOTP reuse within its accepted clock window | A captured authenticator code could authenticate again | Each accepted counter/secret/account combination is consumed atomically. Concurrent TOTP and recovery-code tests admit exactly one request. |
| Sessions lacked explicit application expiry/isolation | Stale authentication and cookie reuse between installations sharing a source directory | Thirty-minute idle/twelve-hour absolute limits; installation-specific private session storage. Tests exercise both expiry limits, epoch invalidation and cross-installation cookie rejection. |
| Read-only club members could post; some edits bypassed posting restrictions | Policy/moderation restrictions could be bypassed | Read-only posting and contribution-edit checks enforced on the server. |
| Concurrent upload checks could exceed a member's quota | Resource-exhaustion risk | Per-account database lock surrounds quota reservation and file insertion; concurrent test cannot exceed the quota. |
| Unsafe filename/type combinations and malformed password input | Misleading downloads and avoidable error paths | MIME/extension consistency, private non-executable storage, restrictive delivery headers, size limits and NUL/control validation. |
| Host header was unchecked; large leaderboard reads made repeated queries | Host confusion and unnecessary request cost | Installed host/port validated; leaderboard uses a bounded aggregate query. Static assets use a server-owned filename allowlist. |
| Localisation helpers were shadowed by topic/HTML variables | Topic/feed rendering errors during real navigation | Translation imports use distinct aliases; ordinary forum workflows remain in regression coverage. |

## Checks

- **25 functional HTTP methods** and **23 adversarial HTTP methods** run against isolated SQLite and MariaDB installations on patched PHP 8.3/8.4/8.5. The adversarial suite includes concurrent requests using separate sessions/workers, not just sequential replays.
- Protected-route enumeration checks declared authentication/role boundaries. Additional tests cover CSRF/origin rejection, account revocation, private resources, group scopes, malicious uploads, request limits, ignored users, MFA and role separation.
- **610 malicious/edge Markdown payloads per PHP/JavaScript renderer** are parsed against an HTML/tag/attribute/URL allowlist. This is a bounded corpus, not exhaustive browser fuzzing.
- **24 support assertions** check runtime boundaries, known TOTP output, authenticated secret encryption/tamper rejection and URL/password validation.
- **Five local TLS SMTP tests** check verified STARTTLS and implicit TLS, untrusted-certificate rejection, TLS downgrade refusal, recipient/header injection and dot-stuffing. No external email provider or real recipient is contacted.
- **Three packaged Nginx/PHP-FPM tests** check private paths/headers, inert download delivery and application code being unwritable by the web worker.
- Semgrep's PHP rules run with telemetry disabled. Two reviewed `echoed-request` matches are narrowly annotated: JSON output has its JSON content type, nosniff and hexadecimal encoding flags; SSR escapes text/attributes and includes renderer-owned markup. The annotations are not blanket scanner exclusions. The request-derived static-file check was replaced with an explicit filename allowlist.
- Trivy scans the built container with a current vulnerability database, prints all-severity counts and fails CI on high/critical findings, including unfixed findings. Inspect its result; a clean high/critical gate does not mean that lower-severity findings or unknown vulnerabilities cannot exist.

### Recorded result

[Actions run 40744018983](https://github.com/philpil/concourse-community/actions/runs/40744018983) passed all four jobs for source commit `868564bc272d30faf1d7b541b94404646953debb`: the three PHP/database matrix jobs and the packaged-container/scanner job. These result notes were appended after that run.

Semgrep 1.182.0 ran 23 PHP rules over 30 tracked files and reported zero findings with the two reviewed annotations above. Trivy 0.76.1, using its downloaded database on 28 October 2026, detected **zero package vulnerabilities at every severity** in the built Alpine 3.24.3 image (43 OS packages). The tested local image ID was `sha256:8226e89f80b5e9b05297db6cee9acadb4167571e3415c67b5d3d3ae1ae4fddaa`. This is a result for that build and database snapshot, not a claim about future builds. The source-built PHP binary is not a separately detected language dependency in that scan; its patched upstream version and runtime checks are separate evidence.

## Limits and deployment responsibilities

This review does not certify an arbitrary host, reverse proxy, live SMTP provider, every browser/parser, load level or future runtime/advisory. It is not a DDoS service or malware scanner. ZIP/PDF downloads remain untrusted user files; do not execute them. PHP extensions, database, OS, TLS termination, backups, credentials and future dependencies need ongoing patching and configuration review.

Use a `public/` document root, HTTPS for a public deployment, private config/uploads/backups, a dedicated DB account and the supplied request limits. Preserve Host at the reverse proxy. Forwarded client-IP headers are not trusted automatically. Compose binds localhost by default; expose it through a configured HTTPS reverse proxy. No public production host was provided, so that host's effective web runtime, TLS/proxy and filesystem configuration cannot be verified here.

No confirmed application issue found by this pass is intentionally left unfixed in the reviewed source paths. This statement is limited to identified findings and passing regression checks; it does not assert zero remaining vulnerabilities. Re-run checks on each change and commission an independent assessment before treating a large public deployment as audited.

## Container base selection

The initial Debian Apache image scan reported 118 high and three critical package findings, including build-header and runtime-library advisories without a vendor fix in that image. These were not silently ignored. The default package was changed to an official patched PHP-FPM Alpine image with Nginx and temporary compilation dependencies removed. The replacement image passed the same high/critical gate, with zero all-severity package findings in the recorded run above. Shared-host Apache remains supported through the application rewrite rules and startup-hardening example, but its host packages require their own review.
