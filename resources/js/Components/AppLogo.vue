<template>
    <div class="flex items-center" :class="[isBlockLogo ? 'w-full' : 'w-auto shrink-0', justifyClass]">
        <!-- Logo from Settings (mengikuti Logo Perusahaan atau Logo Aplikasi) -->
        <img v-if="logoSrc && !imageError" 
             :src="logoSrc" 
             class="object-contain transition-all duration-300" 
             :class="[
                 sizeClasses,
                 isWhiteLogo ? 'brightness-0 invert drop-shadow-[0_2px_12px_rgba(255,255,255,0.35)]' : ''
             ]"
             :style="logoScaleStyle"
             :alt="displayName" 
             @error="handleImageError" />
             
        <!-- Default Fallback Logo (rendered as a single SVG jika belum ada logo yang diupload) -->
        <div v-else class="flex items-center" :class="[sidebarCollapsed ? 'justify-center w-full' : '']">
            <!-- Full Logo SVG for fallback -->
            <svg v-if="!sidebarCollapsed" :class="sizeClasses" class="text-cyan-400 dark:text-white transition-colors duration-200" viewBox="0 0 200 48" fill="none" xmlns="http://www.w3.org/2000/svg">
                <!-- Icon background -->
                <rect width="40" height="40" y="4" rx="10" fill="currentColor"/>
                <!-- Lightning Icon -->
                <path d="M22 14V7L13 18H20V25L29 14H22Z" fill="white" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                <!-- Text: Dynamic App/Company Name -->
                <text class="apm-brand-name transition-colors" :class="isWhiteLogo ? 'dark:fill-white' : ''" x="52" y="24" :fill="isWhiteLogo ? '#FFFFFF' : '#0F172A'" font-family="system-ui, sans-serif" font-size="17" font-weight="800">{{ displayName }}</text>
                <text v-if="displayName !== ''" class="transition-colors" :class="isWhiteLogo ? 'dark:fill-slate-200' : ''" x="52" y="38" :fill="isWhiteLogo ? '#E2E8F0' : '#475569'" font-family="system-ui, sans-serif" font-size="10" font-weight="700" letter-spacing="0.1em">OFFICIAL PORTAL</text>
            </svg>
            
            <!-- Icon-only SVG for collapsed sidebar -->
            <svg v-else :class="sizeClasses" class="text-cyan-400 dark:text-white transition-colors duration-200 max-w-[40px]" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect width="40" height="40" rx="10" fill="currentColor"/>
                <path d="M22 10V3L13 14H20V21L29 10H22Z" fill="white" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useTheme } from '@/Composables/useTheme';

const props = defineProps({
    sidebarCollapsed: {
        type: Boolean,
        default: false
    },
    // Used to adjust size in different contexts (sidebar vs header vs mobile vs navbar vs login vs register)
    context: {
        type: String,
        default: 'desktop' // desktop, mobile, tablet, login, navbar, register
    },
    preferCompanyLogo: {
        type: Boolean,
        default: false
    },
    white: {
        type: Boolean,
        default: false
    },
    forceLight: {
        type: Boolean,
        default: false
    },
    align: {
        type: String,
        default: null // 'center', 'start', 'end'
    }
});

const { isDarkMode } = useTheme();

const isBlockLogo = computed(() => props.sidebarCollapsed || props.context === 'desktop' || props.context === 'register');

const justifyClass = computed(() => {
    if (props.sidebarCollapsed) return 'justify-center';
    if (props.align === 'center') return 'justify-center';
    if (props.align === 'start' || props.align === 'left') return 'justify-start';
    if (props.align === 'end' || props.align === 'right') return 'justify-end';
    if (props.context === 'register') return 'justify-center';
    if (props.context === 'login' || props.context === 'navbar') return 'justify-start';

    const pos = page.props.app_logo_position || 'center';
    if (pos === 'left') return 'justify-start';
    if (pos === 'right') return 'justify-end';
    return 'justify-center';
});

const isWhiteLogo = computed(() => {
    if (props.forceLight) return false;
    if (props.white) return true;
    return isDarkMode.value;
});

const page = usePage();
const imageError = ref(false);

const handleImageError = () => {
    imageError.value = true;
};

// Prioritaskan logo perusahaan atau logo aplikasi sesuai preferensi konteks
const logoSrc = computed(() => {
    if (props.preferCompanyLogo) {
        return page.props.current_company?.logo_url || page.props.company_logo || page.props.app_logo || null;
    }
    return page.props.app_logo || page.props.current_company?.logo_url || page.props.company_logo || null;
});

const displayName = computed(() => {
    if (props.preferCompanyLogo) {
        return page.props.current_company?.brand_name || page.props.current_company?.name || page.props.company_name || page.props.app_name || 'ISP Manager';
    }
    return page.props.app_name || page.props.current_company?.brand_name || page.props.company_name || 'ISP Manager';
});

// Reset image error state if logo URL changes
watch([() => page.props.app_logo, () => page.props.company_logo, () => page.props.current_company?.logo_url], () => {
    imageError.value = false;
});

const logoScale = computed(() => {
    const raw = Number(page.props.app_logo_scale ?? 100);
    if (!Number.isFinite(raw)) return 100;
    return Math.max(50, Math.min(200, Math.round(raw)));
});

const logoScaleStyle = computed(() => {
    if (props.sidebarCollapsed) return undefined;
    let basePx = 42;
    if (props.context === 'mobile') basePx = 34;
    else if (props.context === 'tablet' || props.context === 'navbar') basePx = 38;
    else if (props.context === 'login') basePx = 44;
    else if (props.context === 'register') basePx = 54;

    const scaledPx = Math.round((basePx * logoScale.value) / 100);
    const isTopbar = props.context === 'navbar' || props.context === 'mobile' || props.context === 'tablet';
    return {
        height: `${scaledPx}px`,
        maxHeight: isTopbar ? '44px' : (props.context === 'login' ? '52px' : undefined),
        maxWidth: props.context === 'register' ? '100%' : (props.context === 'login' ? '220px' : '180px'),
        width: 'auto',
    };
});

// Calculate sizes for the uploaded image based on context and state
const sizeClasses = computed(() => {
    if (props.sidebarCollapsed) {
        return 'h-[32px] sm:h-[40px] max-w-[48px] w-auto px-1'; // Shrink when sidebar collapsed
    }
    if (props.context === 'navbar') {
        return 'w-auto max-w-[130px] sm:max-w-[175px] max-h-10 sm:max-h-11';
    }
    return 'w-auto max-w-full';
});

// Fallback sizes
const iconSizeClasses = computed(() => {
    switch (props.context) {
        case 'login':
        case 'register':
            return 'w-12 h-12 sm:w-14 sm:h-14';
        default:
            return 'w-9 h-9 sm:w-10 sm:h-10';
    }
});
const svgSizeClasses = computed(() => {
    switch (props.context) {
        case 'login':
        case 'register':
            return 'w-7 h-7 sm:w-8 sm:h-8';
        default:
            return 'w-5 h-5 sm:w-6 sm:h-6';
    }
});
const titleSizeClasses = computed(() => {
    switch (props.context) {
        case 'login':
        case 'register':
            return 'text-xl sm:text-2xl';
        default:
            return 'text-base sm:text-lg';
    }
});
const subtitleSizeClasses = computed(() => {
    switch (props.context) {
        case 'login':
        case 'register':
            return 'text-xs sm:text-sm';
        default:
            return 'text-[10px] sm:text-[11px]';
    }
});
</script>