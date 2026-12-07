export function isStudentColor(value) {
    return typeof value === 'string' && value.length === 7 && /^#[0-9a-f]{6}$/i.test(value);
}

function colorChannels(color) {
    return color.slice(1).match(/../g).map(channel => parseInt(channel, 16));
}

function blendColor(color, target, amount) {
    return `#${colorChannels(color).map(channel => Math.round(channel + (target - channel) * amount)
        .toString(16).padStart(2, '0')).join('')}`;
}

function luminance(color) {
    const channels = colorChannels(color).map(channel => {
        const value = channel / 255;
        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    });

    return channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722;
}

function contrast(first, second) {
    const values = [luminance(first), luminance(second)].sort((a, b) => b - a);
    return (values[0] + 0.05) / (values[1] + 0.05);
}

function readableColor(color, backgrounds, target, minimumContrast) {
    let result = color;
    for (let step = 0; step < 32 && backgrounds.some(background => contrast(result, background) < minimumContrast); step++) {
        result = blendColor(result, target, 0.15);
    }
    return result;
}

export function studentThemeStyle(theme, themes = {}, customColor = null) {
    const selected = Object.hasOwn(themes, theme) ? themes[theme] : themes.rose;
    const accent = isStudentColor(customColor) ? customColor.toLowerCase() : selected?.accent;
    if (!isStudentColor(accent)) return {};

    const tint = !isStudentColor(customColor) && isStudentColor(selected?.tint)
        ? selected.tint : blendColor(accent, 255, 0.92);

    return {
        '--student-accent': accent,
        '--student-tint': tint,
        '--student-on-accent': contrast(accent, '#000000') >= contrast(accent, '#ffffff') ? '#000000' : '#ffffff',
        '--student-ink': readableColor(accent, ['#ffffff', tint], 0, 4.5),
        '--student-border': contrast(accent, '#ffffff') >= 1.5 ? accent : '#94a3b8',
        '--student-progress': accent,
        '--student-progress-track': contrast(accent, '#f1f5f9') >= 3 ? '#f1f5f9' : '#1e293b',
        '--student-counter-accent': accent,
        '--student-counter-track': contrast(accent, '#33202d') >= 3 ? '#33202d' : '#e2e8f0',
    };
}
