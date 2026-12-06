import { computed, ref } from 'vue';

export const THEME_STORAGE_KEY = 'apm_ui_theme';
export const FALLBACK_THEME_ID = 'arctic-clean';

export const AVAILABLE_THEMES = [
    // ── 6 MODE GELAP ──────────────────────────────────────────────────────
    {
        id: 'obsidian-cyber',
        name: 'Obsidian Cyber',
        mode: 'dark',
        modeLabel: 'Gelap',
        description: 'Default klasik NOC cyan elektrik',
        preview: {
            canvas: '#050a14',
            sidebar: '#0a1222',
            topbar: '#0c1629',
            card: '#0e192e',
            border: '#1a2f4d',
            accent: '#06b6d4',
            accent2: '#38bdf8',
            pill1: '#06b6d4',
            pill2: '#475569',
            pill3: '#334155',
            text: '#f1f7ff',
        },
    },
    {
        id: 'matrix-noc',
        name: 'Matrix NOC',
        mode: 'dark',
        modeLabel: 'Gelap',
        description: 'Hijau emerald tajam ala ruang NOC',
        preview: {
            canvas: '#04100a',
            sidebar: '#071b12',
            topbar: '#092217',
            card: '#0b2519',
            border: '#164530',
            accent: '#10b981',
            accent2: '#34d399',
            pill1: '#10b981',
            pill2: '#2d6a4f',
            pill3: '#1f4e3a',
            text: '#ecfdf5',
        },
    },
    {
        id: 'royal-purple',
        name: 'Royal Purple',
        mode: 'dark',
        modeLabel: 'Gelap',
        description: 'Ungu midnight & aksen emas mewah',
        preview: {
            canvas: '#0c0618',
            sidebar: '#150c29',
            topbar: '#190f30',
            card: '#1d1238',
            border: '#3b2469',
            accent: '#a855f7',
            accent2: '#f59e0b',
            pill1: '#c084fc',
            pill2: '#ca8a04',
            pill3: '#4c3575',
            text: '#f8f5ff',
        },
    },
    {
        id: 'carbon-amber',
        name: 'Carbon Amber',
        mode: 'dark',
        modeLabel: 'Gelap',
        description: 'Hangat & nyaman untuk shift malam',
        preview: {
            canvas: '#100c08',
            sidebar: '#1a140e',
            topbar: '#201810',
            card: '#241b12',
            border: '#453421',
            accent: '#f59e0b',
            accent2: '#fb923c',
            pill1: '#f59e0b',
            pill2: '#785a37',
            pill3: '#523e27',
            text: '#fef7ec',
        },
    },
    {
        id: 'stealth-crimson',
        name: 'Stealth Crimson',
        mode: 'dark',
        modeLabel: 'Gelap',
        description: 'Kontras taktis merah ruby gelap',
        preview: {
            canvas: '#120609',
            sidebar: '#1d0b10',
            topbar: '#240e14',
            card: '#281017',
            border: '#52202d',
            accent: '#f43f5e',
            accent2: '#fb7185',
            pill1: '#f43f5e',
            pill2: '#7f3548',
            pill3: '#572432',
            text: '#fff1f4',
        },
    },
    {
        id: 'midnight-cobalt',
        name: 'Midnight Cobalt',
        mode: 'dark',
        modeLabel: 'Gelap',
        description: 'Biru safir pekat & neon elektrik',
        preview: {
            canvas: '#060c1e',
            sidebar: '#0c1733',
            topbar: '#101e42',
            card: '#12224a',
            border: '#243e78',
            accent: '#3b82f6',
            accent2: '#60a5fa',
            pill1: '#60a5fa',
            pill2: '#36558f',
            pill3: '#253b66',
            text: '#eff6ff',
        },
    },

    // ── 6 MODE TERANG ─────────────────────────────────────────────────────
    {
        id: 'arctic-clean',
        name: 'Arctic Clean',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Putih bersih minimalis & biru laut',
        preview: {
            canvas: '#f1f6fb',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#d6e4f0',
            accent: '#0284c7',
            accent2: '#0ea5e9',
            pill1: '#0284c7',
            pill2: '#94a3b8',
            pill3: '#cbd5e1',
            text: '#0c1f33',
        },
    },
    {
        id: 'azure-ocean',
        name: 'Azure Ocean',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Biru korporat sejuk & elegan',
        preview: {
            canvas: '#ebf2ff',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#c7dbfa',
            accent: '#2563eb',
            accent2: '#3b82f6',
            pill1: '#2563eb',
            pill2: '#60a5fa',
            pill3: '#bfdbfe',
            text: '#0f1f44',
        },
    },
    {
        id: 'ivory-executive',
        name: 'Ivory Executive',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Kertas gading hangat anti-silau',
        preview: {
            canvas: '#f6f1e7',
            sidebar: '#fffdf9',
            topbar: '#fffdf9',
            card: '#fffdf9',
            border: '#ddd0ba',
            accent: '#4f46e5',
            accent2: '#d97706',
            pill1: '#4f46e5',
            pill2: '#d97706',
            pill3: '#d6c7b2',
            text: '#261d12',
        },
    },
    {
        id: 'emerald-breeze',
        name: 'Emerald Breeze',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Hijau mint segar & kontras modern',
        preview: {
            canvas: '#ecf9f2',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#bfe6d2',
            accent: '#059669',
            accent2: '#10b981',
            pill1: '#059669',
            pill2: '#6ee7b7',
            pill3: '#bbf7d0',
            text: '#072a1a',
        },
    },
    {
        id: 'lavender-mist',
        name: 'Lavender Mist',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Ungu pastel lembut & modern',
        preview: {
            canvas: '#f4efff',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#d9cbfa',
            accent: '#7c3aed',
            accent2: '#a855f7',
            pill1: '#7c3aed',
            pill2: '#c084fc',
            pill3: '#e9d5ff',
            text: '#201042',
        },
    },
    {
        id: 'slate-platinum',
        name: 'Slate Platinum',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Abu titanium profesional & tegas',
        preview: {
            canvas: '#eef2f6',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#cfd8e3',
            accent: '#334155',
            accent2: '#0f172a',
            pill1: '#334155',
            pill2: '#64748b',
            pill3: '#cbd5e1',
            text: '#0f172a',
        },
    },
];

