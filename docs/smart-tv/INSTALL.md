# Lodge@Nyala TV app: install guide (TV-09)

For the MECOOL KM7 Plus and the Xiaomi TV Box S (3rd gen). Each step says whether it has been **tried on a real box** or is **untested**. Never call a device compatible until it has been tried on that device.

The app lives in its own repo, `C:\Projects\lodge-nyala-tv`. The server address is a build setting (`tvServerUrl` in `gradle.properties`; today the Cloud site).

## Boxes seen so far

| Box | Android | CPU | Tried |
|---|---|---|---|
| MECOOL KM7 Plus (reports "SkyworthDigital 4K Google TV Box", firmware UKG3.260128.001.C3.0.14_20261105) | 14 (API 34) | 32-bit only (armeabi-v7a), 2 GB RAM | Yes, 4 Dec 2026: install, pairing, welcome screen, remote, YouTube and Back |
| Xiaomi TV Box S (3rd gen) | not read yet | not read yet | No |
| Built-in Google TV / Android TV sets | — | — | No: "untested" |

## 1. Switch on debugging on the box (tried on the KM7 Plus)

1. Settings → System → About → press OK 7 times on **Android TV OS build**.
2. Settings → System → Developer options → **USB debugging** on.
3. Note the box's IP address (Settings → Network & Internet → the network).

The KM7 Plus listens for network debugging on port 5555 once USB debugging is on. From the laptop:

```powershell
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" connect 192.168.x.x:5555
```

The TV asks **"Allow USB debugging?"**: tick *Always allow from this computer* and choose **Allow**.

If port 5555 is closed, use **Wireless debugging → Pair device with pairing code** instead: run `adb pair <ip>:<pairing port>` and type the code shown on the TV. The pairing port changes every time that screen opens; `adb mdns services` lists the current one. Then `adb connect <ip>:<port shown on the Wireless debugging page>`.

## 2. Install the app (tried on the KM7 Plus)

```powershell
cd C:\Projects\lodge-nyala-tv
.\gradlew assembleDebug
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" install -r app\build\outputs\apk\debug\app-debug.apk
```

The app appears in the box's app list as **Lodge@Nyala** with the lodge banner.

## 3. Pair the TV with its room (tried on the KM7 Plus)

1. Open the app on the TV. It shows a 6-character code (valid 10 minutes).
2. In the admin: **Smart TV → Devices → Pair a TV**, type the code, choose the room, give it a name, choose *Installed as*.
3. Within about 5 seconds the TV shows the room's welcome screen. The pairing survives restarts.

To move or replace a TV: **Revoke token** (it shows a new code) or **Unpair and remove from room**. Bookings, requests and money history are never touched.

## 4. Choose the mode (Smart TV → Devices → edit → Mode)

| Mode | What it does | What the box needs |
|---|---|---|
| **Compatibility** (default) | A normal app. Back from YouTube returns to our screen (**tried on the KM7 Plus**). The Home button goes to the Google TV home. | Nothing. |
| **Launcher** | Our app is the Home app: the Home button and start-up show the guest screen. | ADB steps below. |
| **Managed** | Device Owner + lock task: only our app and the approved apps can run; Home and Recents stay on our screen. | A reset box with **no Google account**, then ADB. |

The TV reports what it allows (shown on its device page under *Can do*): `can be home`, `is home`, `device owner`, `lock task`, `overlay permission`, `play services`, plus which approved entertainment apps are installed. Choose the mode from those, not from the brand.

The device page and the list also show whether the selected mode is really in force: **Working** only once the TV reports it (Launcher: Android opens our app on Home; Managed: Device Owner with lock task), otherwise **Selected, not active on the TV**, or *Not reported by the TV yet*. *Running as* shows the mode the TV proved.

### Launcher mode (tried on the KM7 Plus, 4 Dec 2026: only partly works on this firmware)

Set the mode to **Launcher** in the admin first and wait for the TV's next check (up to the poll interval); this turns on the app's Home entry. Then:

```powershell
$adb = "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe"
& $adb shell cmd package set-home-activity za.co.nyalalodge.tv/.HomeActivity
```

Many Google TV builds keep their own home (`com.google.android.apps.tv.launcherx`) in front anyway. On those, the stock home has to be switched off for this user:

```powershell
& $adb shell pm disable-user --user 0 com.google.android.apps.tv.launcherx
```

**Recovery** (gives the normal Google TV home back):

```powershell
& $adb shell pm enable com.google.android.apps.tv.launcherx
```

Then set the mode back to **Compatibility** in the admin. Never root the box and never use an accessibility service to hold the screen.

