import { describe, expect, it } from 'vitest';
import coreEn from '@/locales/en';
import coreEs from '@/locales/es';
import moduleLocales from '../../resources/js/locales';

const sources = import.meta.glob<string>('../../resources/js/**/*.{vue,ts}', {
    query: '?raw',
    import: 'default',
    eager: true,
});

// The core's texts with the module's on top, as the site loads them
const messages: Record<string, Record<string, unknown>> = {
    es: { ...coreEs, ...moduleLocales.es },
    en: { ...coreEn, ...moduleLocales.en },
};

function textAt(locale: string, key: string): unknown {
    return key
        .split('.')
        .reduce<unknown>(
            (node, part) =>
                typeof node === 'object' && node !== null
                    ? (node as Record<string, unknown>)[part]
                    : undefined,
            messages[locale]
        );
}

/**
 * Every key the code names: what goes to `t()` or `$t()`, and any other quoted path that starts
 * where the texts do (keys kept in a constant). One built from a variable is left out.
 */
function usedKeys(): string[] {
    const keys = new Set<string>();

    for (const [path, source] of Object.entries(sources)) {
        if (path.includes('/locales/')) continue;

        for (const [, key] of source.matchAll(/(?<![\w.])\$?t\(\s*['"`]([\w.]+)['"`]/g)) {
            if (key !== undefined) keys.add(key);
        }
        for (const [, key, root] of source.matchAll(/['"`]((\w+)(?:\.\w+)+)['"`]/g)) {
            if (key !== undefined && root !== undefined && root in (messages.es ?? {})) {
                keys.add(key);
            }
        }
    }

    return [...keys].sort();
}

describe('the texts the components ask for', () => {
    it('finds the keys, those in a constant included', () => {
        expect(usedKeys()).toEqual(
            expect.arrayContaining([
                'common.cancel',
                'eventRegistrations.register',
                'eventRegistrationsCancellation.closed.eventEnded',
            ])
        );
    });

    it.each(['es', 'en'])('are all written in %s', (locale) => {
        const missing = usedKeys().filter((key) => typeof textAt(locale, key) !== 'string');

        // vue-i18n draws the key itself when there is no text for it
        expect(missing).toEqual([]);
    });
});
