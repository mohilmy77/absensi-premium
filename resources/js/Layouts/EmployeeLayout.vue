<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { currentEmployee } from '@/stores/appState.js';

const props = defineProps({
    title: {
        type: String,
        default: 'Dashboard karyawan',
    },
});

const page = usePage();
const mobileMenuOpen = ref(false);
const mainContentRef = ref(null);

const authUser = computed(() => page.props.auth?.user);
const currentEmployeeData = computed(() => {
    if (authUser.value) {
        return {
            id: authUser.value.nik || 'EMP',
            username: authUser.value.username,
            name: authUser.value.name,
            division: authUser.value.employee_profile?.division || 'Produksi',
            initials: authUser.value.avatar || 'EM',
            isActive: authUser.value.is_active,
            avatarBg: 'bg-blue-100 text-blue-700',
        };
    }
    return currentEmployee.value || {};
});

const navigation = [
    { 
        name: 'Dashboard', 
        href: '/employee', 
        icon: 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z' 
    },
    { 
        name: 'Catat absensi', 
        href: '/employee/attendance', 
        icon: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4' 
    },
    { 
        name: 'Riwayat absensi', 
        href: '/employee/history', 
        icon: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z' 
    },
    { 
        name: 'Jadwal minggu ini', 
        href: '/employee/schedule', 
        icon: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z' 
    },
    { 
        name: 'Poin saya', 
        href: '/employee/payroll', 
        icon: 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z' 
    },
    { 
        name: 'Ganti password', 
        href: '/employee/password', 
        icon: 'M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z' 
    },
];

const currentTitle = computed(() => {
    if (props.title && props.title !== 'Dashboard karyawan') return props.title;
    if (page.props.title) return page.props.title;
    const match = navigation.find(item => item.href === page.url || (item.href !== '/employee' && page.url.startsWith(item.href)));
    return match ? match.name : 'Dashboard karyawan';
});

// Auto scroll to top when page changes
watch(() => page.url, () => {
    if (mainContentRef.value) {
        mainContentRef.value.scrollTo({ top: 0, behavior: 'instant' });
    }
    mobileMenuOpen.value = false;
});

const currentDate = new Date().toLocaleDateString('id-ID', { 
    weekday: 'long', 
    day: 'numeric', 
    month: 'long', 
    year: 'numeric' 
});
</script>

