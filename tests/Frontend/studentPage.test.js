import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isStudentColor, studentThemeStyle } from '../../resources/js/utils/studentPage.js';

const themes = {
    rose: { accent: '#e11d48', tint: '#fff1f2' },
    white: { accent: '#ffffff', tint: '#f8fafc' },
};

function contrastRatio(first, second) {
    const brightness = color => {
        const rgb = parseInt(color.slice(1), 16);
        return [16, 8, 0].reduce((sum, shift, index) => {
            const channel = ((rgb >> shift) & 255) / 255;
            const linear = channel > 0.04045 ? Math.pow((channel + 0.055) / 1.055, 2.4) : channel / 12.92;
            return sum + linear * [0.2126, 0.7152, 0.0722][index];
        }, 0) + 0.05;
    };
    const values = [brightness(first), brightness(second)];
    return Math.max(...values) / Math.min(...values);
}

for (const color of ['#ffffff', '#000000', '#ffff00', '#fefefe', '#777777', '#ff00ff', '#00ff00', '#0000ff', '#123abc', '#f97316', '#f59e0b', '#14b8a6']) {
    test(`custom colour ${color} is preserved while text and progress remain readable`, () => {
        const style = studentThemeStyle('rose', themes, color);

        assert.equal(style['--student-accent'], color);
        assert.equal(style['--student-progress'], color);
        assert.equal(style['--student-counter-accent'], color);
        assert.ok(contrastRatio(color, style['--student-on-accent']) >= 4.5);
        assert.ok(contrastRatio(style['--student-ink'], '#ffffff') >= 4.5);
        assert.ok(contrastRatio(style['--student-ink'], style['--student-tint']) >= 4.5);
        assert.ok(contrastRatio(style['--student-progress'], style['--student-progress-track']) >= 3);
        assert.ok(contrastRatio(style['--student-counter-accent'], style['--student-counter-track']) >= 3);
    });
}

test('preset colours and custom colours receive the same readable foreground handling', () => {
    const preset = studentThemeStyle('white', themes);
    const custom = studentThemeStyle('rose', themes, '#FFFFFF');

    assert.equal(preset['--student-accent'], '#ffffff');
    assert.equal(custom['--student-accent'], '#ffffff');
    assert.equal(preset['--student-on-accent'], '#000000');
    assert.equal(custom['--student-on-accent'], '#000000');
    assert.equal(preset['--student-tint'], '#f8fafc');
});

test('only opaque six-digit HEX colours are accepted and invalid values fall back safely', () => {
    for (const value of [null, {}, ['#123456'], '#fff', '#ffffff00', 'ffffff', 'red', '#123456;background:red', '#123456\n']) {
        assert.equal(isStudentColor(value), false);
        assert.equal(studentThemeStyle('unknown', themes, value)['--student-accent'], '#e11d48');
    }
    assert.equal(isStudentColor('#AbCd12'), true);
    assert.deepEqual(studentThemeStyle('unknown', {}), {});
});
