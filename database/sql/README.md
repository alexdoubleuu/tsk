# Database scripts

Create a dedicated MariaDB database and select it in phpMyAdmin before importing
`001_initial_schema.sql`. Import once into an **empty** database. Do not import it
if you already ran `php artisan migrate`. It records the matching Laravel migration,
so later `php artisan migrate --force` will not recreate the tasks table.

Alternatively, use Laravel migrations for initial setup and all subsequent changes.
For SQL-only setup, import `002_create_tags_tables.sql` after `001_initial_schema.sql`.
For an existing installation, use either `php artisan migrate --force` or import
`002_create_tags_tables.sql` once, not both. The script records its migration.
Never run `migrate:fresh`, `migrate:refresh`, or rollback against your production
database: these can delete tasks.

Future schema changes belong in numbered SQL files (`002_...sql`, etc.) and
matching Laravel migrations. Back up first, apply each change once, and ensure
manual SQL imports also record the matching migration. Keep credentials and real
task data out of this folder. No database username/password is embedded in SQL.
