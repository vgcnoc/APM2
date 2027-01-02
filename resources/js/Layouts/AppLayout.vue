<template>
    <div class="apm-shell workspace-ui workspace-admin flex min-h-screen font-sans text-gray-900 dark:text-gray-100 transition-colors duration-200">
        <a href="#workspace-content" class="workspace-skip-link print:hidden">Langsung ke konten</a>
        <div v-show="mobileMenuOpen" class="fixed inset-0 bg-gray-900/50 backdrop-blur-[2px] z-40 lg:hidden transition-opacity" @click="mobileMenuOpen = false"></div>
        <aside
            :class="[
                'apm-sidebar apm-sidebar-lux fixed inset-y-0 left-0 z-50 flex flex-col border-r border-slate-200/80 dark:border-slate-800/80 bg-gradient-to-b from-white via-white to-slate-50/80 dark:from-[#0c1220] dark:via-[#0d1424] dark:to-[#0a101d] shadow-[4px_0_28px_rgba(15,23,42,0.04)] dark:shadow-[4px_0_32px_rgba(0,0,0,0.45)] transition-all duration-300 print:hidden',
                mobileMenuOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
                effectiveSidebarOpen ? 'w-72 lg:w-64' : 'w-72 lg:w-20'
            ]"
        >
            <!-- Logo & Brand Header -->
            <div class="workspace-brand flex items-center justify-between gap-2 px-4 py-3.5 border-b border-slate-200/75 dark:border-slate-800/80 shrink-0">
                <Link href="/" class="block flex-1 min-w-0 transition-transform hover:scale-[1.01] focus:outline-none">
                    <AppLogo :sidebar-collapsed="!effectiveSidebarOpen" context="desktop" :white="isDarkMode || isDarkSidebar" />
                </Link>
                <!-- Desktop Mini Collapse Toggle inside Header -->
                <button
                    v-if="effectiveSidebarOpen"
                    type="button"
                    @click="setSidebarOpen(false)"
                    class="hidden lg:flex w-7 h-7 items-center justify-center rounded-lg border border-slate-200/80 dark:border-slate-700/70 bg-slate-50/80 dark:bg-slate-800/60 text-slate-500 hover:text-indigo-600 dark:text-slate-400 dark:hover:text-indigo-300 hover:border-indigo-200 dark:hover:border-indigo-500/40 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/10 transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/40 cursor-pointer"
                    title="Ciutkan Sidebar (Ctrl+B)"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
                </button>
                <!-- Mobile Close Button -->
                <button 
                    @click="mobileMenuOpen = false" 
                    class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none"
                    title="Tutup Menu"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Mobile / Tablet Operational Quick Controls (GPS, On Duty, Company Switcher) -->
            <div v-if="effectiveSidebarOpen && (isEmployee || ($page.props.all_companies && $page.props.all_companies.length > 1))" class="lg:hidden px-3.5 pt-3 pb-1 shrink-0 space-y-2">
                <select
                    v-if="$page.props.all_companies && $page.props.all_companies.length > 1"
                    :value="$page.props.active_company_id || 'all'"
                    @change="switchCompanyHeader($event.target.value)"
                    class="w-full text-xs font-bold bg-white dark:bg-gray-800 border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-300 rounded-xl py-2 px-3 shadow-2xs focus:ring-2 focus:ring-indigo-500 cursor-pointer"
                    title="Beralih Tampilan Mitra / Holding"
                >
                    <option value="all">🏢 Semua Mitra (Holding)</option>
                    <option v-for="comp in $page.props.all_companies" :key="comp.id" :value="comp.id">
                        {{ comp.is_holding ? '⭐ ' + comp.name + ' (Pusat)' : '🏢 ' + comp.name }}
                    </option>
                </select>
                <div v-if="isEmployee" :class="['flex items-center justify-between gap-2 p-2 rounded-xl border', isDarkSidebar ? 'bg-white/[0.04] border-white/10' : 'bg-slate-50/90 dark:bg-slate-800/70 border-slate-200/80 dark:border-slate-700/70']">
                    <button
                        type="button"
                        @click="openGpsModal"
                        class="flex-1 min-w-0 flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                        :class="gpsActive
                            ? (isDarkSidebar ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30' : 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800')
                            : (isDarkSidebar ? 'bg-rose-500/15 text-rose-300 border-rose-500/30 animate-pulse' : 'bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border-rose-300 dark:border-rose-800 animate-pulse')"
                    >
                        <span class="w-2 h-2 rounded-full shrink-0" :class="gpsActive ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                        <span class="truncate">{{ gpsActive ? (gpsShortLocation || 'GPS Aktif') : 'Nyalakan GPS' }}</span>
                    </button>
                    <Link
                        href="/profile/toggle-duty"
                        method="post"
                        as="button"
                        @click="mobileMenuOpen = false"
                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-extrabold border transition shrink-0 cursor-pointer"
                        :class="$page.props.auth?.user?.is_on_duty
                            ? 'bg-emerald-600 text-white border-emerald-500/60'
                            : (isDarkSidebar ? 'bg-white/[0.08] text-slate-200 border-white/15 hover:bg-white/15' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700')"
                    >
                        {{ $page.props.auth?.user?.is_on_duty ? 'ON DUTY' : 'OFF DUTY' }}
                    </Link>
                </div>
            </div>

            <!-- Executive Command Search Bar -->
            <div v-if="effectiveSidebarOpen" class="px-3.5 pt-3 pb-2.5 shrink-0">
                <div class="relative group/search">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 group-focus-within/search:text-indigo-500 transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>
                    <input
                        ref="searchInputRef"
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari menu cepat..."
                        aria-label="Cari menu"
                        title="Cari menu (Ctrl+K atau /)"
                        class="w-full pl-8 pr-8 py-2 text-xs rounded-xl bg-slate-100/75 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/60 text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-400 dark:focus:border-indigo-400/70 focus:bg-white dark:focus:bg-slate-800/90 transition-all"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''"
                        class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 focus:outline-none cursor-pointer"
                        title="Bersihkan pencarian"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                    <kbd v-else class="lux-search-kbd absolute right-2 top-1/2 -translate-y-1/2 px-1.5 py-0.5 text-[10px] font-mono font-semibold text-slate-400 dark:text-slate-400 bg-white dark:bg-slate-900/90 border border-slate-200/90 dark:border-slate-700/80 rounded-md shadow-2xs pointer-events-none leading-none">
                        /
                    </kbd>
                </div>
            </div>
            <div v-else class="px-2 pt-3 pb-2 flex justify-center shrink-0">
                <button
                    type="button"
                    @click="focusSearch"
                    class="w-10 h-10 flex items-center justify-center text-slate-500 hover:text-indigo-600 dark:text-slate-400 dark:hover:text-indigo-300 hover:bg-indigo-50/80 dark:hover:bg-indigo-500/10 rounded-xl transition-all focus:outline-none cursor-pointer"
                    title="Cari Menu (Ctrl+K)"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </button>
            </div>

            <!-- Navigation Scroll Container -->
            <nav 
                ref="sidebarNav" 
                aria-label="Navigasi aplikasi"
                class="flex-1 overflow-y-auto overscroll-contain px-3 py-1.5 space-y-1 scrollbar-thin"
                @scroll.passive="saveScrollPosition"
            >
                <!-- SEARCH RESULTS VIEW (When User Types Search Query) -->
                <div v-if="isSearching" class="space-y-1 p-1">
                    <div class="flex items-center justify-between px-2 py-1 text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">
                        <span>Hasil Pencarian</span>
                        <span class="px-2 py-0.5 rounded-full bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 text-[10px] font-bold">{{ searchResults.length }}</span>
                    </div>

                    <div v-if="searchResults.length === 0" class="py-10 text-center text-slate-400">
                        <svg class="w-8 h-8 mx-auto mb-2 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <p class="text-xs font-semibold">Menu tidak ditemukan</p>
                        <p class="text-[10px] text-slate-400 mt-1">Coba kata kunci lain...</p>
                    </div>

                    <template v-for="(res, sidx) in searchResults" :key="sidx">
                        <Link
                            :href="res.href"
                            @click="mobileMenuOpen = false; searchQuery = ''"
                            class="flex items-center gap-2.5 p-2 rounded-xl transition-all group focus:outline-none"
                            :class="res.active ? 'bg-indigo-50/90 dark:bg-indigo-500/15 border border-indigo-200/80 dark:border-indigo-400/30 shadow-2xs' : 'hover:bg-slate-100/80 dark:hover:bg-slate-800/70'"
                        >
                            <div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconPaths[res.icon] || iconPaths['dashboard']"/>
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-semibold leading-tight" :class="res.active ? 'text-indigo-700 dark:text-indigo-300' : 'text-slate-800 dark:text-slate-100'">
                                    {{ res.label }}
                                </p>
                                <p class="text-[10px] text-slate-400 truncate mt-0.5">
                                    {{ formatGroupTitle(res.group) }} <span v-if="res.parentLabel">› {{ res.parentLabel }}</span>
                                </p>
                            </div>
                            <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-indigo-500 opacity-0 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </Link>
                    </template>
                </div>

                <!-- NORMAL CATEGORY HIERARCHY (Executive Accordion Style) -->
                <template v-else>
                    <div
                        v-for="(grp, gIdx) in structuredGroups"
                        :key="gIdx"
                        :class="[
                            'lux-group-card rounded-xl transition-all duration-200 border border-transparent',
                            effectiveSidebarOpen && !isGroupCollapsed(grp) ? 'bg-slate-50/70 dark:bg-white/[0.025] pb-1.5 mb-1.5 ring-1 ring-slate-200/60 dark:ring-white/[0.05]' : 'mb-0.5'
                        ]"
                    >
                        <!-- Executive Group Header (Accordion Toggle) -->
                        <div v-if="effectiveSidebarOpen">
                            <button
                                type="button"
                                @click.stop="toggleGroup(grp.label)"
                                :aria-expanded="!isGroupCollapsed(grp)"
                                :class="[
                                    'lux-group-btn w-full flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl group/grp text-left cursor-pointer select-none transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/40',
                                    !isGroupCollapsed(grp)
                                        ? 'text-slate-900 dark:text-white'
                                        : isGroupActive(grp)
                                            ? 'bg-indigo-50/70 dark:bg-indigo-500/10 text-indigo-800 dark:text-indigo-200'
                                            : 'text-slate-700 dark:text-slate-300 hover:bg-slate-100/80 dark:hover:bg-white/[0.04] hover:text-slate-950 dark:hover:text-white'
                                ]"
                                title="Klik untuk Ciutkan / Bentangkan Kategori"
                            >
                                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                    <span
                                        :class="[
                                            'lux-group-icon w-7 h-7 rounded-lg flex items-center justify-center shrink-0 transition-all duration-200',
                                            (!isGroupCollapsed(grp) || isGroupActive(grp))
                                                ? (isDarkSidebar
                                                    ? 'bg-white/[0.12] text-white border border-white/15 shadow-2xs'
                                                    : 'bg-slate-800 dark:bg-white/[0.12] text-white border border-slate-700/80 dark:border-white/15 shadow-2xs')
                                                : (isDarkSidebar
                                                    ? 'bg-white/[0.05] text-slate-300 border border-white/10 group-hover/grp:bg-white/[0.10] group-hover/grp:text-white group-hover/grp:border-white/15'
                                                    : 'bg-slate-100/90 dark:bg-slate-800/80 text-slate-500 dark:text-slate-400 border border-slate-200/80 dark:border-slate-700/60 group-hover/grp:bg-slate-200/70 dark:group-hover/grp:bg-white/10 group-hover/grp:text-slate-800 dark:group-hover/grp:text-white')
                                        ]"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconPaths[getGroupIcon(grp.label)] || iconPaths['dashboard']"/>
                                        </svg>
                                    </span>
                                    <span class="lux-group-label text-[12px] font-semibold tracking-[-0.01em] truncate">
                                        {{ formatGroupTitle(grp.label) }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <span
                                        :class="[
                                            'lux-group-count min-w-[20px] h-5 px-1.5 rounded-md inline-flex items-center justify-center text-[10px] font-semibold transition-colors',
                                            (!isGroupCollapsed(grp) || isGroupActive(grp))
                                                ? 'bg-indigo-100/80 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300'
                                                : 'bg-slate-100 dark:bg-slate-800/90 text-slate-500 dark:text-slate-400 group-hover/grp:bg-slate-200/70 dark:group-hover/grp:bg-slate-700/80 group-hover/grp:text-slate-700 dark:group-hover/grp:text-slate-200'
                                        ]"
                                    >
                                        {{ grp.items.length }}
                                    </span>
                                    <svg
                                        class="lux-group-chevron w-3.5 h-3.5 transition-transform duration-200 shrink-0"
                                        :class="isGroupCollapsed(grp) ? '-rotate-90 text-slate-400 dark:text-slate-500 group-hover/grp:text-slate-700 dark:group-hover/grp:text-slate-200' : 'rotate-0 text-indigo-600 dark:text-indigo-400'"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </div>
                            </button>
                        </div>
                        <div v-else class="my-2 border-t border-slate-200/70 dark:border-slate-800 mx-3"></div>

                        <!-- Group Items List (v-if agar grup tertutup tidak merender ratusan DOM node di setiap perpindahan menu) -->
                        <div
                            v-if="!effectiveSidebarOpen || !isGroupCollapsed(grp)"
                            :class="effectiveSidebarOpen ? 'space-y-0.5 mt-0.5 ml-[21px] mr-2 pl-2.5 border-l border-slate-200/90 dark:border-slate-700/70' : 'space-y-1 mt-0.5'"
                        >
                            <template v-for="(item, itemIdx) in grp.items" :key="itemIdx">
                                <!-- Direct Link Item -->
                                <Link
                                    v-if="item.type === 'link'"
                                    :href="item.href"
                                    :aria-label="item.label"
                                    :aria-current="item.active($page.url) ? 'page' : undefined"
                                    @click="mobileMenuOpen = false"
                                    @mouseenter="onFlyoutEnter(item, $event)"
                                    @mouseleave="onFlyoutLeave"
                                    :class="[
                                        'lux-nav-item flex items-center gap-2.5 rounded-lg transition-all duration-150 group relative focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/40',
                                        effectiveSidebarOpen ? 'px-2.5 py-1.5 text-[12px] font-medium' : 'justify-center p-2.5 mx-auto w-10 h-10 rounded-xl',
                                        item.active($page.url)
                                            ? 'lux-nav-active bg-gradient-to-r from-indigo-600 to-violet-600 text-white font-semibold shadow-sm shadow-indigo-500/20'
                                            : 'text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-white/[0.06] hover:text-slate-950 dark:hover:text-white'
                                    ]"
                                >
                                    <!-- Refined Icon Container -->
                                    <div
                                        :class="[
                                            'w-6 h-6 rounded-md flex items-center justify-center shrink-0 transition-colors duration-150',
                                            item.active($page.url)
                                                ? 'bg-white/15 text-white'
                                                : 'text-slate-400 dark:text-slate-400 group-hover:text-indigo-600 dark:group-hover:text-indigo-300'
                                        ]"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconPaths[item.icon] || iconPaths['dashboard']"/>
                                        </svg>
                                    </div>

                                    <span v-if="effectiveSidebarOpen" class="truncate flex-1 tracking-[-0.01em]">
                                        {{ item.label }}
                                    </span>

                                    <!-- Active Dot Indicator -->
                                    <span v-if="effectiveSidebarOpen && item.active($page.url)" class="w-1.5 h-1.5 rounded-full bg-white/90 shrink-0"></span>
                                </Link>

                                <!-- Dropdown Item -->
                                <div v-else-if="item.type === 'dropdown'" class="relative">
                                    <button
                                        type="button"
                                        @click.stop="handleToggleDropdown(item)"
                                        :aria-label="item.label"
                                        :aria-expanded="isDropdownOpen(item)"
                                        :data-active="item.active($page.url)"
                                        @mouseenter="onFlyoutEnter(item, $event)"
                                        @mouseleave="onFlyoutLeave"
                                        :class="[
                                            'lux-nav-item flex items-center gap-2.5 rounded-lg transition-all duration-150 w-full group relative text-left cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/40',
                                            effectiveSidebarOpen ? 'px-2.5 py-1.5 text-[12px] font-medium' : 'justify-center p-2.5 mx-auto w-10 h-10 rounded-xl',
                                            item.active($page.url)
                                                ? 'lux-nav-active bg-gradient-to-r from-indigo-600 to-violet-600 text-white font-semibold shadow-sm shadow-indigo-500/20'
                                                : 'text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-white/[0.06] hover:text-slate-950 dark:hover:text-white'
                                        ]"
                                    >
                                        <!-- Refined Icon Container -->
                                        <div
                                            :class="[
                                                'w-6 h-6 rounded-md flex items-center justify-center shrink-0 transition-colors duration-150',
                                                item.active($page.url)
                                                    ? 'bg-white/15 text-white'
                                                    : 'text-slate-400 dark:text-slate-400 group-hover:text-indigo-600 dark:group-hover:text-indigo-300'
                                            ]"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconPaths[item.icon] || iconPaths['dashboard']"/>
                                            </svg>
                                        </div>

                                        <span v-if="effectiveSidebarOpen" class="truncate flex-1 tracking-[-0.01em]">
                                            {{ item.label }}
                                        </span>

                                        <!-- Badge when collapsed but active child inside -->
                                        <span
                                            v-if="effectiveSidebarOpen && !isDropdownOpen(item) && item.active($page.url)"
                                            class="px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-white/20 text-white mr-0.5"
                                        >
                                            Aktif
                                        </span>

                                        <svg
                                            v-if="effectiveSidebarOpen"
                                            :class="[
                                                'w-3 h-3 shrink-0 transition-transform duration-200',
                                                item.active($page.url) ? 'text-white/90' : 'text-slate-400 dark:text-slate-500 group-hover:text-slate-700 dark:group-hover:text-slate-200',
                                                isDropdownOpen(item) ? 'rotate-90' : 'rotate-0'
                                            ]"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                        </svg>
                                    </button>

                                    <!-- Submenu Tree Guide (When Dropdown Open - lazy mount dengan v-if) -->
                                    <div
                                        v-if="effectiveSidebarOpen && isDropdownOpen(item)"
                                        class="mt-0.5 ml-4 pl-2.5 border-l border-slate-200/80 dark:border-slate-700/70 space-y-0.5"
                                    >
                                        <template v-for="(child, childIndex) in item.children" :key="childIndex">
                                            <Link
                                                v-if="isChildVisible(child)"
                                                :href="child.href"
                                                :aria-current="child.active($page.url) ? 'page' : undefined"
                                                @click="mobileMenuOpen = false"
                                                :class="[
                                                    'lux-sub-item flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-[11.5px] transition-all duration-150 relative group/sub focus:outline-none',
                                                    child.active($page.url)
                                                        ? 'lux-sub-active text-indigo-700 dark:text-indigo-300 bg-indigo-50/90 dark:bg-indigo-500/15 font-semibold'
                                                        : 'text-slate-600 dark:text-slate-400 hover:text-slate-950 dark:hover:text-white hover:bg-white dark:hover:bg-white/[0.05] font-medium'
                                                ]"
                                            >
                                                <span
                                                    class="w-1.5 h-1.5 rounded-full shrink-0 transition-all duration-200"
                                                    :class="child.active($page.url) ? 'bg-indigo-600 dark:bg-indigo-400 scale-110' : 'bg-slate-300 dark:bg-slate-600 group-hover/sub:bg-indigo-400'"
                                                ></span>
                                                <span class="truncate">{{ child.label }}</span>
                                            </Link>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </nav>

            <!-- Bottom Executive Profile Dock -->
            <div v-if="effectiveSidebarOpen" class="lux-sidebar-footer apm-sidebar-dock p-3 border-t border-slate-200/75 dark:border-slate-800/80 backdrop-blur-sm shrink-0" :class="isDarkSidebar ? 'bg-transparent' : 'bg-white/80 dark:bg-[#0b101d]/90'">
                <div class="lux-sidebar-dock flex items-center gap-2.5 px-2.5 py-2 rounded-xl bg-slate-50/90 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/60">
                    <!-- User Avatar -->
                    <div class="relative shrink-0">
                        <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-indigo-600 via-violet-600 to-purple-700 text-white flex items-center justify-center font-bold text-xs shadow-sm shadow-indigo-500/25">
                            {{ $page.props.auth?.user?.name?.charAt(0) || 'A' }}
                        </div>
                        <span :class="['absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 bg-emerald-500 border-2 rounded-full', isDarkSidebar ? 'border-[#0c0f16]' : 'border-white dark:border-slate-900']" title="Online"></span>
                    </div>

                    <!-- User Meta -->
                    <div class="min-w-0 flex-1">
                        <p class="lux-dock-name text-xs font-bold text-slate-900 dark:text-white truncate leading-tight">{{ $page.props.auth?.user?.name || 'Administrator' }}</p>
                        <div class="flex items-center gap-1.5 mt-0.5">
                            <span class="lux-dock-role text-[9.5px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded-md bg-indigo-500/10 dark:bg-indigo-400/15 text-indigo-700 dark:text-indigo-300 border border-indigo-500/20 truncate max-w-[90px] leading-none">
                                {{ $page.props.auth?.user?.role || 'Admin' }}
                            </span>
                            <span v-if="$page.props.auth?.user?.is_on_duty" class="text-[9px] font-bold text-emerald-500 dark:text-emerald-400">● ON</span>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="flex items-center gap-0.5 shrink-0">
                        <button
                            type="button"
                            @click="toggleTheme"
                            class="w-7 h-7 flex items-center justify-center text-slate-500 hover:text-amber-500 hover:bg-white dark:hover:bg-slate-700/80 rounded-lg transition-colors focus:outline-none cursor-pointer"
                            :title="isDarkMode ? 'Mode Terang' : 'Mode Gelap'"
                        >
                            <svg v-if="isDarkMode" class="w-3.5 h-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                            <svg v-else class="w-3.5 h-3.5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
                        </button>
                        <button
                            type="button"
                            @click="setSidebarOpen(false)"
                            class="hidden lg:flex w-7 h-7 items-center justify-center text-slate-500 hover:text-indigo-600 dark:hover:text-indigo-300 hover:bg-white dark:hover:bg-slate-700/80 rounded-lg transition-colors focus:outline-none cursor-pointer"
                            title="Ciutkan Sidebar"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Bottom Dock when Collapsed -->
            <div v-else :class="['lux-sidebar-footer p-2.5 border-t flex flex-col items-center gap-2 shrink-0', isDarkSidebar ? 'border-white/10 bg-transparent' : 'border-slate-200/75 dark:border-slate-800/80 bg-white/80 dark:bg-[#0b101d]/90']">
                <div class="relative cursor-pointer" :title="$page.props.auth?.user?.name">
                    <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-indigo-600 via-violet-600 to-purple-700 text-white flex items-center justify-center font-bold text-xs shadow-sm shadow-indigo-500/25">
                        {{ $page.props.auth?.user?.name?.charAt(0) || 'A' }}
                    </div>
                    <span :class="['absolute -bottom-0.5 -right-0.5 w-2 h-2 bg-emerald-500 border-2 rounded-full', isDarkSidebar ? 'border-[#090b10]' : 'border-white dark:border-slate-900']"></span>
                </div>
                <button
                    type="button"
                    @click="toggleTheme"
                    :class="['w-8 h-8 flex items-center justify-center rounded-lg transition-colors focus:outline-none cursor-pointer', isDarkSidebar ? 'text-slate-400 hover:text-amber-400 hover:bg-white/10' : 'text-slate-500 hover:text-amber-500 hover:bg-slate-100 dark:hover:bg-slate-800']"
                    :title="isDarkMode ? 'Mode Terang' : 'Mode Gelap'"
                >
                    <svg v-if="isDarkMode" class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                    <svg v-else :class="['w-4 h-4', isDarkSidebar ? 'text-slate-300' : 'text-slate-600']" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
                </button>
                <button
                    type="button"
                    @click="setSidebarOpen(true)"
                    :class="['hidden lg:flex w-8 h-8 items-center justify-center rounded-lg transition-colors focus:outline-none cursor-pointer', isDarkSidebar ? 'text-slate-400 hover:text-white hover:bg-white/10' : 'text-slate-500 hover:text-indigo-600 dark:hover:text-indigo-300 hover:bg-slate-100 dark:hover:bg-slate-800']"
                    title="Bentangkan Sidebar"
                >
                    <svg class="w-4 h-4 rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
                </button>
            </div>
        </aside>

        <!-- Collapsed Sidebar Floating Flyout Menu (Teleported to Body for zero clipping) -->
        <Teleport to="body">
            <div
                v-if="!sidebarOpen && hoveredFlyout"
                :class="[
                    'workspace-flyout fixed z-[9999] w-64 backdrop-blur-xl border rounded-2xl shadow-2xl p-3 animate-fade-in-up',
                    isDarkSidebar
                        ? 'bg-[#0b0e15]/95 border-white/15 shadow-black/70 text-slate-100'
                        : 'bg-white/95 dark:bg-slate-900/95 border-slate-200 dark:border-slate-800'
                ]"
                :style="{ top: hoveredFlyout.top + 'px', left: '84px' }"
                @mouseenter="cancelFlyoutLeave"
                @mouseleave="onFlyoutLeave"
            >
                <!-- Flyout Header -->
                <div :class="['flex items-center gap-2.5 pb-2.5 mb-2 border-b', isDarkSidebar ? 'border-white/10' : 'border-slate-100 dark:border-slate-800']">
                    <div :class="['w-8 h-8 rounded-xl flex items-center justify-center shrink-0 text-white font-bold shadow-sm', themeMap[hoveredFlyout.theme || 'blue']?.activeBg || 'bg-blue-600']">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconPaths[hoveredFlyout.item.icon] || iconPaths['dashboard']"/>
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p :class="['text-xs font-bold truncate', isDarkSidebar ? 'text-white' : 'text-slate-900 dark:text-white']">{{ hoveredFlyout.item.label }}</p>
                        <span class="text-[10px] uppercase tracking-wider font-semibold text-slate-400">Pintasan Menu</span>
                    </div>
                </div>

                <!-- If Direct Link -->
                <Link 
                    v-if="hoveredFlyout.item.type === 'link'"
                    :href="hoveredFlyout.item.href"
                    :class="[
                        'flex items-center justify-between px-3 py-2 rounded-xl text-xs font-semibold transition-all',
                        isDarkSidebar ? 'text-slate-200 hover:bg-white/10 hover:text-white' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800'
                    ]"
                    @click="hoveredFlyout = null"
                >
                    <span>Buka Halaman</span>
                    <svg :class="['w-4 h-4 stroke-[2.5]', isDarkSidebar ? 'text-slate-300' : 'text-slate-700 dark:text-slate-200']" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                </Link>

                <!-- If Dropdown with Submenus -->
                <div v-else-if="hoveredFlyout.item.type === 'dropdown'" class="space-y-1 max-h-72 overflow-y-auto overscroll-contain pr-1" style="scrollbar-width: thin;">
                    <template v-for="(child, ci) in hoveredFlyout.item.children" :key="ci">
                        <Link
                            v-if="isChildVisible(child)"
                            :href="child.href"
                            class="flex items-center justify-between px-3 py-2 rounded-xl text-xs transition-all"
                            :class="child.active($page.url)
                                ? (isDarkSidebar ? 'bg-white/10 text-white font-bold shadow-[inset_2px_0_0_var(--ws-accent)]' : 'bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 font-bold')
                                : (isDarkSidebar ? 'text-slate-300 hover:bg-white/[0.07] hover:text-white font-semibold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800/80 hover:text-slate-900 dark:hover:text-white font-semibold')"
                            @click="hoveredFlyout = null"
                        >
                            <div class="flex items-center gap-2 truncate">
                                <span class="w-1.5 h-1.5 rounded-full" :class="child.active($page.url) ? (isDarkSidebar ? 'bg-indigo-400' : 'bg-blue-600 dark:bg-blue-400') : (isDarkSidebar ? 'bg-slate-500' : 'bg-slate-400 dark:bg-slate-500')"></span>
                                <span class="truncate">{{ child.label }}</span>
                            </div>
                            <svg :class="['w-3.5 h-3.5 shrink-0 stroke-[2.5]', isDarkSidebar ? 'text-slate-400' : 'text-slate-700 dark:text-slate-200']" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                        </Link>
                    </template>
                </div>
            </div>
        </Teleport>

        <!-- Main Content -->
        <main
            :class="['flex-1 transition-all duration-300 min-w-0 flex flex-col print:m-0 print:p-0 print:ml-0', sidebarOpen ? 'lg:ml-64' : 'lg:ml-20']"
        >
            <!-- Top Bar -->
            <header class="apm-topbar sticky top-0 z-30 bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-800 px-3 sm:px-6 py-3 sm:py-4 shadow-sm dark:shadow-gray-950/40 flex items-center justify-between gap-2 sm:gap-4 print:hidden transition-colors duration-200">
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                    <button @click="mobileMenuOpen = true" aria-label="Buka menu utama" :aria-expanded="mobileMenuOpen" class="lg:hidden p-2 -ml-1 sm:-ml-2 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 rounded-xl shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>
                    <div class="min-w-0 flex-1 workspace-page-heading">
                        <p class="workspace-eyebrow">{{ $page.props.current_company?.name || $page.props.company_name || 'VIRUZS' }} <span>/</span> Ruang kerja</p>
                        <h2 class="text-base sm:text-xl font-bold text-gray-900 dark:text-white truncate">{{ title }}</h2>
                        <p v-if="subtitle" class="text-xs sm:text-sm font-semibold text-slate-700 dark:text-slate-200 mt-0.5 truncate">{{ subtitle }}</p>
                    </div>
                </div>
                    <div class="flex items-center gap-1.5 sm:gap-2.5 shrink-0">
                        <!-- Live Asia/Jakarta Clock (Executive Monochrome Topbar Style) -->
                        <div class="hidden xl:flex flex-col items-end pr-2.5 border-r border-slate-200/80 dark:border-slate-800 leading-tight select-none">
                            <span class="text-[9.5px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-400">Asia/Jakarta</span>
                            <span class="text-[11.5px] font-semibold font-mono text-slate-700 dark:text-slate-200 tabular-nums">{{ liveClockText }}</span>
                        </div>

                        <!-- Company Switcher for Super Admin Holding -->
                        <div v-if="$page.props.all_companies && $page.props.all_companies.length > 1" class="hidden sm:flex items-center">
                            <select 
                                :value="$page.props.active_company_id || 'all'" 
                                @change="switchCompanyHeader($event.target.value)"
                                class="text-xs font-semibold bg-white dark:bg-gray-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 rounded-xl py-1.5 pl-2.5 pr-8 shadow-2xs hover:bg-slate-50 focus:ring-2 focus:ring-slate-400/30 cursor-pointer max-w-[160px] lg:max-w-none"
                                title="Beralih Tampilan Mitra / Holding"
                            >
                                <option value="all">🏢 Semua Mitra (Holding)</option>
                                <option v-for="comp in $page.props.all_companies" :key="comp.id" :value="comp.id">
                                    {{ comp.is_holding ? '⭐ ' + comp.name + ' (Pusat)' : '🏢 ' + comp.name }}
                                </option>
                            </select>
                        </div>
                        <div v-else-if="$page.props.current_company && !$page.props.current_company.is_holding" class="hidden lg:flex items-center">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-200 border border-slate-200/90 dark:border-slate-700 shadow-2xs">
                                🏢 {{ $page.props.current_company.name }}
                            </span>
                        </div>

                        <!-- Theme Switcher (12 Premium Themes) -->
                        <ThemeToggle />

                        <!-- Compact Mobile GPS Status Indicator (< sm) -->
                        <button
                            v-if="$page.props.auth?.user?.role !== 'customer'"
                            type="button"
                            @click="openGpsModal"
                            class="sm:hidden inline-flex items-center justify-center w-9 h-9 rounded-xl border transition cursor-pointer shrink-0"
                            :class="gpsActive
                                ? 'bg-slate-50 dark:bg-slate-800/70 text-emerald-700 dark:text-emerald-400 border-slate-200 dark:border-slate-700'
                                : 'bg-rose-50/70 dark:bg-rose-950/30 text-rose-700 dark:text-rose-400 border-rose-200/80 dark:border-rose-900/60'"
                            :title="gpsActive ? (gpsLocationName || 'GPS Aktif') : 'GPS Mati - Ketuk untuk mengaktifkan'"
                        >
                            <span class="w-2 h-2 rounded-full" :class="gpsActive ? 'bg-emerald-500' : 'bg-rose-500 animate-pulse'"></span>
                        </button>

                        <!-- Live GPS Badge for Employees (Tablet / Desktop) -->
                        <div v-if="$page.props.auth?.user?.role !== 'customer'" class="hidden sm:flex items-center">
                            <button 
                                type="button" 
                                @click="openGpsModal"
                                class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border transition shadow-2xs cursor-pointer"
                                :class="gpsActive 
                                    ? 'bg-slate-50/90 dark:bg-slate-800/70 text-slate-700 dark:text-slate-200 border-slate-200/90 dark:border-slate-700 hover:bg-slate-100' 
                                    : 'bg-rose-50/75 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 border-rose-200/80 dark:border-rose-900/60 hover:bg-rose-100/70'"
                                :title="gpsLocationName ? `Lokasi: ${gpsLocationName} (Akurasi: ±${gpsAccuracy || 0}m)` : 'GPS belum aktif, klik untuk nyalakan'"
                            >
                                <span class="w-2 h-2 rounded-full shrink-0" :class="gpsActive ? 'bg-emerald-500' : 'bg-rose-500 animate-pulse'"></span>
                                <span class="hidden lg:inline max-w-[140px] truncate">{{ gpsActive ? (gpsShortLocation || 'GPS Aktif') : 'GPS Mati (Wajib)' }}</span>
                                <span class="lg:hidden">{{ gpsActive ? 'GPS' : 'GPS Off' }}</span>
                            </button>
                        </div>

                        <!-- On Duty Toggle -->
                        <div v-if="$page.props.auth?.user?.role !== 'customer'" class="hidden sm:flex items-center gap-1.5 lg:gap-2">
                            <span class="hidden xl:inline text-[11px] font-semibold tracking-wide" :class="$page.props.auth?.user?.is_on_duty ? 'text-slate-700 dark:text-slate-200' : 'text-slate-400'">
                                {{ $page.props.auth?.user?.is_on_duty ? 'ON DUTY' : 'OFF DUTY' }}
                            </span>
                            <Link href="/profile/toggle-duty" method="post" as="button" class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none shrink-0" :class="$page.props.auth?.user?.is_on_duty ? 'bg-emerald-600' : 'bg-gray-200 dark:bg-gray-700'" :title="$page.props.auth?.user?.is_on_duty ? 'ON DUTY (Klik untuk ubah)' : 'OFF DUTY (Klik untuk ubah)'">
                                <span class="apm-switch-thumb inline-block h-4 w-4 transform rounded-full bg-white transition-transform shadow-2xs" :class="$page.props.auth?.user?.is_on_duty ? 'translate-x-6' : 'translate-x-1'"></span>
                            </Link>
                        </div>
                        <!-- User Menu -->
                        <div class="flex items-center gap-2 sm:gap-3 pl-2 sm:pl-3 lg:pl-4 border-l border-gray-200 dark:border-gray-800">
                            <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-slate-900 dark:bg-zinc-800 ring-1 ring-slate-900/10 dark:ring-white/15 flex items-center justify-center text-xs sm:text-sm font-bold text-white dark:text-zinc-100 shrink-0 shadow-2xs">
                                {{ $page.props.auth?.user?.name?.charAt(0) || 'A' }}
                            </div>
                            <div v-if="sidebarOpen" class="hidden lg:block">
                                <p class="text-sm font-bold text-gray-900 dark:text-gray-100 leading-tight max-w-[140px] truncate">{{ $page.props.auth?.user?.name || 'Admin' }}</p>
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 capitalize mt-0.5">{{ $page.props.auth?.user?.role || 'admin' }}</p>
                            </div>
                            <Link href="/logout" method="post" as="button" class="p-2 text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/40 rounded-lg transition-colors shrink-0" title="Logout">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            </Link>
                        </div>
                    </div>
            </header>

            <!-- Data Masking Preview Mode Ambient Banner (Super Admin) -->
            <div v-if="$page.props.dataMasking?.preview_mode" class="mx-3 sm:mx-6 mt-4 print:hidden">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 sm:px-5 rounded-2xl bg-gradient-to-r from-amber-500 to-amber-600 text-white shadow-lg border border-amber-400/40 animate-fade-in-up">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="text-xl shrink-0">👁️</span>
                        <div class="text-xs leading-tight">
                            <span class="font-black uppercase tracking-wide">Mode Simulasi Pratinjau Tersamar Aktif:</span>
                            <span class="opacity-95 ml-1">Data pelanggan, tagihan, dan laporan dibatasi sesuai kalkulator target omset.</span>
                        </div>
                    </div>
                    <Link 
                        href="/settings/data-masking/toggle-preview" 
                        method="post" 
                        as="button"
                        preserve-scroll
                        class="px-4 py-2 rounded-xl bg-white text-amber-950 font-black text-xs hover:bg-amber-50 transition-all shrink-0 active:scale-95 shadow-sm text-center">
                        ✕ Tutup Pratinjau (Data Asli 100%)
                    </Link>
                </div>
            </div>

            <!-- Flash Messages -->
            <div v-if="$page.props.flash?.success" class="mx-3 sm:mx-6 mt-4 print:hidden">
                <div class="flex items-center gap-3 p-3.5 sm:p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 dark:text-emerald-400 animate-fade-in-up">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="text-xs sm:text-sm font-semibold">{{ $page.props.flash.success }}</span>
                </div>
            </div>
            <div v-if="$page.props.flash?.error" class="mx-3 sm:mx-6 mt-4 print:hidden">
                <div class="flex items-center gap-3 p-3.5 sm:p-4 rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-600 dark:text-rose-400 animate-fade-in-up">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="text-xs sm:text-sm font-semibold">{{ $page.props.flash.error }}</span>
                </div>
            </div>

            <!-- Page Content -->
            <div id="workspace-content" tabindex="-1" :class="[fullBleed ? 'workspace-full-bleed p-0 flex-1 w-full max-w-full min-w-0 flex flex-col overflow-hidden' : 'workspace-content p-3 sm:p-6 lg:p-8 flex-1 w-full max-w-full min-w-0 overflow-x-clip print:p-0 print:overflow-visible']">
                <slot />
            </div>

            <!-- MODAL MANDATORY GPS KARYAWAN -->
            <div v-if="showGpsModal && isEmployee" class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-gray-900/75 backdrop-blur-xs">
                <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-2xl max-w-md w-full border border-gray-100 dark:border-slate-800 overflow-hidden text-center p-6 animate-scale-in">
                    <div class="w-16 h-16 rounded-2xl bg-amber-100 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center mx-auto mb-3 text-3xl shadow-inner">
                        🛰️
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-700">
                        Kebijakan Operasional Karyawan
                    </span>
                    <h3 class="text-base font-black text-gray-900 dark:text-white mt-2 mb-1">
                        Wajib Menyalakan GPS Lokasi
                    </h3>
                    <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed mb-4">
                        Halo <b>{{ $page.props.auth?.user?.name }}</b>, sebagai karyawan yang sedang bertugas, Anda diwajibkan mengaktifkan izin GPS pada perangkat Anda untuk memverifikasi lokasi kerja selama menggunakan aplikasi.
                    </p>

                    <div v-if="gpsErrorMessage" class="p-3 mb-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-left text-xs text-rose-700 dark:text-rose-300">
                        <div class="font-bold flex items-center gap-1.5 mb-1">
                            <span>⚠️ Kendala Akses GPS:</span>
                        </div>
                        <p>{{ gpsErrorMessage }}</p>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">
                            Tips: Klik ikon gembok / perizinan di sebelah address bar browser, ubah <b>Lokasi</b> ke <b>Izinkan (Allow)</b>.
                        </p>
                    </div>

                    <div class="flex flex-col gap-2">
                        <button 
                            type="button" 
                            @click="requestGpsLocation(true)"
                            :disabled="isGpsLoading"
                            class="w-full py-2.5 px-4 rounded-xl font-bold text-xs bg-indigo-600 hover:bg-indigo-700 text-white shadow-md transition flex items-center justify-center gap-2 cursor-pointer disabled:opacity-75"
                        >
                            <span v-if="isGpsLoading" class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                            <span>{{ isGpsLoading ? 'Mendeteksi Lokasi...' : '🛰️ Izinkan & Aktifkan GPS Sekarang' }}</span>
                        </button>
                        <button 
                            type="button" 
                            @click="showGpsModal = false"
                            class="w-full py-2 px-4 rounded-xl font-bold text-xs bg-gray-100 hover:bg-gray-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-gray-600 dark:text-gray-300 transition cursor-pointer"
                        >
                            Tutup Sementara
                        </button>
                    </div>
                </div>
            </div>

            <!-- In-App Notification Toast GPS Aktif -->
            <div v-if="gpsToastMessage" class="fixed bottom-4 right-3 left-3 sm:left-auto sm:bottom-5 sm:right-5 z-[9999] sm:max-w-sm bg-gray-900 dark:bg-slate-800 text-white p-3.5 rounded-2xl shadow-2xl border border-gray-700 dark:border-slate-700 flex items-start gap-3 animate-slide-up">
                <div class="w-8 h-8 rounded-xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center shrink-0 text-base">
                    📍
                </div>
                <div class="flex-1 text-xs">
                    <div class="font-extrabold text-emerald-400 flex items-center justify-between">
                        <span>GPS Aktif & Terdeteksi</span>
                        <button @click="gpsToastMessage = ''" class="text-gray-400 hover:text-white cursor-pointer">✕</button>
                    </div>
                    <p class="text-gray-200 dark:text-gray-300 mt-0.5 leading-snug">{{ gpsToastMessage }}</p>
                </div>
            </div>

            <!-- Application Footer -->
            <footer v-if="!fullBleed" class="workspace-footer mt-auto py-3.5 px-4 sm:px-6 lg:px-8 border-t border-slate-200/80 dark:border-slate-800/80 bg-white dark:bg-slate-900 text-xs text-slate-500 dark:text-slate-400 print:hidden transition-colors">
                <div class="flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left">
                    <p class="font-medium">
                        Copyright {{ new Date().getFullYear() }} &copy; <span class="font-extrabold text-slate-800 dark:text-slate-100 tracking-tight">VIRUZS</span> - Smart Billing, Smarter Business.
                    </p>
                    <div class="flex items-center gap-3 text-[11px] text-slate-400 dark:text-slate-500">
                        <span>v2.0</span>
                        <span>·</span>
                        <span class="inline-flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400 font-medium">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            Sistem Aktif
                        </span>
                    </div>
                </div>
            </footer>
        </main>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Link, usePage, router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLogo from '@/Components/AppLogo.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { useTheme } from '@/Composables/useTheme';