<template>
    <div class="h-screen w-full bg-slate-50 text-slate-700 font-sans flex overflow-hidden">
        
        <!-- Mobile Sidebar Backdrop -->
        <div v-if="mobileMenuOpen" @click="mobileMenuOpen = false" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-40 md:hidden"></div>

        <!-- Sidebar (Desktop & Mobile Drawer - Strictly bounded to 100dvh dynamic viewport) -->
        <aside class="w-64 max-w-[85vw] flex-shrink-0 bg-white border-r border-slate-200 flex flex-col h-[100dvh] max-h-[100dvh] z-50 transition-transform duration-200 ease-in-out md:translate-x-0 fixed inset-y-0 left-0 md:static"
            :class="mobileMenuOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'">
            
            <!-- Brand Header -->
            <div class="h-14 sm:h-16 flex items-center justify-between px-4 sm:px-5 border-b border-slate-100 shrink-0">
                <Link href="/employee" prefetch class="flex items-center gap-3 group">
                    <img src="/images/logo-premium.png" alt="Logo Premium Kristal" class="w-9 h-9 sm:w-10 sm:h-10 object-contain shrink-0 transition-transform group-hover:scale-105" />
                    <div>
                        <h1 class="text-xs sm:text-sm font-bold text-slate-900 leading-tight">Premium<br>Es Kristal</h1>
                        <p class="text-[9px] text-slate-400 font-semibold tracking-wider uppercase">ABSENSI KARYAWAN</p>
                    </div>
                </Link>

                <!-- Close button on mobile -->
                <button @click="mobileMenuOpen = false" class="md:hidden text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100" title="Tutup Menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <!-- Navigation Links (Compact Spacing so it fits in one screen) -->
            <div class="flex-1 min-h-0 overflow-y-auto py-2.5 px-3 space-y-2">
                <div>
                    <p class="px-2 text-[10px] font-bold text-slate-400 mb-1 tracking-wider">MENU KARYAWAN</p>
                    <nav class="space-y-0.5">
                        <Link v-for="item in navigation" :key="item.name" :href="item.href" prefetch
                            class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-semibold transition-all"
                            :class="item.href === $page.url 
                                ? 'bg-blue-50/80 text-blue-700 font-bold border border-blue-100' 
                                : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'">
                            <div class="flex items-center min-w-0">
                                <svg class="w-4 h-4 mr-2.5 shrink-0" 
                                    :class="item.href === $page.url ? 'text-blue-600' : 'text-slate-400'" 
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon"></path>
                                </svg>
                                <span class="truncate">{{ item.name }}</span>
                            </div>
                        </Link>
                    </nav>
                </div>
            </div>

            <!-- Sidebar Footer (Docked at bottom, strictly visible within 100dvh) -->
            <div class="shrink-0 p-3 border-t border-slate-100 bg-white space-y-2">
                <div class="px-2 py-1 rounded-lg flex items-center justify-between bg-slate-50 border border-slate-100 text-[10px] font-medium text-slate-500">
                    <span class="flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse shrink-0"></span>
                        Operasional 24 jam
                    </span>
                    <span class="text-slate-400 font-bold">WITA</span>
                </div>

                <!-- Employee Profile Card -->
                <div class="flex items-center gap-2.5 p-2 rounded-xl bg-slate-50 border border-slate-100">
                    <div class="w-8 h-8 rounded-full flex items-center justify-center font-bold text-xs shrink-0"
                        :class="currentEmployeeData.isActive ? (currentEmployeeData.avatarBg || 'bg-blue-100 text-blue-700') : 'bg-slate-200 text-slate-500'">
                        {{ currentEmployeeData.initials || 'EM' }}
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-bold text-slate-900 truncate flex items-center gap-1">
                            <span>{{ currentEmployeeData.name }}</span>
                            <span v-if="!currentEmployeeData.isActive" class="px-1 py-0.2 bg-rose-100 text-rose-700 text-[9px] font-bold rounded">
                                Nonaktif
                            </span>
                        </p>
                        <p class="text-[10px] text-slate-400 truncate">{{ currentEmployeeData.id }} • {{ currentEmployeeData.division }} <span v-if="currentEmployeeData.username">• @{{ currentEmployeeData.username }}</span></p>
                    </div>
                </div>

                <!-- Dedicated Logout Button: Jelas & Sangat Mudah Dijangkau -->
                <Link href="/logout" method="post" as="button" 
                    class="w-full flex items-center justify-center gap-2 px-3 py-2 bg-rose-50 hover:bg-rose-100 active:bg-rose-200 text-rose-600 rounded-xl text-xs font-bold border border-rose-200/80 transition-colors cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                    <span>Keluar Akun (Logout)</span>
                </Link>
            </div>

        </aside>
        
        <!-- Main Content Area -->
        <main ref="mainContentRef" class="flex-1 flex flex-col h-screen overflow-y-auto min-w-0 bg-slate-50">
            
            <!-- Topbar (Compact 56-64px) -->
            <header class="h-14 sm:h-16 bg-white border-b border-slate-200 px-4 sm:px-6 lg:px-8 flex items-center justify-between shrink-0 sticky top-0 z-30">
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <!-- Hamburger button on mobile -->
                    <button @click="mobileMenuOpen = true" class="md:hidden p-1.5 -ml-1 text-slate-600 hover:text-slate-900 rounded-lg hover:bg-slate-100 border border-slate-200 shadow-2xs" title="Buka Menu">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                    </button>

                    <div class="text-xs sm:text-sm text-slate-500 font-medium truncate">
                        Karyawan<span class="mx-1 text-slate-300">&gt;</span> <span class="text-slate-900 font-semibold">{{ currentTitle }}</span>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-4 shrink-0">
                    <div class="hidden md:flex items-center gap-1.5 text-xs text-slate-600 font-medium">
                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        {{ currentDate }}
                    </div>

                    <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xs shrink-0">
                        {{ currentEmployeeData.initials}}
                    </div>
                </div>
            </header>

            <!-- Page Content Injection with Smooth Transition -->
            <div class="flex-1 w-full bg-slate-50">
                <Transition name="page-slide" mode="out-in" appear>
                    <div :key="$page.url" class="w-full">
                        <slot />
                    </div>
                </Transition>
            </div>

            <!-- Footer -->
            <footer class="p-6 border-t border-slate-200/80 text-center sm:flex sm:justify-between sm:items-center text-xs text-slate-400 bg-white/50 mt-auto">
                <div>&copy; 2026 Premium Es Kristal. Semua hak dilindungi.</div>
                <div class="mt-2 sm:mt-0">Kota Gorontalo, Gorontalo • WITA</div>
            </footer>

        </main>
    </div>
</template>
