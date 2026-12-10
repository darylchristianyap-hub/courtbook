# Deploying CourtBook to Railway

## 0. Before you push
1. config/mail.php holds real SMTP settings and was not in the old .gitignore. If it was ever committed or shared, revoke that Google App password and create a new one.
2. Copy the new files into your project folder (keep your local config/mail.php). The repository root must contain `Dockerfile`.
3. Use a **private** GitHub repository:

       git init            # skip if already a repository
       git rm -r --cached --ignore-unmatch config/mail.php config/payments.php config/sms.php
       git add .
       git status          # config/mail.php must NOT be listed as added or modified
       git commit -m "Railway deployment"
       git push            # first time: git remote add origin <url> && git push -u origin main

   `git rm --cached` does not erase old history, hence step 1.

## 1–3. Project, web service, MySQL
1. Railway > New Project > Deploy from GitHub repo > pick the repository. The Dockerfile is detected. The first deploy cannot reach a database yet; that is expected.
2. In the same project: + New > Database > MySQL. Not PostgreSQL.

## 4. Variables (web service > Variables > Raw Editor)
Change `MySQL` if your database service has another name.

    CB_DB_HOST=${{MySQL.MYSQLHOST}}
    CB_DB_PORT=${{MySQL.MYSQLPORT}}
    CB_DB_NAME=${{MySQL.MYSQLDATABASE}}
    CB_DB_USER=${{MySQL.MYSQLUSER}}
    CB_DB_PASS=${{MySQL.MYSQLPASSWORD}}
    CB_MAIL_MODE=log
    CB_SMS_PROVIDER=log

`CB_SITE_URL` is added in step 9. Other names are in `.env.example`.
- **Email:** Gmail SMTP needs the Railway **Pro** plan (Free, Trial and Hobby block SMTP). On Pro set CB_MAIL_MODE=smtp and all CB_MAIL_* / CB_SMTP_* values, then redeploy. In `log` mode no email is sent and reset links are stored in the `mail_log` table.
- **PayMongo:** set CB_PAYMONGO_SECRET and CB_PAYMONGO_WEBHOOK_SECRET (test keys first).
- **SMS:** CB_SMS_PROVIDER=semaphore plus CB_SEMAPHORE_KEY.

## 5. Import the database (once, into an empty database)
MySQL service > Settings > Networking shows the public TCP proxy host and port; its Variables tab shows the password.
Use MySQL Workbench (XAMPP's older MariaDB client may fail with a `caching_sha2_password` error).

**Fresh start:** connect, double-click the `railway` schema, open `database/railway_import.sql`, run it.
Never run `courtbook_db.sql` or `upgrade_*.sql` on production (`courtbook_db.sql` drops tables).

**Keeping your XAMPP data instead** (do not also run the file above):

    C:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --routines --triggers --skip-add-drop-table --default-character-set=utf8mb4 --result-file=mydata.sql courtbook_db

Run `mydata.sql` against `railway`. It holds personal data: do not commit it. Uploaded files are not in the dump.
The supplied schema has no triggers, functions or procedures; the flags keep any you added yourself.

## 6. Persistent storage
Right-click the web service > Attach Volume. Mount path: `/var/www/html/uploads`. Keep 1 replica.

## 7. Scheduled tasks
Add a second service from the same repository, name it `scheduler`. Give it the five CB_DB_* variables, the PayMongo and SMS variables, and:

    CB_ROLE=worker

It runs `cron/expire_bookings.php` every 60 seconds. No domain, volume or healthcheck.
Cheaper alternative: `CB_ROLE=cron` with Cron Schedule `*/5 * * * *`. Holds and reminders can then be a few minutes late.

## 8–9. Deploy and domain
1. Web service > Settings > Networking > Generate Domain (if asked for a port: 8080, and add variable PORT=8080).
2. Add `CB_SITE_URL=https://${{RAILWAY_PUBLIC_DOMAIN}}` to the web service. Set healthcheck path `/index.html`. Deploy.
3. **Immediately** log in as admin@courtbook.test, staff@ and maria@ (passwords are in the SQL file) and change each password from the profile page (`booking.html#profile`). They are demo credentials on a public site. Set a real admin email in the `users` table so password recovery can reach you.
4. PayMongo webhook: `https://YOUR-DOMAIN/api/paymongo_webhook.php`, event `checkout_session.payment.paid`.

## 10. Live test checklist
- [ ] `/api/me.php` returns JSON with `"ok":true`
- [ ] `/config/mail.php`, `/database/courtbook_db.sql`, `/check.php` give 403 or 404
- [ ] Browser cookie CBSESS is marked Secure
- [ ] Register, log in, log out; admin and staff log in
- [ ] Availability, a 2-hour booking, double booking refused, cancel
- [ ] Pay at venue; GCash reference with a 2–3 MB receipt; staff verifies it
- [ ] A receipt URL under `/uploads/proofs/` gives 403
- [ ] Upload avatar and GCash QR, redeploy, both still show
- [ ] Unpaid hold expires; scheduler logs show `expired=` lines
- [ ] Notifications, dashboard, daily/weekly/monthly reports, CSV export
- [ ] Booking times show Philippine time; light and dark mode
- [ ] Password reset email (SMTP only)

Do not run `tests/` against production: they change data.
Redeploys sign users out (sessions are stored inside the container).

## If something fails
- "Application failed to respond": check the deploy logs and the PORT setting.
- HTTP 500 on every API call: logs name a missing variable or a database error.
- Upload errors: confirm the volume mount path exactly.
