# Workforce — instructions for management

For owners, managers and the administrator. Everything below is in the admin panel (`/admin`) under **People** unless stated. Staff use the staff panel (`/staff`) on their phones.

## 1. Activate staff accounts

1. People › Employees › open the person › check their email address is filled in.
2. Click **Invite to sign in** and choose their role (for example Housekeeping worker, Maintenance worker).
3. They get an email with a link to choose their own password. Nobody is given a default password.
4. Until they are invited, an employee still appears on rosters and attendance, but cannot sign in.

## 2. Complete profiles

- Staff fill in their own name, birthday, ID or passport number, physical address, email, phone, next of kin and photo under **My details**. Changes wait for approval: People › Employees › **Review** (on the person's row).
- The **Profile** column shows who is missing what. Department, job title and status can only be changed by management.
- Photos are private: only the person and management can see them.

## 3. Publish timetables

1. People › **Timetables**. The seven supplied timetables are there as **drafts**.
2. Open one, set **Effective from** (a future date), choose how long it repeats (until changed, one month, two months, or a number of weeks), and check the breaks.
3. Click **Preview** to see the next weeks day by day, then **Publish**.
4. To use the same timetable for someone else, use **Copy**.

## 4. Change a schedule

- **Edit it:** People › **Timetables** › **Edit** works on published timetables too. Change the working days, start and finish times, lunch, the name, notes, how long it repeats (until changed, a number of weeks or months, or until a date) or move the start date earlier. Choose **Changes apply from**: days before that date keep what they had; from that date the roster, My shifts and duties follow the change at once and the employee is told. A past date is allowed; attendance for those days is worked out again (days you corrected are kept). The person and the type (permanent or temporary) cannot be changed: make a new timetable for that. A timetable cannot start later than it already does, and one that a later permanent timetable has replaced cannot be edited (edit the later one).
- **For good, as a new timetable:** make a new permanent schedule (or **Copy** one) starting on the date of the change and publish it. Days before that date are never changed.
- **For a period** (e.g. two weeks of different hours): make a **temporary** schedule with a first and last day. When it ends, the permanent schedule carries on by itself.
- **For one day:** People › **Roster changes & cover** › add the date (a different shift, day off, or cover).

## 5. Recurring duties

- People › **Duties** lists who does what, where and how often (e.g. Lehlohonolo: massage room every working day at 07:30; Valencia: laundry Thursday, Friday and Saturday).
- Add or edit a duty: choose the task, the person, the room or place, how often, and **what happens when they are off** (leave it for management, skip, give it to a named replacement, or move it to their next working day).
- **This day only**: under How often, choose *This day only* and pick the **Day**. The duty is for that day alone. Its task is made as soon as you save and goes to the chosen person even if they are not scheduled that day (the form warns you, and the task says so).
- Tasks are made each morning at 05:00 (and straight away for today when you add or change a duty). Changing a duty never changes tasks already made.
- Workers see their duties under **My tasks**: a *My recurring duties* panel lists each one with how often and the next days, and the tabs show **Today**, **Coming up** and **Done**. Opening My tasks or What I Am Doing makes that day's duty tasks if the 05:00 run has not. On each task they press **Update status** (Working on it, Paused, Blocked, Waiting for materials) or **Done**; blocked and waiting need a note and alert management.
- In the *My recurring duties* panel each duty shows **today's task** with one-tap buttons: **Start**, **Finished**, **Already done** (**Room already clean** for rooms) and **Update status**. People › **Workforce today** shows each person's tasks for today and their status, including "Found already done" (a room found clean still goes to inspection).
- For a room someone looks after, the panel shows **Start cleaning** and **Room already clean** even before any cleaning task exists that day; tapping one makes today's task for the room.
- Thabo's maintenance inspection and Isaac's pressure washing are **switched off** until you set how often and where. Edit them and tick **Active**.

## 6. Transfer rooms or swap duties

- **Hand over** on a duty gives it to someone else for one day, a period, or from a date onwards (leave the last day empty). A reason is required. The new person is notified.
- **Swap two duties** (top of the Duties screen), choosing the two Sunday/Monday duties, swaps Lehlohonolo's housekeeping and Valencia's laundry for the dates you choose. Working hours do not change.
- Room responsibilities (Salewe's and Thato's rooms) decide who gets a room's cleans when check-outs or stay-overs need them. If the person is off, the clean is left unassigned for you to give.
- Room 7 is not in the room list and "Room 1" matches three rooms: add these responsibilities by hand once decided.

## 7. Give a one-off task

Operations › Tasks › **New task**. Under the person's name you will see whether they work that day. A warning does not stop you: you can still give the task.

## 8. Review attendance

- People › **Attendance register**: choose **Day**, **Week** or **Month** (with Previous, Next, Today or a date) and see each person's days worked, absences, late arrivals, early departures and hours. **Download CSV** downloads the period shown. The day view also shows each person's first and last clocking.
- Attendance comes only from the clock (or corrections you make). "What I Am Doing" never counts as attendance.

## 9. Monthly reports

- Attendance: the register CSV for the month.
- Work done: People › **Activity history**, filter by dates, person or activity, then **Download CSV**. Totals per person and type are shown.

## 10. Monitor activities

- People › **Workforce today** (refreshes every minute): who is scheduled, who has clocked in, what each person says they are doing, open tasks, rooms waiting for cleaning and open maintenance.
- "No activity recorded" means nothing was recorded, not that the person is idle.
- Activities left running more than 10 hours are flagged and you are notified. Close them from Activity history (**Close**): the finish time is set to now, and you give the reason. The 10 hours is the setting `activities.open_alert_hours`.
- When a task is marked **Blocked** or **Waiting for materials**, owners and managers are notified and the reason is added to the task notes.

## 11. One person's work

People › Employees › **Work** on the person's row (or click their name on Workforce today):

- **Today**: their shift, lunch and the rooms they look after.
- **Doing now**: what they recorded on What I Am Doing (not attendance).
- **Recurring duties, next 14 days**: change or hand these over under Duties.
- **Tasks**: choose *Now and overdue*, *Coming up* or *Done and cancelled* under Show. Open tasks: **Edit** (name, priority, due time, checklist, notes), **Reassign**, **Cancel**. Finished tasks are history: use **Add note** to comment; what the person recorded is never changed.
- **Recorded activities**: the latest 20; the full list is under Activity history.

## 12. Delete duties

People › **Duties**: tick the duties on the left, then **Bulk actions › Delete ticked duties** (or **Delete** on one row). No more tasks are made for them and their hand-overs are removed. Tasks already made stay under Tasks, so cancel any you no longer need. Deleting cannot be undone, but it is recorded in the audit log. To stop a duty for a while, untick **Active** instead.

## 13. Messages and the staff home page

- **Messages** (in the staff menu, and People › Staff messages for management): choose a person under *New message to*, write, and **Send**. **Attach PDF or picture** adds up to 5 files (PDF, JPG, PNG, WebP or GIF, 10 MB each); other kinds of file cannot be sent. Only the two of you can read a conversation; managers cannot read other people's messages. Unread messages show as a red number on Messages and on the home page, and the person gets an email saying they have a message (without the text).
- Only people with a login appear. Invite staff from People › Employees so they can be messaged.
- The staff **home page** shows *My day*: today's shift, clock-in, what they are doing, tasks today, unread messages and links to their screens. Sign out is in the menu under their name (top right).
