/**
 * Reads {mjml, mediaUrl, preheader, footer} as JSON from stdin and writes
 * {mjml, html, text} or {error}. Called by App\Email\EmailCompiler.
 */
import mjmlCore from 'mjml-core';
import mjmlPreset from 'mjml-preset-core';
import {
    InvalidDesign,
    escapeHtml,
    sanitize,
    serialize,
    toText,
    UNSUBSCRIBE,
} from './sanitize.mjs';

// Both are CommonJS: Node and the bundler expose the default differently.
const mjml2html = mjmlCore.default ?? mjmlCore;
const preset = mjmlPreset.default ?? mjmlPreset;

const FONT = 'Arial, Helvetica, sans-serif';

function footerSection({ lines, unsubscribe, poweredBy }) {
    const parts = lines.map(escapeHtml);
    parts.push(
        `<a href="${UNSUBSCRIBE}" target="_blank" style="color:#6b7280;text-decoration:underline">${escapeHtml(unsubscribe)}</a>`,
    );

    if (poweredBy) {
        parts.push(
            `<a href="${escapeHtml(poweredBy.url)}" target="_blank" style="color:#6b7280">${escapeHtml(poweredBy.label)}</a>`,
        );
    }

    return {
        tagName: 'mj-section',
        attributes: { padding: '16px' },
        children: [
            {
                tagName: 'mj-column',
                attributes: {},
                children: [
                    {
                        tagName: 'mj-text',
                        attributes: {
                            align: 'center',
                            color: '#6b7280',
                            'font-size': '12px',
                            'line-height': '1.6',
                        },
                        content: parts.join('<br>'),
                    },
                ],
            },
        ],
    };
}

async function compile(input) {
    const body = sanitize(input.mjml, input);
    const mjml = `<mjml>${serialize(body)}</mjml>`;

    if (body.children.length === 0) {
        throw new InvalidDesign('empty');
    }

    if (input.footer) {
        body.children.push(footerSection(input.footer));
    }

    const { html } = await mjml2html(
        {
            tagName: 'mjml',
            attributes: { lang: input.locale },
            children: [
                {
                    tagName: 'mj-head',
                    attributes: {},
                    children: [
                        {
                            tagName: 'mj-attributes',
                            attributes: {},
                            children: [
                                {
                                    tagName: 'mj-all',
                                    attributes: { 'font-family': FONT },
                                },
                            ],
                        },
                        ...(input.preheader
                            ? [
                                  {
                                      tagName: 'mj-preview',
                                      attributes: {},
                                      content: escapeHtml(input.preheader),
                                  },
                              ]
                            : []),
                    ],
                },
                body,
            ],
        },
        // No font is downloaded from other servers.
        { validationLevel: 'strict', fonts: {}, presets: [preset] },
    );

    return { mjml, html, text: toText(body) };
}

let raw = '';

for await (const chunk of process.stdin) {
    raw += chunk;
}

let output;

try {
    output = await compile(JSON.parse(raw));
} catch (error) {
    output = {
        error: error instanceof InvalidDesign ? error.message : 'invalid',
        detail: String(error?.message ?? error).slice(0, 500),
    };
}

process.stdout.write(JSON.stringify(output));
