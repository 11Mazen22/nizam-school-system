# Account Recovery Console — portable edition

A small tool that runs **on the school machine, offline, without administrator
rights**. Use it only when a school manager cannot sign in at all.

> **Try these first:** the `/recover` page with a printed Recovery Card, or a
> colleague with the *Users* permission issuing a one-time recovery code.
> This console is the **last resort**.

---

## 1. What you need

| Item | Provided by | Required |
|---|---|---|
| This folder | The school installation or support | Yes |
| PHP 8.1+ | `runtime\php` inside the program folder, or installed locally | Yes |
| A filled-in `config.php` | Technical support (once) | Yes |
| Database details or a console code | Technical support | Yes |
| Administrator/root rights | — | **No** |

You do **not** need the project files, the source code, or server-console
access. Only this folder, PHP, and the database connection details.

---

## 2. Run it in three steps

1. **One-time setup**
   - Copy `config.example.php` to `config.php`.
   - Fill in the `db` section (or `api`; see section 4).
   - Copy `site_code` from **Settings → Security** in the site.
2. **Start**
   - Windows: double-click `start.cmd`.
   - Linux/macOS: `sh start.sh`.
3. **Use**
   - Open `http://127.0.0.1:8791/console.php`.
   - Type a username or part of a name, then choose the account.
   - *Issue a recovery code* or *Unlock*.
   - Hand the code to the account holder (they choose a new password at `/activate`), then **close the window**.

---

## 3. Default mode: direct database connection

Preferred, because it keeps working even when the site itself is broken.

```php
'mode' => 'db',
'db' => [
    'driver'   => 'mysql',      // or pgsql
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'database' => 'nizam',
    'username' => 'nizam_recovery',
    'password' => '...',
],
```

### A least-privilege database account

Never use `root`. Run the matching grants file once from an administrative
account:

- MySQL / MariaDB: `grants-mysql.sql`
- PostgreSQL: `grants-postgres.sql`

That account can only:

- read accounts (name, status, lock state),
- update the password, attempt counter and lock state,
- append one activity-log row.

It cannot read marks, students, or any other table.

---

## 4. Alternative mode: site connection (API)

Use only when the database is unreachable from the school machine but the site
is running. It needs a **console code** issued at:

**Settings → Security → Recovery Console code → Issue code**

Then in `config.php`:

```php
'mode' => 'api',
'api' => [
    'base_url' => 'https://school.example.com',
    'token'    => 'NZC-....',
],
```

The code grants one short session, expires automatically, and can be revoked at
any time from the same screen. Never send it in a group message.

---

## 5. Security rules — read these

- Run it on the **school machine only**, and close it when finished.
- Do not copy this folder to a shared or portable machine.
- Never send `config.php` over chat or email: it holds a database password.
- A recovery code is shown **once**. If it is lost, issue another.
- Every action is written to the activity log as `recovery.console_code_issued`.
- If you suspect exposure, rotate the recovery database account’s password.
- The console listens on `127.0.0.1` only and rejects requests from other machines.

---

## 6. Troubleshooting

| Symptom | Fix |
|---|---|
| “PHP was not found” | Copy `runtime\php` next to `console.php`, or install PHP 8.1+. |
| “config.php is missing” | Copy `config.example.php` to `config.php`. |
| “Could not reach the database” | Check host, port, database name, user. Confirm the database service is running. |
| “The console code is invalid” | Issue a new code in Settings, or switch to `db` mode. |
| “Could not reach the site” | Check `base_url` and network connectivity. |
| The page will not open | Make sure the `start.cmd` window is still open. |

---

## 7. File integrity

`checksums.txt` holds file fingerprints. To verify:

```
php verify.php
```

A mismatch means the copy was altered; request a fresh copy from support and do
not use the modified one.

---

## 8. After recovery

1. Open `/activate` and enter the recovery code.
2. Choose a new, long password that only you know.
3. Print a fresh **Recovery Card** from **Users → Security actions**.
4. Store the card safely, and report a lost old card to the administration.
