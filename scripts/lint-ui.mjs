import fs from 'node:fs';
import path from 'node:path';

export function runUiLint(root = process.cwd()) {
    const violations = [];
    const exceptionsPath = path.join(root, 'docs/ui/ui-exceptions.json');
    const exceptions = fs.existsSync(exceptionsPath)
        ? JSON.parse(fs.readFileSync(exceptionsPath, 'utf8')).exceptions ?? []
        : [];
    const today = new Date().toISOString().slice(0, 10);
    const exemptPaths = new Set(
        exceptions
            .filter((e) => e.rule === 'UI002' && (!e.expiry || e.expiry >= today))
            .map((e) => e.path.replace(/\\/g, '/')),
    );

    const walk = (dir, ext) => {
        if (!fs.existsSync(dir)) return [];
        const out = [];
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) out.push(...walk(full, ext));
            else if (entry.name.endsWith(ext)) out.push(full);
        }
        return out;
    };

    // UI002 & UI006 on Blade views
    for (const file of walk(path.join(root, 'resources/views'), '.blade.php')) {
        const rel = path.relative(root, file).replace(/\\/g, '/');
        if (exemptPaths.has(rel)) continue;
        const content = fs.readFileSync(file, 'utf8');
        const isPrimitiveOwner =
            rel.startsWith('resources/views/components/ui/') ||
            rel.startsWith('resources/views/components/layout/') ||
            rel.startsWith('resources/views/components/patterns/');

        if (!isPrimitiveOwner) {
            if (/<button\b|<input\b|<select\b/i.test(content)) {
                violations.push({ rule: 'UI002', file: rel, message: 'Raw <button>/<input>/<select> forbidden outside canonical components.' });
            }
            if (/\sstyle=|<\s*style\b/i.test(content)) {
                violations.push({ rule: 'UI002', file: rel, message: 'Inline style= or <style> tag forbidden in Blade views.' });
            }
        }
        if (/ai-forecast|ai-purchase|ai-widgets|iRestora|Door\s*Soft/i.test(content)) {
            violations.push({ rule: 'UI006', file: rel, message: 'Forbidden AI UI or legacy branding reference.' });
        }
    }

    // UI003 & UI006 on JS/TS
    for (const file of walk(path.join(root, 'resources/js'), '.ts')) {
        const rel = path.relative(root, file).replace(/\\/g, '/');
        const content = fs.readFileSync(file, 'utf8');
        if (/\beval\s*\(|\.innerHTML\s*=/.test(content)) {
            violations.push({ rule: 'UI003', file: rel, message: 'eval() or unsafe innerHTML assignment forbidden.' });
        }
        if (/from\s+['"]sweetalert2['"]/.test(content) && !rel.startsWith('resources/js/design-system/')) {
            violations.push({ rule: 'UI003', file: rel, message: 'Direct sweetalert2 import forbidden outside design-system adapters.' });
        }
        if (/ai-widgets|ai-forecast|ai-purchase/i.test(content)) {
            violations.push({ rule: 'UI006', file: rel, message: 'Forbidden AI UI module reference.' });
        }
    }

    return violations;
}

if (import.meta.url === `file://${process.argv[1]?.replace(/\\/g, '/')}` || process.argv[1]?.endsWith('lint-ui.mjs')) {
    const violations = runUiLint();
    if (violations.length > 0) {
        console.error('UI Lint Violations:', JSON.stringify(violations, null, 2));
        process.exit(1);
    }
    console.log('UI Lint: PASS (0 violations)');
}
