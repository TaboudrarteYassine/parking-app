# ParkEase — Parking Management System

A modern parking management system built with PHP 8.1 and MySQL. Manage spots, subscriptions, payments, and reports — all in one dashboard with role-based access.

## Features

- **Spot Management** — Color-coded real-time grid showing free, occupied, reserved, and VIP spots across multiple levels
- **Subscriptions** — Monthly, quarterly, and annual plans with auto-calculated pricing and expiry tracking
- **Hourly Sessions** — Walk-in parking with automatic duration and amount calculation
- **Payment Tracking** — Record cash, card, and transfer payments with auto-generated PDF invoices
- **Subscriber Portal** — Self-service portal for subscribers to view spot, track subscription, manage vehicles, download invoices, and renew online
- **Reports & Analytics** — Monthly revenue charts, occupancy rates, top subscribers — exportable to CSV
- **Automation** — Cron jobs for auto-expiring subscriptions, freeing spots, and sending email reminders
- **Role-Based Access** — Three roles: Admin, Agent, Subscriber — each with appropriate permissions
- **Security** — bcrypt passwords, CSRF tokens, session auth with rate limiting

## System Requirements

- PHP 8.1+
- MySQL 8.0+
- Apache with mod_rewrite (or equivalent)
- Composer
- WAMP / XAMPP / LAMP stack

## Installation

### 1. Clone the project

Place the project folder in your web server root:

- **WAMP:** `C:\wamp64\www\parking-app`
- **XAMPP:** `C:\xampp\htdocs\parking-app`
- **Linux:** `/var/www/html/parking-app`

### 2. Create the database

Open phpMyAdmin or MySQL CLI and create the database:

```sql
CREATE DATABASE parkease CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 3. Import schema and seed data

```sql
-- From MySQL CLI (adjust path to your setup):
mysql -u root -p parkease < sql/schema.sql
mysql -u root -p parkease < sql/seed.sql
```

Or import `sql/schema.sql` then `sql/seed.sql` via phpMyAdmin.

### 4. Install Composer dependencies

```bash
cd parking-app
composer install
```

This installs:
- **TCPDF** — PDF invoice generation
- **PHPMailer** — Email sending (reminders, password reset)

### 5. Configure database connection

Edit `includes/db.php` and update if your MySQL credentials differ from the default:

```php
$host    = 'localhost';
$dbname  = 'parkease';
$user    = 'root';
$pass    = '';        // Change if you have a MySQL password
```

### 6. Configure email (optional)

For the forgot-password flow and subscription reminders to actually send emails, configure SMTP in:
- `cron/send_reminders.php` (lines 62-68)
- `forgot_password.php` (PHPMailer setup)

By default, emails are simulated (no actual sending).

### 7. Start the server

If using WAMP, start Apache and MySQL services. The app will be available at:

```
http://localhost/parking-app/
```

### 8. Set up cron jobs (optional)

For automation, add these cron jobs (runs daily):

```bash
# Expire ended subscriptions and free spots
0 2 * * * php /path/to/parking-app/cron/expire_subscriptions.php

# Send 7-day expiry reminders
0 8 * * * php /path/to/parking-app/cron/send_reminders.php
```

## Default Accounts

| Role | Email | Password |
|---|---|---|
| Admin | admin@parking.com | password |
| Agent | agent@parking.com | password |
| Subscriber | karim@example.com | password |

## Architecture

```
parking-app/
├── api/               # JSON API endpoints (fetch/XHR)
│   ├── auth.php       # Login authentication
│   ├── spots.php      # CRUD for parking spots
│   ├── subscribers.php# Subscriber management
│   ├── subscriptions.php
│   ├── payments.php
│   ├── sessions.php   # Hourly parking sessions
│   ├── settings.php
│   ├── users.php
│   └── client_*.php   # Subscriber self-service APIs
├── assets/
│   └── style.css      # Global custom styles
├── cron/              # Daily automation scripts
├── exports/           # PDF invoices, CSV reports
├── includes/          # Core helpers
│   ├── db.php         # PDO database connection
│   ├── helpers.php    # Auth, flash messages, formatting
│   ├── csrf.php       # CSRF token generation/verification
│   ├── header.php     # HTML head and layout shell
│   └── sidebar.php    # Role-aware navigation sidebar
├── sql/               # Database
│   ├── schema.sql     # Full schema with all tables
│   └── seed.sql       # Sample data for testing
├── vendor/            # Composer dependencies
├── index.php          # Landing page
├── login.php          # Login page
├── register.php       # Subscriber self-registration
├── portal.php         # Subscriber portal (dashboard, spots, vehicles, payments, profile)
├── dashboard.php      # Admin/Agent dashboard
├── spots.php          # Spots grid management
├── subscribers.php    # Subscribers list
├── subscriptions.php  # Subscriptions management
├── payments.php       # Payment records
├── sessions.php       # Hourly sessions
├── reports.php        # Analytics & exports (admin)
├── users.php          # User management (admin)
├── settings.php       # System settings (admin)
├── forgot_password.php# Password reset request
├── reset_password.php # Password reset with token
└── logout.php         # Session destroy
```

## Role Capabilities

### Admin
- Full system access and user management
- Revenue reports and CSV exports
- Pricing configuration
- Cancel subscriptions and manage all users
- View all activity logs

### Agent
- Manage spots — assign and free spots
- Create subscribers and subscriptions
- Record and track payments
- Register hourly sessions
- Download PDF invoices

### Subscriber
- Personal portal with spot info and progress bar
- View and manage multiple vehicles
- Visual grid of available spots by level
- Reserve/renew subscriptions online with card checkout
- View payment history and download invoices
- Edit profile and change password
- View subscription history and hourly session history
- Track subscription period with visual progress bar
- Request password reset via email
- View own activity log

## License

MIT
