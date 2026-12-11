# ExpenseFlow — Personal Expense & Budget Tracker (PHP)

A clean, secure PHP 8+ web application for tracking personal income, expenses, monthly category budgets, and exporting filtered transactions to CSV.

## Features
- **Authentication:** User registration and login using `password_hash()` / `password_verify()`, PHP sessions, and CSRF protection.
- **Dashboard:** Monthly income, expenses, net balance, spending-by-category doughnut chart (Chart.js), budget progress bars, and recent transactions.
- **Transactions:** Full CRUD (add, edit, delete) with filters by month, type, category, and description search.
- **Budgets & Categories:** Set monthly spending limits per category with visual over-budget alerts, plus create custom color-coded categories.
- **CSV Export:** Download filtered transactions as a CSV file.
- **Zero-Setup Database:** Uses SQLite by default (auto-creates `database/expense_tracker.sqlite` on first run), with an optional MySQL schema included.

## Project Structure
```text
├── config/
│   ├── auth.php              # Session, CSRF, flash messages, auth guard
│   └── database.php          # PDO connection (SQLite default, MySQL optional)
├── database/
│   ├── schema.sqlite.sql     # Auto-loaded on first run with SQLite
│   └── schema.mysql.sql      # Optional MySQL schema
├── includes/
│   ├── header.php            # Navbar & flash alerts
│   └── footer.php            # Page footer
└── public/
    ├── index.php             # Entry redirect
    ├── login.php             # Sign in
    ├── register.php          # Sign up + seeds default categories
    ├── logout.php            # Sign out
    ├── dashboard.php         # Monthly overview & charts
    ├── transactions.php      # Add, edit, delete & filter transactions
    ├── budgets.php           # Monthly category budgets & custom categories
    ├── export.php            # CSV export
    └── assets/css/style.css  # Responsive styling
```

## How to Run

### Option 1: PHP Built-in Server (SQLite — Zero Setup)
1. Ensure PHP 8.1+ is installed with the `pdo_sqlite` extension enabled.
2. From the project root, run:
   ```bash
   php -S localhost:8000 -t public
   ```
3. Open `http://localhost:8000` in your browser and register a new account.

### Option 2: MySQL (XAMPP / Laragon / WAMP)
1. Import `database/schema.mysql.sql` into MySQL.
2. Set environment variables before starting PHP (or update `config/database.php`):
   - `DB_DRIVER=mysql`
   - `DB_HOST=127.0.0.1`
   - `DB_NAME=expense_tracker`
   - `DB_USER=root`
   - `DB_PASS=`
3. Point your web server's document root to `public/` (or run `php -S localhost:8000 -t public`).

### Option 3: Deploy on Render (Free Tier)
1. Push this repository to GitHub (includes `Dockerfile`).
2. On [render.com](https://render.com), click **New + → Web Service** and connect your GitHub repo.
3. Choose **Docker** as the Runtime and select the **Free** instance type.
4. *(Recommended for persistent data)* Connect a free external MySQL database (e.g. Aiven or Clever Cloud), import `database/schema.mysql.sql`, and add these **Environment Variables** in Render:
   - `DB_DRIVER=mysql`
   - `DB_HOST=<your-mysql-host>`
   - `DB_PORT=<your-mysql-port>`
   - `DB_NAME=<your-db-name>`
   - `DB_USER=<your-db-user>`
   - `DB_PASS=<your-db-password>`
   *(Without these, it defaults to SQLite, which works for testing but resets when Render restarts the free container.)*