import { usePermission } from '@/Composables/usePermission';
import { useSidebarState } from '@/Composables/useSidebarState';
import {
    cachedGpsActive,
    cachedGpsLocationName,
    cachedGpsAccuracy,
    isGpsRecentlyVerified,
    markGpsVerified,
    markGpsOffline,
    isGpsPermissionInitialized,
    markGpsPermissionInitialized,
    ensureGpsHeartbeat,
} from '@/Composables/useGpsSessionCache';

defineProps({
    title: { type: String, default: 'Dashboard' },
    subtitle: { type: String, default: '' },
    fullBleed: { type: Boolean, default: false },
});

const page = usePage();
const { can, hasRole } = usePermission();
// State sidebar disimpan di level modul (bertahan antar perpindahan halaman)
const {
    sidebarOpen,
    openDropdowns,
    collapsedGroups,
    scrollTop: sidebarScrollTop,
    setSidebarOpen,
    toggleDropdown,
    ensureDropdownOpen,
    toggleGroup,
    ensureGroupOpen,
    saveScrollTop,
} = useSidebarState();
const mobileMenuOpen = ref(false);
const isDesktopViewport = ref(typeof window !== 'undefined' ? window.innerWidth >= 1024 : true);
const effectiveSidebarOpen = computed(() => !isDesktopViewport.value || sidebarOpen.value);
const sidebarNav = ref(null);
const searchInputRef = ref(null);
const searchQuery = ref('');

