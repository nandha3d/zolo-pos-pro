import fs from 'node:fs';
import path from 'node:path';

export function runComponentCheck(root = process.cwd()) {
    const violations = [];
    const registryPath = path.join(root, 'docs/ui/component-registry.csv');
    if (!fs.existsSync(registryPath)) {
        return [{ rule: 'UI005', file: 'docs/ui/component-registry.csv', message: 'Missing component-registry.csv' }];
    }

    const lines = fs.readFileSync(registryPath, 'utf8').trim().split(/\r?\n/);
    if (lines.length < 2) {
        return [{ rule: 'UI005', file: 'docs/ui/component-registry.csv', message: 'component-registry.csv has no component rows.' }];
    }

    for (let i = 1; i < lines.length; i++) {
        const [alias, bladePath] = lines[i].split(',');
        if (!alias || !bladePath) {
            violations.push({ rule: 'UI005', file: 'docs/ui/component-registry.csv', message: `Malformed row ${i + 1}` });
            continue;
        }
        if (!fs.existsSync(path.join(root, bladePath.trim()))) {
            violations.push({ rule: 'UI005', file: bladePath.trim(), message: `Registered component ${alias} missing on disk.` });
        }
    }

    return violations;
}

if (import.meta.url === `file://${process.argv[1]?.replace(/\\/g, '/')}` || process.argv[1]?.endsWith('check-components.mjs')) {
    const violations = runComponentCheck();
    if (violations.length > 0) {
        console.error('Component Check Violations:', JSON.stringify(violations, null, 2));
        process.exit(1);
    }
    console.log('Component Check: PASS (0 violations)');
}
