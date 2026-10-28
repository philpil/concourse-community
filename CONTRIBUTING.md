# Working on Concourse

Use Node 24.14+ and keep `npm run check` and `npm test` passing. New domain work should include meaningful HTTP-level tests for both successful workflows and denied access. Do not assert only UI visibility as a permissions test.

Keep server code in the domain modules described in `docs/ARCHITECTURE.md`. Use parameterised statements, `text`/`integer` validation, `HttpError` or `demand`, shared access checks and a transaction for related writes. All member-visible dynamic text must pass through the UI escaping/Markdown utilities.

Add numbered migrations for schema changes; never silently recreate an installed database. Update the feature matrix and API guide with any changed behaviour. Keep paid/external integrations explicitly disabled until credentials, verified server callbacks and failure handling are implemented.

All code, assets and samples must be original or properly licensed. Do not copy Invision code, themes, branding, content, database exports or proprietary implementation details. Public documentation may inform behaviour requirements with attribution in the feature matrix.
