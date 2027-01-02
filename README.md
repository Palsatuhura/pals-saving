# Pals Saving (PHP + MySQL)

Each person signs up and sees only their own savings. Needs PHP 8 and MySQL or MariaDB.

1. Choose a database password. Put it in both `setup.sql` and `config.php`.
2. Create the database: `sudo mysql < setup.sql`
   Then run `upgrade.sql` and `upgrade2.sql` to `upgrade11.sql` the same way, in number order.
3. In this folder run: `php -S localhost:8000`
4. Open http://localhost:8000 and create your account.

With XAMPP or a web host: create a database, import `hosting.sql` in phpMyAdmin,
and put the database details in `config.php`.

If your group uses other dates, change `FIRST_WEDNESDAY` in `config.php`; set the number of weeks in the app.

Before putting it online: use HTTPS, create your account at once (anyone who can reach it can sign up), and block web access to `setup.sql` and this file.

To make yourself admin, run in the database (your username in capitals):
`UPDATE users SET is_admin = 1 WHERE username = 'YOURNAME';`

Full instructions are in `Pals Saving Guide.pdf`.