let desktopMediaQuery = null;
const handleDesktopMediaChange = (e) => {
    isDesktopViewport.value = e.matches;
    if (e.matches) {
        mobileMenuOpen.value = false;
    }
};

watch(() => page.url, () => {
    mobileMenuOpen.value = false;
});

// Baca tema langsung dari <html> agar ikon tidak berkedip saat render pertama
const { isDarkMode, isDarkSidebar, toggleTheme, initTheme } = useTheme();

function switchCompanyHeader(id) {
    router.post(`/settings/companies/switch/${id}`, {}, {
        preserveScroll: true,
    });
}

// ==================== LIVE GPS TRACKING KARYAWAN ====================
const isEmployee = computed(() => {
    const role = String(page.props.auth?.user?.role || '').toLowerCase();
    return role !== 'customer';
});

const gpsActive = ref(cachedGpsActive.value !== null ? cachedGpsActive.value : Boolean(page.props.auth?.user?.is_gps_enabled));
const showGpsModal = ref(false);
const isGpsLoading = ref(false);
const gpsLocationName = ref(cachedGpsLocationName.value || page.props.auth?.user?.last_location_name || '');
const gpsAccuracy = ref(cachedGpsAccuracy.value ?? page.props.auth?.user?.last_location_accuracy ?? null);
const gpsErrorMessage = ref('');
const gpsToastMessage = ref('');
let gpsHeartbeatTimer = null;

