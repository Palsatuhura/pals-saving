# Putting Pals Saving online (InfinityFree, free plan)

1. Sign up at https://dash.infinityfree.com/register and create a hosting account (free subdomain).
2. Turn on the free SSL certificate for that subdomain and wait until https:// works.
3. In the control panel create a MySQL database. Note the host name, database name, username and password.
4. Open phpMyAdmin, select that database, import `hosting.sql`.
5. In a COPY of the app (keep your own computer's version as it is):
   - `config.php`: set DB_HOST, DB_NAME, DB_USER, DB_PASS to the values from step 3.
   - `settings.php`: set SIGNUP_CODE to a secret you share only with people who should join.
6. Upload into the `htdocs` folder: all the `.php` files, style.css, app.js, manifest.json, sw.js,
   icon-192.png, icon-512.png and .htaccess
7. Open your https:// address, sign up, then restore your backup under Account.

Download a backup regularly: free hosts can suspend an account with little warning.

Updating a site that is already online: export the database, run `update-online.sql` in phpMyAdmin's
SQL tab, then upload the new files. Keep your own `config.php` and `settings.php`.
