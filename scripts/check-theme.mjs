import fs from 'node:fs';
import path from 'node:path';

export function runThemeCheck(root = process.cwd()) {
    const violations = [];
    const tokensPath = path.join(root, 'resources/design-system/tokens.json');
    const generatedCssPath = path.join(root, 'resources/css/theme.generated.css');

    if (!fs.existsSync(tokensPath) || !fs.existsSync(generatedCssPath)) {
        violations.push({
            rule: 'UI004',
            file: 'resources/design-system/tokens.json',
            message: 'Missing tokens.json or theme.generated.css.',
        });
        return violations;
    }

    const tokens = JSON.parse(fs.readFileSync(tokensPath, 'utf8'));
    const generatedCss = fs.readFileSync(generatedCssPath, 'utf8');
    for (const [k, v] of Object.entries(tokens.color ?? {})) {
        if (!generatedCss.includes(`--z-color-${k}: ${v};`)) {
            violations.push({
                rule: 'UI004',
                file: 'resources/css/theme.generated.css',
                message: `Token drift detected for --z-color-${k}`,
            });
        }
    }

    const themesPath = path.join(root, 'resources/design-system/themes.json');
    if (fs.existsSync(themesPath)) {
        const themesData = JSON.parse(fs.readFileSync(themesPath, 'utf8'));
        const themes = Array.isArray(themesData.themes) ? themesData.themes : [];
        for (const theme of themes) {
            if (
                !generatedCss.includes(`[data-theme="${theme.id}"][data-mode="light"]`) ||
                !generatedCss.includes(`[data-theme="${theme.id}"][data-mode="dark"]`)
            ) {
                violations.push({
                    rule: 'UI004',
                    file: 'resources/css/theme.generated.css',
                    message: `Missing light/dark selector for approved theme ${theme.id}.`,
                });
            }
        }
    }

    const walkCss = (dir) => {
        if (!fs.existsSync(dir)) return [];
        const out = [];
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) out.push(...walkCss(full));
            else if (entry.name.endsWith('.css')) out.push(full);
        }
        return out;
    };

    for (const file of walkCss(path.join(root, 'resources/css'))) {
        const rel = path.relative(root, file).replace(/\\/g, '/');
        if (rel === 'resources/css/theme.generated.css') continue;
        const content = fs.readFileSync(file, 'utf8');
        if (/#[0-9a-fA-F]{3,8}\b|\brgba?\s*\(|\bhsla?\s*\(/i.test(content)) {
            violations.push({
                rule: 'UI001',
                file: rel,
                message: 'Raw hex/RGB/HSL color literal forbidden outside theme.generated.css.',
            });
        }
        if (/\bborder-(?:left|inline-start)\s*:\s*[2-9]px/i.test(content)) {
            violations.push({
                rule: 'UI009',
                file: rel,
                message: 'Thick left border >= 2px forbidden in stylesheets.',
            });
        }
    }

    return violations;
}

if (
    import.meta.url === `file://${process.argv[1]?.replace(/\\/g, '/')}` ||
    process.argv[1]?.endsWith('check-theme.mjs')
) {
    const violations = runThemeCheck();
    if (violations.length > 0) {
        console.error('Theme Check Violations:', JSON.stringify(violations, null, 2));
        process.exit(1);
    }
    console.log('Theme Check: PASS (0 violations)');
}
