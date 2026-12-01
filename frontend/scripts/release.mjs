import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const frontendDir = path.resolve(__dirname, '..');
const rootDir = path.resolve(frontendDir, '..');

const args = process.argv.slice(2);
const dryRun = args.includes('--dry-run');
const bumpType = args.find((a) => !a.startsWith('-')) || 'patch';

if (!['patch', 'minor', 'major'].includes(bumpType)) {
  console.error(`Invalid bump type "${bumpType}". Use patch, minor, or major.`);
  process.exit(1);
}

const pkgPath = path.join(frontendDir, 'package.json');
const pkg = JSON.parse(fs.readFileSync(pkgPath, 'utf8'));
const parts = String(pkg.version || '0.1.0').split('.').map(Number);

if (parts.length !== 3 || parts.some(Number.isNaN)) {
  console.error(`Invalid semver in package.json: "${pkg.version}"`);
  process.exit(1);
}

let [major, minor, patch] = parts;
if (bumpType === 'major') {
  major += 1;
  minor = 0;
  patch = 0;
} else if (bumpType === 'minor') {
  minor += 1;
  patch = 0;
} else {
  patch += 1;
}

const nextVersion = `${major}.${minor}.${patch}`;
console.log(`Version: ${pkg.version} -> ${nextVersion}${dryRun ? ' (dry-run)' : ''}`);

if (!dryRun) {
  pkg.version = nextVersion;
  fs.writeFileSync(pkgPath, JSON.stringify(pkg, null, 2) + '\n', 'utf8');
}

const envFiles = [
  path.join(rootDir, '.env'),
  path.join(rootDir, '.env.example'),
  path.join(rootDir, 'backend', '.env'),
  path.join(rootDir, 'backend', '.env.example'),
];

for (const envPath of envFiles) {
  if (!fs.existsSync(envPath)) continue;
  const content = fs.readFileSync(envPath, 'utf8');
  const updated = /^APP_VERSION=.*$/m.test(content)
    ? content.replace(/^APP_VERSION=.*$/m, `APP_VERSION=${nextVersion}`)
    : `${content.trimEnd()}\nAPP_VERSION=${nextVersion}\n`;

  if (!dryRun) {
    fs.writeFileSync(envPath, updated, 'utf8');
  }
  console.log(`Synced ${path.relative(rootDir, envPath)} -> APP_VERSION=${nextVersion}`);
}
