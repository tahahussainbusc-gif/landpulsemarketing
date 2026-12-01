import { cpSync, copyFileSync, mkdirSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const androidAdminRoot = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const repositoryRoot = resolve(androidAdminRoot, "..");
const webRoot = join(androidAdminRoot, "www");

mkdirSync(webRoot, { recursive: true });
copyFileSync(join(repositoryRoot, "admin", "index.html"), join(webRoot, "index.html"));

for (const directory of ["content", "PremiumProjects", "images"]) {
  cpSync(join(repositoryRoot, directory), join(webRoot, directory), { recursive: true });
}
