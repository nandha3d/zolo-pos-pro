import fs from 'node:fs';
import path from 'node:path';

export function runParityCheck(root = process.cwd()) {
    const violations = [];
    const parityPath = path.join(root, 'docs/ui/platform-parity.csv');
    if (!fs.existsSync(parityPath)) {
        return [{ rule: 'UI007', file: 'docs/ui/platform-parity.csv', message: 'Missing platform-parity.csv' }];
    }

    const lines = fs.readFileSync(parityPath, 'utf8').trim().split(/\r?\n/);
    const header = lines[0]?.split(',') ?? [];
    const requiredCols = ['feature_id', 'screen', 'desktop', 'mobile', 'tablet', 'pos', 'test_ids', 'status'];
    for (const col of requiredCols) {
        if (!header.includes(col)) {
            violations.push({ rule: 'UI007', file: 'docs/ui/platform-parity.csv', message: `Missing required column: ${col}` });
        }
    }

    for (let i = 1; i < lines.length; i++) {
        const cols = lines[i].split(',');
        if (cols.length < requiredCols.length || !cols[0] || !cols[cols.length - 1]) {
            violations.push({ rule: 'UI007', file: 'docs/ui/platform-parity.csv', message: `Incomplete parity row ${i + 1}` });
        }
    }

    return violations;
}

if (import.meta.url === `file://${process.argv[1]?.replace(/\\/g, '/')}` || process.argv[1]?.endsWith('check-parity.mjs')) {
    const violations = runParityCheck();
    if (violations.length > 0) {
        console.error('Parity Check Violations:', JSON.stringify(violations, null, 2));
        process.exit(1);
    }
    console.log('Parity Check: PASS (0 violations)');
}
