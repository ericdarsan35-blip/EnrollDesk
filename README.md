# EnrollDesk

EnrollDesk is a WordPress plugin that automates application processing and help desk work for a college admissions office. It was built as a capstone project for the B.S. in Business Administration, Information Technology Management, at Polk State College.

**Live demo:** https://enrolldesk.org (staff login required)

## The problem

During an Ellucian Banner rollout, applications processed by hand did not send applicants any email and did not create the student's institutional Microsoft 365 email account. IT had to create each account manually, and students waited for access.

## What EnrollDesk does

- **Enter once.** Staff import a CSV of applications or log a single action. Each row is checked, and errors are shown before anything is saved.
- **Automatic tickets.** Every action becomes a ticket, routed by request type and assigned to the staff member with the fewest open tickets.
- **Applicant emails.** Template emails go out for each status change and when a ticket is closed.
- **Same-day accounts.** When an applicant is marked Admitted, their institutional email account is created automatically. No password is ever emailed.
- **Failure handling.** Failed account creation is retried every 30 minutes, up to 6 times, then opens a High-priority ticket in the IT exceptions queue.
- **Knowledge base.** Searchable solution articles, available inside each ticket.
- **Dashboard.** Same-day account rate, time to resolution, notification coverage, and manual work before and after, with CSV exports for Tableau.
- **Role-based access.** Admissions, Support, IT and Administrator roles each see only their own screens.

## Results

| Measure | Before (manual) | After (EnrollDesk) | Reduction |
| --- | --- | --- | --- |
| Manual steps per application | 10 | 1 | 90% |
| Staff minutes per application | 15 | 2 | 87% |

## Technology

WordPress, PHP 8.3, MySQL/MariaDB (9 custom tables, 11 foreign keys), WP-Cron, wp_mail, Tableau, Git and GitHub. Hosted on Hostinger.

## Installation

1. Download this repository as a ZIP, or zip the `enrolldesk` folder.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate it.
3. Open **EnrollDesk → Setup Status** to confirm the tables and roles were created.
4. Set a test email address under Setup Status, and optionally load the demo data.

## Version history

| Version | Features |
| --- | --- |
| v0.1 | Database tables, roles, setup status |
| v0.2 | Log Action, bulk import, ticket queue, email notifications |
| v0.3 | Automatic account creation, retries, IT exceptions queue |
| v0.4 | Dashboard, knowledge base screens, IT ticket access, demo data |

## Notes

- All applicant data is fictional.
- Microsoft 365 account creation (Microsoft Graph create user and assign license) is **simulated**, because the project does not use a real college tenant.
- Email test mode sends every applicant email to one test inbox.
- No Social Security numbers or passwords are stored or emailed.

## Author

Eric Khemraj Darsan
