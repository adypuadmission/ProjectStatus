# ADYPU Project Status Dashboard

A simple page that shows the status of every project to everyone.
Admin (associatedeanacademic@adypu.edu.in), and anyone the admin gives access to, can log in with a one-click email link and add or update projects.

## Files
| File | What it is |
|---|---|
| `index.html` | The dashboard (do not need to edit) |
| `firebase-config.js` | Your settings: paste Firebase keys here |
| `firestore.rules` | Security rules: who can edit |

---

## Step 1 — Put it online (GitHub Pages), 2 minutes
1. Open https://github.com/adypuadmission/ProjectStatus
2. Click **Add file → Upload files**, drag in all the files, click **Commit changes**.
3. Go to **Settings → Pages**. Under *Branch* choose **main** and **/(root)**, click **Save**.
4. After about 1 minute the site is live at:
   **https://adypuadmission.github.io/ProjectStatus/**

It works right away in *Demo mode* (data stays in your browser only). To share data with everyone, do Step 2 once.

## Step 2 — Connect the free database (Firebase), 10 minutes, one time
1. Go to https://console.firebase.google.com → **Add project** → name it `adypu-project-status` → Create (Analytics can be off).
2. On the project home click the **</> (Web)** icon → give any nickname → **Register app**.
   Copy the `firebaseConfig` values shown and paste them into **firebase-config.js** (replace the `PASTE_...` text).
3. Left menu **Build → Authentication → Get started → Sign-in method → Email/Password → Enable**,
   and also switch on **Email link (passwordless sign-in)** → Save.
4. Still in Authentication → **Settings → Authorized domains → Add domain** → `adypuadmission.github.io`
5. Left menu **Build → Firestore Database → Create database** → choose a location (e.g. `asia-south1` Mumbai) → *Start in production mode*.
6. Open the **Rules** tab, delete everything, paste the content of **firestore.rules**, click **Publish**.
7. Upload the updated **firebase-config.js** to GitHub again (Add file → Upload files → Commit).

Done. The yellow "Demo mode" bar disappears.

## How to use
- **Everyone:** open the link and see all projects, filter by status, search.
- **Admin:** click *Login to update*, enter `associatedeanacademic@adypu.edu.in`, click the link in your email.
  - **+ Add project** → name, school, responsible person, deadline, completion %, status, remarks.
  - **Manage access** → type a person's email → *Give access*. They get a login link by email and can then add/update projects.
  - Only admin can delete projects or remove access.
- **People with access:** login the same way, click **Update** on any project card.

Tip: if the login email doesn't arrive, check Junk/Spam (Outlook often puts it there the first time) and mark it "Not junk".

To change the admin email, edit `ADMIN_EMAIL` in `firebase-config.js` **and** the email inside `firestore.rules` (then publish rules again).
