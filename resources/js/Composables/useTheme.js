import { computed, ref } from 'vue';

export const THEME_STORAGE_KEY = 'apm_ui_theme';
export const SIDEBAR_THEME_STORAGE_KEY = 'apm_sidebar_theme';
export const DEFAULT_SIDEBAR_THEME = 'black';
export const FALLBACK_THEME_ID = 'arctic-clean';
export const VALID_SIDEBAR_THEMES = ['black', 'theme'];

export const LEGACY_REMOVED_DARK_THEME_IDS = [
    'obsidian-cyber',
    'matrix-noc',
    'royal-purple',
    'carbon-amber',
    'stealth-crimson',
];

export const AVAILABLE_THEMES = [
    // ── 1 MODE GELAP ──────────────────────────────────────────────────────
    {
        id: 'midnight-cobalt',
        name: 'Hitam Eksekutif',
        mode: 'dark',
        modeLabel: 'Gelap',
        description: 'Hitam obsidian pekat, korporat & elegan',
        preview: {
            canvas: '#050608',
            sidebar: '#0a0b0f',
            topbar: '#0e1015',
            card: '#14171f',
            border: '#2c303a',
            accent: '#71717a',
            accent2: '#e4e4e7',
            pill1: '#e4e4e7',
            pill2: '#71717a',
            pill3: '#27272a',
            text: '#f4f4f5',
        },
    },

    // ── 7 MODE TERANG (TENANG, EKSEKUTIF, ANTI-SILAU) ───────────────────
    {
        id: 'arctic-clean',
        name: 'Arctic Clean',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Alabaster bersih & aksen baja eksekutif',
        preview: {
            canvas: '#f5f6f8',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#e3e7ee',
            accent: '#2c445e',
            accent2: '#47627f',
            pill1: '#2c445e',
            pill2: '#7a8a9c',
            pill3: '#cfd6e0',
            text: '#1c2430',
        },
    },
    {
        id: 'azure-ocean',
        name: 'Azure Ocean',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Nordic slate sejuk & tenang',
        preview: {
            canvas: '#f3f5f9',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#dde3ee',
            accent: '#30496b',
            accent2: '#4a678d',
            pill1: '#30496b',
            pill2: '#7c92b0',
            pill3: '#d0dae8',
            text: '#1b2433',
        },
    },
    {
        id: 'ivory-executive',
        name: 'Ivory Executive',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Kertas gading hangat & perunggu redup',
        preview: {
            canvas: '#f6f3ed',
            sidebar: '#fffefd',
            topbar: '#fffefd',
            card: '#fffefd',
            border: '#e3dcd0',
            accent: '#5c4d3c',
            accent2: '#7d684f',
            pill1: '#5c4d3c',
            pill2: '#9a866e',
            pill3: '#dad0c0',
            text: '#2c2722',
        },
    },
    {
        id: 'emerald-breeze',
        name: 'Emerald Breeze',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Sage mineral & hijau pinus tenang',
        preview: {
            canvas: '#f3f6f4',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#dbe4df',
            accent: '#255346',
            accent2: '#386e5e',
            pill1: '#255346',
            pill2: '#6b9487',
            pill3: '#ceddd6',
            text: '#1c2824',
        },
    },
    {
        id: 'lavender-mist',
        name: 'Lavender Mist',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Kuarsa lembut & plum eksekutif',
        preview: {
            canvas: '#f5f4f8',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#e2dfec',
            accent: '#4e436b',
            accent2: '#685a8a',
            pill1: '#4e436b',
            pill2: '#8d81a8',
            pill3: '#d8d3e6',
            text: '#221f2e',
        },
    },
    {
        id: 'royal-violet',
        name: 'Royal Violet',
        mode: 'light',
        modeLabel: 'Terang',
        darkSidebar: true,
        description: 'Sidebar aubergine gelap & pearl tenang',
        preview: {
            canvas: '#f4f3f7',
            sidebar: '#171221',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#dedae8',
            accent: '#463a66',
            accent2: '#615385',
            pill1: '#5d507d',
            pill2: '#9a8eb8',
            pill3: '#cfc8e0',
            text: '#1f1a2c',
        },
    },
    {
        id: 'slate-platinum',
        name: 'Slate Platinum',
        mode: 'light',
        modeLabel: 'Terang',
        description: 'Abu titanium monokrom & tegas',
        preview: {
            canvas: '#f3f4f6',
            sidebar: '#ffffff',
            topbar: '#ffffff',
            card: '#ffffff',
            border: '#dde2e8',
            accent: '#222936',
            accent2: '#475569',
            pill1: '#222936',
            pill2: '#64748b',
            pill3: '#cfd5de',
            text: '#18202b',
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

function readInitialSidebarTheme() {
    if (typeof window === 'undefined') return DEFAULT_SIDEBAR_THEME;
    try {
        const saved = localStorage.getItem(SIDEBAR_THEME_STORAGE_KEY);
        if (saved && VALID_SIDEBAR_THEMES.includes(saved)) {
            return saved;
        }
    } catch (_) {}
    return DEFAULT_SIDEBAR_THEME;
}

const companyDefaultThemeId = ref(readInitialDefaultTheme());
const activeThemeId = ref(readInitialActiveTheme());
const sidebarThemeId = ref(readInitialSidebarTheme());
const personalThemeOverride = ref(null);
let initialized = false;

const activeTheme = computed(() => getThemeById(activeThemeId.value));
const isDarkMode = computed(() => activeTheme.value.mode === 'dark');
const isBlackSidebar = computed(() => sidebarThemeId.value === 'black');
const isDarkSidebar = computed(() => isBlackSidebar.value || Boolean(activeTheme.value?.darkSidebar || activeTheme.value?.mode === 'dark'));
const hasPersonalOverride = computed(() => Boolean(personalThemeOverride.value));

function renderThemeToDom(themeId, sidebarMode = sidebarThemeId.value) {
    const resolved = getThemeById(themeId);
    const resolvedSidebar = VALID_SIDEBAR_THEMES.includes(sidebarMode) ? sidebarMode : DEFAULT_SIDEBAR_THEME;
    activeThemeId.value = resolved.id;
    sidebarThemeId.value = resolvedSidebar;
    const dark = resolved.mode === 'dark';
    const darkSidebar = resolvedSidebar === 'black' || Boolean(resolved.darkSidebar || dark);

    if (typeof document !== 'undefined') {
        const root = document.documentElement;
        root.setAttribute('data-theme', resolved.id);
        root.setAttribute('data-sidebar-theme', resolvedSidebar);
        root.removeAttribute('data-bg-pattern');
        root.classList.toggle('dark', dark);
        root.classList.toggle('dark-sidebar', darkSidebar);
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
            if (saved && LEGACY_REMOVED_DARK_THEME_IDS.includes(saved)) {
                window.localStorage.setItem(THEME_STORAGE_KEY, 'midnight-cobalt');
                personalThemeOverride.value = 'midnight-cobalt';
            } else {
                personalThemeOverride.value = isValidThemeId(saved) ? saved : null;
                if (saved && !isValidThemeId(saved)) {
                    window.localStorage.removeItem(THEME_STORAGE_KEY);
                }
            }
        } catch {
            personalThemeOverride.value = null;
        }

        window.addEventListener('storage', (event) => {
            if (event.key === THEME_STORAGE_KEY || event.key === null) {
                const next = isValidThemeId(event.newValue) ? event.newValue : null;
                personalThemeOverride.value = next;
                renderThemeToDom(next || companyDefaultThemeId.value, sidebarThemeId.value);
            }
            if (event.key === SIDEBAR_THEME_STORAGE_KEY || event.key === null) {
                const nextSidebar = VALID_SIDEBAR_THEMES.includes(event.newValue) ? event.newValue : DEFAULT_SIDEBAR_THEME;
                renderThemeToDom(personalThemeOverride.value || companyDefaultThemeId.value, nextSidebar);
            }
        });
    }

    renderThemeToDom(personalThemeOverride.value || companyDefaultThemeId.value, sidebarThemeId.value);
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

export function setSidebarTheme(mode, options = { persist: true }) {
    const resolved = VALID_SIDEBAR_THEMES.includes(mode) ? mode : DEFAULT_SIDEBAR_THEME;
    if (!initialized) initTheme();

    const shouldPersist = options?.persist !== false;
    if (shouldPersist && typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(SIDEBAR_THEME_STORAGE_KEY, resolved);
        } catch {
            // Keep session choice
        }
    }
    renderThemeToDom(activeThemeId.value, resolved);
}

export function resetToCompanyDefault() {
    personalThemeOverride.value = null;
    if (typeof window !== 'undefined') {
        try {
            window.localStorage.removeItem(SIDEBAR_THEME_STORAGE_KEY);
            window.localStorage.removeItem(THEME_STORAGE_KEY);
        } catch {
            // Ignore storage error
        }
    }
    renderThemeToDom(companyDefaultThemeId.value, DEFAULT_SIDEBAR_THEME);
}

export function toggleTheme() {
    const nextId = isDarkMode.value ? 'arctic-clean' : 'midnight-cobalt';
    setTheme(nextId, { persist: true });
}

export function useTheme() {
    return {
        themes: AVAILABLE_THEMES,
        activeThemeId,
        activeTheme,
        sidebarThemeId,
        companyDefaultThemeId,
        hasPersonalOverride,
        isDarkMode,
        isBlackSidebar,
        isDarkSidebar,
        initTheme,
        applyTheme,
        setTheme,
        setSidebarTheme,
        commitCompanyDefaultTheme,
        resetToCompanyDefault,
        toggleTheme,
    };
}
