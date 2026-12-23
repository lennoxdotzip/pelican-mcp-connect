#!/usr/bin/env bun
/**
 * Builds dist/mcp-connect-<version>.zip, the file that Pelican imports: one folder named like the
 * plugin, without anything that is only needed for development.
 *
 * The files carry the time of the build. PHP's opcache only notices an update by a changed file time,
 * so a fixed one would leave the panel running the old code.
 */
import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { zipSync, type Zippable } from 'fflate';

const ROOT = resolve(import.meta.dir, '..');
const { meta, ...plugin } = JSON.parse(readFileSync(join(ROOT, 'plugin.json'), 'utf8'));

if (meta !== undefined) {
    throw new Error('plugin.json contains "meta", which the panel wrote. Remove it first.');
}

const files = ['CHANGELOG.md', 'LICENSE', 'README.md', 'plugin.json'];
for (const directory of ['config', 'database', 'lang', 'resources', 'src']) {
    const found = [...new Bun.Glob(`${directory}/**/*`).scanSync({ cwd: ROOT })].map((file) => file.replaceAll('\\', '/'));
    if (found.length === 0) {
        throw new Error(`${directory}/ is empty`);
    }
    files.push(...found);
}

const mtime = new Date();
const entries: Zippable = {};
for (const file of files.sort()) {
    entries[`${plugin.id}/${file}`] = [readFileSync(join(ROOT, file)), { level: 9, mtime, os: 3, attrs: (0o100644 << 16) >>> 0 }];
}

const zip = zipSync(entries);
const target = join(ROOT, 'dist', `${plugin.id}-${plugin.version}.zip`);
mkdirSync(join(ROOT, 'dist'), { recursive: true });
writeFileSync(target, zip);
console.log(`${target}\n${files.length} files, ${zip.length} bytes, sha256 ${createHash('sha256').update(zip).digest('hex')}`);
