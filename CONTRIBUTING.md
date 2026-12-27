# Contributing

[Español](#contribuir)

1. Open an issue before large changes, so we can agree on the approach.
2. Set up the project (PHP 8.4+, Node 24, PostgreSQL 18 and Valkey or Redis):

    ```sh
    composer install && npm install
    cp .env.example .env && php artisan key:generate
    # Set APP_ENV=local, APP_DEBUG=true and your local hosts in .env
    php artisan malka:install
    composer dev
    ```

    Horizon does not run on native Windows. Use Docker or WSL for the worker.

3. Create a `malka_test` database and run `composer ci:check` before opening the pull request.

## Rules

- Code, database and commits in English. Interface texts go through `__()` or `t()`, with their translation in `lang/es.json`.
- Every table with `team_id` uses the `BelongsToTeam` trait and has isolation tests. Query builder calls such as `DB::table()` and `insert()` skip that protection.
- Jobs receive the team explicitly and work inside `TeamContext::run()`.
- New dependencies must be compatible with AGPL-3.0 (`composer licenses`).

## Developer Certificate of Origin

Sign your commits with `git commit -s`. It certifies that you can contribute the code under
the project license, as described at <https://developercertificate.org>. There is no CLA.

# Contribuir

Los pasos y las reglas son los de arriba. En resumen: abrí un issue antes de un cambio grande,
corré `composer ci:check` y firmá los commits con `git commit -s`, que certifica que podés aportar
el código con la licencia del proyecto. Podés escribir issues y pull requests en español.
