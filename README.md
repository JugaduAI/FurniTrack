# FurniTrack

Showroom inventory and billing for owners, staff and super admins.

The Vercel entry point runs the original PHP pages. PostgreSQL stores the showroom data, PHP sessions and uploaded showroom logos. The server reads its Supabase session-pooler connection from a production environment variable named `DATABASE_URL`. The application uses the existing `furnitrack` schema and accounts.

Owners and staff sign in at `/login.php`. Super admins use `/superadmin_login.php`. The printer agent and Vercel must share the same `PRINT_AGENT_KEY` for polling and completing print jobs.

The GitHub checks use a disposable PostgreSQL database for test accounts and page checks.
