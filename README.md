# Circuit Design Challange (CDC) — Secure Online Examination Platform

A full-featured, production-quality quiz/examination system built with **PHP**, **MySQL**, and a modern **HTML/CSS/JavaScript** frontend, designed to run locally on **XAMPP**.

---

## ⚡ Quick Setup (5 Minutes)

### Prerequisites
- [XAMPP](https://www.apachefriends.org/) (PHP 8.0+, MySQL 5.7+, Apache)
- A modern browser (Chrome or Firefox recommended for fullscreen API)

---

### Step 1 — Copy Project Files

Place the entire `examportal/` folder into your XAMPP `htdocs` directory:

```
C:\xampp\htdocs\examportal\     (Windows)
/opt/lampp/htdocs/examportal/   (Linux)
/Applications/XAMPP/htdocs/examportal/  (macOS)
```

Your structure should look like:
```
htdocs/
└── examportal/
    ├── index.php
    ├── logout.php
    ├── schema.sql
    ├── config/
    ├── includes/
    ├── admin/
    ├── student/
    ├── quiz/
    └── assets/
```

---

### Step 2 — Start XAMPP Services

Open XAMPP Control Panel and start:
- ✅ Apache
- ✅ MySQL

---

### Step 3 — Import the Database

**Option A: phpMyAdmin (Easiest)**
1. Open your browser → `http://localhost/phpmyadmin`
2. Click **"New"** in the left sidebar → name the database `examportal` → click **Create**
3. Click the `examportal` database → click the **"Import"** tab
4. Click **"Choose File"** → select `examportal/schema.sql` → click **"Go"**

**Option B: MySQL Command Line**
```bash
mysql -u root -p < C:\xampp\htdocs\examportal\schema.sql
```

---

### Step 4 — Configure Database Credentials

Open `config/db.php` and update if needed (XAMPP defaults usually work as-is):

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'examportal');
define('DB_USER', 'root');
define('DB_PASS', '');   // XAMPP default: blank password
```

---

### Step 5 — Open the App

Navigate to: **`http://localhost/examportal/`**

**Default Admin Login:**
```
Email:    admin@examportal.local
Password: Admin@123
```

> ⚠️ Change the admin password immediately after first login!

---

## 🗂️ Project Structure

```
examportal/
│
├── index.php                  # Login / registration page
├── logout.php                 # Session destroy + redirect
├── schema.sql                 # Database schema + seed data
│
├── config/
│   └── db.php                 # PDO connection (edit credentials here)
│
├── includes/
│   ├── auth.php               # Session, login, CSRF, XSS helpers
│   ├── header.php             # Navigation + <head> partial
│   └── footer.php             # Closing tags + script loader
│
├── admin/
│   ├── dashboard.php          # KPIs, live attempts, recent data
│   ├── quizzes.php            # Quiz list with CRUD actions
│   ├── quiz_form.php          # Create/edit quiz + inline question manager
│   ├── question_form.php      # Standalone question create/edit
│   ├── delete_question.php    # Delete question handler
│   ├── quiz_detail.php        # Leaderboard + CSV export for a quiz
│   ├── results.php            # All results, filterable by quiz
│   └── activity_logs.php      # Anti-cheat event log viewer
│
├── student/
│   ├── dashboard.php          # Score KPIs + performance chart
│   ├── quizzes.php            # Available quiz cards
│   ├── results.php            # All personal results
│   └── result_detail.php      # Per-question answer review
│
├── quiz/
│   ├── start.php              # Pre-flight instructions + attempt creation
│   ├── attempt.php            # Full quiz engine (timer, questions, nav)
│   ├── save_answer.php        # AJAX: save + grade one answer
│   ├── submit.php             # Final score calculation + redirect
│   ├── log_activity.php       # AJAX: receive anti-cheat events
│   └── save_snapshot.php      # AJAX: store webcam snapshots (optional)
│
└── assets/
    ├── css/
    │   └── main.css           # Full design system
    └── js/
        ├── main.js            # UI helpers (tabs, modals, confirms)
        ├── anticheat.js       # Anti-cheat module
        └── timer.js           # Countdown timer + auto-submit
```

---

## 🔑 User Roles

