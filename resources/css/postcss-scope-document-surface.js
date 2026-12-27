import selectorParser from 'postcss-selector-parser';

// Printable and independently branded document markup still uses Tailwind utilities.
// Prefix every document.css selector with [data-document-surface] so staff Tabler chrome stays isolated.

const SURFACE = '[data-document-surface]';

function alreadyScoped(selector) {
    return selector.includes(SURFACE);
}

function isRootTag(node) {
    return node?.type === 'tag' && (node.value === 'html' || node.value === 'body' || node.value === ':root');
}

function isRootPseudo(node) {
    return node?.type === 'pseudo' && node.value === ':root';
}

function scopeSelectorText(selectorText) {
    if (! selectorText || alreadyScoped(selectorText)) {
        return selectorText;
    }

    return selectorParser((selectors) => {
        selectors.each((selector) => {
            const first = selector.first;
            if (! first) {
                return;
            }

            if (isRootTag(first) || isRootPseudo(first)) {
                first.replaceWith(selectorParser.attribute({
                    attribute: 'data-document-surface',
                }));
                return;
            }

            selector.insertBefore(first, selectorParser.attribute({
                attribute: 'data-document-surface',
            }));
            selector.insertBefore(selector.nodes[1] ?? selector.first, selectorParser.combinator({ value: ' ' }));
        });
    }).processSync(selectorText);
}

export default function scopeDocumentSurface({ entry }) {
    return {
        postcssPlugin: 'ark-scope-document-surface',
        Once(root) {
            const file = (root.source?.input?.file ?? '').replaceAll('\\', '/');

            if (! file.endsWith(entry)) {
                return;
            }

            root.walkRules((rule) => {
                if (rule.parent?.type === 'atrule' && /keyframes$/i.test(rule.parent.name)) {
                    return;
                }

                rule.selectors = rule.selectors.map((selector) => scopeSelectorText(selector));
            });
        },
    };
}

scopeDocumentSurface.postcss = true;
