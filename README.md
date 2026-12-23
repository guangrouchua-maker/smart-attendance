# Fraud-Resistant Smart Attendance System Using Behavioural Analysis

A web-based attendance system for universities that combines dynamic QR codes and location verification with behavioural analysis (rule-based indicators and ML anomaly detection) to reduce attendance fraud. Suspicious check-ins are flagged for the lecturer, who makes the final decision.

The system is designed as a subsystem of a university's main system: lecturers, students, courses, class groups, enrolment and the timetable are provided by the main system (simulated here by database seeders). It has two roles: **lecturer** and **student**.

## Features

**Attendance verification**
- Dynamic QR code that refreshes every 15, 30 or 60 seconds; the scan time is recorded by the server.
- Location verification against the venue (radius 50/100/150 m, allowing for reported GPS accuracy).
- Hard checks: location permission, valid and unexpired QR code, enrolment, active session, within the permitted area, no duplicate. Rejected attempts are logged with the reason.

**Behaviour analysis**
- Rule-based indicators: shared browser/device identifier in the same session, repeated late check-ins near the end of class, and earlier flags as context.
- ML anomaly detection (Isolation Forest, Python service) as an additional indicator, with plain-language reasons.
- Lecturer review page: mark as normal or confirm as fraud; unreviewed flags auto-resolve after 24 hours. Students are never told a check-in was flagged.

**Lecturer**
- Dashboard, weekly timetable, start/cancel/restore classes, ad-hoc sessions, live QR monitor.
- Manual attendance (present / excused / absent) with reason and evidence file.
- Saved venues, attendance records, reports (charts, CSV export, print), profile.

**Student**
- Dashboard with attendance rate against the 80% requirement, attendance history, in-app and email notifications, profile.

**Security**
- Role-based access, password rules, sign-out on other devices after a password change, password reset by email, automatic sign-out after inactivity.

## Technology

- PHP 8.3, Laravel 13, MySQL 8, Blade, CSS and JavaScript
- Python 3, Flask, scikit-learn (Isolation Forest), pandas, NumPy, matplotlib

## Setup

Requirements: PHP 8.3, Composer, MySQL 8, Python 3.10+ (e.g. with Laragon on Windows).

```bash
composer install
cp .env.example .env          # then set the database and mail settings
php artisan key:generate
php artisan migrate --seed    # creates the tables and the simulated main-system data
php artisan timetable:generate --until=2027-02-28
php artisan serve
```

ML service (Windows):

```bat
cd ml-service
setup.bat      :: creates a virtual environment, installs packages, generates data, trains and evaluates the model
start.bat      :: starts the service on http://127.0.0.1:5001
```

Then check the connection with `php artisan ml:status`.

Phone camera and GPS need HTTPS. For testing on a phone, expose the local server with a tunnel, e.g. `cloudflared tunnel --url http://127.0.0.1:8000`.

## Demo accounts

Seeded accounts sign in with their ID (e.g. lecturer `L10001`, student `S20240001`) and the password `password`. Set a new password with `php artisan user:reset-password <ids> | --all`.

## Useful commands

| Command | Purpose |
|---|---|
| `php artisan timetable:generate [--until=YYYY-MM-DD] [--show=L10001]` | Create a clash-free weekly timetable, or show a lecturer's week |
| `php artisan timetable:add L10001 --day=today --start=17:00 --end=19:00` | Add one timetabled class |
| `php artisan ml:status` | Check the ML service |
| `php artisan ml:score-pending` | Score check-ins made while the ML service was off |
| `php artisan ml:export` | Export anonymous check-in features for retraining |
| `php artisan user:reset-password <ids>` | Set a new password for accounts |

## Project structure

| Path | Contents |
|---|---|
| `app/Services/AttendanceVerificationService.php` | Hard verification checks |
| `app/Services/BehaviourAnalysisService.php` | Rule-based indicators |
| `app/Services/MlAnomalyService.php` | Client for the ML service |
| `app/Services/ReviewService.php` | Lecturer review of flagged check-ins |
| `config/attendance.php` | Verification and behaviour analysis settings |
| `ml-service/` | Python ML service, dataset generator, training and evaluation (see its README) |
| `docs/` | Test cases and evaluation record |