| Role    | Capabilities |
|---------|-------------|
| **Admin**   | Create/edit/delete quizzes, manage questions (MCQ single, MCQ multiple, Numerical), activate/deactivate quizzes, view all results, export CSV, monitor live attempts, review anti-cheat logs |
| **Student** | Register/login, browse available quizzes, attempt quizzes, view own results with per-question review, see performance analytics |

---

## 📋 Question Types

| Type | Behavior |
|------|----------|
| **MCQ — Single Correct** | Radio buttons. Answer locks immediately on selection. |
| **MCQ — Multiple Correct** | Checkboxes. Student clicks "Lock Answers" to submit. Full marks only if all correct options are selected. |
| **Numerical** | Number input. Student enters value and clicks "Lock Answer". Graded with floating-point tolerance. |

---

## 🛡️ Anti-Cheat Features

| Feature | Implementation |
|---------|---------------|
| **Tab switch detection** | `document.visibilitychange` event |
| **Window blur detection** | `window.blur` event |
| **Fullscreen enforcement** | Fullscreen API; auto re-requests if exited |
| **Right-click disabled** | `contextmenu` event prevented |
| **Copy/Paste/Cut disabled** | Clipboard events prevented |
| **Dev tools shortcuts blocked** | F12, Ctrl+Shift+I, Ctrl+U, etc. |
| **Answers locked immediately** | Single-select: locked on click. Multi/numerical: locked on "Lock" button. Cannot be changed. |
| **Activity logging** | All events stored in `activity_logs` table with timestamps |
| **Webcam snapshots** | Optional — set `webcam: true` in `quiz/attempt.php` ANTICHEAT_CFG |
| **Admin log review** | `admin/activity_logs.php` with filters by quiz, student, event type |

---

## 🏆 Leaderboard & Analytics

- **Per-quiz leaderboard** on `admin/quiz_detail.php` with medal icons (🥇🥈🥉), scores, percentages, and flag count
- **CSV export** on the quiz detail page
- **Student performance chart** (line graph via Chart.js) on the student dashboard
- **Score breakdown** with pass/fail coloring on results pages

---

## 🔒 Security

| Concern | Mitigation |
|---------|-----------|
| SQL Injection | PDO prepared statements throughout |
| XSS | `htmlspecialchars()` via `h()` helper on all output |
| CSRF | Token in every POST form, verified before processing |
| Password storage | `password_hash()` with bcrypt (cost=12) |
| Session fixation | `session_regenerate_id(true)` on login |
| Session cookies | `httponly`, `samesite=Strict` |
| Access control | `requireLogin('admin')` / `requireLogin('student')` guards on every page |
| Answer tampering | Server-side grading only; all correctness computed from DB, not client |

---

## 🎨 UI/UX Design

- **Color palette:** Deep navy (#0d1b2a) + Electric amber (#f5a623) + Warm white (#faf7f2)
- **Typography:** Instrument Serif (display) + DM Sans (body)
- **Dark quiz mode:** Full dark theme during active exams for focus
- **Responsive:** Mobile-friendly via CSS grid and flexbox
- **Animated timer:** Turns red and pulses in the last 60 seconds
- **Question navigator:** Color-coded grid (grey=unanswered, amber=answered)

---

## ⚙️ Optional Enhancements (Future)

1. **Email notifications** — Use PHPMailer to notify students of results
2. **AI proctoring** — Integrate webcam snapshots with a face-detection API
3. **Question banks** — Pool questions and draw randomly per attempt
4. **Negative marking** — Add a `negative_marks` column to `questions`
5. **Essay questions** — Add `essay` type with manual admin grading

---

## 🐛 Troubleshooting

**Blank page / 500 error?**
- Enable PHP error display: in `config/db.php` add `ini_set('display_errors', 1);`
- Check Apache error log: `C:\xampp\logs\error.log`

**Database connection failed?**
- Ensure MySQL is running in XAMPP Control Panel
- Verify credentials in `config/db.php`
- Make sure the `examportal` database was created and schema imported

**Fullscreen not working?**
- Must be triggered by a user gesture (clicking "Enter Fullscreen & Begin")
- Works best in Chrome; Firefox may require browser permission

**Sessions not persisting?**
- Check `session.save_path` in `php.ini` is writable
- Ensure cookies are enabled in the browser
# cdc_portal
# cdc
