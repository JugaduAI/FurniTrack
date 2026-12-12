# FurniTrack

PHP showroom management for owners, staff and super admins. This version runs on Vercel with PostgreSQL. A new database starts with sample furniture categories, no user accounts and no business records.

## Connect Supabase

1. In the Vercel project, open **Storage** and connect a fresh Supabase project to **Production**. Use a separate test database for preview branches.
2. Check that Vercel has a server-side `POSTGRES_URL` for the project. Alternatively, set `DATABASE_URL` to the Supabase **Session pooler** URI from **Connect**, including the URL-encoded database password. Use the shared pooler on port 5432. Keep this value out of GitHub and client-side code.
3. Redeploy the production branch and open `/login.php` once. The first request creates the private `furnitrack` schema in an empty PostgreSQL database. The connection role needs permission to create that schema. No existing MySQL records are imported.
4. In the Supabase SQL Editor, run the following query and copy the one-time code privately.

   ```sql
   select code from furnitrack.initial_setup;
   ```

5. Open `/setup.php` on the deployment. Enter the code and choose the first super admin's username and password. The setup form closes permanently for that database after success.
6. Sign in at `/superadmin_login.php` and create an owner. Owners and staff use `/login.php`. The owner can configure the showroom and add staff.

The application manages its own users and password hashes. Keep the private schema out of Supabase's exposed API schemas. The PHP client uses a separate session-mode connection per request to preserve the schema, time zone and generated IDs. For a shared Supabase pooler URI on port 6543 the app selects the matching session endpoint on 5432.

**Optional printer** — Set a fresh, random `PRINT_AGENT_KEY` in production and in the showroom print agent, then redeploy. Without it the printer polling and completion endpoints remain disabled.

## Local development

Use PHP 8.2+ with PDO PostgreSQL and PostgreSQL 14+. Set `DATABASE_URL` for a disposable local database and run the following command from the repository root.

```sh
php -S 127.0.0.1:8080 -t public api/index.php
```

`api/index.php` routes requests and limits the files served. Keep the document root separate from `app/`. The login page remains available with sign-in disabled when the database cannot be reached. PHP sessions and showroom logos persist in PostgreSQL. The application uses India time.

## Checks

The GitHub workflow lints PHP files and checks the setup flow, sign-in, protected dashboards and logout against a disposable PostgreSQL database. Production credentials are unnecessary. The test script is only intended for the isolated CI database.
