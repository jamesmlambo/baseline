# Workforce expansion — gap analysis and development checklist

Source: client specification "Expansion of existing workforce management, attendance and task allocation system" (2 Dec 2026).
Requirement IDs for this work use the prefix **WFM-**. Existing IDs (EMP-, ATT-, HK-) still apply to what was already built.

Status key: ✅ satisfactory · 🔧 implemented, needs improvement · ◐ partial · ⬜ not implemented · 🔌 needs hardware verification · ⚙️ needs administrator configuration

## 1. Gap analysis (audit of the existing application)

| Area | Requirement | Before this work | Plan |
|---|---|---|---|
| Accounts | One login per person, no shared/default passwords | ✅ `users` + roles; admin sets a password | Add "invite": random password + "set your password" email (WFM-02) |
| Employees | Separate employee record linked to a login | ✅ `employees` (EMP-01), `user_id` optional, encrypted contact fields, photo via media library, staff-proposed changes approved by a manager | Extend, don't replace |
| Employees | First / middle / surname, date of birth, address, profile completion | ⬜ only `full_name`, `preferred_name` | Add fields (DOB and address encrypted), completion status (WFM-01) |
| Employees | Seven real staff, departments | ⬜ none (demo removed) | Idempotent `WorkforceSeeder`, no invented details (WFM-03) |
| Schedules | Recurring weekly timetable, effective dates | ✅ `roster_patterns` (weekday + shift + effective from/until), `Roster::dayFor` precedence change → leave → holiday → pattern | Reuse as the engine; no second engine |
| Schedules | Different hours per weekday | ◐ via one shift per time range | Schedule screen finds or creates the matching shift |
| Schedules | Draft → preview → publish, recurrence durations, copy | ⬜ | `work_schedules` table + screen; publishing writes roster patterns (WFM-04) |
| Schedules | One-day changes, cover, temporary timetables | ✅ `roster_changes`; ◐ temporary periods | Temporary schedules publish dated patterns that win over the permanent one and end by themselves |
| Breaks | Lunch start / duration per day | ⬜ | Break start and minutes on schedule days and roster patterns; never assumed (WFM-05) |
| Attendance | Raw punches, dedup, sources, manual entry, corrections with audit | ✅ ATT-01..04 | Keep |
| Attendance | Presence-only (one punch a day) policy | ⬜ one punch = Incomplete | Setting `attendance.single_punch_counts_as_present`; status Present with no invented hours (WFM-06) |
| Attendance | Early departures | ⬜ | `early_leave_minutes` on attendance days |
| Attendance | Central period summary (days worked, absent, leave, sick, holidays worked, late, hours…) | ◐ monthly CSV only | `AttendanceSummary` service used by every screen, report and export (WFM-07) |
| Attendance | Hikvision DS-K1T342MFWX-E1 | 🔌 stub + POC document (ATT-06) | Unchanged until the device is tested on site |
| Tasks | Central reusable task catalogue | ◐ hard-coded `TaskType` enum + checklist templates | `task_definitions` + categories, linked to tasks; enum kept for existing behaviour (WFM-08) |
| Tasks | Admin allocation, reassignment, history | ✅ assign/reassign (HK-03), activity log | Warn when outside scheduled hours (WFM-09) |
| Tasks | Statuses paused / blocked / awaiting materials / awaiting verification / verified / reopened | ◐ open, in progress, done, cancelled + inspections | Add paused, blocked, awaiting materials (WFM-10); verification stays with inspections |
| Recurring | Recurring responsibilities per employee, transfer, off-duty behaviour | ◐ `maintenance_schedules` repeat by day/week/month to a user | `duty_assignments` + `duty_transfers` with skip / leave unassigned / replacement / next working day (WFM-11) |
| Rooms | Room responsibility groups (Salewe, Thato) | ⬜ | Duty assignments per room; checkout cleans go to the responsible person on duty (WFM-12) |
| Rooms | Sunday/Monday laundry ↔ housekeeping swap | ⬜ | Duty transfers for a date range (WFM-13) |
| Maintenance | 19 inspection duties, results, defects, room applicability | ◐ faults and schedules exist | Seeded definitions with room-feature applicability and per-item results (WFM-14) |
| Activities | "What I Am Doing" start / pause / resume / finish, linked to tasks | ⬜ | `activity_types` + `work_activities`, one active per person enforced by the database (WFM-15) |
| Dashboards | Mobile staff dashboard | ◐ My tasks, My shifts, My attendance, My leave pages | "What I Am Doing" as the staff home page with today's shift and tasks (WFM-16) |
| Dashboards | Live workforce board | ⬜ | "Workforce today" page, polling every 60 s (WFM-17) |
| Reports | Attendance registers, days worked, activity time | ◐ monthly CSV | Summary screen + CSV from `AttendanceSummary`; activity history with CSV (WFM-18) |
| Notifications | Assignment, schedule published, long-open activity | ◐ `StaffAlert` for tasks | Reuse `StaffAlert` (WFM-19) |

