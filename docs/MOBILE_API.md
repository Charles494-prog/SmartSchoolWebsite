# Mobile API (`/api/v1`)

Read-only JSON API for the SmartSchool mobile app (students and parents). Bearer tokens via Laravel Sanctum.

- Available only when the deployment mode allows the mobile app (`School::allows('mobile_app')`, i.e. Online/Hosted). Otherwise every route answers 404, except `GET /api/v1/public/school-info`, which is public and works in every mode so the app can confirm the school before it opens `/login`. `features.mobile_app` is `true` only in Online mode; when it is `false`, tell the person that the school uses E-Skwela on the school network only.
- Tokens expire after 30 days (`SANCTUM_TOKEN_MINUTES`). Deactivated accounts are refused and their token is deleted.
- Errors are JSON `{ "message": "...", "request_id": "..." }`; validation errors are 422 with `errors`.
- Rate limits: login 10/min per IP plus 5 wrong passwords per email+IP per minute; other routes 60/min.

## Authentication

### `POST /api/v1/login`
Body: `email`, `password`, `device_name` (shown in audit log). Returns `201`:
```json
{ "token": "1|abc…", "user": { "id": 1, "name": "Ana Cruz", "email": "ana@school.ph", "role": "student" } }
```
`403` if the account is deactivated, must change its password, or uses the email sign-in code (finish on the website first). Send the token as `Authorization: Bearer <token>`.

### `POST /api/v1/logout`
Deletes the current token. `204`.

### `GET /api/v1/me`
```json
{ "user": {…}, "students": [ { "id": 7, "student_no": "2026-00007", "name": "Ana Cruz", "section": "Grade 7 - Rizal" } ] }
```
`students` = the student themself, or a parent's children. Only minimum fields are returned (RA 10173).

## Student data

Every route checks `User::canViewStudent`; parents additionally need the permission the student gave them (Personal setup → Parents). Otherwise `403`. Each access is logged (`api.student_access`).

| Route | Parent permission | Response |
|---|---|---|
| `GET /api/v1/students/{id}/schedule` | `schedule` | `data: [{ day_of_week (1=Mon), starts_at "07:30", ends_at, time "7:30 AM – 8:30 AM", subject, teacher, room }]` |
| `GET /api/v1/students/{id}/grades` | `grades` | `data: { subjects: [{ name, terms, final, remark }], general_average, honor }` |
| `GET /api/v1/students/{id}/attendance` | `attendance` | paginated (60) `data: [{ date "2026-11-25", status, time_in "7:45 AM", remarks }]` |
| `GET /api/v1/students/{id}/balance` | `pay` | `data: { balance, currency }`. 404 when the finance module is off. |

## Announcements

`GET /api/v1/announcements` – paginated (20), pinned first, filtered by `Announcement::visibleTo` (audience and section). `data: [{ id, title, body, pinned, published_at }]`.

## Client

A minimal Expo app is in `mobile/` (setup notes at the top of `mobile/App.js`).
