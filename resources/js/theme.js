const storageKey = 'theme';
const root = document.documentElement;
const media = window.matchMedia('(prefers-color-scheme: dark)');

function stored() {
    try {
        return localStorage.getItem(storageKey);
    } catch {
        return null;
    }
}

function isDark() {
    const choice = stored();
    return choice ? choice === 'dark' : media.matches;
}

function apply(dark) {
    root.classList.toggle('dark', dark);
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute('aria-pressed', String(dark));
    });
}

export function initTheme() {
    apply(isDark());

    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-theme-toggle]')) {
            return;
        }
        const dark = !root.classList.contains('dark');
        try {
            localStorage.setItem(storageKey, dark ? 'dark' : 'light');
        } catch {
            // Storage can be blocked; the toggle still works for this page view.
        }
        apply(dark);
    });

    // Follow the operating system only while the user has not made a choice.
    media.addEventListener('change', () => {
        if (!stored()) {
            apply(media.matches);
        }
    });
}
