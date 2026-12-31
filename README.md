# OmniEdu

A school management system: admissions, students, fees, attendance, exams, timetable, messaging, staff, payroll, certificates, homework and quizzes. Built with Laravel 12, for many schools on one site.

## Run it on your computer

You need PHP 8.2 or newer, Composer, Node.js 20.19 or newer, and MySQL or MariaDB with an empty database.

```bash
composer install
cp .env.example .env          # then fill in the DB_ lines
php artisan key:generate
php artisan migrate --seed    # creates a demo school and prints its sign-ins
php artisan storage:link
npm install
npm run build                 # the page styling; use "npm run dev" while changing pages
php artisan serve
```

Run `npm run build` again after every update. Without it, pages stop with "Vite manifest not found".

Run the tests with `php artisan test`, and those of the offline fee sums with `npm test`.

## Put it on the internet

See [docs/hosting.md](docs/hosting.md).
