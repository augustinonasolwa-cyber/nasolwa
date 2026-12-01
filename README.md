# Design and Development of a Web-Based Inventory Management Information System for Small Businesses

**Project name:** Stockwise  
**Target hosting:** InfinityFree (PHP + MySQL)

## Project overview
A web-based inventory management information system designed to help small businesses record products, monitor quantities, identify low-stock items, and estimate inventory value. The interface is responsive and uses Tanzanian shillings (TZS).

## Current features
- User sign-in using PHP sessions and password hashing
- Product create, read, update and delete (CRUD)
- Product search by name, SKU or supplier
- Category filtering
- Low-stock indicators based on reorder level
- Inventory summary: product count, units, stock value and low-stock count
- CSV export
- Stock movement table prepared for quantity adjustment history
- MySQL persistence

## Technology stack
- PHP 8+ with PDO
- MySQL / MariaDB
- HTML5, CSS3 and vanilla JavaScript
- InfinityFree shared hosting

## Deploy to InfinityFree
1. In the InfinityFree control panel, create a MySQL database.
2. Open **phpMyAdmin** for that database and import `database.sql`.
3. In this repository, download `index.php`, `config.example.php`, and `database.sql`.
4. Upload the files into your domain's `htdocs` directory.
5. In the InfinityFree File Manager, duplicate `config.example.php` and name the copy `config.php`. Edit `config.php` with the MySQL hostname, database name, username and password shown in the control panel. Do not use your FTP hostname as the MySQL hostname.
6. Create the first administrator password hash locally using PHP:
   ```php
   <?php echo password_hash('CHOOSE_A_STRONG_PASSWORD', PASSWORD_DEFAULT);
   ```
   Run that snippet in a local PHP environment. In phpMyAdmin, execute:
   ```sql
   INSERT INTO users (username, password_hash) VALUES ('admin', 'PASTE_GENERATED_HASH_HERE');
   ```
7. Visit your domain and sign in with the username and password you selected.
8. Keep `config.php` private. Never commit real database credentials to GitHub.

## Project structure
- `index.php` — application, authentication and inventory interface
- `config.example.php` — safe configuration template (no real credentials)
- `database.sql` — database schema
- `README.md` — setup and deployment guide

## Important notes
This is an academic project prototype. Before production use, add role-based permissions, password reset, audit logs, stronger validation, backups, and dedicated automated tests. The stock movement table is included in the schema; detailed movement reporting can be extended in a future iteration.

<!-- Deployment trigger: 2026-12-01 -->