**What happened on the KM7 Plus (Google TV, Android 14), 4 Dec 2026:**

| Check | Result |
|---|---|
| Mode set to Launcher in the admin | The TV switched its Home entry on within one poll. Back on our home screen no longer leaves the app, so Back out of YouTube ends on our screen. **Works.** |
| `set-home-activity` | Says *Success*, but the Google TV home stays the Home app. |
| Google TV home switched off (`pm disable-user …launcherx`) | A hidden Google system screen (`setupwraith/.RecoveryActivity`, a built-in app with higher priority than ours) becomes Home instead. Home from our screen passes through it back to us after ~3 s. Home **from YouTube** gets stuck on that hidden screen with YouTube still visible. **Not usable for guests.** |
| Recovery | `pm enable com.google.android.apps.tv.launcherx` brought the normal Google TV home back at once; nothing else changed. |

That was the first try; the box now uses the setup in *Why Android picks another Home app* below. At the time: keep the Google TV home switched **on**. Launcher mode still helps (Back stays in our app), but the Home button goes to the Google TV home. Holding the screen fully needs **Managed** mode: as Device Owner the app sets itself as the persistent Home and lock task blocks the Home button, which a normal app cannot do. Switching off the hidden Google recovery screen as well was not tried: it is part of Google's set-up and recovery, and switching it off could leave a box hard to recover.

### Why Android picks another Home app (read-only survey of the KM7 Plus, 4 Dec 2026)

| Fact | Value on the KM7 Plus |
|---|---|
| Firmware | Google TV, Android 14 (API 34), `C3.0.14_20261105`, made by SkyworthDigital |
| Users | Owner (0) and a TV profile user (10) that Google sign-in created; one Google account |
| Device Owner possible? | No: `dpm set-device-owner` refuses because the box has more than one user. Nothing was changed. |
| Home role holder | `za.co.nyalalodge.tv` (ours), with an "always" preference for our Home entry |
| What Android actually opens on Home | The Google TV home (`launcherx/.home.HomeActivity`) |
| Vendor auto-start tool | None found (only Amlogic/droidlogic settings packages) |
| Network ADB after a restart | Comes back on port 5555 by itself |

Each Home app declares a priority. Built-in apps may declare a higher one; an installed app like ours is always capped at 0. When a built-in Home app has a higher priority, Android opens it without looking at the role or the "always" preference. On this box:

| Home entry | Priority |
|---|---|
| Google TV home `com.google.android.apps.tv.launcherx/.home.HomeActivity` | 2 |
| Google recovery screen `com.google.android.tungsten.setupwraith/.RecoveryActivity` | 1 |
| Lodge@Nyala `za.co.nyalalodge.tv/.HomeActivity` | 0 |
| Android fallback `com.android.tv.settings/.system.FallbackHome` | −1000 |

So `set-home-activity` and the Home role both "succeed" but change nothing. Switching off the whole Google TV home only hands Home to the recovery screen (priority 1, the stuck screen in the table above).

**What worked on the KM7 Plus (owner approved, 4 Dec 2026):**

| Step | Result |
|---|---|
| Switch off only the two Home entries (`pm disable --user 0 …/.home.HomeActivity`) | Refused: "Shell cannot change component state". A release build does not let ADB switch off parts of Google's apps. Nothing changed. |
| Switch off both Google apps for user 0 (commands below) | Home resolves to `za.co.nyalalodge.tv/.HomeActivity`. |
| Wi-Fi straight after | The box asked to join the Wi-Fi again; the owner joined from our screen. After that it reconnected by itself after every start. |
| Home button | Stays on our screen. **Works.** |
| Restart | Opens Lodge@Nyala. **Works.** |
| Full power cycle (plug pulled) | Opens Lodge@Nyala and rejoins the Wi-Fi by itself. **Works.** |
| App update (`adb install -r`) | Our screen comes straight back. **Works.** |

```powershell
& $adb shell pm disable-user --user 0 com.google.android.apps.tv.launcherx
& $adb shell pm disable-user --user 0 com.google.android.tungsten.setupwraith
```

Nothing is uninstalled; accounts and firmware are untouched. The Google TV home (app rows, recommendations) is gone, so guests only see the apps the lodge offers. Set the TV's mode to **Launcher** in the admin; its device page should then say **Launcher: Working**.

**Rollback** (everything back as it was, the Google TV home returns at once):

```powershell
& $adb shell pm enable --user 0 com.google.android.apps.tv.launcherx
& $adb shell pm enable --user 0 com.google.android.tungsten.setupwraith
```

