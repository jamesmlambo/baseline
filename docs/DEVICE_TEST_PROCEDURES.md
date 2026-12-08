# Device test procedures: staff phone and guest TV

Written 8 December 2026 for the fourth verification (section 6: "actual staff phone and TV testing").
These are tests a person carries out on a real phone and a real TV box. Automated tests cannot stand in
for them: they cannot close an app half-way through a sign-out, put a TV box to sleep, or lose signal.

Nothing here has been carried out yet. Each test has a place to write the result. A test counts as passed
only when the person doing it saw the result with their own eyes.

## Ground rules

- **Staging only.** Both apps are built against the test site
  `https://baseline-staging-mcnl1t.laravel.cloud`, never the live site. The test site holds made-up
  staff, guests and bookings only.
- **No real guest, no real guest device, no real staff account.** Use the staging sign-ins in the
  private credentials file (`storage/app/private/staging-credentials.txt` on the development laptop).
  Do not copy them into this document, a chat or a ticket.
- **The lodge's installed TV box is not used** until the owner says so. Use a spare box or an emulator
  first; the same goes for a staff member's personal phone.
- **Push alerts are not part of this round.** Staging has no Firebase project, so no alert will arrive.
  Tests that need one are marked "later".
- Write down for every run: date, who tested, device make and model, Android version, the app's commit
  (shown by `git rev-parse --short HEAD` in the app's folder when it was built), and the website commit
  staging was running (Laravel Cloud › staging › Deployments).

## Building the test apps

Both commands are run in Git Bash on the development laptop, with
`export JAVA_HOME="/c/Program Files/Android/Android Studio/jbr"`.

| App | Folder | Command | Result |
|---|---|---|---|
| Staff | `C:\Projects\lodge-nyala-staff` | `./gradlew :app:assembleDebug -PstaffServerUrl=https://baseline-staging-mcnl1t.laravel.cloud` | `app/build/outputs/apk/debug/app-debug.apk` |
| TV | `C:\Projects\lodge-nyala-tv` | `./gradlew :app:assembleDebug -PtvServerUrl=https://baseline-staging-mcnl1t.laravel.cloud` | `app/build/outputs/apk/debug/app-debug.apk` |

Install with `adb install -r <path to apk>` (phone: USB debugging on; TV box: network debugging on and
`adb connect <box address>` first). A debug build is for testing only and is never given to staff.

Two builds of each app are tested, because phones and TVs are not all updated on the same day:

1. **The app as installed today** against the **new website** (staging). This shows the release does not
   break devices that have not been updated.
2. **The new app** against the **new website** (staging).

The new app against the *current live* website is checked by reading only (sign in, look at each screen,
change nothing) and only with the owner's go-ahead, because it touches the live site.

---

## Part A: staff phone

Sign-in used: the housekeeping worker on staging. A second staging worker is needed for tests A6–A8.

### A1. Sign in and look around

1. Open the app. Sign in.
2. Open My Day, Tasks and Messages.

Expected: each screen loads; the name shown is the staging worker's; no real person's name appears anywhere.

### A2. Do a task

1. On staging, in the admin panel, give the worker a made-up task ("TEST clean room").
2. On the phone pull down to refresh, open the task, press Start, tick the checklist, press Done.
3. Look at the task in the admin panel.

Expected: the task shows as started and then done in the admin panel, once each, with the worker's name.

### A3. Poor signal while saving (no double entry)

1. Give the worker another made-up task. Open it.
2. Turn on flight mode. Press Start.
3. Turn flight mode off. Press Start again.

Expected: with no signal the app says it could not reach the lodge and does **not** show the task as
started. After the second press it is started once. The admin panel shows one start, not two.

### A4. Photo privacy (R4-02, R4-03, N-1)

1. Take a photo with the phone's camera **with location switched on** in the camera app.
2. Send it as a message attachment to the second staging worker, and attach one to a task if the task asks for a photo.
3. On the laptop, download the stored picture from the admin panel and look at its details
   (right-click › Properties › Details on Windows).

Expected: the picture arrives and looks right. Its details show **no** GPS position, camera make,
model or date taken.

4. Try to send a very large photo (the camera's highest setting, or a panorama).

Expected: it is either sent at a reduced size or refused with a plain sentence. The app does not hang
or close, and no half-sent message is left in the chat.

### A5. Sign out

1. Press Sign out.
2. Close the app fully (swipe it away). Open it again.

Expected: the sign-in screen, with no name and no data from the earlier person.

### A6. Shared phone: the next person never sees the last person's data (R3-06, R4-05)

1. Worker 1 signs in, opens Messages and one chat, then signs out.
2. Worker 2 signs in straight away.

Expected: worker 2 sees only their own day, tasks and chats. Nothing of worker 1's flashes up, not even
for a moment.

### A7. Closing the app in the middle of signing out (R4-05)

1. Worker 1 signs in.
2. Press Sign out and, as fast as possible, swipe the app away. Repeat this three times, signing in again each time.
3. Open the app.

Expected: every time, the app opens on the sign-in screen. Worker 1 is never shown as still signed in.

### A8. Sign out with no signal (R4-05)

1. Worker 1 signs in. Turn on flight mode. Press Sign out.
2. Still in flight mode, close and reopen the app.
3. Turn flight mode off. Worker 2 signs in.
4. In the admin panel open worker 1's devices.

Expected: step 2 shows the sign-in screen. After step 3, worker 1's sign-in on this phone is ended
on the server too (it may take a few seconds after worker 2 signs in).

### A9. A manager signs the phone out from the office

1. Worker 1 signs in on the phone.
2. In the admin panel, end that device's sign-in.
3. On the phone, pull down to refresh.

Expected: the phone goes to the sign-in screen and says it was signed out.

This is also the remedy when a phone's storage is faulty and the app says
"This phone is NOT signed out yet": the manager ends the sign-in from the office.

### A10. Phone restarted

1. Worker 1 signs in. Restart the phone. Open the app.

Expected: still signed in as worker 1 (this is intended), with fresh data.

### Later (not in this round)

- A push alert arrives for the right person only, and shows no message text on the lock screen.
- An alert for worker 1 does not arrive after worker 2 has signed in on the same phone.

### What the staff phone tests cannot show

A phone whose storage refuses every write cannot be made on purpose without special tools. That case is
covered by unit tests only (`StaffControllerTest`, tests named `VERIFY-4 R4-05`). The app's promise in
that case is limited and stated on screen: it says the phone is **not** signed out and to ask a manager.

---

## Part B: guest TV

The TV is paired on staging to a made-up room. Two made-up stays are needed in that room, one after the
other (guest 1 checks out, guest 2 checks in), set up in the staging admin panel.

### B1. Pairing

1. Open the app on the box. A pairing code is shown.
2. In the staging admin panel, pair that code to the made-up room.

Expected: within a few seconds the TV shows the home screen for that room.

### B2. Home screen for a guest

1. Check guest 1 in to the room on staging.

Expected: within about a minute the TV greets guest 1 by the made-up name. Lodge information is shown.

### B3. A guest request and a message

1. On the TV, make a request (for example extra towels) and send a short message.
2. Look in the staging admin panel.

Expected: one request and one message arrive, once each, against guest 1's stay. Pressing the button twice
quickly does not create two.

### B4. Turnover: the next guest never sees the last guest (N-03, R4-06)

1. With guest 1 on screen, open the requests screen and start typing a message but do not send it.
2. On staging, check guest 1 out and check guest 2 in.
3. Watch the TV without touching it.

Expected: within about a minute guest 1's name is gone. The home screen then greets guest 2. Guest 1's
unsent message, requests, food order and bill are **not** shown to guest 2 anywhere.

### B5. Leaving the app and coming back (R4-06)

1. With a guest on screen, press Home on the remote, open another app, wait ten seconds, and return.

Expected: on returning, the guest's name is **not** shown at first: a plain starting screen appears, and
the guest's home screen returns only after the lodge has answered (normally one or two seconds).
Repeat while the guest has been checked out in between: the old name must never appear.

### B6. Sleep and wake (R3-06, R4-06)

1. With guest 1 on screen, put the box to sleep with the remote.
2. On staging, check guest 1 out.
3. After five minutes wake the box.

Expected: guest 1's name does not appear on waking, not even for a moment. Film the screen with a phone
while waking it and look at the film frame by frame: this is the only way to be sure.

4. Repeat with a sleep of one hour, and once overnight.

### B7. Network lost

1. With a guest on screen, unplug the network cable or switch off the Wi-Fi router.

Expected: within about three minutes the guest's name and everything about the stay comes off the screen.
An offline screen with general lodge information stays. No guest detail is shown while offline.

2. Restore the network.

Expected: the home screen returns by itself.

### B8. A network that hangs instead of failing

1. With a guest on screen, block the box's traffic at the router without disconnecting it (or pull the
   router's own internet cable, leaving Wi-Fi up).

Expected: the same as B7. The screen must not keep the guest's name up for longer than about three minutes.

### B9. The TV is taken off its room

1. In the staging admin panel, unpair the TV.

Expected: within about a minute the TV shows no guest and goes back to a pairing code.

### B10. Power cut

1. Pull the box's power while a guest is on screen. Check the guest out on staging. Restore power.

Expected: the app starts on its starting screen and never shows the old guest.

### What the TV tests cannot show

How every make of TV box behaves in sleep differs. A pass on one box is a pass for that model and
firmware only; write the model and firmware next to the result. Changing how often the TV asks the lodge,
or anything in the box's firmware, is outside these tests and needs the owner's approval.

---

## Recording results

| Test | Date | Device and Android version | App commit | Website commit | Result (pass / fail) | Notes |
|---|---|---|---|---|---|---|
| A1 | | | | | | |
| A2 | | | | | | |
| A3 | | | | | | |
| A4 | | | | | | |
| A5 | | | | | | |
| A6 | | | | | | |
| A7 | | | | | | |
| A8 | | | | | | |
| A9 | | | | | | |
| A10 | | | | | | |
| B1 | | | | | | |
| B2 | | | | | | |
| B3 | | | | | | |
| B4 | | | | | | |
| B5 | | | | | | |
| B6 | | | | | | |
| B7 | | | | | | |
| B8 | | | | | | |
| B9 | | | | | | |
| B10 | | | | | | |

A failed test is reported with the film or screenshots, the time it happened, and the staging
deployment that was running. Any failure in A4, A6, A7, B4, B5 or B6 stops the release of that app.
