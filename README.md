# Darbi (PHP + MySQL)

A learning platform for Palestinian Tawjihi students. Plain PHP, MySQL, HTML, CSS and JavaScript on XAMPP, following the project report.

## Run it

1. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
2. The first time, and after each update, create or update the database (it never deletes data):
   `C:\xampp\php\php.exe C:\xampp\htdocs\darbi\database\setup.php`
3. Open http://localhost/darbi

Create the first super admin (it prints a link where you choose the password):
`C:\xampp\php\php.exe C:\xampp\htdocs\darbi\tools\make-super-admin.php you@example.com "Your name"`

## Email

Emails for forgotten passwords are sent from a Gmail account. Create `app/config.local.php` (it is not in Git):

```php
<?php
return [
    'mail_user' => 'your.address@gmail.com',
    'mail_password' => 'the app password from https://myaccount.google.com/apppasswords',
];
```

Check it with `C:\xampp\php\php.exe C:\xampp\htdocs\darbi\tools\test-mail.php you@example.com`.
Without this file, emails are written to `storage/logs/mail.log`. For another service, also set `mail_server`.

## Test it

`C:\xampp\php\php.exe C:\xampp\htdocs\darbi\tests\run.php` uses its own databases, `darbi_test_...`.

## Where things are

| Folder | What is in it |
|---|---|
| `*.php` | One file for each page |
| `app/` | Shared code: settings, database, accounts and roles, layout |
| `assets/` | Styles, scripts, font, icon |
| `database/` | Tables (`migrations/`) and sample content (`seed.php`) |
| `storage/` | Uploaded PDF files, sessions and logs |

Only the pages and `assets/` can be opened from a browser; `.htaccess` blocks the rest.

## Roles

| Role | Table | Can |
|---|---|---|
| Student | `students` | Learn |
| Teacher | `admins` | Manage their own subjects |
| Admin | `admins` | Manage all content, quizzes and students |
| Super admin | `admins` | Also manage staff and roles |

## Use cases

- [x] Phase 1: UC-01 to UC-06, accounts, roles and branch
- [x] Phase 2: UC-07, UC-08, UC-16, lessons, PDF files, past exams and managing content
- [x] Phase 3: UC-09, UC-10, UC-17, quizzes
- [x] Phase 4: UC-11, UC-12, UC-15, study plan, progress, continue learning, dashboard
- [x] Phase 5: UC-13, UC-14, weakness detector and mistake coach
- [x] Phase 6: UC-18, student accounts, and a full check

## How some things work

- **Quizzes keep their history.** Each attempt belongs to a version of the quiz. Changing or deleting a question that a student has seen archives the old copy, so earlier results never change.
- **Time limits** are optional and kept by the server. Answers are saved while the student works.
- **Weak topics** are those with mistakes in at least 2 of the last 3 attempts that asked about them (`app/insights.php`).
- **The quiz average** of a subject counts only the last attempt of each quiz. Below 75% the subject "needs attention".
- **The study plan** week starts on Saturday. Tasks of the other branch are hidden, not deleted.
- **Deleting a subject** also deletes its quizzes and students' results in it.
