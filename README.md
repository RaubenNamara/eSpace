# Tusome (formerly eSpace)

A secondary school eLearning and school management system, live at https://tusome.ug. Each school has its own database (multi-school).

## Technology Stack

### Frontend
- Vue 3
- TypeScript
- Vite
- Vue Router
- Pinia
- TailwindCSS
- Axios
- TipTap Editor
- PDF.js
- Three.js (Virtual Lab)
- Progressive Web App (PWA)

### Backend
- PHP 8+
- Custom MVC Architecture
- REST API
- Composer
- PDO
- MySQL 8.4
- Redis

### Authentication
- Secure PHP Sessions
- Role Based Access Control
- CSRF Protection
- Password Hashing using Argon2id
- Login Rate Limiting
- Audit Logs

## System Users
- Student
- Teacher
- Head of Department (HOD)
- Administrator

## Project Structure

```
eSpace/
├── backend/              # PHP Backend
│   ├── app/
│   │   ├── Controllers/
│   │   ├── Models/
│   │   ├── Middleware/
│   │   ├── Services/
│   │   └── Repositories/
│   ├── config/
│   ├── database/
│   │   └── migrations/
│   ├── public/
│   │   └── api/
│   ├── routes/
│   ├── storage/
│   └── uploads/
├── frontend/             # Vue 3 Frontend
│   ├── src/
│   │   ├── assets/
│   │   ├── components/
│   │   ├── composables/
│   │   ├── layouts/
│   │   ├── pages/
│   │   ├── router/
│   │   ├── services/
│   │   ├── stores/
│   │   └── types/
│   └── public/
└── database/
    └── schema.sql
```

## Installation

### Backend Setup
```bash
cd backend
composer install
cp .env.example .env
# load database/schema.sql into the school's database, then bring every school up to date:
php scripts/update_schools.php run
```

After every `git pull`, run `php backend/scripts/update_schools.php run` again: new files in `database/migrations` reach every school.

### Frontend Setup
```bash
cd frontend
npm install
npm run dev
```

## Deploying
1. Commit the source, then `npm run build` in `frontend/` and commit `frontend/dist` (the server never builds).
2. Push to GitHub (`origin`) and the backup remote.
3. Run `.\deploy-live.ps1`. It updates the server, runs every school's database updates, runs the health check on the server and smoke-checks the live site from outside.

## Documentation
- `docs/security.md`: what protects Tusome, how each part was checked, and what is still to do
- `docs/checks-and-monitoring.md`: health, deploy checks, cron jobs, backups, data checks, exam fairness, and the live status
- `docs/voice-calls.md`: voice calls in Chats, their recordings, and the relay server they need
- `docs/promotion.md`: end-of-year promotion, grayed learners and the SMIS sync
- `docs/database-scaling.md`: read replica, sharding, connection pooling
- `backend/resources/manual/*.md`: the user manual (what the in-app Assistant answers from). Update it with every feature change.

After changing any documentation, run `.\ops\copy-docs.ps1`. It keeps a copy of all of it in `Documents\Tusome Documentation` on the lead developer's computer.

## Security Features
- Argon2id password hashing
- CSRF protection
- SQL injection prevention
- XSS protection
- Rate limiting
- Audit logging
- Role-based access control

## License
Proprietary - Commercial Use Only