export const VALID_THEME_IDS = AVAILABLE_THEMES.map((t) => t.id);
export const DARK_THEME_IDS = AVAILABLE_THEMES.filter((t) => t.mode === 'dark').map((t) => t.id);

export function isValidThemeId(id) {
    return typeof id === 'string' && VALID_THEME_IDS.includes(id);
}

export function getThemeById(id) {
    return AVAILABLE_THEMES.find((t) => t.id === id) || AVAILABLE_THEMES.find((t) => t.id === FALLBACK_THEME_ID);
}

function readInitialDefaultTheme() {
    if (typeof window !== 'undefined' && isValidThemeId(window.__APP_DEFAULT_THEME__)) {
        return window.__APP_DEFAULT_THEME__;
    }
    return FALLBACK_THEME_ID;
}

function readInitialActiveTheme() {
    if (typeof document !== 'undefined') {
        const attr = document.documentElement.getAttribute('data-theme');
        if (isValidThemeId(attr)) return attr;
    }
    return readInitialDefaultTheme();
}

const companyDefaultThemeId = ref(readInitialDefaultTheme());
const activeThemeId = ref(readInitialActiveTheme());
const personalThemeOverride = ref(null);
let initialized = false;

const activeTheme = computed(() => getThemeById(activeThemeId.value));
const isDarkMode = computed(() => activeTheme.value.mode === 'dark');
const hasPersonalOverride = computed(() => Boolean(personalThemeOverride.value));

