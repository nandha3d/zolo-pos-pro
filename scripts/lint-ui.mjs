import fs from 'node:fs';
import path from 'node:path';
import ts from 'typescript';

const RAW_JSX_CONTROL_TAGS = new Set(['button', 'input', 'select', 'textarea']);
const RAW_COLOR_LITERAL = /#[0-9a-fA-F]{3,8}\b|\brgba?\s*\(|\bhsla?\s*\(/i;
const ARBITRARY_TW_COLOR = /\b(?:bg|text|border|ring|fill|stroke)-\[#|\b(?:bg|text|border)-(?:red|blue|green|amber|emerald|rose|zinc|slate|gray|indigo|purple|orange|yellow)-\d{2,3}\b/;
const THICK_LEFT_BORDER = /\bborder-l-[24]\b|\bborder-left\s*:\s*[2-9]px|\bborder-inline-start\s*:\s*[2-9]px/i;
const FORBIDDEN_AI_TERMS = /\b(ai_assistant|copilot_panel|ask_ai_widget|ai-assistant|ai-copilot)\b/i;

function isSafeStringColorAllowed(rel) {
    return (
        rel.startsWith('resources/js/design-system/') ||
        rel === 'resources/js/pos/cart.ts' ||
        rel === 'resources/js/pos/print-bridge.ts' ||
        rel === 'resources/js/customer-display.ts'
    );
}

function inspectTsAst(rel, content, violations, isException) {
    const scriptKind = rel.endsWith('.tsx') ? ts.ScriptKind.TSX : ts.ScriptKind.TS;
    const sourceFile = ts.createSourceFile(rel, content, ts.ScriptTarget.Latest, true, scriptKind);
    const isPageOrPattern =
        rel.startsWith('resources/js/Pages/') || rel.startsWith('resources/js/components/patterns/');

    const visit = (node) => {
        if (ts.isImportDeclaration(node) && ts.isStringLiteral(node.moduleSpecifier)) {
            const target = node.moduleSpecifier.text;
            if (target === 'sweetalert2' && !rel.startsWith('resources/js/design-system/')) {
                violations.push({
                    rule: 'UI003',
                    file: rel,
                    message: 'Direct sweetalert2 import forbidden outside design-system adapters.',
                });
            }
            if (FORBIDDEN_AI_TERMS.test(target)) {
                violations.push({
                    rule: 'UI006',
                    file: rel,
                    message: `Forbidden AI UI import (${target}).`,
                });
            }
        }

        if (isPageOrPattern && (ts.isJsxOpeningElement(node) || ts.isJsxSelfClosingElement(node))) {
            const tagName = node.tagName.getText(sourceFile);
            if (RAW_JSX_CONTROL_TAGS.has(tagName) && !isException(rel, 'UI002')) {
                violations.push({
                    rule: 'UI002',
                    file: rel,
                    message: `Raw <${tagName}> forbidden in React Pages/Patterns; use approved @shadcn wrapper.`,
                });
            }

            for (const prop of node.attributes.properties) {
                if (!ts.isJsxAttribute(prop)) continue;
                const attrName = prop.name.getText(sourceFile);
                if (attrName === 'style' && !isException(rel, 'UI002')) {
                    violations.push({
                        rule: 'UI002',
                        file: rel,
                        message: 'Inline JSX style={{...}} prop forbidden in React Pages/Patterns.',
                    });
                }
                if (attrName === 'dangerouslySetInnerHTML') {
                    violations.push({
                        rule: 'UI003',
                        file: rel,
                        message: 'dangerouslySetInnerHTML forbidden in React components.',
                    });
                }
            }
        }

        if (
            isPageOrPattern &&
            (ts.isStringLiteral(node) || ts.isNoSubstitutionTemplateLiteral(node))
        ) {
            const text = node.text;
            if (THICK_LEFT_BORDER.test(text)) {
                violations.push({
                    rule: 'UI009',
                    file: rel,
                    message: 'Thick left border class/style (border-l-2/border-l-4/border-left) forbidden.',
                });
            }
            if (
                (ARBITRARY_TW_COLOR.test(text) || (!isSafeStringColorAllowed(rel) && RAW_COLOR_LITERAL.test(text))) &&
                !isException(rel, 'UI001')
            ) {
                violations.push({
                    rule: 'UI001',
                    file: rel,
                    message: 'Raw color literal or non-token Tailwind palette class forbidden outside tokens.',
                });
            }
        }

        if (ts.isCallExpression(node) && node.expression.getText(sourceFile) === 'eval') {
            violations.push({
                rule: 'UI003',
                file: rel,
                message: 'eval() call forbidden.',
            });
        }

        if (
            ts.isBinaryExpression(node) &&
            node.operatorToken.kind === ts.SyntaxKind.EqualsToken &&
            ts.isPropertyAccessExpression(node.left) &&
            node.left.name.text === 'innerHTML'
        ) {
            violations.push({
                rule: 'UI003',
                file: rel,
                message: 'Unsafe .innerHTML assignment forbidden.',
            });
        }

        ts.forEachChild(node, visit);
    };

    visit(sourceFile);
}

export function runUiLint(root = process.cwd()) {
    const violations = [];
    const exceptionsPath = path.join(root, 'docs/ui/ui-exceptions.json');
    const exceptions = fs.existsSync(exceptionsPath)
        ? JSON.parse(fs.readFileSync(exceptionsPath, 'utf8')).exceptions ?? []
        : [];

    const todayIso = new Date().toISOString().slice(0, 10);
    for (const exc of exceptions) {
        if (!exc.path || !exc.rule || !exc.owner || !exc.expiry || exc.expiry < todayIso) {
            violations.push({
                rule: 'UI006',
                file: 'docs/ui/ui-exceptions.json',
                message: `Invalid or expired UI exception entry for ${exc.path ?? 'unknown'}.`,
            });
        }
    }

    const isException = (relPath, rule) =>
        exceptions.some((e) => e.path === relPath && e.rule === rule && e.expiry >= todayIso);

    const walk = (dir, extensions) => {
        if (!fs.existsSync(dir)) return [];
        const entries = fs.readdirSync(dir, { withFileTypes: true });
        const out = [];
        for (const entry of entries) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) out.push(...walk(full, extensions));
            else if (extensions.some((ext) => entry.name.endsWith(ext))) out.push(full);
        }
        return out;
    };

    for (const file of walk(path.join(root, 'resources/views'), ['.blade.php'])) {
        const rel = path.relative(root, file).replace(/\\/g, '/');
        if (rel.startsWith('resources/views/components/')) continue;

        const content = fs.readFileSync(file, 'utf8');
        if (!isException(rel, 'UI002')) {
            const stripped = content.replace(/<input[^>]*type=["']hidden["'][^>]*>/gi, '');
            if (/<(button|input|select)\b/i.test(stripped)) {
                violations.push({
                    rule: 'UI002',
                    file: rel,
                    message: 'Raw <button>/<input>/<select> forbidden outside canonical components.',
                });
            }
            if (/\sstyle\s*=|<style\b/i.test(content)) {
                violations.push({
                    rule: 'UI002',
                    file: rel,
                    message: 'Inline style= or <style> tag forbidden in Blade views.',
                });
            }
        }
        if (FORBIDDEN_AI_TERMS.test(content)) {
            violations.push({
                rule: 'UI006',
                file: rel,
                message: 'Forbidden AI UI or legacy branding reference.',
            });
        }
        if (THICK_LEFT_BORDER.test(content)) {
            violations.push({
                rule: 'UI009',
                file: rel,
                message: 'Thick left border class/style forbidden in Blade views.',
            });
        }
    }

    for (const file of walk(path.join(root, 'resources/js'), ['.ts', '.tsx'])) {
        const rel = path.relative(root, file).replace(/\\/g, '/');
        if (rel.endsWith('.d.ts')) continue;
        const content = fs.readFileSync(file, 'utf8');

        if (FORBIDDEN_AI_TERMS.test(content)) {
            violations.push({
                rule: 'UI006',
                file: rel,
                message: 'Forbidden AI UI module reference.',
            });
        }
        inspectTsAst(rel, content, violations, isException);
    }

    return violations;
}

if (
    import.meta.url === `file://${process.argv[1]?.replace(/\\/g, '/')}` ||
    process.argv[1]?.endsWith('lint-ui.mjs')
) {
    const violations = runUiLint();
    if (violations.length > 0) {
        console.error('UI Lint Violations:', JSON.stringify(violations, null, 2));
        process.exit(1);
    }
    console.log('UI Lint: PASS (0 violations)');
}
