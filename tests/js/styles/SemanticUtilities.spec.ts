import { describe, expect, it } from 'vitest';

/**
 * The accent colour is only a scale (`accent-500`). Without a number the class generates nothing:
 * white text was left on no background at all, unseen on a white card (core#1207).
 */
const SOURCES = import.meta.glob<string>('../../../resources/js/**/*.{vue,ts}', {
    query: '?raw',
    import: 'default',
    eager: true,
});

const BARE_ACCENT =
    /(?<![\w-])(?:bg|text|border|ring|outline|divide|decoration|fill|stroke|accent|caret|from|via|to)-accent(?!-\d)\b/;

describe('semantic colour utilities', () => {
    it('never uses the accent colour without a number', () => {
        expect(Object.keys(SOURCES).length).toBeGreaterThan(5);

        const offenders = Object.entries(SOURCES)
            .filter(([, source]) => BARE_ACCENT.test(source))
            .map(([path]) => path);

        expect(offenders).toEqual([]);
        expect(BARE_ACCENT.test('class="text-white hover:bg-accent-hover"')).toBe(true);
        expect(BARE_ACCENT.test('class="bg-accent-500"')).toBe(false);
    });
});
