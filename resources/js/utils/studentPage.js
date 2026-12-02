export function studentThemeStyle(theme, themes = {}) {
    const selected = themes[theme] || themes.rose;

    return selected ? {
        '--student-accent': selected.accent,
        '--student-tint': selected.tint,
    } : {};
}
