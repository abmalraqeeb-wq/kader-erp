# Travel, Cargo & Remittance Management ERP (PHP + MySQL)

## cPanel Subdomain & GitHub Auto-Deploy Setup
1. **cPanel Subdomain:** Create a subdomain (e.g., `erp.yourdomain.com`) and point its document root to `/public_html/erp`.
2. **MySQL Database:** Create a database in cPanel MySQL Wizard and import `database.sql` via phpMyAdmin.
3. **GitHub Secrets:** In your GitHub repo (`Settings > Secrets and variables > Actions`), add:
   - `FTP_SERVER` (e.g., `ftp.yourdomain.com`)
   - `FTP_USERNAME` (FTP user pointing directly to `/public_html/erp`)
   - `FTP_PASSWORD` (FTP password)
4. **Live Config:** After first deploy, copy `config/db.example.php` to `config/db.php` inside cPanel File Manager and enter your MySQL credentials.
5. **Default Login:** Username: `admin` | Password: `password` (Change immediately after login).
