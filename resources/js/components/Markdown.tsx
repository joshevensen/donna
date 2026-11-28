import { Children, isValidElement, memo, type ReactElement, type ReactNode, useEffect, useMemo, useRef, useState } from 'react';
import ReactMarkdown, { type Components } from 'react-markdown';
import remarkGfm from 'remark-gfm';
import { CopyIcon } from './icons';

/*
 | Donna's replies are markdown. It is rendered to React elements, never to
 | an HTML string, and any raw HTML in a reply is dropped rather than shown.
 */

export function CodeBlock({ language, text }: { language: string; text: string }) {
    const [copied, setCopied] = useState(false);
    const reset = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(reset.current), []);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(text);
            setCopied(true);
            clearTimeout(reset.current);
            reset.current = setTimeout(() => setCopied(false), 1600);
        } catch {
            // The browser refused the clipboard; the text can still be selected by hand.
        }
    };

    return (
        <div className="code-block">
            <div className="code-block__bar">
                <span className="code-block__language">{language}</span>
                <button type="button" className="code-block__copy" onClick={copy}>
                    <CopyIcon size={15} />
                    <span aria-live="polite">{copied ? 'Copied' : 'Copy'}</span>
                </button>
            </div>
            <pre>{text}</pre>
        </div>
    );
}

const components: Components = {
    a({ href, children }) {
        return (
            <a href={href} target="_blank" rel="noopener noreferrer">
                {children}
            </a>
        );
    },

    // A fenced block arrives as <pre><code class="language-x">: draw it as a code block with a copy button.
    pre({ children }) {
        const code = Children.toArray(children).find(isValidElement) as ReactElement<{ className?: string; children?: ReactNode }> | undefined;
        const language = /language-(\S+)/.exec(code?.props.className ?? '')?.[1] ?? '';
        const text = String(code?.props.children ?? '').replace(/\n$/, '');

        return <CodeBlock language={language} text={text} />;
    },
};

const GFM = [remarkGfm];

/**
 * Where a link in synced text really points. A doc's `[phases](phases.md)` or
 * `#anchor` is written against the page it sits on at GitHub, so it is
 * resolved against that page's address; left as it is, it would open Donna.
 * Null when it can't be made into an http(s) address: the link is then drawn
 * as its words alone.
 */
export function resolveLink(href: string | undefined, base: string | undefined): string | null {
    if (href === undefined || href === '') {
        return null;
    }

    try {
        // An absolute address needs no base; anything else does, and throws without one.
        const resolved = base === undefined ? new URL(href) : new URL(href, base);

        return resolved.protocol === 'http:' || resolved.protocol === 'https:' ? resolved.href : null;
    } catch {
        return null;
    }
}

/**
 * What synced text is drawn with. A table gets a box of its own to scroll
 * sideways in, so a wide one never widens the page, and a link goes where it
 * goes on GitHub.
 */
function gfmComponents(base: string | undefined): Components {
    return {
        ...components,

        a({ href, children }) {
            const address = resolveLink(href, base);

            return address === null ? (
                <span>{children}</span>
            ) : (
                <a href={address} target="_blank" rel="noopener noreferrer">
                    {children}
                </a>
            );
        },

        table({ children }) {
            return (
                <div className="markdown__table">
                    <table>{children}</table>
                </div>
            );
        },
    };
}

/**
 * `gfm` adds what GitHub's markdown has and a chat reply doesn't need:
 * tables, task lists, strikethrough. It is for text synced from a repo (a
 * doc, an issue, a comment), where Orc's Decisions table and an issue's
 * checklist have to read as written. Its links are resolved against `base`
 * (see `resolveLink`). Either way raw HTML is dropped, so an HTML comment
 * never shows, and images are never loaded.
 */
export const Markdown = memo(function Markdown({
    text,
    gfm = false,
    base,
}: {
    text: string;
    gfm?: boolean;
    /** With `gfm`: the text's own address on GitHub, which its relative links are written against. */
    base?: string | null;
}) {
    const synced = useMemo(() => gfmComponents(base ?? undefined), [base]);

    return (
        <div className="markdown" data-gfm={gfm}>
            <ReactMarkdown components={gfm ? synced : components} disallowedElements={['img']} skipHtml remarkPlugins={gfm ? GFM : undefined}>
                {text}
            </ReactMarkdown>
        </div>
    );
});
