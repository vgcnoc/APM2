<script setup>
import { ref, computed, nextTick, onMounted, onBeforeUnmount } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useTheme, getThemeById } from '@/Composables/useTheme';

const page = usePage();
const {
    themes,
    activeThemeId,
    activeTheme,
    sidebarThemeId,
    companyDefaultThemeId,
    hasPersonalOverride,
    isDarkMode,
    isBlackSidebar,
    setTheme,
    setSidebarTheme,
    resetToCompanyDefault,
} = useTheme();

const isOpen = ref(false);
const dropdownRef = ref(null);
const menuPanelRef = ref(null);
const mobileShiftX = ref(0);

const clampMenuPosition = async () => {
    mobileShiftX.value = 0;
    await nextTick();
    const el = menuPanelRef.value;
    if (!el || typeof window === 'undefined') return;
    const rect = el.getBoundingClientRect();
    const margin = 12;
    if (rect.left < margin) {
        mobileShiftX.value = Math.round(margin - rect.left);
    } else if (rect.right > window.innerWidth - margin) {
        mobileShiftX.value = Math.round(window.innerWidth - margin - rect.right);
    }
};

const toggleDropdown = () => {
    isOpen.value = !isOpen.value;
    if (isOpen.value) {
        clampMenuPosition();
    }
};

const darkThemes = computed(() => themes.filter((t) => t.mode === 'dark'));
const lightThemes = computed(() => themes.filter((t) => t.mode === 'light'));
const companyDefaultThemeObj = computed(() => getThemeById(companyDefaultThemeId.value));

const canManageBranding = computed(() => {
    const user = page.props.auth?.user;
    if (!user) return false;
    const role = String(user.role || '').toLowerCase();
    if (['admin', 'super admin', 'superadmin', 'super-admin'].includes(role)) return true;
    const perms = Array.isArray(user.permissions) ? user.permissions : [];
    return perms.includes('menu_settings_branding');
});

function handleOutsideClick(e) {
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        isOpen.value = false;
    }
}

function handleKeydown(e) {
    if (e.key === 'Escape' && isOpen.value) {
        isOpen.value = false;
    }
}

function selectTheme(id) {
    setTheme(id, { persist: true });
    isOpen.value = false;
}

function selectSidebarMode(mode) {
    setSidebarTheme(mode, { persist: true });
}

function useCompanyDefault() {
    resetToCompanyDefault();
    isOpen.value = false;
}

