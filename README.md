# land-pulse-marketing
A real estate portal website for Sargodha offering property listings, search filters, and ROI calculators.

## Hostinger deployment

Upload the repository's website files to the domain's `public_html` directory, keeping the `api/`, `admin/`, `content/`, `images/`, `uploads/`, and `PremiumProjects/` folders in their original locations. The PHP endpoints require cURL; media uploads also require Fileinfo and writable hosting disk space.

The AI key must stay on the server:

1. In Hostinger File Manager, copy `api/config.example.php` to `api/config.php`.
2. Replace `PASTE_GEMINI_API_KEY_HERE` in `api/config.php` with the Gemini API key. Do not commit this file or put the key in browser code.
3. Keep `api/.htaccess` in place; it blocks direct access to the config file.

The chat, speech, and CMS copy generator use the PHP endpoints in `api/`. Gemini uses `gemini-2.5-flash` by default for chat and content, with Gemini TTS for voice. Optional Groq and OpenAI fallback keys and model names can also be set in `api/config.php`.

## Firebase Admin

The custom admin page is available at `/admin/`. It uses Firebase Email/Password Authentication and Firestore for content. New media uploads are saved on Hostinger through an authenticated PHP endpoint.

Before using it:

1. In Firebase Authentication, enable Email/Password and create the admin user's account. Add the Hostinger website domain to Firebase Authentication's authorized domains.
2. Create a Firestore database. From the project root, deploy the Firestore rules with `firebase deploy --project landpulsemarketing-a7bce --only firestore:rules`.
3. Copy the admin user's Authentication UID. In Firestore, create `admins/{UID}` and set `role` to the exact string `admin`. Only this manually provisioned UID can edit content; users cannot grant themselves admin access.
4. Sign in at `/admin/` and use **Import first-time content** once to migrate the existing content. This only creates Firestore documents that do not already exist. The website reads published edits from Firestore and uses checked-in content JSON only as a fallback if Firestore is unavailable or a document has not been imported. `assets-manifest.json` remains static metadata for image and video paths.

The available documents are homepage content, property listings, premium projects, social links, and team profiles. Use the sidebar to choose a section, or the **+ Create** menu to start a property listing or premium project. On listing and project pages, choose **Edit this property/project** to open only that item, update its labeled fields, then use **Back to all** to return. The **Image size** and **View** controls change thumbnails and row/column layout; use **Add Item** for homepage lists.

Edit fields directly. Use **Delete** to remove a listing, project, or list item. **Add field** supports text, number, on/off, list, and group values on general website content; property/project editing focuses on the selected item and does not show schema add/remove controls. Confirm deletions before they take effect.

Changes appear on the website after **Save & publish**. Unsaved edits are flagged, and changing documents asks before discarding them. Upload images and videos from their field; new files are limited to 50 MB and saved in `public_html/uploads/media/`. The folder is created on the first upload. If Hostinger rejects a file, check **PHP Configuration** in hPanel: `upload_max_filesize` must allow the file size and `post_max_size` must be slightly larger. Media files use the hosting plan's disk space, bandwidth, and inode allowance; Firebase Storage is not required for new uploads. Open the admin at `https://landpulsemarketing.com/admin/`, not as a local `file://` file.

The public website reads published content from Firestore. If Firestore is unavailable or a document has not been imported, it temporarily uses the matching checked-in JSON file so the page can still render; restore the Firebase connection and complete the import to show the latest published edits.

The CMS Persona Pulse copy assistant verifies the signed-in Firebase user and checks the server-managed `admins/{UID}` document for the `admin` role before generating a draft. It can write into an existing text field; review/edit the draft and select **Add to Web** to publish it. Firebase Authentication and Firestore remain the CMS services; media uploads and the AI PHP endpoints are hosted on Hostinger. Company Stats should contain verified figures before publishing. Premium projects whose title or location contains "Town" remain visible, but their price is intentionally hidden. The homepage welcome intro fades out after 3.8 seconds.

## Android admin app

The `android-admin/` project packages the same Marketing Studio for Android. It bundles the admin page, starter content JSON, and local preview images; edits still publish through Firestore and media uploads are sent securely to `https://landpulsemarketing.com/api/upload-media.php`.

With Node.js, JDK 21, and Android SDK Platform 35 / Build Tools 35 installed:

1. Run `npm ci` from `android-admin/`.
2. Run `npx cap add android` once if the generated `android/` project is not present.
3. Run `npm run android:apk` to sync the current admin page and build the debug APK at `android-admin/android/app/build/outputs/apk/debug/app-debug.apk`. The script also copies the APK to `api/private/landpulse-marketing-studio.apk` for the secured admin download.

In Hostinger's private `api/config.php`, set `LP_APK_DOWNLOAD_PASSWORD` to a new private password of at least 12 characters. Do not reuse a password shared in chat or commit the private config file. After the site files and APK are deployed, the **Download APK** button appears after Firebase admin login and asks for that password; the server verifies both the Firebase admin session and the password, and the APK directory blocks direct web access. The Persona Pulse draft endpoint remains hosted on the website, so it requires the configured site API and is not included as a local Android service.
