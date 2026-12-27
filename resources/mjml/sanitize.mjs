/**
 * Rebuilds the design keeping only known components, attributes and values.
 * Nothing from the user reaches the compiler unless a list here allows it.
 */
import { parseDocument } from 'htmlparser2';

const MAX_NODES = 5000;
const MAX_DEPTH = 20;

export class InvalidDesign extends Error {}

const box = [
    'background-color',
    'padding',
    'padding-top',
    'padding-right',
    'padding-bottom',
    'padding-left',
];
const border = [
    'border',
    'border-top',
    'border-right',
    'border-bottom',
    'border-left',
    'border-radius',
];
const font = [
    'color',
    'font-family',
    'font-size',
    'font-style',
    'font-weight',
    'letter-spacing',
    'line-height',
    'text-decoration',
    'text-transform',
];

/** Component => allowed children and attributes. */
const COMPONENTS = {
    'mj-body': {
        children: ['mj-section', 'mj-wrapper'],
        attributes: ['background-color', 'width'],
    },
    'mj-wrapper': {
        children: ['mj-section'],
        attributes: [...box, ...border, 'full-width', 'text-align'],
    },
    'mj-section': {
        children: ['mj-column', 'mj-group'],
        attributes: [
            ...box,
            ...border,
            'direction',
            'full-width',
            'text-align',
        ],
    },
    'mj-group': {
        children: ['mj-column'],
        attributes: [
            'background-color',
            'direction',
            'vertical-align',
            'width',
        ],
    },
    'mj-column': {
        children: [
            'mj-text',
            'mj-image',
            'mj-button',
            'mj-divider',
            'mj-spacer',
        ],
        attributes: [
            ...box,
            ...border,
            'inner-background-color',
            'inner-border-radius',
            'vertical-align',
            'width',
        ],
    },
    'mj-text': {
        content: true,
        attributes: [
            ...box,
            ...font,
            'align',
            'container-background-color',
            'height',
        ],
    },
    'mj-button': {
        content: true,
        attributes: [
            ...box,
            ...border,
            ...font,
            'align',
            'container-background-color',
            'height',
            'inner-padding',
            'text-align',
            'vertical-align',
            'width',
            'href',
        ],
    },
    'mj-image': {
        attributes: [
            ...box,
            ...border,
            'align',
            'alt',
            'container-background-color',
            'fluid-on-mobile',
            'height',
            'max-height',
            'width',
            'href',
            'src',
        ],
    },
    'mj-divider': {
        attributes: [
            ...box,
            'align',
            'border-color',
            'border-style',
            'border-width',
            'container-background-color',
            'width',
        ],
    },
    'mj-spacer': {
        attributes: ['container-background-color', 'height'],
    },
};

/** Formatting allowed inside texts and buttons. */
const TAGS = [
    'a',
    'b',
    'blockquote',
    'br',
    'div',
    'em',
    'h1',
    'h2',
    'h3',
    'h4',
    'i',
    'li',
    'ol',
    'p',
    's',
    'span',
    'strike',
    'strong',
    'u',
    'ul',
];
const STYLES = [
    ...font,
    'background-color',
    'margin',
    'margin-bottom',
    'margin-top',
    'padding-left',
    'text-align',
];
/** Dropped with everything inside. Other unknown tags only lose the tag. */
const DROPPED = [
    'iframe',
    'math',
    'mj-raw',
    'mj-style',
    'noscript',
    'object',
    'script',
    'style',
    'svg',
    'template',
    'textarea',
    'title',
    'xmp',
];

export const UNSUBSCRIBE = '{{unsubscribe_url}}';

export const escapeHtml = (text) =>
    text
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');