onMounted(() => {
    document.addEventListener('click', handleOutsideClick);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleOutsideClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="dropdownRef" class="relative inline-block text-left">
        <button
            type="button"
            @click="toggleDropdown"
            class="theme-toggle inline-flex h-9 px-2.5 shrink-0 items-center justify-center gap-2 rounded-xl border transition-all cursor-pointer active:scale-95"
            :aria-expanded="isOpen"
            aria-haspopup="menu"
            :title="`Tema aktif: ${activeTheme.name} (${activeTheme.modeLabel})`"
            aria-label="Pilih tema tampilan aplikasi"
        >
            <!-- Mini Swatch -->
            <span
                class="w-4 h-4 rounded-full border shrink-0 flex items-center justify-center overflow-hidden shadow-2xs"
                :style="{
                    backgroundColor: activeTheme.preview.canvas,
                    borderColor: activeTheme.preview.accent,
                }"
            >
                <span
                    class="w-2 h-2 rounded-full"
                    :style="{ backgroundColor: activeTheme.preview.accent }"
                ></span>
            </span>

            <span class="hidden 2xl:inline text-[11px] font-bold max-w-[105px] truncate">
                {{ activeTheme.name }}
            </span>

            <svg
                class="w-3.5 h-3.5 opacity-60 transition-transform duration-150 shrink-0"
                :class="isOpen ? 'rotate-180' : ''"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
                aria-hidden="true"
            >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        <transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="transform scale-95 opacity-0"
            enter-to-class="transform scale-100 opacity-100"
            leave-active-class="transition duration-100 ease-in"
            leave-from-class="transform scale-100 opacity-100"
            leave-to-class="transform scale-95 opacity-0"
        >
            <div
                v-if="isOpen"
                ref="menuPanelRef"
                role="menu"
                class="absolute right-0 mt-2 w-[min(350px,calc(100vw-24px))] sm:w-[370px] origin-top-right rounded-2xl border shadow-2xl p-3 z-50"
                :style="{
                    backgroundColor: 'var(--ws-surface)',
                    borderColor: 'var(--ws-border)',
                    color: 'var(--ws-text)',
                    transform: mobileShiftX ? `translateX(${mobileShiftX}px)` : undefined,
                }"
            >
                <!-- Header -->
                <div
                    class="pb-2 mb-2.5 border-b flex items-center justify-between gap-2"
                    :style="{ borderColor: 'var(--ws-border)' }"
                >
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold truncate" :style="{ color: 'var(--ws-heading)' }">
                            🎨 Tema Tampilan ({{ themes.length }})
                        </p>
                        <p class="text-[10px] truncate" :style="{ color: 'var(--ws-muted)' }">
                            Pilih tema favorit untuk perangkat ini
                        </p>
                    </div>

                    <button
                        v-if="hasPersonalOverride || !isBlackSidebar"
                        type="button"
                        @click="useCompanyDefault"
                        class="px-2 py-1 rounded-lg text-[10px] font-bold border transition-colors cursor-pointer shrink-0"
                        :style="{
                            backgroundColor: 'var(--ws-subtle)',
                            borderColor: 'var(--ws-border)',
                            color: 'var(--ws-accent-text)',
                        }"
                        title="Ikuti tema default perusahaan"
                    >
                        Reset Default
                    </button>
                </div>

                <!-- Sidebar Appearance Switcher -->
                <div
                    class="mb-2.5 p-2 rounded-xl border"
                    :style="{
                        backgroundColor: 'var(--ws-subtle)',
                        borderColor: 'var(--ws-border)',
                    }"
                >
                    <p class="text-[10px] font-extrabold uppercase tracking-wider mb-1.5 px-0.5 flex items-center justify-between" :style="{ color: 'var(--ws-muted)' }">
                        <span>🧭 Gaya Sidebar</span>
                        <span class="text-[9px] font-semibold normal-case tracking-normal opacity-80">Default: Hitam</span>
                    </p>
                    <div class="grid grid-cols-2 gap-1.5">
                        <button
                            type="button"
                            @click="selectSidebarMode('black')"
                            class="flex items-center gap-2 px-2 py-1.5 rounded-lg text-left transition-all cursor-pointer border"
                            :style="{
                                backgroundColor: sidebarThemeId === 'black' ? 'var(--ws-accent-soft)' : 'var(--ws-surface)',
                                borderColor: sidebarThemeId === 'black' ? 'var(--ws-accent)' : 'var(--ws-border)',
                            }"
                        >
                            <span class="w-4 h-4 rounded-md bg-[#090b10] border border-white/25 shrink-0 shadow-xs"></span>
                            <div class="min-w-0 flex-1">
                                <span class="text-[10.5px] font-bold block truncate" :style="{ color: 'var(--ws-heading)' }">Hitam Eksekutif</span>
                                <span v-if="sidebarThemeId === 'black'" class="text-[8.5px] font-bold block leading-none" :style="{ color: 'var(--ws-accent-text)' }">✓ Aktif</span>
                            </div>
                        </button>
                        <button
                            type="button"
                            @click="selectSidebarMode('theme')"
                            class="flex items-center gap-2 px-2 py-1.5 rounded-lg text-left transition-all cursor-pointer border"
                            :style="{
                                backgroundColor: sidebarThemeId === 'theme' ? 'var(--ws-accent-soft)' : 'var(--ws-surface)',
                                borderColor: sidebarThemeId === 'theme' ? 'var(--ws-accent)' : 'var(--ws-border)',
                            }"
                        >
                            <span
                                class="w-4 h-4 rounded-md border shrink-0 shadow-xs"
                                :style="{
                                    backgroundColor: activeTheme?.preview?.canvas || '#ffffff',
                                    borderColor: activeTheme?.preview?.border || '#cbd5e1',
                                }"
                            ></span>
                            <div class="min-w-0 flex-1">
                                <span class="text-[10.5px] font-bold block truncate" :style="{ color: 'var(--ws-heading)' }">Ikuti Tema</span>
                                <span v-if="sidebarThemeId === 'theme'" class="text-[8.5px] font-bold block leading-none" :style="{ color: 'var(--ws-accent-text)' }">✓ Aktif</span>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Scrollable Theme Groups -->
                <div class="max-h-[65vh] overflow-y-auto space-y-3 pr-0.5" style="scrollbar-width: thin;">
                    <!-- Dark Themes -->
                    <div>
                        <p class="text-[10px] font-extrabold uppercase tracking-wider mb-1.5 px-0.5" :style="{ color: 'var(--ws-muted)' }">
                            🌙 Mode Gelap ({{ darkThemes.length }})
                        </p>
                        <div class="grid gap-1.5" :class="darkThemes.length === 1 ? 'grid-cols-1' : 'grid-cols-2'">
                            <button
                                v-for="t in darkThemes"
                                :key="t.id"
                                type="button"
                                role="menuitem"
                                @click="selectTheme(t.id)"
                                class="flex items-center gap-2 p-2 rounded-xl text-left transition-all cursor-pointer border"
                                :style="{
                                    backgroundColor: activeThemeId === t.id ? 'var(--ws-accent-soft)' : 'var(--ws-subtle)',
                                    borderColor: activeThemeId === t.id ? 'var(--ws-accent)' : 'var(--ws-border)',
                                }"
                            >
                                <span
                                    class="w-7 h-7 rounded-lg shrink-0 border flex items-center justify-center relative overflow-hidden"
                                    :style="{
                                        backgroundColor: t.preview.canvas,
                                        borderColor: t.preview.border,
                                    }"
                                >
                                    <span class="w-3 h-3 rounded-full" :style="{ backgroundColor: t.preview.accent }"></span>
                                    <span
                                        class="absolute bottom-0.5 right-0.5 w-1.5 h-1.5 rounded-full"
                                        :style="{ backgroundColor: t.preview.accent2 }"
                                    ></span>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1">
                                        <span class="text-[11px] font-bold truncate" :style="{ color: 'var(--ws-heading)' }">
                                            {{ t.name }}
                                        </span>
                                        <span v-if="t.id === companyDefaultThemeId" class="text-[9px] text-emerald-500 shrink-0" title="Default Perusahaan">★</span>
                                    </div>
                                    <span
                                        v-if="activeThemeId === t.id"
                                        class="text-[9px] font-bold block"
                                        :style="{ color: 'var(--ws-accent-text)' }"
                                    >
                                        ✓ Aktif
                                    </span>
                                </div>
                            </button>
                        </div>
                    </div>

                    <!-- Light Themes -->
                    <div>
                        <p class="text-[10px] font-extrabold uppercase tracking-wider mb-1.5 px-0.5" :style="{ color: 'var(--ws-muted)' }">
                            ☀️ Mode Terang ({{ lightThemes.length }})
                        </p>
                        <div class="grid grid-cols-2 gap-1.5">
                            <button
                                v-for="t in lightThemes"
                                :key="t.id"
                                type="button"
                                role="menuitem"
                                @click="selectTheme(t.id)"
                                class="flex items-center gap-2 p-2 rounded-xl text-left transition-all cursor-pointer border"
                                :style="{
                                    backgroundColor: activeThemeId === t.id ? 'var(--ws-accent-soft)' : 'var(--ws-subtle)',
                                    borderColor: activeThemeId === t.id ? 'var(--ws-accent)' : 'var(--ws-border)',
                                }"
                            >
                                <span
                                    class="w-7 h-7 rounded-lg shrink-0 border flex items-center justify-center relative overflow-hidden"
                                    :style="{
                                        backgroundColor: t.preview.canvas,
                                        borderColor: t.preview.border,
                                    }"
                                >
                                    <span class="w-3 h-3 rounded-full" :style="{ backgroundColor: t.preview.accent }"></span>
                                    <span
                                        class="absolute bottom-0.5 right-0.5 w-1.5 h-1.5 rounded-full"
                                        :style="{ backgroundColor: t.preview.accent2 }"
                                    ></span>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1">
                                        <span class="text-[11px] font-bold truncate" :style="{ color: 'var(--ws-heading)' }">
                                            {{ t.name }}
                                        </span>
                                        <span v-if="t.id === companyDefaultThemeId" class="text-[9px] text-emerald-500 shrink-0" title="Default Perusahaan">★</span>
                                    </div>
                                    <span
                                        v-if="activeThemeId === t.id"
                                        class="text-[9px] font-bold block"
                                        :style="{ color: 'var(--ws-accent-text)' }"
                                    >
                                        ✓ Aktif
                                    </span>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div
                    class="mt-2.5 pt-2 border-t flex items-center justify-between gap-2 text-[10px]"
                    :style="{ borderColor: 'var(--ws-border)', color: 'var(--ws-muted)' }"
                >
                    <span class="truncate">★ Default: <strong :style="{ color: 'var(--ws-heading)' }">{{ companyDefaultThemeObj.name }}</strong></span>
                    <Link
                        v-if="canManageBranding"
                        href="/settings/branding"
                        @click="isOpen = false"
                        class="font-bold whitespace-nowrap hover:underline shrink-0"
                        :style="{ color: 'var(--ws-accent-text)' }"
                    >
                        Galeri Tema →
                    </Link>
                </div>
            </div>
        </transition>
    </div>
</template>