## 2. Development checklist

- [x] Audit and gap analysis (this document)
- [x] WFM-01 Employee name parts, DOB, address, completion status; staff can edit them
- [x] WFM-02 Account invitation without default passwords
- [x] WFM-03 Seven employees, departments, shifts — idempotent, nothing invented
- [x] WFM-04 Work schedules: draft, recurrence, preview, publish, copy, temporary periods
- [x] WFM-05 Breaks on schedule days (Salewe and Thato lunch 15:00, duration unknown)
- [x] WFM-06 Presence-only attendance policy, early departures
- [x] WFM-07 `AttendanceSummary` service + monthly register screen and CSV
- [x] WFM-08 Task catalogue (definitions, categories) linked to tasks
- [x] WFM-09 Warn when allocating outside scheduled hours
- [x] WFM-10 More task statuses (paused, blocked, awaiting materials)
- [x] WFM-11 Recurring duty assignments, transfers, off-duty behaviour, daily generator
- [x] WFM-12 Room responsibility groups; turnover cleans to the responsible person
- [x] WFM-13 Sunday/Monday duty swap
- [x] WFM-14 Nineteen maintenance definitions, room features, per-item results
- [x] WFM-15 What I Am Doing
- [x] WFM-16 Staff home page
- [x] WFM-17 Workforce today board
- [x] WFM-18 Reports and CSV exports
- [x] WFM-19 Notifications
- [x] WFM-01 (2 Dec 2026 request) ID/passport number, email, physical address, phone and next of kin in My details; pending changes encrypted
- [x] WFM-20 Per-employee Work page: now, coming up, history; edit, reassign, cancel open tasks; notes on finished ones
- [x] WFM-21 Worker's My tasks: Today / Coming up / Done tabs, "My recurring duties", tasks made on opening, Update status
- [x] WFM-22 Published timetables can be edited from a chosen date (days, times, lunch, repeat, earlier start, name, notes)
- [x] WFM-23 One-tap Start / Finished / Already done (Room already clean) / Update status on each recurring duty; managers see each person's tasks today
- [x] Full test suite, docs, management instructions (`docs/WORKFORCE_MANAGEMENT_GUIDE.md`)

## 3. Blockers and outstanding information

- 🔌 Hikvision terminal: not tested on site (ATT-06); device identifiers not supplied.
- ⚙️ Rooms: **no "Room 7"** exists in the room list; **"Room 1"** is ambiguous (Twin Double Bed Room 1, Family Room #1 or Family Luxury Room #1). Both are left unassigned for management to map.
- ⚙️ Not supplied: surnames (except Salewe), birthdays, photos, emails, phone numbers, emergency contacts, start dates, device IDs, lunch durations, Lehlohonolo's Tuesday duty, Sunday/Monday room allocations, maintenance frequencies, Isaac's locations and other duties, Sandile's department and duties, schedule effective date and duration.