/** Colors, sizes, fonts and keywords. Functions are limited to colors. */
function styleValue(value) {
    const plain = value.replace(/\b(?:rgb|rgba|hsl|hsla)\([\d\s.,%/]*\)/gi, '');

    return value.length <= 200 && /^[\w\s#%.,'!/+-]*$/.test(plain)
        ? value.trim()
        : null;
}

function url(value, protocols) {
    const text = value.trim();

    if (text.length > 2000 || /[{}]/.test(text)) {
        return null;
    }

    try {
        const parsed = new URL(text);

        return protocols.includes(parsed.protocol) ? parsed.href : null;
    } catch {
        return null;
    }
}

const link = (value) =>
    value.trim() === UNSUBSCRIBE
        ? UNSUBSCRIBE
        : url(value, ['http:', 'https:', 'mailto:', 'tel:']);

function attributeValue(name, value, options) {
    switch (name) {
        case 'href':
            return link(value);
        case 'src':
            return value.startsWith(`${options.mediaUrl}/`)
                ? url(value, ['http:', 'https:'])
                : url(value, ['https:']);
        case 'alt':
            return value.replaceAll(/[{}]/g, '').slice(0, 300);
        default:
            return styleValue(value);
    }
}

export function sanitize(source, options) {
    const document = parseDocument(source, {
        recognizeSelfClosing: true,
        decodeEntities: true,
    });
    let nodes = 0;

    const count = (depth) => {
        if (++nodes > MAX_NODES || depth > MAX_DEPTH) {
            throw new InvalidDesign('too_complex');
        }
    };

    const find = (node, name, depth = 0) => {
        count(depth);

        for (const child of node.children ?? []) {
            const found =
                child.name === name ? child : find(child, name, depth + 1);

            if (found) {
                return found;
            }
        }

        return null;
    };

    const component = (node, depth) => {
        count(depth);
        const rules = COMPONENTS[node.name];
        const attributes = {};

        for (const name of rules.attributes) {
            const value = node.attribs?.[name];
            const clean =
                value === undefined
                    ? null
                    : attributeValue(name, value, options);

            if (clean !== null && clean !== '') {
                attributes[name] = escapeHtml(clean);
            }
        }

        if (rules.content) {
            return {
                tagName: node.name,
                attributes,
                content: inline(node.children, depth + 1),
            };
        }

        const children = (node.children ?? [])
            .filter((child) => rules.children?.includes(child.name))
            .map((child) => component(child, depth + 1))
            // An image without address would show as broken.
            .filter(
                (child) => child.tagName !== 'mj-image' || child.attributes.src,
            );

        return { tagName: node.name, attributes, children };
    };

    const inline = (children, depth) =>
        (children ?? [])
            .map((node) => {
                count(depth);

                if (node.type === 'text') {
                    return escapeHtml(node.data);
                }

                if (node.type !== 'tag' || DROPPED.includes(node.name)) {
                    return '';
                }

                const content = inline(node.children, depth + 1);

                if (!TAGS.includes(node.name)) {
                    return content;
                }

                if (node.name === 'br') {
                    return '<br>';
                }

                const style = inlineStyle(node.attribs.style ?? '');
                const href =
                    node.name === 'a' ? link(node.attribs.href ?? '') : null;

                return (
                    `<${node.name}` +
                    (href
                        ? ` href="${escapeHtml(href)}" target="_blank"`
                        : '') +
                    (style ? ` style="${escapeHtml(style)}"` : '') +
                    `>${content}</${node.name}>`
                );
            })
            .join('');

    const body = find(document, 'mj-body');

    if (!body) {
        throw new InvalidDesign('empty');
    }

    return component(body, 0);
}

function inlineStyle(style) {
    return style
        .slice(0, 2000)
        .split(';')
        .map((declaration) => {
            const colon = declaration.indexOf(':');
            const name = declaration.slice(0, colon).trim().toLowerCase();
            const value = styleValue(declaration.slice(colon + 1));

            return colon > 0 && STYLES.includes(name) && value
                ? `${name}:${value}`
                : null;
        })
        .filter(Boolean)
        .join(';');
}

/** Back to MJML, which is what gets stored. */
export function serialize(node) {
    const attributes = Object.entries(node.attributes)
        .map(([name, value]) => ` ${name}="${value}"`)
        .join('');
    const inside =
        node.content ?? (node.children ?? []).map(serialize).join('');

    return `<${node.tagName}${attributes}>${inside}</${node.tagName}>`;
}

/** Plain text version for people and filters that do not read HTML. */
export function toText(node) {
    const blocks = [];

    const read = (children) =>
        children
            .map((child) => {
                if (child.type === 'text') {
                    return child.data.replaceAll(/\s+/g, ' ');
                }

                const inside = read(child.children ?? []);

                if (child.name === 'br') {
                    return '\n';
                }

                if (child.name === 'a' && child.attribs.href) {
                    return inside.trim() === child.attribs.href
                        ? inside
                        : `${inside} (${child.attribs.href})`;
                }

                if (child.name === 'li') {
                    return `\n- ${inside.trim()}`;
                }

                return [
                    'p',
                    'div',
                    'h1',
                    'h2',
                    'h3',
                    'h4',
                    'ul',
                    'ol',
                ].includes(child.name)
                    ? `\n${inside}\n`
                    : inside;
            })
            .join('');

    const decode = (value) => read(parseDocument(value ?? '').children).trim();

    const walk = (current) => {
        const { tagName, attributes, content, children } = current;
        const href = decode(attributes.href);

        if (tagName === 'mj-text') {
            blocks.push(decode(content));
        } else if (tagName === 'mj-button') {
            blocks.push(decode(content) + (href ? `: ${href}` : ''));
        } else if (tagName === 'mj-image' && attributes.alt) {
            blocks.push(decode(attributes.alt) + (href ? `: ${href}` : ''));
        }

        children?.forEach(walk);
    };

    walk(node);

    return blocks
        .map((block) => block.replaceAll(/\n{3,}/g, '\n\n'))
        .filter(Boolean)
        .join('\n\n');
}
