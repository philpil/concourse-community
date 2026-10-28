# Working on Concourse

Use patched PHP 8.3.36+/8.4.27+/8.5.12+ with PDO SQLite and/or MySQL, mbstring, fileinfo and OpenSSL. The HTTP test harness uses Python 3's standard library. JavaScript syntax checks use Node in development only.

```sh
php bin/check.php
python3 tests/http_test.py
```

CI runs PHP 8.3, 8.4 and 8.5, testing the actual HTTP application on SQLite and MariaDB 11. `TEST_DATABASE_DRIVER=mysql` and `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_NAME`, `TEST_DB_USER`, `TEST_DB_PASSWORD` select a dedicated disposable MySQL/MariaDB test database. Tests create their own `qa_` schema and remove it afterwards: never point the test harness at live forum data. Override `PHP_BINARY` / `PHP_INI` for a non-default runtime.

Keep domain logic in `app/Domain/` and reuse `Access`, validated `Input`, `HttpError`, PDO parameters and transactions. Authorise resource reads/files as well as writes; hiding a control is not a permission check. Add meaningful HTTP tests for changed workflows and denied access. Escape dynamic text in both SSR and browser renderers.

Do not recreate installed databases or silently change the schema. Future changes must ship explicit versioned upgrades and recovery instructions. Update the API/feature documentation when behaviour changes. Keep external integrations disabled until complete, including callbacks and failure/retry handling.

All source, assets and samples must be original or properly licensed. Do not copy Invision source, themes, branding, content or proprietary implementation details. Public feature descriptions may inform requirements with attribution.
