# Remaining work toward broader parity

Version 0.2 replaces the Node alpha with a PHP application and adds an installer, admin delegation, recovery/MFA, forum lifecycle tools and richer suite modules. See [FEATURE_MATRIX.md](FEATURE_MATRIX.md) for the exact working scope. This is not a claim that every Invision feature is now finished.

## Release hardening

- Test shared-host Apache and Docker deployments, SMTP delivery and a complete backup/restore drill.
- Add versioned schema upgrades, installer interruption recovery and a Node-alpha converter.
- Audit accessibility, rich editor keyboard behaviour, mobile workflows and all permission boundaries independently.
- Add upload scanning/quarantine, configurable retention, session/device management, and consistent cross-app staff delegation.
- Measure load, index cross-application search and replace broad record scans; establish shared sessions/storage for multiple servers.

## Suite completion

- Full blog containers/editorial workflow, gallery video/thumbnails/metadata, download categories and approvals.
- Full club applications and per-club permissions; recurring occurrence editing and richer calendar imports.
- Complete Pages layout/template tooling and structured database record/schema editing.
- Enrolment/prerequisites, assessment revision and certificate revocation for courses.
- Configurable reputation/achievement policies, translations/RTL, theme packages and richer analytics.

## Business and integrations

- Provider-backed products/checkout/subscriptions, signed idempotent webhooks, invoices/refunds/tax, renewal handling and audited entitlement assignment.
- OAuth/OIDC/SAML account linking, versioned scoped integration API and signed outbound webhook retries.
- Legally obtained Invision export mapping with resumability, file reconciliation and URL redirects.
- Service-worker push, live chat/topics/webinars, presence and replay.

Each item needs a complete tested lifecycle before being described as supported. Payments require verified server callbacks and reconciliation; an interface or configured secret alone is insufficient. A parity milestone must choose a particular Invision version/plan and compare each acceptance workflow against it.