Android's own fallback Home stays, and network ADB stays on. If our app ever breaks, the box may show a blank screen until the rollback is run (or a corrected app is installed) from a laptop on the same network.

**Installing more apps on a box set up like this:** the Google TV home and its app list are gone, but the Play Store still works. On the TV: open maintenance (hold OK on the lodge name, type the PIN) → **Open the Play Store**, install the app, press Home to come back. Then add its package name under Smart TV → TV settings → Entertainment. From a laptop instead:

```powershell
& $adb shell am start -a android.intent.action.VIEW -d "market://details?id=com.spotify.tv.android"
```

Replace the package name with the app's (it is the `id=` in the app's Play Store web address).

### Opening by itself after a restart (tried on the KM7 Plus, 4 Dec 2026)

The app asks Android to open the guest screen when the box has started and right after an update. Android 10 and later only lets it come to the front by itself when it may **display over other apps**, is the **Device Owner** (Managed mode) or is the **Home app**.

| Check on the KM7 Plus (Google TV, Android 14) | Result |
|---|---|
| No special permission (Compatibility mode) | Android blocks it ("Background activity launch blocked"); the box stays on the Google TV home. |
| *Display over other apps* granted by ADB (`appops set za.co.nyalalodge.tv SYSTEM_ALERT_WINDOW allow`, also with `--uid`) | After an update the app reopens itself (**works**). |
| Then restart the box | Google TV resets that permission to its default during start-up, so the app is blocked again. **Does not survive a restart on this firmware.** |

So the overlay route does not work on this box. What does: making our app the Home app by switching off the two Google apps (*Why Android picks another Home app* above): restarts and a full power cycle then open Lodge@Nyala.

### Managed mode (untested)

Only on a box that has been **reset with no accounts** (Android refuses a Device Owner when an account exists).

1. Factory reset the box (Settings → System → About → Reset). During set-up choose the **basic TV** option, or skip signing in to Google.
2. Switch on debugging (step 1) and install the app (step 2).
3. Make the app Device Owner:

   ```powershell
   & $adb shell dpm set-device-owner za.co.nyalalodge.tv/.device.LodgeDeviceAdmin
   ```

4. Pair the TV (step 3) and set its mode to **Managed** in the admin.

YouTube can still be used without a Google account. Guests who sign in to YouTube must be signed out at checkout (TV-19, privacy reset).

**Recovery:** hold OK on the lodge name at the top of the TV screen, type the maintenance PIN, then **Release Managed mode**. After that, set the mode to Compatibility in the admin. A factory reset also removes it.

## 5. Maintenance mode (PIN pad and wrong-PIN refusal tried on the KM7 Plus, 4 Dec 2026)

- An Administrator or the Owner sets the PIN in **Smart TV → TV settings → Maintenance PIN** (4–8 digits). Until then maintenance stays locked.
- On the TV: move up to the lodge name at the top left and **hold OK** for about a second. Type the PIN on the number pad.
- Five wrong PINs lock that TV's maintenance mode for 15 minutes. Every opening and every wrong PIN is in the activity log.
- The maintenance screen shows the mode and what the box allows, and opens the normal **Android settings** (in Managed mode it leaves lock task while staff are in the settings).

## 6. Entertainment (YouTube tried on the KM7 Plus)

- **Smart TV → TV settings → Entertainment** lists the apps the tile offers. YouTube for Android TV (`com.google.android.youtube.tv`) and Spotify (`com.spotify.tv.android`, added 4 Dec 2026) until an admin changes it. Netflix and DStv are not offered (no commercial licence). With two or more installed, the tile opens a chooser showing each app's own TV banner.
- **Rooms without Entertainment** hides the tile in those rooms.
- A TV shows only the approved apps it has installed and hides the tile when it has none. The tile always opens the chooser, even with one app, so guests see every app the lodge offers (owner request 4 Dec 2026).
- The app never signs in for the guest and never touches app accounts, DRM or subscriptions.
- KM7 Plus, Compatibility mode (tried 4 Dec 2026, after the Cloud deploy): the Entertainment tile opens YouTube straight away. Signed out, YouTube opens on its *Get started* screen (sign in / *Watch as guest*); Back took three presses there before our screen came back, and one more Back left our app for the Google TV home, which shows every installed app (Netflix, Prime Video …). Launcher or Managed mode is needed to keep guests on our screen. Home goes to the Google TV home (expected in this mode).
- The test box is signed in to a Google account. Boxes for guest rooms should have none (Managed mode needs that anyway), so guests never see or use the lodge's account.

## 6a. Wi-Fi and Lodge Info (Wi-Fi working on the KM7 Plus, 4 Dec 2026)

