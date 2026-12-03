# land-pulse-marketing
A real estate portal website for Sargodha offering property listings, search filters, and ROI calculators.

## Hostinger deployment

Upload the repository's website files to the domain's `public_html` directory, keeping the `api/`, `admin/`, `content/`, `images/`, `uploads/`, and `PremiumProjects/` folders in their original locations. The PHP endpoints require PHP 7.3+ and cURL; media uploads also require Fileinfo and writable hosting disk space.

The AI key must stay on the server:

1. In Hostinger File Manager, copy `api/config.example.php` to `api/config.php`.
2. Replace `PASTE_GEMINI_API_KEY_HERE` in `api/config.php` with the Gemini API key. Do not commit this file or put the key in browser code.
3. Keep `api/.htaccess` in place; it blocks direct access to the config file.

The chat, speech, and CMS copy generator use the PHP endpoints in `api/`. Gemini uses `gemini-2.5-flash` by default for chat and content, with Gemini TTS for voice. Optional Groq and OpenAI fallback keys and model names can also be set in `api/config.php`.

## Hostinger Admin

The admin page at `/admin/` uses PHP sessions and edits the JSON files already used by the public site: homepage content, property listings, premium projects, social links, and team profiles. It does not need Firebase Authentication or Firestore. Public pages continue reading those JSON files directly.

Configure the private PHP settings before enabling admin access:

1. Copy `api/config.example.php` to `api/config.php` on Hostinger. Keep `api/.htaccess` and `api/private/.htaccess` in place; the former blocks access to private configuration and the latter protects backups and downloads.
2. In `api/config.php`, replace `LP_ADMIN_USERS` with one or more admin email => password-hash entries. Generate each hash on a trusted machine with PHP: `php -r "echo password_hash('your-private-password', PASSWORD_DEFAULT), PHP_EOL;"`. Store only the hash, never the plain-text password. If `config.php` already exists, preserve its AI settings and add this constant instead of overwriting the file.
3. Keep the existing AI provider settings in `api/config.php` if you use Persona Pulse. The optional APK download password is separate from admin login.
4. Ensure PHP can write the content JSON files and create `api/private/content-backups/`. Use the site over HTTPS and sign in at `https://landpulsemarketing.com/admin/`.

The panel provides homepage, property, project, social-link, and team-profile editing; item creation/deletion; media uploads; and optional AI copy generation. Every publish first saves the previous JSON file in the private backup directory, then atomically replaces the live JSON file. The public website uses the updated files immediately. Restoring a backup is an administrator/server-side operation; do not make the backup directory public.

Admin sessions use secure, HttpOnly, SameSite cookies and CSRF tokens, with sign-in throttled after repeated failures. Publishing, media uploads, AI copy generation, and APK downloads require the signed-in PHP session. Uploads remain limited to 50 MB and are saved in `public_html/uploads/media/`; if Hostinger rejects a file, check `upload_max_filesize` and `post_max_size` in hPanel.

Keep the old Firebase project and Firestore data available until the PHP admin has been configured, deployed, and verified against every content section. The website and PHP endpoints no longer use Firebase, but retaining the old service during the transition gives you a rollback/data-recovery option. Export any Firestore-only edits before disabling Firebase; edits already present only in Firestore are not automatically copied into the JSON files.

Company Stats should contain verified figures before publishing. Premium projects whose title or location contains "Town" remain visible, but their price is intentionally hidden. The homepage welcome intro fades out after 3.8 seconds.

## Android admin app

The `android-admin/` project currently bundles an offline copy of the Marketing Studio and predates the PHP-session migration. Do not distribute or use its existing APK with the new admin backend until the Android app has been updated and tested to use the hosted admin origin and PHP session cookies.

With Node.js, JDK 21, and Android SDK Platform 35 / Build Tools 35 installed:

1. Run `npm ci` from `android-admin/`.
2. Run `npx cap add android` once if the generated `android/` project is not present.
3. Run `npm run android:apk` to sync the current admin page and build the debug APK at `android-admin/android/app/build/outputs/apk/debug/app-debug.apk`. The script also copies the APK to `api/private/landpulse-marketing-studio.apk` for the secured admin download.

In Hostinger's private `api/config.php`, set `LP_APK_DOWNLOAD_PASSWORD` to a new private password of at least 12 characters if APK downloads are enabled. Do not reuse a password shared in chat or commit the private config file. APK downloads require the PHP admin session and password; the APK directory blocks direct web access.
