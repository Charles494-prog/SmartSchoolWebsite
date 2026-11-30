# Reference forms: how they are grouped

The forms are split by **who does the work today** and **who the system does it for**. Each group becomes its own area in the app.

| Folder | Who it's for | What the system does | Where it shows in the app |
|---|---|---|---|
| `1-teacher-clerical/` | Class advisers and subject teachers | Fills the form automatically from data teachers already enter: attendance, scores, enrollment, clinic and library records. The teacher reviews it and submits it. They no longer type the forms by hand. | Class card > **Forms** tab, plus a "Forms due" list on the teacher's home |
| `2-school-reports/` | School head, registrar, HR | Combines the advisers' forms into school-level reports for the Division Office | **Forms center** (registrar and principal) |
| `3-student-requests/` | Students and parents (requests), registrar (issues) | The student or parent requests the document online. The registrar checks it, collects a fee if one is set, signs, and releases it. | Portal > **Document requests** / Registrar > Document requests |
| `_duplicates/` | Not used | Identical copies (same file contents) moved here. Safe to delete once you have checked them. | |

## 1. Teacher clerical work (automated)

| Form | Filled from | When it is made | Teacher's job |
|---|---|---|---|
| SF1 School Register | Enrollment, student profile, guardians, learner IDs | Start of year, updated on transfers | Check and submit |
| SF2 Daily Attendance | Per-subject and advisory attendance | Monthly (auto), anytime on demand | Check and submit |
| SF3 Books Issued and Returned | Library and bookstore issue records | End of year | Check |
| SF5 Report on Promotion (+ Kinder version) | Final grades, promotion run | End of year | Check, sign |
| SF8 Health and Nutrition | Clinic records (height, weight, BMI) | Start and end of year | Check |
| SF9 Report Card (Kinder, G1, G2, G3, G4-10, SHS; three-term DOCX versions) | Gradebook, attendance, core values | Each grading period | Add remarks, release to parents |
| E-Class Record / PACE form | Gradebook | Anytime | Export only, no typing |

## 2. School reports (compiled)

| Form | Compiled from | Who submits |
|---|---|---|
| SF4 Monthly Learner Movement and Attendance | All SF2s plus transfers and dropouts | School head |
| SF6 Summarized Report on Promotion | All SF5s | School head |
| SF7 Personnel Assignment List | HR records, teacher loads, timetable | School head / HR |
| School Forms (1-7).xls, Senior High School Forms.xlsx | Combined workbooks (used as the layout reference for SHS semesters) | Registrar |
| Alternative Learning System Forms | ALS learners (only if the school runs ALS) | ALS coordinator |

## 3. Documents students can request

| Document | Notes |
|---|---|
| SF10 Permanent Academic Record (ES Grade 1, ES Grade 4, JHS, SHS) | Requested for transfers and college applications. Released only by the registrar, school-to-school, as DepEd rules require. |
| Copy of SF9 (report card) | Same template as group 1. After the adviser releases it, students can download it or request a certified copy here. |
| Certificates (enrollment, good moral, completion) | No official DepEd template, so these use the custom document template designer. Upload your school's own layouts here. |

## Notes on the files

- Files with `www.teachpinas.com` in the name come from a teacher-resource site, not from DepEd directly. I'll use them for layout, but check the official DepEd copies (deped.gov.ph / LIS) before generating forms for real submission.
- The SHS SF9 zip files and their extracted folders hold the same templates. The extracted folder is used.
- Still missing: the official DepEd Order PDFs that go with the forms, and the CHED/college files listed in `docs/ROADMAP.md` section 5.