function renderThemeToDom(themeId) {
    const resolved = getThemeById(themeId);
    activeThemeId.value = resolved.id;
    const dark = resolved.mode === 'dark';

    if (typeof document !== 'undefined') {
        const root = document.documentElement;
        root.setAttribute('data-theme', resolved.id);
        root.removeAttribute('data-bg-pattern');
        root.classList.toggle('dark', dark);
        root.style.colorScheme = dark ? 'dark' : 'light';
    }
}

function cleanupLegacyStorage() {
    if (typeof window === 'undefined') return;
    try {
        window.localStorage.removeItem('apm_theme');
        window.localStorage.removeItem('apm_bg_pattern');
    } catch {
        // Ignore storage restrictions
    }
}

export function initTheme(serverDefaultTheme = null) {
    if (typeof window === 'undefined') return;

    if (isValidThemeId(serverDefaultTheme)) {
        companyDefaultThemeId.value = serverDefaultTheme;
        window.__APP_DEFAULT_THEME__ = serverDefaultTheme;
    }

    if (!initialized) {
        initialized = true;
        cleanupLegacyStorage();

        try {
            const saved = window.localStorage.getItem(THEME_STORAGE_KEY);
            personalThemeOverride.value = isValidThemeId(saved) ? saved : null;
        } catch {
            personalThemeOverride.value = null;
        }

        window.addEventListener('storage', (event) => {
            if (event.key === THEME_STORAGE_KEY || event.key === null) {
                const next = isValidThemeId(event.newValue) ? event.newValue : null;
                personalThemeOverride.value = next;
                renderThemeToDom(next || companyDefaultThemeId.value);
            }
        });
    }

    renderThemeToDom(personalThemeOverride.value || companyDefaultThemeId.value);
}

export function applyTheme(serverDefaultTheme = null) {
    if (isValidThemeId(serverDefaultTheme)) {
        companyDefaultThemeId.value = serverDefaultTheme;
        if (typeof window !== 'undefined') {
            window.__APP_DEFAULT_THEME__ = serverDefaultTheme;
        }
    }
    if (!initialized) {
        initTheme(serverDefaultTheme);
        return;
    }
    renderThemeToDom(personalThemeOverride.value || companyDefaultThemeId.value);
}

export function setTheme(themeId, options = { persist: true }) {
    if (!isValidThemeId(themeId)) return;
    if (!initialized) initTheme();

    const shouldPersist = options?.persist !== false;
    if (shouldPersist) {
        personalThemeOverride.value = themeId;
        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, themeId);
        } catch {
            // Keep session choice
        }
    }
    renderThemeToDom(themeId);
}

export function commitCompanyDefaultTheme(themeId) {
    if (!isValidThemeId(themeId)) return;
    companyDefaultThemeId.value = themeId;
    personalThemeOverride.value = null;
    if (typeof window !== 'undefined') {
        window.__APP_DEFAULT_THEME__ = themeId;
        try {
            window.localStorage.removeItem(THEME_STORAGE_KEY);
        } catch {
            // Ignore storage error
        }
    }
    renderThemeToDom(themeId);
}

export function resetToCompanyDefault() {
    personalThemeOverride.value = null;
    if (typeof window !== 'undefined') {
        try {
            window.localStorage.removeItem(THEME_STORAGE_KEY);
        } catch {
            // Ignore storage error
        }
    }
    renderThemeToDom(companyDefaultThemeId.value);
}

export function toggleTheme() {
    const nextId = isDarkMode.value ? 'arctic-clean' : 'obsidian-cyber';
    setTheme(nextId, { persist: true });
}

export function useTheme() {
    return {
        themes: AVAILABLE_THEMES,
        activeThemeId,
        activeTheme,
        companyDefaultThemeId,
        hasPersonalOverride,
        isDarkMode,
        initTheme,
        applyTheme,
        setTheme,
        commitCompanyDefaultTheme,
        resetToCompanyDefault,
        toggleTheme,
    };
}