const gpsShortLocation = computed(() => {
    if (!gpsLocationName.value) return 'GPS Aktif';
    const parts = gpsLocationName.value.split(',');
    return parts[0].trim();
});

const openGpsModal = () => {
    showGpsModal.value = true;
};

const sendGpsPing = async (lat, lng, accuracy, showNotification = false) => {
    try {
        const response = await axios.post('/employee-locations/ping', {
            latitude: lat,
            longitude: lng,
            accuracy: accuracy
        });

        if (response.data && response.data.success) {
            gpsActive.value = true;
            gpsLocationName.value = response.data.location_name;
            gpsAccuracy.value = response.data.accuracy ? Math.round(response.data.accuracy) : null;
            markGpsVerified(gpsLocationName.value, gpsAccuracy.value);
            showGpsModal.value = false;
            gpsErrorMessage.value = '';

            if (showNotification) {
                gpsToastMessage.value = `Lokasi Anda: ${response.data.location_name} (Akurasi: ±${gpsAccuracy.value || 0}m)`;
                setTimeout(() => {
                    gpsToastMessage.value = '';
                }, 8000);
            }
        }
    } catch (e) {
        console.error('[GPS] Gagal mengirim ping lokasi:', e);
    }
};

const requestGpsLocation = (isUserClick = false) => {
    if (typeof window === 'undefined' || !navigator.geolocation) {
        gpsErrorMessage.value = 'Peramban Anda tidak mendukung sensor Geolocation GPS.';
        showGpsModal.value = true;
        return;
    }

    isGpsLoading.value = true;
    gpsErrorMessage.value = '';

    navigator.geolocation.getCurrentPosition(
        (position) => {
            isGpsLoading.value = false;
            sendGpsPing(
                position.coords.latitude,
                position.coords.longitude,
                position.coords.accuracy,
                true // tampilkan notifikasi di aplikasi
            );
        },
        (error) => {
            isGpsLoading.value = false;
            gpsActive.value = false;
            markGpsOffline();
            if (error.code === 1) {
                gpsErrorMessage.value = 'Izin akses lokasi GPS ditolak oleh browser. Harap aktifkan izin lokasi di setelan browser.';
            } else if (error.code === 2) {
                gpsErrorMessage.value = 'Sinyal GPS tidak terdeteksi. Pastikan GPS/Location perangkat HP atau laptop Anda menyala.';
            } else {
                gpsErrorMessage.value = 'Waktu permintaan GPS habis. Pastikan koneksi internet dan GPS perangkat Anda aktif.';
            }
            showGpsModal.value = true;

            axios.post('/employee-locations/ping-offline').catch(() => {});
        },
        {
            enableHighAccuracy: true,
            timeout: 15000,
            maximumAge: 30000
        }
    );
};

const startGpsHeartbeat = () => {
    ensureGpsHeartbeat(() => {
        if (!isEmployee.value || typeof window === 'undefined' || !navigator.geolocation || document.hidden) return;

        navigator.geolocation.getCurrentPosition(
            (pos) => {
                sendGpsPing(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy, false);
            },
            () => {
                gpsActive.value = false;
            },
            { enableHighAccuracy: false, timeout: 10000, maximumAge: 120000 }
        );
    }, 180000);
};

const isGroupCollapsed = (grp) => {
    if (isSearching.value) return false;
    return collapsedGroups.value.includes(grp.label);
};

const groupMetaMap = {
    'MENU UTAMA': { icon: 'dashboard', title: 'Menu Utama' },
    'PELANGGAN & LAYANAN': { icon: 'users', title: 'Pelanggan & Layanan' },
    'BILLING & KEUANGAN': { icon: 'cash', title: 'Billing & Keuangan' },
    'OPERASIONAL & GANGGUAN': { icon: 'wrench', title: 'Operasional & Gangguan' },
    'HOTSPOT & VOUCHER': { icon: 'ticket', title: 'Hotspot & Voucher' },
    'MITRA & RESELLER': { icon: 'credit-card', title: 'Mitra & Reseller' },
    'MARKETING & KOMUNIKASI': { icon: 'sparkles', title: 'Marketing & Komunikasi' },
    'INFRASTRUKTUR JARINGAN': { icon: 'globe', title: 'Infrastruktur Jaringan' },
    'LOGISTIK & GUDANG': { icon: 'archive', title: 'Logistik & Gudang' },
    'KEPEGAWAIAN & HRD': { icon: 'briefcase', title: 'Kepegawaian & HRD' },
    'PENGATURAN SISTEM': { icon: 'cog', title: 'Pengaturan Sistem' },
};

const getGroupIcon = (label) => {
    const key = String(label || '').trim().toUpperCase();
    return groupMetaMap[key]?.icon || 'dashboard';
};

const formatGroupTitle = (label) => {
    const key = String(label || '').trim().toUpperCase();
    if (groupMetaMap[key]?.title) return groupMetaMap[key].title;
    return String(label || '')
        .toLowerCase()
        .replace(/\b\w/g, (c) => c.toUpperCase());
};

const isGroupActive = (grp) => {
    if (!grp || !Array.isArray(grp.items)) return false;
    const url = page.url;
    return grp.items.some((item) => {
        if (item.type === 'link') return item.active(url);
        if (item.type === 'dropdown') {
            if (item.active(url)) return true;
            if (Array.isArray(item.children)) {
                return item.children.some((c) => c.active(url));
            }
        }
        return false;
    });
};

// Dropdown State Helper: label adalah kunci yang tidak berubah saat urutan menu
// berubah akibat pembaruan aplikasi atau perbedaan hak akses pengguna.
const isDropdownOpen = (item) => {
    return openDropdowns.value.includes(item.label);
};

const handleToggleDropdown = (item) => {
    toggleDropdown(item.label);
};

// Collapsed Sidebar Flyout Handling
const hoveredFlyout = ref(null);
let flyoutLeaveTimer = null;

const onFlyoutEnter = (item, event) => {
    if (sidebarOpen.value) return;
    if (flyoutLeaveTimer) clearTimeout(flyoutLeaveTimer);
    const rect = event.currentTarget.getBoundingClientRect();
    hoveredFlyout.value = {
        item,
        theme: item.theme || 'default',
        top: Math.max(12, Math.min(rect.top, window.innerHeight - 340)),
    };
};

const onFlyoutLeave = () => {
    if (flyoutLeaveTimer) clearTimeout(flyoutLeaveTimer);
    flyoutLeaveTimer = setTimeout(() => {
        hoveredFlyout.value = null;
    }, 150);
};

const cancelFlyoutLeave = () => {
    if (flyoutLeaveTimer) clearTimeout(flyoutLeaveTimer);
};

const focusSearch = () => {
    if (!sidebarOpen.value) {
        setSidebarOpen(true);
    }
    setTimeout(() => {
        searchInputRef.value?.focus();
        searchInputRef.value?.select();
    }, 60);
};

const handleGlobalKeydown = (e) => {
    const tag = e.target?.tagName?.toLowerCase();
    const isInput = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target?.isContentEditable;
    if ((e.ctrlKey || e.metaKey) && e.key?.toLowerCase() === 'k') {
        e.preventDefault();
        focusSearch();
    } else if (e.key === '/' && !isInput) {
        e.preventDefault();
        focusSearch();
    } else if (e.key === 'Escape') {
        if (searchQuery.value) {
            searchQuery.value = '';
        }
        if (hoveredFlyout.value) {
            hoveredFlyout.value = null;
        }
    }
};

// Color & Visual Theme Palette Mapping
const themeMap = {
    blue: {
        badge: 'group-badge--blue',
        iconBg: 'bg-sky-50 dark:bg-sky-950/60 text-sky-600 dark:text-sky-400 border border-sky-200/80 dark:border-sky-800/60',
        activeBg: 'bg-gradient-to-r from-sky-600 to-blue-600 text-white shadow-md shadow-sky-500/25',
        subActive: 'text-sky-600 dark:text-sky-400 bg-sky-50 dark:bg-sky-950/70 font-bold',
        dot: 'bg-sky-500 shadow-sm shadow-sky-400',
    },
    green: {
        badge: 'group-badge--green',
        iconBg: 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 border border-emerald-200/80 dark:border-emerald-800/60',
        activeBg: 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-md shadow-emerald-500/25',
        subActive: 'text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/70 font-bold',
        dot: 'bg-emerald-500 shadow-sm shadow-emerald-400',
    },
    rose: {
        badge: 'group-badge--rose',
        iconBg: 'bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 border border-rose-200/80 dark:border-rose-800/60',
        activeBg: 'bg-gradient-to-r from-rose-600 to-red-600 text-white shadow-md shadow-rose-500/25',
        subActive: 'text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/70 font-bold',
        dot: 'bg-rose-500 shadow-sm shadow-rose-400',
    },
    purple: {
        badge: 'group-badge--purple',
        iconBg: 'bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400 border border-purple-200/80 dark:border-purple-800/60',
        activeBg: 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-md shadow-purple-500/25',
        subActive: 'text-purple-600 dark:text-purple-400 bg-purple-50 dark:bg-purple-950/70 font-bold',
        dot: 'bg-purple-500 shadow-sm shadow-purple-400',
    },
    orange: {
        badge: 'group-badge--orange',
        iconBg: 'bg-orange-50 dark:bg-orange-950/60 text-orange-600 dark:text-orange-400 border border-orange-200/80 dark:border-orange-800/60',
        activeBg: 'bg-gradient-to-r from-orange-500 to-amber-600 text-white shadow-md shadow-orange-500/25',
        subActive: 'text-orange-600 dark:text-orange-400 bg-orange-50 dark:bg-orange-950/70 font-bold',
        dot: 'bg-orange-500 shadow-sm shadow-orange-400',
    },
    pink: {
        badge: 'group-badge--pink',
        iconBg: 'bg-pink-50 dark:bg-pink-950/60 text-pink-600 dark:text-pink-400 border border-pink-200/80 dark:border-pink-800/60',
        activeBg: 'bg-gradient-to-r from-pink-600 to-rose-600 text-white shadow-md shadow-pink-500/25',
        subActive: 'text-pink-600 dark:text-pink-400 bg-pink-50 dark:bg-pink-950/70 font-bold',
        dot: 'bg-pink-500 shadow-sm shadow-pink-400',
    },
    brown: {
        badge: 'group-badge--brown',
        iconBg: 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 border border-amber-200/80 dark:border-amber-800/60',
        activeBg: 'bg-gradient-to-r from-amber-600 to-yellow-600 text-white shadow-md shadow-amber-500/25',
        subActive: 'text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/70 font-bold',
        dot: 'bg-amber-500 shadow-sm shadow-amber-400',
    },
    slate: {
        badge: 'group-badge--slate',
        iconBg: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700',
        activeBg: 'bg-gradient-to-r from-slate-700 to-slate-900 text-white shadow-md shadow-slate-500/25',
        subActive: 'text-slate-800 dark:text-slate-200 bg-slate-100 dark:bg-slate-800 font-bold',
        dot: 'bg-slate-500 shadow-sm shadow-slate-400',
    },
    violet: {
        badge: 'group-badge--violet',
        iconBg: 'bg-violet-50 dark:bg-violet-950/60 text-violet-600 dark:text-violet-400 border border-violet-200/80 dark:border-violet-800/60',
        activeBg: 'bg-gradient-to-r from-violet-600 to-purple-700 text-white shadow-md shadow-violet-500/25',
        subActive: 'text-violet-600 dark:text-violet-400 bg-violet-50 dark:bg-violet-950/70 font-bold',
        dot: 'bg-violet-500 shadow-sm shadow-violet-400',
    },
    default: {
        badge: 'group-badge',
        iconBg: 'bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 border border-blue-200/80 dark:border-blue-800/60',
        activeBg: 'bg-gradient-to-r from-blue-600 to-indigo-600 text-white shadow-md shadow-blue-500/25',
        subActive: 'text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-950/70 font-bold',
        dot: 'bg-blue-500 shadow-sm shadow-blue-400',
    }
};

