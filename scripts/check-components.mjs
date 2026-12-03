import fs from 'node:fs';
import path from 'node:path';

export function runComponentCheck(root = process.cwd()) {
    const violations = [];
    const registryPath = path.join(root, 'docs/ui/component-registry.csv');
    if (!fs.existsSync(registryPath)) {
        return [
            {
                rule: 'UI005',
                file: 'docs/ui/component-registry.csv',
                message: 'Missing component-registry.csv',
            },
        ];
    }

    const lines = fs.readFileSync(registryPath, 'utf8').trim().split(/\r?\n/);
    if (lines.length < 2) {
        return [
            {
                rule: 'UI005',
                file: 'docs/ui/component-registry.csv',
                message: 'component-registry.csv has no component rows.',
            },
        ];
    }

    const registeredPaths = new Set();
    for (let i = 1; i < lines.length; i++) {
        const [alias, componentPath] = lines[i].split(',');
        if (!alias || !componentPath) {
            violations.push({
                rule: 'UI005',
                file: 'docs/ui/component-registry.csv',
                message: `Malformed row ${i + 1}`,
            });
            continue;
        }
        const trimmed = componentPath.trim().replace(/\\/g, '/');
        registeredPaths.add(trimmed);
        if (!fs.existsSync(path.join(root, trimmed))) {
            violations.push({
                rule: 'UI005',
                file: trimmed,
                message: `Registered component ${alias} missing on disk.`,
            });
        }
    }

    const provenancePath = path.join(root, 'docs/ui/registry-provenance.csv');
    if (fs.existsSync(provenancePath)) {
        const provLines = fs.readFileSync(provenancePath, 'utf8').trim().split(/\r?\n/);
        const provenancePaths = new Set();
        for (let i = 1; i < provLines.length; i++) {
            const cols = provLines[i].split(',');
            const [componentKey, filePath, sourceRegistry, license, revision, owner, testIds] = cols.map((c) =>
                (c ?? '').trim(),
            );
            if (!componentKey || !filePath || !sourceRegistry || !license || !revision || !owner || !testIds) {
                violations.push({
                    rule: 'UI007',
                    file: 'docs/ui/registry-provenance.csv',
                    message: `Incomplete provenance row ${i + 1}`,
                });
                continue;
            }
            const norm = filePath.replace(/\\/g, '/');
            provenancePaths.add(norm);
            if (!fs.existsSync(path.join(root, norm))) {
                violations.push({
                    rule: 'UI007',
                    file: norm,
                    message: `Provenance component ${componentKey} missing on disk.`,
                });
            }
        }

        const walkTsx = (dir) => {
            if (!fs.existsSync(dir)) return [];
            const out = [];
            for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
                const full = path.join(dir, entry.name);
                if (entry.isDirectory()) out.push(...walkTsx(full));
                else if (entry.name.endsWith('.tsx')) out.push(full);
            }
            return out;
        };

        for (const sub of ['resources/js/components/ui', 'resources/js/components/patterns']) {
            for (const file of walkTsx(path.join(root, sub))) {
                const rel = path.relative(root, file).replace(/\\/g, '/');
                if (!provenancePaths.has(rel) || !registeredPaths.has(rel)) {
                    violations.push({
                        rule: 'UI005',
                        file: rel,
                        message: `Unregistered UI component ${rel} missing from component-registry.csv or registry-provenance.csv.`,
                    });
                }
            }
        }
    }

    return violations;
}

if (
    import.meta.url === `file://${process.argv[1]?.replace(/\\/g, '/')}` ||
    process.argv[1]?.endsWith('check-components.mjs')
) {
    const violations = runComponentCheck();
    if (violations.length > 0) {
        console.error('Component Check Violations:', JSON.stringify(violations, null, 2));
        process.exit(1);
    }
    console.log('Component Check: PASS (0 violations)');
}