- **Smart TV → TV settings → Guest Wi-Fi:** add each guest network name exactly as phones show it, and type the password once. Leave the password box empty later to keep it. The Wi-Fi tile appears on the TVs at their next check (within a minute).
- The Wi-Fi screen shows a QR code per network; guests point their phone camera at it to join.
- Lodge Info shows what is set under Settings (portal welcome, facility hours, emergency contacts, contact details, check-in/out times) and the published, non-DEMO amenities.

## 6b. News & Events

- The tile shows the website's published News & Events posts (not DEMO). Post them as usual under Website → News & events; TVs pick them up within 5 minutes of opening the screen.
- If the tile is missing, add **News & Events** under Smart TV → TV settings → Home screen tiles (lists saved before 4 Dec 2026 do not include it).

## 7. HDMI-CEC (untested)

So the box wakes the TV and the TV switches to the box's input:

- **On the box** (Google TV): Settings → System → Power & Energy (or Display & Sound) → **HDMI-CEC** on, *Auto TV power on* on, *Input switching* on. The exact menu names differ between firmware versions.
- **On the TV**, switch on CEC under its brand name: Samsung *Anynet+*, LG *SimpLink*, Sony *Bravia Sync*, other brands often *HDMI-CEC* or *CEC control* under Settings → Inputs or System.
- Write the HDMI input number on the device page (*TV input*), so staff know which input to pick if CEC fails.

## 7a. Offline screen (TV-20)

If the TV cannot reach the lodge when it starts (no internet, or the server down), it shows **"Guest services are offline just now"** with the lodge's name, a button for each approved entertainment app the box has, and **Network settings**. It keeps retrying and goes back to the guest screen by itself. Only the lodge name, the approved app list and the mode are kept on the TV for this; never anything about the guest. If the TV was already showing the guest screen, it stays on it with a small "reconnecting" note.

## 7b. Privacy at checkout: third-party apps

The app never signs in to YouTube, Spotify or any other app, and Android does not let a normal app sign another app out or clear its data. Only a **Device Owner** (Managed mode) can clear another app's data (`clearApplicationUserData`), and that is not built yet. Until then staff check each TV at checkout and sign out of any app the guest used (the manual privacy check, TV-17). Don't assume an app signs itself out.

## Any Android TV box: what to check first (MECOOL, Xiaomi Mi Box / TV Stick, Android TV, Google TV)

Run these over ADB (step 1) before choosing a mode, and write the answers on the device page's notes:

```powershell
& $adb shell getprop ro.build.version.release        # Android version
& $adb shell getprop ro.build.fingerprint            # firmware
& $adb shell pm list users                           # more than one user blocks Device Owner
& $adb shell dumpsys account | Select-String "Account {"   # any account blocks Device Owner
& $adb shell dpm list-owners                         # existing Device/Profile Owner
& $adb shell cmd package query-activities --brief -a android.intent.action.MAIN -c android.intent.category.HOME
& $adb shell cmd role get-role-holders android.app.role.HOME
& $adb shell cmd package resolve-activity --brief -a android.intent.action.MAIN -c android.intent.category.HOME
```

- If `resolve-activity` names our app, Launcher mode works: Home returns to our screen and the box opens it after a restart. The admin shows **Launcher: Working**.
- If it names a built-in launcher with a higher priority (`dumpsys package` shows `priority=`), see *Why Android picks another Home app* above. Xiaomi and plain Android TV launchers are often priority 0 and lose to the role holder; Google TV launchers usually declare a higher one.
- **Managed** mode needs one user and no accounts. On a box already signed in, that means a factory reset; only do it when the owner has agreed.
- Never root the box, never use an accessibility service to hold the screen, and never uninstall system packages.

## 8. Recovery checklist

| Problem | Fix |
|---|---|
| TV shows "Guest services are offline just now" | Check the box's network (Network settings button on that screen); the Cloud site may take up to ~30 s to wake from hibernation. The TV reconnects by itself. |
| Home goes to an unexpected screen after the Google apps were switched off | The rollback commands in *Why Android picks another Home app*. |
| TV shows a pairing code again | Its token was revoked or it was unpaired: pair it again. |
| "This TV is switched off" | It was disabled in the admin: Smart TV → Devices → Enable. |
| Our screen stuck as Home | Launcher recovery above (`pm enable …launcherx`), or Maintenance → Android settings. |
| Managed mode needs to go | Maintenance → Release Managed mode, or factory reset. |
| Wrong PIN lock | Wait 15 minutes; the lock is per TV. |
| App closed itself right after an update (Launcher mode) | Open it again from the app list; it stays open from then on. |