const themeDividers = {
    purple: 'bg-purple-200 dark:bg-purple-500/25',
    rose: 'bg-rose-200 dark:bg-rose-500/25',
    blue: 'bg-sky-200 dark:bg-sky-500/25',
    green: 'bg-emerald-200 dark:bg-emerald-500/25',
    orange: 'bg-orange-200 dark:bg-orange-500/25',
    pink: 'bg-pink-200 dark:bg-pink-500/25',
    brown: 'bg-brown-200 dark:bg-brown-400/25',
    slate: 'bg-slate-300 dark:bg-slate-500/25',
    violet: 'bg-violet-200 dark:bg-violet-500/25',
};

const themeCollapsedDividers = {
    purple: 'border-purple-300 dark:border-purple-500/30',
    rose: 'border-rose-300 dark:border-rose-500/30',
    blue: 'border-sky-300 dark:border-sky-500/30',
    green: 'border-emerald-300 dark:border-emerald-500/30',
    orange: 'border-orange-300 dark:border-orange-500/30',
    pink: 'border-pink-300 dark:border-pink-500/30',
    brown: 'border-brown-300 dark:border-brown-400/30',
    slate: 'border-slate-300 dark:border-slate-500/30',
    violet: 'border-violet-300 dark:border-violet-500/30',
};

const saveScrollPosition = () => {
    if (sidebarNav.value) {
        saveScrollTop(sidebarNav.value.scrollTop);
    }
};

const hasPermission = (permission) => {
    if (!permission) return true;
    if (permission === 'menu_attendance_leaves' || (Array.isArray(permission) && permission.includes('menu_attendance_leaves'))) {
        if (hasRole(['admin', 'hrd', 'finance', 'hrd & finance'])) {
            return true;
        }
    }
    return can(permission);
};

