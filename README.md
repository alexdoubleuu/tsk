# Task Tracker

A single-user Laravel 13 + MariaDB workspace. English/Cantonese text is interpreted
by DeepSeek and saved directly. Manual entry works without an API key.
No accounts, registration, Node build, external fonts, or background worker required.

## Behavior

- Each task has a numeric ID, shown in the pending list and completed history.
- Manage tags and their colors on the **Tags** page. Tasks can have multiple tags;
  select them manually or let DeepSeek choose from your existing tags. Edit a
  pending task to change its tags. Deleting a tag removes it from tasks, not the tasks.
- Urgent tasks with deadlines come first, earliest deadline first; undated urgent
  tasks follow. All non-urgent tasks are FIFO, even if they have deadlines.
- `!`, explicit "urgent", or Cantonese urgency tells the interpreter to fast-track.
  A deadline, EOD, or the word "broken" alone does not mean urgent.
- EOD is **18:00 in UTC+8**. Adjust `TRACKER_EOD_TIME` later. EOD after 18:00 still
  means today's cutoff, not tomorrow. Date-only deadlines use the same cutoff.
- AI capture saves without a page reload. Interpretations can be wrong: check the
  resulting task and edit its text, deadline, or urgency as needed.
- **Ctrl+Enter** in the context box submits it for AI interpretation; in the
  manual task box it saves the task. Plain Enter still inserts a new line.
- Click **Complete**, optionally add a comment, then **Mark completed**. The server
  records the time on confirmation. Repeated completion preserves the original time
  and comment. The main page shows only tasks completed today in UTC+8; the
  **Archive** page (`/archive`) keeps all completed tasks in paginated history.
- Archive search matches task text and completion comments, supporting partial
  English/Cantonese text and small English spelling mistakes. Multiple search
  words must all match; results remain newest first. Searches stay on your server.
  Fuzzy search scans the archive in chunks; consider indexed search beyond a few
  thousand completed tasks.
- Database timestamps use UTC; the UI/input uses `Asia/Singapore` (UTC+8, no DST).
- Login is one configured password, hashed on the server. The encrypted session
  cookie is HttpOnly and expires on browser close, with a 24-hour inactivity limit.
  Browsers that restore sessions can preserve cookies: explicitly log out when needed.
  Password changes revoke existing logins. Five failed login attempts per IP trigger
  a one-minute cooldown; interpretation is limited to 20 requests/minute per IP.

## aaPanel / Nginx deployment

1. Enable PHP **8.4 or newer** (8.4 is the tested runtime), Composer 2, and extensions:
   PDO MySQL, mbstring, OpenSSL, cURL, fileinfo, XML/DOM, tokenizer, ctype, filter,
   session, and zip. Enable `proc_open` for Composer/Artisan if aaPanel disables it.
2. Upload the entire project to a directory such as `/www/wwwroot/task-tracker`.
   Keep `composer.lock`. Do not upload your local `.env`, SQLite database, logs,
   or session files. You may omit local `vendor` and install it on the server.
3. In aaPanel, create an HTTPS website. Set its **running directory/document root to
   `/public`**, never the project root. Keep aaPanel's PHP handler and SSL setup.
   Use this Laravel rewrite rule in the website's Nginx configuration:

   ```nginx
   location / {
       try_files $uri $uri/ /index.php?$query_string;
   }
   ```

   Deny dotfiles (except `.well-known` for certificates), enable HTTPS redirection,
   and ensure PHP scripts execute rather than download. Never expose `.env`,
   `database`, `storage`, or `vendor`. Do not blindly replace aaPanel's entire config.
4. Use a dedicated MariaDB database/user with access only to that database. In the
   project directory, using the same PHP version as your website:

   ```sh
   composer install --no-dev --prefer-dist --optimize-autoloader
   cp .env.example .env
   php artisan key:generate
   ```

5. Edit `.env` on the server: set `APP_URL` to the real HTTPS URL, MariaDB connection
   values (`DB_CONNECTION=mysql`), and `DEEPSEEK_API_KEY`. Keep `APP_ENV=production`,
   `APP_DEBUG=false`, and `SESSION_SECURE_COOKIE=true`. The key is never sent to the
   browser. `DEEPSEEK_MODEL=deepseek-flash` matches the current official API; change
   it if your provider account requires another supported model.
6. Initialize the database with **one** of:

   ```sh
   php artisan migrate --force
   ```

   Or import `database/sql/001_initial_schema.sql` and then
   `database/sql/002_create_tags_tables.sql` once into an empty database via
   phpMyAdmin. The SQL records the matching migrations. Do not do both initial steps.
7. Set the password interactively, then cache production configuration:

   ```sh
   php artisan tracker:password
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

   The password command asks twice, never displays plaintext, and stores only the
   hash in `.env`. Use 8+ characters, at most 72 bytes. Do not pass it on a command
   line or paste credentials into chat. Restrict `.env` to the deployment/PHP user.
8. Make `storage` and `bootstrap/cache` writable by the PHP website user (`www` on
   many aaPanel installations); do **not** use permissions 777. Ensure all files
   are readable by PHP and only those runtime directories need application write
   access. Allow outbound HTTPS to `api.deepseek.com` with certificate verification.
9. Visit the HTTPS site, set your browser password manager if desired, and log in.
   Try one manual task, one AI capture, and one completion with a comment.

No VPS credentials or actual API calls are needed to run the local tests.
DeepSeek receives the text you explicitly submit for interpretation and your
available tag names. Do not submit secrets/confidential data; task text and
completion comments are otherwise stored on your server. API errors are shown
explicitly without logging task text, keys, or provider response bodies. Normal Laravel request/database error logging
can include query data: restrict access to logs and backups.

## Local development

PHP 8.4+, Composer 2, and PDO SQLite are enough:

```sh
composer install
cp .env.example .env
php artisan key:generate
```

For local HTTP only, change `.env` to `APP_ENV=local`, `APP_URL=http://127.0.0.1:8000`,
`SESSION_SECURE_COOKIE=false`, `DB_CONNECTION=sqlite`, and remove `DB_DATABASE`
(Laravel then uses `database/database.sqlite`). Create that empty file, then:

```sh
php artisan migrate
php artisan tracker:password
php artisan serve --host=127.0.0.1
```

The generated workspace `.env` is already configured for local SQLite/HTTP, but no
password or DeepSeek key is set. Tests use in-memory SQLite and fake HTTP responses:

```sh
php artisan test
vendor/bin/pint --test
```

The shortcut tests use Node's built-in runner, without installing frontend packages:

```sh
node --test tests/shortcuts.test.cjs
```

## Maintaining it

- Routes: `routes/web.php`; controllers: `app/Http/Controllers`; task model: `app/Models/Task.php`.
- AI request/schema checks: `app/Services/TaskInterpreter.php`; settings: `config/tracker.php`.
- Blade views: `resources/views`; responsive styles: `public/tracker.css`.
- Schema: `database/migrations`; manual MariaDB imports: `database/sql`.
- After any `.env` change run `php artisan config:cache` in production.
- Back up MariaDB and `.env` securely. Keep `APP_KEY` stable: changing it invalidates
  sessions. Run `composer audit` and apply supported framework/security updates.
- AI date interpretation can be wrong; check saved tasks. There are no reminders,
  recurring tasks, multi-user access, or automated task execution.
