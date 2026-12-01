# Filipino (Taglish) glossary

E-Skwela's Filipino is **natural Taglish**: the way teachers and school staff actually talk at work.
Conversational, first person ("ko", "mo", "natin"), short sentences. Not deep Tagalog.

Machine-readable copy: `docs/i18n-glossary.json` (used by `tests/Feature/I18nTest.php`, which fails the build
if a forbidden translation appears in `lang/fil` or if a key in `lang/en` is missing from `lang/fil`).

## 1. Technical terms stay in English

database, backup, server, QR code, account, password, email, login, import, export, preset, file, upload,
download, link, app, dashboard, settings, schedule, section, grade level, enrollment, receipt, report card,
role, permission, activity log, reference ID, school year, LRN, PDF, CSV, SMS, Wi-Fi, LAN, admin, gradebook.

Common school words also stay English, especially in the menu: students, grades, subjects, applications,
documents, QR ID, promotion, honors, scholarships, transferees, attendance, calendar, announcements, fees,
payments. Menu labels are short nouns, so they are usually plain English ("Students", not "Mga mag-aaral").
Use Taglish for short helper sentences only where it reads naturally.

| English | Use | Never use |
|---|---|---|
| database | database | talaan ng datos, kalipunan ng datos |
| backup | backup | panustos, reserbang kopya |
| server | server | tagapaglingkod, serbidor |
| password | password | kontrasenyas, hudyat, lihim na salita |
| email | email | sulatroniko, liham-elektroniko |
| import / export | import / export (i-import, i-export) | pag-angkat, iluwas |
| upload / download | upload / download (mag-upload, i-download) | ikarga, idiskarga |
| link | link | kawing |
| app | app | palatuntunan |
| activity log | activity log | talaan ng gawain |
| enrollment | enrollment | pagpapatala |
| receipt | receipt | resibo ng bayad (just "receipt") |
| report card | report card | kard ng marka |
| permission | permission | pahintulot |
| settings | settings | mga setting |
| students | students | mag-aaral |
| applications | applications | aplikasyon |
| scholarships | scholarships | iskolarsip |
| schedule | schedule | talaorasan |
| honors | honors | talaan ng karangalan |
| subjects | subjects | asignatura |
| finance | finance | pananalapi |
| leadership | leadership | pamunuan |
| attendance | attendance | pagdalo |
| calendar | calendar | kalendaryo |
| the English term (e.g. Students) | the English term (e.g. Students) | pamamahala |
| promotion | promotion | akyat sa susunod na grade |
| grade approvals | grade approvals | pag-apruba ng marka |
| transferees | transferees | mga lumipat |

## 2. Verb affixes on English words: always hyphenated

| Affix | Meaning | Examples |
|---|---|---|
| i- | do it (command / object focus) | i-save, i-upload, i-check, i-reset, i-set up, i-drop, i-reload, i-undo |
| mag- | to do (actor focus) | mag-upload, mag-login, mag-backup |
| na- | done / was done | na-save, na-upload, na-delete |
| ma- | can be / get done | ma-customize, ma-save |
| progressive (reduplicate first syllable) | is doing | sine-save, ina-upload, ina-update |

Write `i-save`, never `isave` or `i save`.

## 3. Voice

- Friendly and direct: "Kamusta! Mabilis lang 'to, pramis."
- Contractions are fine: 'to, 'yan, 'di.
- Say what happened and what to do next: "Hindi naipadala ang message. Subukan ulit."
- Buttons are verbs: I-save, Ituloy, Kanselahin, Subukan ulit, I-undo, Isara.
- Never blame the user. Never show codes without a human sentence first.

## 4. Common phrases

| English | Taglish |
|---|---|
| Save | I-save |
| Saving… | Sine-save… |
| Saved. | Na-save na. |
| Cancel | Kanselahin |
| Continue | Ituloy |
| Try again | Subukan ulit |
| Undo | I-undo |
| Close | Isara |
| Are you sure? | Sigurado ka ba? |
| This field is required. | Kailangan itong sagutan. |
| Upload your preset file | I-upload ang preset file mo |
