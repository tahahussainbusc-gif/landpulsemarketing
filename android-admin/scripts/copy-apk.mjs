import { copyFileSync, mkdirSync, statSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const androidAdminRoot = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const repositoryRoot = resolve(androidAdminRoot, "..");
const apkSource = join(androidAdminRoot, "android", "app", "build", "outputs", "apk", "debug", "app-debug.apk");
const privateDownloadDirectory = join(repositoryRoot, "api", "private");
const apkDestination = join(privateDownloadDirectory, "landpulse-marketing-studio.apk");

if (statSync(apkSource).size === 0) {
  throw new Error("Android build produced an empty APK.");
}

mkdirSync(privateDownloadDirectory, { recursive: true });
copyFileSync(apkSource, apkDestination);
console.log(`Copied the debug APK to ${apkDestination}`);
