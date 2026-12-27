import { router } from '@inertiajs/vue3';
import es from '../../../lang/es.json';

// English text is the key, as in Laravel's __(), so English needs no file.
const messages: Record<string, Record<string, string>> = { es };

const locale = document.documentElement.lang;

export function t(key: string, params: Record<string, string> = {}): string {
    const message = messages[locale]?.[key] ?? key;

    return message.replace(
        /:([a-z]+)/gi,
        (match, name: string) => params[name] ?? match,
    );
}

/**
 * Texts are resolved once per page load, so a language change (for example,
 * when logging in) needs a full reload.
 */
export function reloadOnLocaleChange(): void {
    router.on('success', (event) => {
        if (event.detail.page.props.locale !== locale) {
            window.location.reload();
        }
    });
}