const menuItems = [
    // 1. DASHBOARD & MENU UTAMA
    { type: 'link', href: '/', icon: 'dashboard', label: 'Dashboard', active: (url) => (url || '') === '/' || (url || '').startsWith('/?'), permission: 'menu_dashboard' },
    { type: 'link', href: '/dashboard/realtime', icon: 'zap', label: 'Dashboard Realtime', active: (url) => (url || '').startsWith('/dashboard/realtime'), permission: 'menu_dashboard_realtime', module: 'dashboard_realtime' },
    { type: 'link', href: '/mitra-monitoring', icon: 'zap', label: 'Monitor Koneksi Mitra', active: (url) => (url || '').startsWith('/mitra-monitoring'), permission: 'menu_mitra_monitoring' },
    { type: 'link', href: '/absen-terbaik', icon: 'trophy', label: 'Absen Terbaik', active: (url) => (url || '').startsWith('/absen-terbaik'), permission: 'attendance_tab_best', module: 'best_attendance' },
    { type: 'link', href: '/bonus-target-market', icon: 'target', label: 'Target Market', active: (url) => (url || '').startsWith('/bonus-target-market'), permission: ['menu_target_market', 'payroll_tab_target'], module: 'target_market' },
    
    // 2. PELANGGAN & LAYANAN
    { type: 'group', label: 'PELANGGAN & LAYANAN', theme: 'blue', module: 'customers' },
    {
        type: 'dropdown',
        icon: 'users',
        label: 'Data Pelanggan',
        theme: 'blue',
        active: (url) => {
            const u = url || '';
            const nonDataPrefixes = ['/customers/booking', '/customers/survey', '/customers/installed', '/customers/activation', '/customers/canceled'];
            if (nonDataPrefixes.some(p => u.startsWith(p))) return false;
            return u === '/customers' || u.startsWith('/customers/') || u.startsWith('/customers?');
        },
        permission: ['menu_customers_all', 'menu_customers_active', 'menu_customers_isolir', 'menu_customers_online', 'menu_customers_gratis', 'menu_customers_free_home', 'menu_customers_terminated'],
        children: [
            {
                href: '/customers',
                label: 'Semua Pelanggan',
                active: (url) => {
                    const u = url || '';
                    const otherPrefixes = ['/customers/booking', '/customers/survey', '/customers/installed', '/customers/activation', '/customers/canceled', '/customers/categories', '/customers/paid', '/customers/berbayar', '/customers/gratis', '/customers/free-home', '/customers/online', '/customers/offline', '/customers/connections', '/customers/terminated', '/customers/isolir'];
                    return u === '/customers' || u.startsWith('/customers?') || (u.startsWith('/customers/') && !otherPrefixes.some(p => u.startsWith(p)));
                },
                permission: 'menu_customers_all'
            },
            { 
                href: '/customers/categories', 
                label: '⭐ Pelanggan Berbayar & Khusus', 
                active: (url) => ['/customers/categories', '/customers/paid', '/customers/berbayar', '/customers/gratis', '/customers/free-home'].some(p => (url || '').startsWith(p)), 
                permission: ['menu_customers_active', 'menu_customers_gratis', 'menu_customers_free_home'] 
            },
            { href: '/customers/online', label: 'Status Koneksi (Online / Offline)', active: (url) => (url || '').startsWith('/customers/online') || (url || '').startsWith('/customers/offline') || (url || '').startsWith('/customers/connections'), permission: 'menu_customers_online' },
            { href: '/customers/isolir', label: 'Pelanggan Isolir', active: (url) => (url || '').split('?')[0] === '/customers/isolir', permission: 'menu_customers_isolir' },
            { href: '/customers/terminated', label: 'Stop Permanen (Terminated)', active: (url) => (url || '').startsWith('/customers/terminated'), permission: 'menu_customers_terminated' },
        ]
    },
    {
        type: 'link',
        href: '/monitoring-area',
        icon: 'presentation-chart-line',
        label: 'Monitoring Belum Bayar Area',
        theme: 'blue',
        active: (url) => (url || '').startsWith('/monitoring-area'),
        permission: 'menu_monitoring_area',
    },
    {
        type: 'dropdown',
        icon: 'clipboard-check',
        label: 'Pemasangan Baru (PSB)',
        theme: 'blue',
        active: (url) => ['/customers/booking', '/customers/survey', '/customers/installed', '/customers/activation', '/customers/canceled'].some(path => (url || '').startsWith(path)),
        permission: ['menu_customers_booking', 'menu_customers_survey', 'menu_customers_installed', 'menu_customers_activation'],
        children: [
            { href: '/customers/booking', label: '1. Booking Baru', active: (url) => (url || '').startsWith('/customers/booking'), permission: 'menu_customers_booking' },
            { href: '/customers/survey', label: '2. Survey Lokasi', active: (url) => (url || '').startsWith('/customers/survey'), permission: 'menu_customers_survey', feature: 'psb_survey_required' },
            { href: '/customers/installed', label: '3. Instalasi Jaringan', active: (url) => (url || '').startsWith('/customers/installed'), permission: 'menu_customers_installed', feature: ['psb_install_enabled', 'psb_survey_required'] },
            { href: '/customers/activation', label: '4. Aktivasi Layanan', active: (url) => (url || '').startsWith('/customers/activation'), permission: 'menu_customers_activation' },
            { href: '/customers/canceled', label: '5. Dibatalkan', active: (url) => (url || '').startsWith('/customers/canceled'), permission: 'menu_customers_booking' },
        ]
    },
    // 3. BILLING & KEUANGAN
    { type: 'group', label: 'BILLING & KEUANGAN', theme: 'green', module: 'billing' },
    { type: 'link', href: '/invoices', icon: 'document-text', label: 'Invoice Pelanggan', theme: 'green', active: (url) => (url || '') === '/invoices' || (url || '').startsWith('/invoices?'), permission: 'menu_invoices' },
    {
        type: 'link',
        href: '/project-invoices',
        icon: 'briefcase',
        label: 'Invoice Proyek & Jasa',
        theme: 'green',
        active: (url) => (url || '').startsWith('/project-invoices'),
        permission: 'menu_project_invoices',
    },
    {
        type: 'dropdown',
        icon: 'cash',
        label: 'Penagihan Lapangan',
        theme: 'green',
        active: (url) => ['/customer-billing', '/customer-settlements'].some(path => (url || '').startsWith(path)),
        permission: ['menu_customer_billing', 'menu_customer_settlements'],
        children: [
            { href: '/customer-billing', label: 'Terima Setoran', active: (url) => (url || '').startsWith('/customer-billing'), permission: 'menu_customer_billing' },
            { href: '/customer-settlements', label: 'Validasi Setoran', active: (url) => (url || '').startsWith('/customer-settlements'), permission: 'menu_customer_settlements' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'chart-pie',
        label: 'Laporan Keuangan',
        theme: 'green',
        active: (url) => ['/financial-reports', '/customer-reports', '/tax-reports', '/profit-sharing'].some(path => (url || '').startsWith(path)),
        permission: ['menu_financial_reports', 'menu_profit_sharing'],
        children: [
            { href: '/financial-reports', label: 'Buku Kas Global', active: (url) => (url || '').startsWith('/financial-reports'), permission: 'menu_financial_reports' },
            { href: '/customer-reports', label: 'Laporan Pelanggan', active: (url) => (url || '').startsWith('/customer-reports'), permission: 'menu_financial_reports' },
            { href: '/tax-reports', label: 'Laporan Pajak', active: (url) => (url || '').startsWith('/tax-reports'), permission: 'menu_financial_reports' },
            { href: '/profit-sharing', label: 'Bagi Hasil & Kemitraan', active: (url) => (url || '').startsWith('/profit-sharing'), permission: 'menu_profit_sharing' },
        ]
    },

    // 4. OPERASIONAL & GANGGUAN (TIKET)
    { type: 'group', label: 'OPERASIONAL & GANGGUAN', theme: 'rose', module: 'tickets' },
    {
        type: 'link',
        href: '/operational/daily-progress',
        icon: 'clipboard-check',
        label: 'Progress Harian Operasional',
        theme: 'rose',
        active: (url) => (url || '').startsWith('/operational/daily-progress') && !(url || '').includes('tab=maintenance'),
        permission: 'menu_operational_progress',
    },
    {
        type: 'link',
        href: '/operational/network-maintenance',
        icon: 'wrench',
        label: 'Pemeliharaan Jalur (ODP/ODC)',
        theme: 'rose',
        active: (url) => (url || '').startsWith('/operational/network-maintenance') || (url || '').includes('tab=maintenance'),
        permission: 'menu_network_maintenance',
        module: ['network', 'network_data', 'radar_tikor'],
    },
    {
        type: 'link',
        href: '/operational/chronic-monitoring',
        icon: 'sparkles',
        label: 'Rawan Gangguan & Sosialisasi',
        theme: 'rose',
        active: (url) => (url || '').startsWith('/operational/chronic-monitoring'),
        permission: 'menu_chronic_monitoring',
    },
    {
        type: 'link',
        href: '/monitoring-teknisi',
        icon: 'presentation-chart-line',
        label: 'Monitor Kinerja Teknisi',
        theme: 'rose',
        active: (url) => (url || '').startsWith('/monitoring-teknisi'),
        permission: 'menu_monitoring_teknisi',
    },
    {
        type: 'dropdown',
        icon: 'support',
        label: 'Komplain Pelanggan (PGK)',
        theme: 'rose',
        active: (url) => (url || '').startsWith('/pgk'),
        permission: ['menu_pgk', 'menu_pgk_jadwal', 'menu_pgk_laporan'],
        children: [
            { href: '/pgk', label: '1. Komplain Masuk', active: (url) => (url || '') === '/pgk' || (url || '').startsWith('/pgk?'), permission: 'menu_pgk' },
            { href: '/pgk/jadwal', label: '2. Jadwal Teknisi', active: (url) => (url || '').startsWith('/pgk/jadwal'), permission: 'menu_pgk_jadwal' },
            { href: '/pgk/laporan', label: '3. Laporan Penanganan', active: (url) => (url || '').startsWith('/pgk/laporan'), permission: 'menu_pgk_laporan' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'git-branch',
        label: 'Gangguan Jalur (PGJ)',
        theme: 'rose',
        active: (url) => (url || '').startsWith('/pgj'),
        permission: ['menu_pgj', 'menu_pgj_jadwal', 'menu_pgj_laporan'],
        children: [
            { href: '/pgj', label: '1. Temuan Jalur', active: (url) => (url || '') === '/pgj' || (url || '').startsWith('/pgj?'), permission: 'menu_pgj' },
            { href: '/pgj/jadwal', label: '2. Jadwal & Material', active: (url) => (url || '').startsWith('/pgj/jadwal'), permission: 'menu_pgj_jadwal' },
            { href: '/pgj/laporan', label: '3. Laporan Restorasi', active: (url) => (url || '').startsWith('/pgj/laporan'), permission: 'menu_pgj_laporan' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'zap',
        label: 'Penanganan Sigap (PGS)',
        theme: 'rose',
        active: (url) => (url || '').startsWith('/pgs'),
        permission: ['menu_pgs', 'menu_pgs_jadwal', 'menu_pgs_laporan'],
        children: [
            { href: '/pgs', label: '1. Temuan & Tindakan', active: (url) => (url || '') === '/pgs' || (url || '').startsWith('/pgs?'), permission: 'menu_pgs' },
            { href: '/pgs/jadwal', label: '2. Jadwal & Material', active: (url) => (url || '').startsWith('/pgs/jadwal'), permission: 'menu_pgs_jadwal' },
            { href: '/pgs/laporan', label: '3. Laporan Penanganan', active: (url) => (url || '').startsWith('/pgs/laporan'), permission: 'menu_pgs_laporan' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'scissors',
        label: 'Cabut Perangkat (CBP)',
        theme: 'rose',
        feature: 'cbp_dismantle_enabled',
        active: (url) => (url || '').startsWith('/cbp'),
        permission: ['menu_cbp', 'menu_cbp_jadwal', 'menu_cbp_laporan'],
        children: [
            { href: '/cbp', label: '1. Request Cabut', active: (url) => (url || '') === '/cbp' || (url || '').startsWith('/cbp?'), permission: 'menu_cbp' },
            { href: '/cbp/jadwal', label: '2. Jadwal CBP', active: (url) => (url || '').startsWith('/cbp/jadwal'), permission: 'menu_cbp_jadwal' },
            { href: '/cbp/laporan', label: '3. Laporan CBP', active: (url) => (url || '').startsWith('/cbp/laporan'), permission: 'menu_cbp_laporan' },
        ]
    },

    // 5. HOTSPOT & VOUCHER
    { type: 'group', label: 'HOTSPOT & VOUCHER', theme: 'purple', module: 'vouchers' },
    { 
        type: 'dropdown',
        icon: 'ticket',
        label: 'Sistem Voucher',
        theme: 'purple',
        active: (url) => (url || '').startsWith('/vouchers') && !(url || '').startsWith('/vouchers/profiles'),
        permission: ['menu_vouchers', 'menu_vouchers_monitoring', 'menu_vouchers_free'],
        children: [
            { href: '/vouchers', label: 'Data Voucher', active: (url) => (url || '') === '/vouchers' || (url || '').startsWith('/vouchers?'), permission: 'menu_vouchers' },
            { href: '/vouchers/online', label: 'Monitoring Sesi Voucher', active: (url) => (url || '').startsWith('/vouchers/online') || (url || '').startsWith('/vouchers/offline'), permission: 'menu_vouchers_monitoring' },
            { href: '/vouchers/expired', label: 'Voucher Expired', active: (url) => (url || '').startsWith('/vouchers/expired'), permission: 'menu_vouchers' },
            { href: '/vouchers/free', label: 'Voucher Gratis', active: (url) => (url || '').startsWith('/vouchers/free'), permission: 'menu_vouchers_free' },
        ]
    },

    // 6. MITRA & RESELLER
    { type: 'group', label: 'MITRA & RESELLER', theme: 'green', module: 'resellers' },
    { type: 'link', href: '/resellers', icon: 'users', label: 'Data Reseller', theme: 'green', active: (url) => (url || '').startsWith('/resellers'), permission: 'menu_resellers' },
    {
        type: 'dropdown',
        icon: 'credit-card',
        label: 'Keuangan Reseller',
        theme: 'green',
        active: (url) => ['/reseller-requests', '/reseller-billing', '/reseller-settlements', '/reseller-reports', '/reseller-voucher-sales'].some(path => (url || '').startsWith(path)),
        permission: ['menu_resellers', 'menu_reseller_billing', 'menu_reseller_requests', 'menu_reseller_settlements', 'menu_reseller_reports', 'menu_reseller_voucher_sales'],
        children: [
            { href: '/reseller-requests', label: 'Riwayat Saldo', active: (url) => (url || '').startsWith('/reseller-requests'), permission: 'menu_reseller_requests' },
            { href: '/reseller-billing', label: 'Penagihan Kasbon', active: (url) => (url || '').startsWith('/reseller-billing'), permission: 'menu_reseller_billing' },
            { href: '/reseller-settlements', label: 'Pelunasan Kasbon', active: (url) => (url || '').startsWith('/reseller-settlements'), permission: 'menu_reseller_settlements' },
            { href: '/reseller-reports', label: 'Laporan Reseller', active: (url) => (url || '').startsWith('/reseller-reports'), permission: 'menu_reseller_reports' },
            { href: '/reseller-voucher-sales', label: 'Penjualan Voucher Reseller', active: (url) => (url || '').startsWith('/reseller-voucher-sales'), permission: 'menu_reseller_voucher_sales' },
        ]
    },

    // 6. MARKETING & AFILIASI
    { type: 'group', label: 'MARKETING & KOMUNIKASI', theme: 'orange' },
    {
        type: 'link',
        href: '/whatsapp-blast',
        icon: 'zap',
        label: '⚡ WhatsApp Blast & QR',
        theme: 'orange',
        active: (url) => (url || '').startsWith('/whatsapp-blast'),
        permission: 'menu_whatsapp_blast',
    },
    {
        type: 'dropdown',
        icon: 'gift',
        label: 'Marketing Afiliasi',
        theme: 'orange',
        module: 'affiliates',
        active: (url) => (url || '').startsWith('/marketing/affiliates'),
        permission: [
            'menu_marketing_affiliates',
            'menu_affiliate_settings', 'affiliate_tab_settings',
            'menu_affiliate_diagram', 'affiliate_tab_diagram',
            'menu_affiliate_agents', 'affiliate_tab_affiliates',
            'menu_affiliate_commissions', 'affiliate_tab_commissions',
            'menu_affiliate_withdrawals', 'affiliate_tab_withdrawals',
        ],
        children: [
            { href: '/marketing/affiliates?tab=settings', label: 'Pengaturan Komisi', active: (url) => (url || '').includes('/marketing/affiliates') && ((url || '').includes('tab=settings') || (!(url || '').includes('tab=') && hasPermission(['menu_affiliate_settings', 'affiliate_tab_settings']))), permission: ['menu_affiliate_settings', 'affiliate_tab_settings'] },
            { href: '/marketing/affiliates?tab=diagram', label: 'Diagram Multi-Tier', active: (url) => (url || '').includes('/marketing/affiliates') && (url || '').includes('tab=diagram'), permission: ['menu_affiliate_diagram', 'affiliate_tab_diagram'] },
            { href: '/marketing/affiliates?tab=affiliates', label: 'Mitra & Agen Sales', active: (url) => (url || '').includes('/marketing/affiliates') && (url || '').includes('tab=affiliates'), permission: ['menu_affiliate_agents', 'affiliate_tab_affiliates'] },
            { href: '/marketing/affiliates?tab=commissions', label: 'Riwayat Komisi', active: (url) => (url || '').includes('/marketing/affiliates') && (url || '').includes('tab=commissions'), permission: ['menu_affiliate_commissions', 'affiliate_tab_commissions'] },
            { href: '/marketing/affiliates?tab=withdrawals', label: 'Pencairan Komisi', active: (url) => (url || '').includes('/marketing/affiliates') && (url || '').includes('tab=withdrawals'), permission: ['menu_affiliate_withdrawals', 'affiliate_tab_withdrawals'] },
        ]
    },
    {
        type: 'link',
        href: '/affiliate/dashboard',
        icon: 'sparkles',
        label: 'Portal Mitra Saya',
        theme: 'orange',
        module: 'affiliates',
        active: (url) => (url || '').startsWith('/affiliate'),
        permission: ['menu_affiliate_portal', 'menu_marketing_affiliates_portal', 'affiliate_portal'],
        affiliateEligible: true,
    },

    // 7. INFRASTRUKTUR JARINGAN
    { type: 'group', label: 'INFRASTRUKTUR JARINGAN', theme: 'pink' },
    {
        type: 'dropdown',
        icon: 'globe',
        label: 'Peta & Topologi',
        theme: 'pink',
        active: (url) => ['/network-map', '/network-topology', '/network-radar', '/network-data'].some(path => (url || '').startsWith(path)),
        permission: ['menu_network_map', 'menu_network_topology', 'menu_network_radar', 'menu_network_data', 'menu_network_data_terminated', 'menu_ftth'],
        children: [
            { href: '/network-map', label: '🗺️ GIS Map Jaringan & Rute', active: (url) => (url || '').startsWith('/network-map'), permission: 'menu_network_map', module: ['network', 'network_data', 'radar_tikor'] },
            { href: '/network-topology', label: 'Network Topology', active: (url) => (url || '').startsWith('/network-topology'), permission: 'menu_network_topology', module: ['network', 'network_data', 'radar_tikor'] },
            { href: '/network-radar', label: 'Radar Tikor', active: (url) => (url || '').startsWith('/network-radar'), permission: 'menu_network_radar', module: 'radar_tikor', feature: 'radar_tikor_enabled' },
            { href: '/network-data', label: 'Data Jaringan', active: (url) => (url || '').startsWith('/network-data') && !(url || '').startsWith('/network-data/terminated'), permission: 'menu_network_data', module: 'network_data', feature: 'network_data_enabled' },
            { href: '/network-data/terminated', label: 'Cabut Perangkat', active: (url) => (url || '').startsWith('/network-data/terminated'), permission: 'menu_network_data_terminated', module: 'network_data', feature: 'network_data_enabled' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'server',
        label: 'Perangkat OSP / FTTH',
        theme: 'pink',
        module: ['network', 'network_data', 'radar_tikor'],
        active: (url) => ['/olts', '/odcs', '/odps', '/onts', '/find-onu', '/infrastructure/work-orders', '/infrastructure/rollout-progress', '/operational/rollout-progress', '/network/capacity-monitoring'].some(path => (url || '').startsWith(path)),
        permission: ['menu_rollout_progress', 'menu_network_capacity', 'menu_infrastructure_work_orders', 'menu_network_olt', 'menu_network_odc', 'menu_network_odp', 'menu_network_ont', 'menu_network_find_onu'],
        children: [
            { href: '/infrastructure/rollout-progress', label: '⚡ Progress Rollout ODC & ODP', active: (url) => (url || '').startsWith('/infrastructure/rollout-progress') || (url || '').startsWith('/operational/rollout-progress'), permission: 'menu_rollout_progress', module: 'network' },
            { href: '/infrastructure/work-orders', label: '📋 Work Order Rollout', active: (url) => (url || '').startsWith('/infrastructure/work-orders'), permission: 'menu_infrastructure_work_orders', module: 'network' },
            { href: '/network/capacity-monitoring', label: '📊 Monitoring Kapasitas ODC/ODP', active: (url) => (url || '').startsWith('/network/capacity-monitoring'), permission: 'menu_network_capacity' },
            { href: '/olts', label: 'Data OLT', active: (url) => (url || '').startsWith('/olts'), permission: 'menu_network_olt' },
            { href: '/odcs', label: 'Data ODC', active: (url) => (url || '').startsWith('/odcs'), permission: 'menu_network_odc' },
            { href: '/odps', label: 'Data ODP', active: (url) => (url || '').startsWith('/odps'), permission: 'menu_network_odp' },
            { href: '/onts', label: 'Data ONT', active: (url) => (url || '').startsWith('/onts'), permission: 'menu_network_ont' },
            { href: '/find-onu', label: 'Find ONU', active: (url) => (url || '').startsWith('/find-onu'), permission: 'menu_network_find_onu' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'wifi',
        label: 'MikroTik & RADIUS',
        theme: 'pink',
        module: ['network', 'customers', 'vouchers', 'network_data', 'dashboard_realtime'],
        active: (url) => (url || '').startsWith('/routers') || (url || '').startsWith('/radius'),
        permission: ['menu_routers', 'menu_radius_nas', 'menu_radius_online_users', 'menu_radius_auth_logs'],
        children: [
            { href: '/routers', label: 'Data Router', active: (url) => (url || '').startsWith('/routers'), permission: 'menu_routers' },
            { href: '/radius/nas', label: 'NAS / Router', active: (url) => (url || '').startsWith('/radius/nas'), permission: 'menu_radius_nas' },
            { href: '/radius/online-users', label: 'Pengguna Online', active: (url) => (url || '').startsWith('/radius/online-users'), permission: 'menu_radius_online_users' },
            { href: '/radius/auth-logs', label: 'Log Autentikasi', active: (url) => (url || '').startsWith('/radius/auth-logs'), permission: 'menu_radius_auth_logs' },
        ]
    },

    // 8. LOGISTIK & GUDANG
    { type: 'group', label: 'LOGISTIK & GUDANG', theme: 'brown', module: 'materials' },
    {
        type: 'dropdown',
        icon: 'archive',
        label: 'Material & Stok Gudang',
        theme: 'brown',
        active: (url) => ['/materials', '/warehouse-stocks', '/order-toko', '/produk'].some(path => (url || '').startsWith(path)),
        permission: ['menu_materials', 'menu_warehouse_stocks', 'menu_purchase_orders', 'menu_products'],
        children: [
            { href: '/materials', label: 'Data Material & Stok', active: (url) => (url || '').startsWith('/materials'), permission: 'menu_materials' },
            { href: '/warehouse-stocks', label: 'Stok Barang per Area', active: (url) => (url || '').startsWith('/warehouse-stocks'), permission: 'menu_warehouse_stocks' },
            { href: '/produk', label: 'Katalog Produk & Satuan', active: (url) => (url || '').startsWith('/produk'), permission: 'menu_products' },
            { href: '/order-toko', label: 'Order Toko (Restock)', active: (url) => (url || '').startsWith('/order-toko'), permission: 'menu_purchase_orders' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'truck',
        label: 'Sirkulasi & Lapangan',
        theme: 'brown',
        active: (url) => ['/material-transactions', '/material-handovers', '/material-mutations'].some(path => (url || '').startsWith(path)),
        permission: ['menu_material_transactions', 'menu_material_handovers', 'menu_material_mutations'],
        children: [
            { href: '/material-transactions', label: 'Surat Jalan & Pengambilan', active: (url) => (url || '').startsWith('/material-transactions'), permission: 'menu_material_transactions' },
            { href: '/material-handovers', label: 'Serah Terima & Retur', active: (url) => (url || '').startsWith('/material-handovers'), permission: 'menu_material_handovers' },
            { href: '/material-mutations', label: 'Mutasi & Kondisi Barang', active: (url) => (url || '').startsWith('/material-mutations'), permission: 'menu_material_mutations' },
        ]
    },

    // 8. KEPEGAWAIAN & HRD
    { type: 'group', label: 'KEPEGAWAIAN & HRD', theme: 'slate' },
    {
        type: 'dropdown',
        icon: 'briefcase',
        label: 'Karyawan & Jadwal',
        theme: 'slate',
        active: (url) => ['/employees', '/employee-mutations', '/work-schedules'].some(path => (url || '').startsWith(path)),
        permission: ['menu_hr_employees', 'menu_hr_mutations', 'menu_work_schedules'],
        children: [
            { href: '/employees', label: 'Data Karyawan', active: (url) => (url || '').startsWith('/employees'), permission: 'menu_hr_employees' },
            { href: '/employee-mutations', label: '📜 Surat Mutasi & Gaji', active: (url) => (url || '').startsWith('/employee-mutations'), permission: 'menu_hr_mutations' },
            { href: '/work-schedules', label: 'Jadwal Roster', active: (url) => (url || '').startsWith('/work-schedules'), permission: 'menu_work_schedules' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'badge-check',
        label: 'Sistem Presensi & Absensi',
        theme: 'slate',
        module: 'attendance',
        active: (url) => ['/attendances', '/attendance-leaves', '/absen-khusus', '/absen-tugas-luar', '/settings/attendance', '/employee-locations', '/attendance-reports'].some(path => (url || '').startsWith(path)),
        permission: ['menu_attendances', 'attendance_tab_reguler', 'menu_attendance_leaves', 'attendance_tab_special', 'attendance_tab_field', 'menu_settings_attendance', 'menu_hr_employees', 'menu_attendance_reports', 'menu_employee_locations'],
        children: [
            { href: '/employee-locations', label: 'Pantauan Lokasi (Live GPS)', active: (url) => (url || '').startsWith('/employee-locations'), permission: 'menu_employee_locations' },
            { href: '/attendances', label: 'Absensi Reguler', active: (url) => (url || '').startsWith('/attendances'), permission: 'attendance_tab_reguler' },
            { href: '/attendance-leaves', label: 'Izin, Sakit & Alpha', active: (url) => (url || '').startsWith('/attendance-leaves'), permission: 'menu_attendance_leaves' },
            { href: '/absen-khusus', label: 'Absen Tim Khusus', active: (url) => (url || '').startsWith('/absen-khusus'), permission: 'attendance_tab_special' },
            { href: '/absen-tugas-luar', label: 'Absen Tugas Luar', active: (url) => (url || '').startsWith('/absen-tugas-luar'), permission: 'attendance_tab_field' },
            { href: '/attendance-reports', label: 'Laporan Absen', active: (url) => (url || '').startsWith('/attendance-reports'), permission: 'menu_attendance_reports' },
            { href: '/settings/attendance', label: 'Pengaturan Absensi', active: (url) => (url || '').startsWith('/settings/attendance'), permission: 'menu_settings_attendance' },
        ]
    },
    {
        type: 'dropdown',
        icon: 'calculator',
        label: 'Penggajian & Insentif',
        theme: 'slate',
        module: 'payroll',
        active: (url) => ['/payroll', '/insentif-potongan'].some(path => (url || '').startsWith(path)),
        permission: ['menu_payroll', 'payroll_view_own', 'payroll_tab_slip', 'payroll_tab_incentives', 'menu_incentives_deductions'],
        children: [
            { href: '/payroll', label: 'Gaji & Payroll', active: (url) => (url || '') === '/payroll' || (url || '').startsWith('/payroll?'), permission: ['menu_payroll', 'payroll_view_own', 'payroll_tab_slip'] },
            { href: '/insentif-potongan', label: 'Histori Insentif', active: (url) => (url || '').startsWith('/insentif-potongan'), permission: 'menu_incentives_deductions' },
        ]
    },

    // 9. PENGATURAN SISTEM
    { type: 'group', label: 'PENGATURAN SISTEM', theme: 'violet' },
    {
        type: 'dropdown',
        icon: 'cog',
        label: 'Konfigurasi Sistem',
        theme: 'violet',
        active: (url) => ['/settings/branding', '/settings/terms-conditions', '/settings/hotspot-login', '/settings/billing', '/settings/payroll', '/settings/resellers', '/settings/api', '/settings/data-migration', '/settings/data-masking'].some(path => (url || '').startsWith(path)),
        permission: ['menu_settings_branding', 'menu_settings_billing', 'menu_settings_payroll', 'menu_settings_resellers', 'menu_settings_api', 'menu_settings_roles', 'menu_data_migration', 'menu_data_masking', 'menu_vouchers_profiles', 'menu_vouchers', 'menu_routers'],
        children: [
            { href: '/settings/branding', label: 'Branding & Tampilan', active: (url) => (url || '').startsWith('/settings/branding'), permission: 'menu_settings_branding' },
            { href: '/settings/terms-conditions', label: 'Template S&K Berlangganan', active: (url) => (url || '').startsWith('/settings/terms-conditions'), permission: 'menu_settings_branding' },
            { href: '/settings/hotspot-login', label: 'Template Login Hotspot', active: (url) => (url || '').startsWith('/settings/hotspot-login'), permission: ['menu_settings_billing', 'menu_settings_branding', 'menu_vouchers_profiles', 'menu_vouchers', 'menu_routers'] },
            { href: '/settings/billing', label: 'Billing / Invoice', active: (url) => (url || '').startsWith('/settings/billing'), permission: 'menu_settings_billing', module: 'billing' },
            { href: '/settings/payroll', label: 'Sistem Gaji', active: (url) => (url || '').startsWith('/settings/payroll'), permission: 'menu_settings_payroll', module: 'payroll' },
            { href: '/settings/resellers', label: 'Pengaturan Reseller', active: (url) => (url || '').startsWith('/settings/resellers'), permission: 'menu_settings_resellers', module: 'resellers' },
            { href: '/settings/api', label: 'API & Integrasi', active: (url) => (url || '').startsWith('/settings/api'), permission: 'menu_settings_api' },
            { href: '/settings/data-migration', label: '⚡ Data Migration Center', active: (url) => (url || '').startsWith('/settings/data-migration'), permission: ['menu_data_migration', 'menu_settings_roles'], module: 'data_migration' },
            { href: '/settings/data-masking', label: '🔒 Privasi & Target Omset', active: (url) => (url || '').startsWith('/settings/data-masking'), permission: 'menu_data_masking' },
        ]
    },
    {
        type: 'link',
        href: '/master-data',
        icon: 'box',
        label: 'Master Data',
        theme: 'violet',
        active: (url) => ['/master-data', '/internet-packages', '/vouchers/profiles', '/settings/areas', '/settings/income-categories', '/settings/expense-categories', '/positions', '/shifts', '/settings/master-fees', '/settings/payroll-categories'].some(path => (url || '').startsWith(path)),
        permission: ['menu_internet_packages', 'menu_vouchers_profiles', 'menu_settings_areas', 'menu_income_categories', 'menu_expense_categories', 'menu_financial_reports', 'menu_reseller_reports', 'menu_hr_positions', 'menu_shifts', 'menu_master_fees', 'menu_payroll_categories'],
    },
    {
        type: 'dropdown',
        icon: 'lock-closed',
        label: 'Hak Akses Pengguna',
        theme: 'violet',
        active: (url) => ['/users', '/settings/roles', '/settings/companies'].some(path => (url || '').startsWith(path)),
        permission: ['menu_users', 'menu_settings_roles', 'menu_company_profile'],
        children: [
            { href: '/users', label: 'Manajemen User', active: (url) => (url || '').startsWith('/users'), permission: 'menu_users' },
            { href: '/settings/roles', label: 'Role & Akses', active: (url) => (url || '').startsWith('/settings/roles'), permission: 'menu_settings_roles' },
            { href: '/settings/companies', label: '🏢 Manajemen Mitra (Holding)', active: (url) => (url || '').startsWith('/settings/companies'), permission: ['menu_settings_roles', 'menu_company_profile'] },
        ]
    }
];

const isPathHiddenByMasking = (hrefOrPath) => {
    try {
        const dm = page.props?.dataMasking;
        if (!dm || !dm.is_masked || !dm.hide_sidebar_menu || !Array.isArray(dm.masked_modules) || dm.masked_modules.length === 0) {
            return false;
        }

        // Mode steril sembunyikan sidebar hanya aktif saat pratinjau super admin atau akun yang ditargetkan secara spesifik (misal auditor/pajak).
        // Akun karyawan/staf operasional dengan hak akses resmi yang dicentang admin tidak boleh disembunyikan menunya.
        if (!dm.preview_mode && dm.scope === 'all_except_super_admin') {
            return false;
        }

        const path = (hrefOrPath || '').toLowerCase();
        const masked = dm.masked_modules;

        if (masked.includes('booking') && path.includes('/customers/booking')) return true;
        if (masked.includes('survey') && path.includes('/customers/survey')) return true;
        if (masked.includes('installed') && path.includes('/customers/installed')) return true;
        if (masked.includes('activation') && path.includes('/customers/activation')) return true;
        if (masked.includes('customers') && (path === '/customers' || path.startsWith('/customers?') || path.startsWith('/customers/paid') || path.startsWith('/customers/online') || path.startsWith('/customers/isolir'))) return true;
        if (masked.includes('invoices') && (path === '/invoices' || path.startsWith('/invoices?'))) return true;
        if (masked.includes('billing') && (path.includes('/customer-billing') || path.includes('/customer-settlements'))) return true;
        if (masked.includes('tax_report') && path.includes('/tax-reports')) return true;
        if (masked.includes('financial_reports') && (path.includes('/financial-reports') || path.includes('/customer-reports'))) return true;
        if (masked.includes('network_data') && path.includes('/network-data')) return true;
        if (masked.includes('onts') && path.includes('/onts')) return true;
        if (masked.includes('network_map') && (path.includes('/network-map') || path.includes('/network-radar') || path.includes('/network-topology'))) return true;
        if (masked.includes('pgk_tickets') && path.includes('/pgk')) return true;
        if (masked.includes('technician_monitoring') && path.includes('/monitoring-teknisi')) return true;

        return false;
    } catch (e) {
        return false;
    }
};

const isModuleAllowed = (moduleKey) => {
    if (!moduleKey) return true;
    const company = page.props?.current_company;
    if (!company) return true;
    // Holding pusat selalu memiliki akses penuh ke seluruh modul
    if (company.is_holding) return true;
    if (!Array.isArray(company.allowed_modules)) return false;
    if (Array.isArray(moduleKey)) {
        return moduleKey.some((k) => company.allowed_modules.includes(k));
    }
    if (typeof moduleKey === 'string' && moduleKey.includes('|')) {
        return moduleKey.split('|').some((k) => company.allowed_modules.includes(k.trim()));
    }
    return company.allowed_modules.includes(moduleKey);
};

const isFeatureAllowed = (featureKey) => {
    if (!featureKey) return true;
    const company = page.props?.current_company;
    if (!company || company.is_holding) return true;
    if (!company.features || typeof company.features !== 'object') return true;
    if (Array.isArray(featureKey)) {
        return featureKey.some((k) => company.features[k] !== false);
    }
    if (typeof featureKey === 'string' && featureKey.includes('|')) {
        return featureKey.split('|').some((k) => company.features[k.trim()] !== false);
    }
    return company.features[featureKey] !== false;
};

const isHoldingSuperAdmin = () => {
    const isHolding = Boolean(page.props?.current_company?.is_holding);
    const uRole = String(page.props?.auth?.user?.role || '').toLowerCase();
    const userRoles = Array.isArray(page.props?.auth?.user?.roles) ? page.props.auth.user.roles.map(r => String(typeof r === 'object' && r !== null ? (r.name || '') : r).toLowerCase()) : [];
    const hasAdminRole = ['admin', 'super admin', 'superadmin', 'super-admin'].includes(uRole) || userRoles.some(r => ['admin', 'super admin', 'superadmin', 'super-admin'].includes(r));
    return isHolding && hasAdminRole;
};

const isActualHoldingSuperAdmin = () => {
    const authUser = page.props?.auth?.user;
    if (!authUser) return false;
    if (typeof authUser.is_holding_super_admin === 'boolean') {
        return authUser.is_holding_super_admin;
    }
    if (!authUser.company_id) return false;
    const homeCid = Number(authUser.company_id);
    const uRole = String(authUser.role || '').toLowerCase();
    const userRoles = Array.isArray(authUser.roles) ? authUser.roles.map(r => String(typeof r === 'object' && r !== null ? (r.name || '') : r).toLowerCase()) : [];
    const hasAdminRole = ['admin', 'super admin', 'superadmin', 'super-admin'].includes(uRole) || userRoles.some(r => ['admin', 'super admin', 'superadmin', 'super-admin'].includes(r));
    return homeCid === 1 && hasAdminRole;
};

const isOwnerMitra = () => {
    const authUser = page.props?.auth?.user;
    if (!authUser) return false;
    if (typeof authUser.is_owner_mitra === 'boolean') {
        return authUser.is_owner_mitra;
    }
    const uRole = String(authUser.role || '').toLowerCase();
    const userRoles = Array.isArray(authUser.roles)
        ? authUser.roles.map(r => String(typeof r === 'object' && r !== null ? (r.name || '') : r).toLowerCase())
        : [];
    return !isActualHoldingSuperAdmin() && (uRole === 'owner mitra' || userRoles.includes('owner mitra'));
};

const isChildVisible = (c) => {
    if (!c) return false;
    const isSuperAdmin = isActualHoldingSuperAdmin();
    const isFullMitraOwner = isOwnerMitra();
    const rawRole = String(page.props?.auth?.user?.role || '').toLowerCase();
    const rawRoles = Array.isArray(page.props?.auth?.user?.roles)
        ? page.props.auth.user.roles.map(r => String(typeof r === 'string' ? r : (r?.name || '')).toLowerCase())
        : [];
    const isAdminUser = ['owner mitra', 'admin', 'super admin', 'superadmin', 'super-admin'].includes(rawRole)
        || rawRoles.some(r => ['owner mitra', 'admin', 'super admin', 'superadmin', 'super-admin'].includes(r));

    if (c.module && !isSuperAdmin && !isModuleAllowed(c.module)) return false;
    if (c.feature && !isFeatureAllowed(c.feature)) return false;

    // Menu mutlak khusus Super Admin Holding Pusat
    if (['/settings/data-masking', '/settings/api'].includes(c.href) && !isSuperAdmin) {
        return false;
    }

    // Menu khusus Super Admin Holding Pusat & Owner / Full Mitra (tersembunyi untuk Admin Mitra biasa & karyawan Mitra)
    if (['/settings/companies', '/settings/roles', '/settings/data-migration'].includes(c.href)) {
        if (!isSuperAdmin && !isFullMitraOwner) {
            return false;
        }
        if (isFullMitraOwner && c.href === '/settings/companies') {
            return true;
        }
    }
    if (isPathHiddenByMasking(c.href)) return false;
    // Menu Progress Rollout ODC & ODP khusus manajemen / infrastruktur / NOC / maintenance, tidak tampil di akun teknisi tim serbu (tetap tampil untuk Admin / Super Admin)
    const isTeknisiSerbu = !isAdminUser && (
        ['teknisi tim serbu', 'tim serbu', 'teknisi'].includes(rawRole)
        || rawRoles.some(r => ['teknisi tim serbu', 'tim serbu', 'teknisi'].includes(r))
    );
    if ((c.href === '/infrastructure/rollout-progress' || c.href === '/operational/rollout-progress') && isTeknisiSerbu) {
        return false;
    }
    return !c.permission || hasPermission(c.permission);
};

const filteredMenuItems = computed(() => {
    try {
        const filtered = [];
        let currentGroup = null;
        const isSuperAdmin = isActualHoldingSuperAdmin();

        menuItems.forEach(item => {
            if (item.type === 'group') {
                currentGroup = item;
            } else {
                // Saring jika modul di level group tidak diizinkan untuk mitra
                if (currentGroup?.module && !isModuleAllowed(currentGroup.module)) {
                    return;
                }
                // Saring jika modul / fitur di level item dropdown/link tidak diizinkan untuk mitra
                if (item.module && !isModuleAllowed(item.module)) {
                    return;
                }
                if (item.feature && !isFeatureAllowed(item.feature)) {
                    return;
                }

                let isAllowed = false;
                if (item.type === 'dropdown' && item.children) {
                    let allowedChildren = item.children
                        .filter(c => isChildVisible(c))
                        .map(c => {
                            if (c.href === '/settings/companies' && !isSuperAdmin) {
                                return { ...c, label: '🏢 Profil & Fitur Mitra' };
                            }
                            return c;
                        });
                    if (item.label === 'Pemasangan Baru (PSB)') {
                        const simpleTechFlow = !isFeatureAllowed('psb_survey_required');
                        allowedChildren = allowedChildren.map((c, idx) => {
                            const baseName = c.href === '/customers/installed' && simpleTechFlow
                                ? 'Pasang Teknisi'
                                : String(c.label || '').replace(/^\d+\.\s*/, '');
                            return { ...c, label: `${idx + 1}. ${baseName}` };
                        });
                    }
                    // Dropdown diizinkan tampil jika memiliki minimal 1 submenu yang dapat diakses oleh user
                    isAllowed = allowedChildren.length > 0;
                    if (isAllowed) {
                        if (currentGroup) {
                            filtered.push(currentGroup);
                            currentGroup = null;
                        }
                        filtered.push({ ...item, children: allowedChildren });
                        return;
                    }
                } else {
                    if (item.href === '/settings/companies' && !isHoldingSuperAdmin()) return;
                    if (item.href === '/mitra-monitoring') {
                        const isActiveHolding = Boolean(page.props?.current_company?.is_holding);
                        const homeCid = Number(page.props?.auth?.user?.company_id || 1);
                        const isHomeHolding = homeCid === 1 || Boolean(page.props?.auth?.user?.is_holding_super_admin);
                        if (!isActiveHolding || !isHomeHolding) return;
                    }
                    const hasPerm = !item.permission
                        || hasPermission(item.permission)
                        || (item.affiliateEligible && Boolean(page.props?.auth?.user?.is_affiliate));
                    const isHidden = isPathHiddenByMasking(item.href);
                    isAllowed = hasPerm && !isHidden;
                }

                if (isAllowed) {
                    if (currentGroup) {
                        filtered.push(currentGroup);
                        currentGroup = null;
                    }
                    filtered.push(item);
                }
            }
        });

        return filtered;
    } catch (e) {
        console.error("Error in filteredMenuItems:", e);
        return menuItems;
    }
});

const structuredGroups = computed(() => {
    const groups = [];
    let currentGroup = { label: 'MENU UTAMA', theme: 'default', items: [] };

    filteredMenuItems.value.forEach((item, idx) => {
        if (item.type === 'group') {
            if (currentGroup.items.length > 0) {
                groups.push(currentGroup);
            }
            currentGroup = {
                label: item.label,
                theme: item.theme || 'default',
                items: []
            };
        } else {
            currentGroup.items.push({ ...item, _index: idx });
        }
    });

    if (currentGroup.items.length > 0) {
        groups.push(currentGroup);
    }

    return groups;
});

const isSearching = computed(() => searchQuery.value.trim().length > 0);

const searchResults = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return [];

    const results = [];

    structuredGroups.value.forEach(group => {
        group.items.forEach(item => {
            if (item.type === 'link') {
                if (item.label.toLowerCase().includes(q) || group.label.toLowerCase().includes(q)) {
                    results.push({
                        label: item.label,
                        href: item.href,
                        group: group.label,
                        theme: group.theme,
                        icon: item.icon,
                        active: item.active(page.url),
                    });
                }
            } else if (item.type === 'dropdown') {
                const parentMatches = item.label.toLowerCase().includes(q);
                if (Array.isArray(item.children)) {
                    item.children.forEach(child => {
                        if (isChildVisible(child)) {
                            if (parentMatches || child.label.toLowerCase().includes(q) || group.label.toLowerCase().includes(q)) {
                                results.push({
                                    label: child.label,
                                    parentLabel: item.label,
                                    href: child.href,
                                    group: group.label,
                                    theme: group.theme,
                                    icon: item.icon,
                                    active: child.active(page.url),
                                });
                            }
                        }
                    });
                }
            }
        });
    });

    return results;
});

// Buka kategori group dan dropdown yang memiliki menu aktif SEBELUM render pertama,
// sehingga tinggi sidebar sudah final saat posisi scroll dipulihkan.
structuredGroups.value.forEach((grp) => {
    const hasActiveItem = grp.items.some(item => {
        if (item.type === 'link') return item.active(page.url);
        if (item.type === 'dropdown') {
            if (item.active(page.url)) return true;
            if (item.children) {
                return item.children.some(c => c.active(page.url));
            }
        }
        return false;
    });
    if (hasActiveItem) {
        ensureGroupOpen(grp.label);
    }
});

filteredMenuItems.value.forEach((item) => {
    if (item.type === 'dropdown' && item.active(page.url)) {
        ensureDropdownOpen(item.label);
    }
});

const restoreSidebarScroll = () => {
    const nav = sidebarNav.value;
    if (!nav) return;
    const target = sidebarScrollTop.value || 0;
    if (nav.scrollTop !== target) {
        nav.scrollTop = target;
    }
};

// Live Asia/Jakarta Clock for Topbar
const formatJakartaClock = () => {
    try {
        const now = new Date();
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        }).formatToParts(now);
        const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
        return `${map.year}-${map.month}-${map.day} ${map.hour}:${map.minute}:${map.second}`;
    } catch {
        return new Date().toISOString().slice(0, 19).replace('T', ' ');
    }
};
const liveClockText = ref(formatJakartaClock());
let liveClockTimer = null;

onMounted(() => {
    liveClockTimer = window.setInterval(() => {
        liveClockText.value = formatJakartaClock();
    }, 1000);

    // onMounted berjalan sinkron setelah DOM dibuat namun SEBELUM browser melukis frame,
    // jadi pemulihan scroll di sini tidak menimbulkan lompatan yang terlihat.
    restoreSidebarScroll();

    // Pastikan tema tersinkron (mis. jika diubah di tab lain)
    initTheme();

    // Listener pintasan keyboard global (Ctrl+K dan /) + responsive drawer watcher
    if (typeof window !== 'undefined') {
        desktopMediaQuery = window.matchMedia('(min-width: 1024px)');
        isDesktopViewport.value = desktopMediaQuery.matches;
        desktopMediaQuery.addEventListener('change', handleDesktopMediaChange);
        window.addEventListener('keydown', handleGlobalKeydown);
    }

    // Mandatory GPS Check untuk seluruh karyawan (singleton agar tidak memicu ulang di setiap perpindahan menu)
    if (isEmployee.value && typeof window !== 'undefined') {
        if (!isGpsRecentlyVerified() && !isGpsPermissionInitialized()) {
            markGpsPermissionInitialized();
            if (navigator.permissions && navigator.permissions.query) {
                navigator.permissions.query({ name: 'geolocation' }).then((perm) => {
                    if (perm.state === 'granted') {
                        if (!isGpsRecentlyVerified()) {
                            requestGpsLocation(false);
                        }
                    } else {
                        showGpsModal.value = true;
                        requestGpsLocation(false);
                    }

                    perm.onchange = () => {
                        if (perm.state === 'granted') {
                            requestGpsLocation(false);
                        } else {
                            gpsActive.value = false;
                            showGpsModal.value = true;
                        }
                    };
                }).catch(() => {
                    requestGpsLocation(false);
                });
            } else {
                requestGpsLocation(false);
            }
        }

        startGpsHeartbeat();
    }
});

onBeforeUnmount(() => {
    if (liveClockTimer) {
        clearInterval(liveClockTimer);
        liveClockTimer = null;
    }

    // Simpan posisi terakhir tepat sebelum layout diganti halaman berikutnya
    saveScrollPosition();

    if (typeof window !== 'undefined') {
        desktopMediaQuery?.removeEventListener('change', handleDesktopMediaChange);
        window.removeEventListener('keydown', handleGlobalKeydown);
    }
});

const iconPaths = {
    search: 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
    'x-circle': 'M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z',
    trophy: 'M6 9H4.5a2.5 2.5 0 0 1 0-5H6M18 9h1.5a2.5 2.5 0 0 0 0-5H18M4 22h16M10 14.66V17c0 .55-.45 1-1 1H8c-.55 0-1 .45-1 1v1h10v-1c0-.55-.45-1-1-1h-1c-.55 0-1-.45-1-1v-2.34M6 4h12v7a6 6 0 0 1-12 0V4z',
    target: 'M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm0 4a6 6 0 1 0 6 6 6 6 0 0 0-6-6zm0 4a2 2 0 1 0 2 2 2 2 0 0 0-2-2z',
    dashboard: 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
    globe: 'M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    users: 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
    'document-add': 'M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    'clipboard-check': 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
    wrench: 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
    cog: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z',
    key: 'M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z',
    'badge-check': 'M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z',
    server: 'M5 12H3l9-9 9 9h-2M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7',
    box: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
    'git-branch': 'M6 3v12M18 9a3 3 0 01-3 3H9m-3 0a3 3 0 003 3h0a3 3 0 003-3m0 0V3',
    wifi: 'M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.14 0M1.394 9.393c5.857-5.858 15.355-5.858 21.213 0',
    'file-text': 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    'document-text': 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    'credit-card': 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z',
    ticket: 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z',
    'alert-circle': 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    calendar: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
    settings: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z',
    package: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
    zap: 'M13 10V3L4 14h7v7l9-11h-7z',
    signal: 'M5.636 18.364a9 9 0 010-12.728m12.728 0a9 9 0 010 12.728m-9.9-2.829a5 5 0 010-7.07m7.072 0a5 5 0 010 7.07M13 12a1 1 0 11-2 0 1 1 0 012 0z',
    map: 'M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7',
    'color-swatch': 'M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01',
    archive: 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4',
    'shopping-cart': 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
    briefcase: 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
    code: 'M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4',
    'lock-closed': 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z',
    'submenu-dot': 'M9 5l7 7-7 7',
    calculator: 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z',
    support: 'M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z',
    cash: 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
    'chart-pie': 'M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z',
    scissors: 'M14.121 14.121L19 19m-7-7l7-7m-7 7l-2.879 2.879a3 3 0 11-1.414-1.414L10.586 12 7.707 9.121a3 3 0 111.414-1.414L12 10.586m0 0L19 12',
    gift: 'M12 8v13m0-13V4.5a2.5 2.5 0 115 0v3.5m-5 0V4.5a2.5 2.5 0 10-5 0v3.5m-5 0h20a1 1 0 011 1v3a1 1 0 01-1 1H2a1 1 0 01-1-1V9a1 1 0 011-1zm1 5v7a2 2 0 002 2h14a2 2 0 002-2v-7',
    sparkles: 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.286L13 21l-2.286-6.857L5 12l5.714-2.286L13 3z',
    'presentation-chart-line': 'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z',
    'desktop-computer': 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
    truck: 'M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h2',
    home: 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'
};
</script>
