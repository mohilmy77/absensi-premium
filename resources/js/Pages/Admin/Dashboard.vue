<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { isIzinOrSakit, getProofLabel, getProofButtonClass, isPdfUrl } from '../../utils/attendanceProof';
import { getInitials } from '../../utils/initials';

const props = defineProps({
    factory: { type: Object, default: () => ({}) },
    stats: { type: Object, default: () => ({}) },
    todayRecords: { type: Array, default: () => [] },
    weeklyTrend: { type: Array, default: () => [] },
    trendRangeLabel: { type: String, default: '7 Hari Terakhir' },
    maxDailyAttendance: { type: Number, default: 1 },
    shiftOperations: { type: Array, default: () => [] },
    leaderboard: { type: Array, default: () => [] },
    recentActivities: { type: Array, default: () => [] },
});

const searchQuery = ref('');
const selectedDivision = ref('Semua divisi');
const divisions = ['Semua divisi', 'Produksi', 'Kasir', 'Supervisor', 'Driver'];

const recentAttendances = computed(() => props.todayRecords || []);

const activeEmployeesCount = computed(() => props.stats?.activeEmployees ?? 0);

// Dynamic Metrics from backend stats
const countHadir = computed(() => props.stats?.hadirToday ?? 0);
const countTerlambat = computed(() => props.stats?.terlambat ?? 0);
const countIzinSakit = computed(() => props.stats?.izinSakit ?? 0);
const countAlpa = computed(() => props.stats?.alpa ?? 0);

const todayFormatted = computed(() => {
    try {
        return new Intl.DateTimeFormat('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        }).format(new Date());
    } catch (e) {
        return 'Hari ini';
    }
});

const currentMonthYear = computed(() => {
    try {
        return new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(new Date());
    } catch (e) {
        return '';
    }
});

const topEmployees = computed(() => {
    if (props.leaderboard && props.leaderboard.length > 0) {
        return props.leaderboard.slice(0, 3);
    }
    return [];
});

const weeklyTrendList = computed(() => props.weeklyTrend || []);

const maxTrendCount = computed(() => {
    const maxVal = Math.max(
        props.maxDailyAttendance || 1,
        ...weeklyTrendList.value.map(d => Math.max(d.tepatWaktu || 0, d.terlambat || 0, d.alpa || 0, 1))
    );
    return maxVal > 0 ? maxVal : 10;
});

const shiftOperationsList = computed(() => props.shiftOperations || []);

const metrics = computed(() => [
    { title: 'Karyawan hadir', value: countHadir.value, sub: 'karyawan', trend: 'Tercatat hadir hari ini', trendUp: true, icon: 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', bg: 'bg-blue-50', text: 'text-blue-600' },
    { title: 'Terlambat', value: countTerlambat.value, sub: 'karyawan', trend: 'Termasuk dalam karyawan hadir', icon: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z', bg: 'bg-amber-50', text: 'text-amber-500' },
    { title: 'Izin / sakit', value: countIzinSakit.value, sub: 'karyawan', trend: 'Status izin resmi', icon: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2', bg: 'bg-sky-50', text: 'text-sky-500' },
    { title: 'Alpa', value: countAlpa.value, sub: 'karyawan', trend: 'Harus ditindaklanjuti admin', icon: 'M13 7a4 4 0 11-8 0 4 4 0 018 0zM9 14a6 6 0 00-6 6h12a6 6 0 00-6-6zM21 12h-6', bg: 'bg-rose-50', text: 'text-rose-500' },
]);

// Photo modal states
const showPhotoModal = ref(false);
const selectedPhotoRecord = ref(null);
const selectedPhotoType = ref('masuk'); // 'masuk' | 'pulang'

const openPhotoModal = (rec, type = 'masuk') => {
    selectedPhotoRecord.value = rec;
    selectedPhotoType.value = type;
    showPhotoModal.value = true;
};

const currentModalPhoto = computed(() => {
    if (!selectedPhotoRecord.value) return null;
    if (selectedPhotoType.value === 'pulang') {
        return selectedPhotoRecord.value.photoOut || null;
    }
    return selectedPhotoRecord.value.photo || null;
});

const currentModalTime = computed(() => {
    if (!selectedPhotoRecord.value) return '-';
    if (selectedPhotoType.value === 'pulang') {
        return selectedPhotoRecord.value.timeOut || '-';
    }
    return selectedPhotoRecord.value.timeIn || '-';
});

const formatDateIndo = (dateStr) => {
    if (!dateStr) return 'Hari ini';
    try {
        const parts = dateStr.split('-');
        if (parts.length === 3) {
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            const day = parseInt(parts[2], 10);
            const month = months[parseInt(parts[1], 10) - 1];
            const year = parts[0];
            return `${day} ${month} ${year}`;
        }
    } catch (e) {}
    return dateStr;
};

const activities = computed(() => {
    if (props.recentActivities && props.recentActivities.length > 0) {
        return props.recentActivities;
    }
    return recentAttendances.value.slice(0, 6).map(att => ({
        text: `${att.name} melakukan ${att.timeIn !== '-' ? 'absen masuk' : 'pencatatan status ' + att.status}`,
        time: att.timeIn !== '-' ? att.timeIn : '08:00',
        type: att.status === 'Tepat waktu' ? 'success' : (att.status === 'Terlambat' ? 'warning' : 'info'),
    }));
});

const filteredAttendances = computed(() => {
    return recentAttendances.value.filter(att => {
        const matchName = String(att.name || '').toLowerCase().includes(searchQuery.value.toLowerCase()) ||
                          String(att.employeeId || att.id || '').toLowerCase().includes(searchQuery.value.toLowerCase()) ||
                          String(att.username || '').toLowerCase().includes(searchQuery.value.toLowerCase());
        const matchDiv = selectedDivision.value === 'Semua divisi' || att.division === selectedDivision.value;
        return matchName && matchDiv;
    });
});
</script>

<template>
    <Head title="Dashboard Admin" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-[1600px] mx-auto w-full space-y-6">
            
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Dashboard</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">Selamat datang kembali, Admin. Berikut ringkasan operasional hari ini.</p>
                </div>
                <div class="flex items-center gap-3 w-full sm:w-auto">
                    <button class="w-full sm:w-auto justify-center bg-white border border-slate-200 text-slate-700 px-4 py-2.5 rounded-lg text-xs sm:text-sm font-medium flex items-center gap-2 hover:bg-slate-50 transition-colors shadow-sm">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        {{ todayFormatted }}
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Chart Container -->
                <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                    <div class="flex justify-between items-center mb-6">
                        <div>
                            <h3 class="text-lg font-bold text-slate-900">Tren kehadiran</h3>
                            <p class="text-xs text-slate-500 mt-1">Ringkasan kehadiran karyawan 7 hari terakhir</p>
                        </div>
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-600 bg-slate-50 px-2.5 py-1.5 rounded-lg border border-slate-100">
                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            <span>{{ trendRangeLabel }}</span>
                        </div>
                    </div>
                    
                    <div class="flex items-center gap-4 text-xs font-medium text-slate-500 mb-6">
                        <div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-blue-600"></span> Tepat waktu</div>
                        <div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-amber-400"></span> Terlambat</div>
                        <div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-slate-300"></span> Alpa</div>
                    </div>

                    <!-- Dynamic Bar Chart -->
                    <div class="h-64 flex items-end justify-between px-2 gap-3 sm:gap-4">
                        <div v-for="day in weeklyTrendList" :key="day.date || day.dayLabel" class="flex flex-col items-center gap-2 flex-1 min-w-0">
                            <div class="w-full flex items-end justify-center gap-1 h-48 border-b border-slate-100 pb-2">
                                <div class="w-2.5 sm:w-3 rounded-t-sm bg-blue-600 transition-all hover:opacity-80" 
                                    :style="{ height: `${Math.min(100, Math.round(((day.tepatWaktu || 0) / maxTrendCount) * 100))}%` }" 
                                    :title="`${day.dayLabel} - Tepat waktu: ${day.tepatWaktu || 0}`"></div>
                                <div class="w-2.5 sm:w-3 rounded-t-sm bg-amber-400 transition-all hover:opacity-80" 
                                    :style="{ height: `${Math.min(100, Math.round(((day.terlambat || 0) / maxTrendCount) * 100))}%` }" 
                                    :title="`${day.dayLabel} - Terlambat: ${day.terlambat || 0}`"></div>
                                <div class="w-2.5 sm:w-3 rounded-t-sm bg-slate-300 transition-all hover:opacity-80" 
                                    :style="{ height: `${Math.min(100, Math.round(((day.alpa || 0) / maxTrendCount) * 100))}%` }" 
                                    :title="`${day.dayLabel} - Alpa: ${day.alpa || 0}`"></div>
                            </div>
                            <span class="text-[10px] font-semibold truncate w-full text-center" 
                                :class="day.isToday ? 'text-blue-600 font-bold' : 'text-slate-500'">
                                {{ day.dayLabel }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Shift Status (Dynamic) -->
                <div class="lg:col-span-1 bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-lg font-bold text-slate-900">Operasional shift</h3>
                        <Link href="/admin/schedule" class="text-xs font-semibold text-blue-600 flex items-center gap-1 hover:underline">
                            Lihat jadwal
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                        </Link>
                    </div>
                    
                    <div class="space-y-4 flex-1">
                        <div v-for="sh in shiftOperationsList" :key="sh.name" 
                            class="p-4 rounded-xl border transition-all"
                            :class="sh.status === 'Berlangsung' ? 'border-blue-200 bg-blue-50/50' : 'border-slate-100 bg-slate-50/70'">
                            <div class="flex justify-between items-start mb-2">
                                <div class="flex items-center gap-2 font-bold text-slate-900">
                                    <svg v-if="sh.name === 'Shift 1'" class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                                    <svg v-else-if="sh.name === 'Shift 2'" class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 0a2 2 0 100 4 2 2 0 000-4z"></path></svg>
                                    <svg v-else class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"></path></svg>
                                    {{ sh.name }}
                                </div>
                                <span v-if="sh.status === 'Berlangsung'" class="bg-blue-600 text-white text-[10px] font-bold px-2 py-0.5 rounded flex items-center gap-1">
                                    <span class="w-1.5 h-1.5 bg-white rounded-full animate-pulse"></span>Berlangsung
                                </span>
                                <span v-else-if="sh.status === 'Berikutnya'" class="bg-sky-50 text-sky-600 text-[10px] font-bold px-2 py-0.5 rounded border border-sky-100">
                                    Berikutnya
                                </span>
                                <span v-else class="bg-slate-100 text-slate-500 text-[10px] font-bold px-2 py-0.5 rounded border border-slate-200">
                                    Selesai
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 mb-3">{{ sh.time }}</p>
                            <div class="flex justify-between text-[11px] font-medium mb-1.5">
                                <span class="text-slate-600">{{ sh.scheduledCount }} karyawan terjadwal</span>
                                <span class="text-slate-900 font-bold">{{ sh.attendedCount }}/{{ sh.scheduledCount }} hadir</span>
                            </div>
                            <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                                <div class="h-full rounded-full transition-all" 
                                    :class="sh.status === 'Berlangsung' ? 'bg-blue-600' : 'bg-slate-400'" 
                                    :style="{ width: `${sh.percent}%` }"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
                <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Absensi hari ini</h3>
                        <p class="text-xs text-slate-500 mt-1">{{ todayFormatted }} - {{ recentAttendances.length }} karyawan tercatat</p>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full md:w-auto">
                        <div class="relative flex-1 sm:flex-initial">
                            <input v-model="searchQuery" type="text" placeholder="Cari nama karyawan..." 
                                class="w-full sm:w-60 pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-800 transition-all">
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>
                        <div class="relative inline-block w-full sm:w-auto">
                            <select v-model="selectedDivision" 
                                class="w-full sm:w-auto appearance-none pl-3.5 pr-10 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
                                <option v-for="div in divisions" :key="div" :value="div">{{ div }}</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 border-b border-slate-100 text-xs text-slate-500">
                            <tr>
                                <th class="px-6 py-4 font-semibold">Karyawan (ID / Username)</th>
                                <th class="px-6 py-4 font-semibold">Divisi</th>
                                <th class="px-6 py-4 font-semibold">Shift</th>
                                <th class="px-6 py-4 font-semibold">Jam masuk</th>
                                <th class="px-6 py-4 font-semibold">Status</th>
                                <th class="px-6 py-4 font-semibold text-center">Bukti foto</th>
                                <th class="px-6 py-4 font-semibold text-right">Poin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="att in filteredAttendances" :key="att.id" class="hover:bg-slate-50 transition-colors">
                                <td class="px-6 py-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-[10px] shrink-0">
                                            {{ getInitials(att.name) }}
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-900 text-[13px]">{{ att.name }}</p>
                                            <p class="text-[10px] text-slate-400 font-mono">
                                                <span class="font-semibold text-slate-700">{{ att.employeeId || att.id }}</span>
                                                <span v-if="att.username" class="text-blue-600"> • {{ att.username }}</span>
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-[13px] text-slate-600">{{ att.division }}</td>
                                <td class="px-6 py-3">
                                    <span class="text-xs font-semibold text-slate-700">{{ att.shift }}</span>
                                </td>
                                <td class="px-6 py-3 text-[13px] text-slate-600 font-medium">{{ att.timeIn }} <span v-if="att.timeIn !== '-'" class="text-[10px] text-slate-400 font-normal">WITA</span></td>
                                <td class="px-6 py-3">
                                    <span class="inline-flex items-center px-2 py-1 rounded-md text-[11px] font-bold border"
                                        :class="{
                                            'bg-emerald-50 text-emerald-600 border-emerald-100': att.status === 'Tepat waktu',
                                            'bg-amber-50 text-amber-600 border-amber-100': att.status === 'Terlambat',
                                            'bg-sky-50 text-sky-600 border-sky-100': att.status.includes('Izin'),
                                            'bg-violet-50 text-violet-700 border-violet-200': att.status === 'Rotasi Shift',
                                            'bg-rose-50 text-rose-600 border-rose-100': att.status === 'Alpa',
                                        }">
                                        <svg v-if="att.status === 'Tepat waktu'" class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                                        <svg v-if="att.status === 'Terlambat'" class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        <svg v-if="att.status.includes('Izin')" class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"></path></svg>
                                        <svg v-if="att.status === 'Rotasi Shift'" class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                                        {{ att.status }}
                                    </span>
                                </td>
                                <td class="px-6 py-3 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <button v-if="att.photo" @click="openPhotoModal(att, 'masuk')" 
                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold border rounded-lg transition-colors shadow-2xs"
                                            :class="getProofButtonClass(att)"
                                            :title="`Lihat bukti foto ${getProofLabel(att).toLowerCase()}`">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path></svg>
                                            <span>{{ getProofLabel(att) }}</span>
                                        </button>
                                        <button v-if="att.photoOut" @click="openPhotoModal(att, 'pulang')" 
                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-600 hover:text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/80 rounded-lg transition-colors shadow-2xs"
                                            title="Lihat foto bukti pulang">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                                            <span>Pulang</span>
                                        </button>
                                        <span v-if="!att.photo && !att.photoOut" class="text-xs text-slate-400 italic">-</span>
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-[13px] font-bold text-slate-700 text-right">{{ att.points }}</td>
                            </tr>
                            <tr v-if="filteredAttendances.length === 0">
                                <td colspan="7" class="px-6 py-10 text-center text-slate-400 text-xs">
                                    Tidak ada data absensi yang sesuai dengan kriteria pencarian.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-slate-100 flex justify-between items-center text-xs text-slate-500 bg-slate-50/50">
                    <span>Menampilkan {{ filteredAttendances.length }} dari {{ recentAttendances.length }} karyawan</span>
                    <Link href="/admin/manual-attendance" class="font-semibold text-blue-600 hover:underline flex items-center gap-1">
                        <span>Lihat semua di Rekap Absensi</span>
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </Link>
                </div>
            </div>

            <!-- Bottom Row -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Karyawan Terbaik (Top 3) -->
                <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col justify-between">
                    <div class="flex justify-between items-center mb-5">
                        <div class="flex items-center gap-2 font-bold text-slate-900 text-sm">
                            <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path></svg>
                            Karyawan terbaik bulan ini (Top 3)
                        </div>
                        <span class="text-xs text-slate-500 font-medium">{{ currentMonthYear }}</span>
                    </div>

                    <div v-if="topEmployees.length > 0" class="space-y-3">
                        <div v-for="emp in topEmployees" :key="emp.rank" 
                            class="flex items-center justify-between p-3 rounded-xl border transition-all"
                            :class="emp.rank === 1 ? 'bg-amber-50/60 border-amber-200/80 shadow-xs' : 'bg-slate-50/70 border-slate-100'">
                            <div class="flex items-center gap-3">
                                <div class="w-7 h-7 rounded-full flex items-center justify-center font-extrabold text-xs shrink-0"
                                    :class="{
                                        'bg-amber-400 text-amber-950 shadow-xs': emp.rank === 1,
                                        'bg-slate-300 text-slate-800': emp.rank === 2,
                                        'bg-amber-700/20 text-amber-900 font-bold': emp.rank === 3,
                                    }">
                                    #{{ emp.rank }}
                                </div>
                                <div class="w-9 h-9 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xs shrink-0">
                                    {{ getInitials(emp.name, emp.avatar || 'EM') }}
                                </div>
                                <div>
                                    <p class="text-xs font-bold text-slate-900 leading-tight">{{ emp.name }}</p>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        {{ emp.division }} • <span class="font-mono text-slate-600">{{ emp.nik }}</span>
                                    </p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-lg font-extrabold text-blue-600 leading-none">{{ emp.points }}</p>
                                <p class="text-[10px] text-slate-400 font-medium mt-0.5">poin</p>
                            </div>
                        </div>
                    </div>
                    <div v-else class="py-6 text-center text-slate-400 text-xs">
                        Belum ada perolehan poin karyawan bulan ini.
                    </div>
                </div>

                <!-- Aktivitas Terbaru -->
                <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="font-bold text-slate-900 text-sm">Aktivitas terbaru</h3>
                        <span class="bg-blue-50 text-blue-600 text-[10px] font-bold px-2 py-0.5 rounded">Hari ini</span>
                    </div>
                    <div class="space-y-4">
                        <div v-for="(act, index) in activities" :key="index" class="flex items-start gap-3">
                            <div class="mt-0.5">
                                <div v-if="act.type === 'success'" class="w-5 h-5 rounded-full bg-blue-50 flex items-center justify-center">
                                    <svg class="w-3 h-3 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                                </div>
                                <div v-else class="w-5 h-5 rounded-full bg-sky-50 flex items-center justify-center">
                                    <svg class="w-3 h-3 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                </div>
                            </div>
                            <div class="flex-1 flex justify-between items-start border-b border-slate-50 pb-4">
                                <p class="text-xs text-slate-700 font-medium">{{ act.text }}</p>
                                <span class="text-[10px] text-slate-400 shrink-0">{{ act.time }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
        </div>

        <!-- Bukti Foto Modal (Lightbox) -->
        <div v-if="showPhotoModal && selectedPhotoRecord" class="fixed inset-0 z-50 overflow-y-auto p-3 sm:p-4 md:p-6 bg-slate-950/70 backdrop-blur-sm flex items-center justify-center min-h-full">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg my-auto max-h-[calc(100vh-2rem)] sm:max-h-[calc(100vh-3.5rem)] flex flex-col overflow-hidden transform transition-all">
                <div class="px-5 sm:px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50 shrink-0">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <span>{{ selectedPhotoType !== 'pulang' && isIzinOrSakit(selectedPhotoRecord) ? `Bukti Lampiran ${getProofLabel(selectedPhotoRecord)}` : `Verifikasi Bukti Foto Absen ${selectedPhotoType === 'pulang' ? 'Pulang' : 'Masuk'}` }}</span>
                            <span v-if="selectedPhotoType === 'pulang' || !isIzinOrSakit(selectedPhotoRecord)" class="bg-emerald-100 text-emerald-700 text-[10px] font-bold px-2 py-0.5 rounded-full">GPS Valid</span>
                            <span v-else class="bg-sky-100 text-sky-700 text-[10px] font-bold px-2 py-0.5 rounded-full">Lampiran {{ getProofLabel(selectedPhotoRecord) }}</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">{{ selectedPhotoRecord.name }} • {{ selectedPhotoRecord.division }} ({{ selectedPhotoRecord.shift }})</p>
                    </div>
                    <button @click="showPhotoModal = false" class="text-slate-400 hover:text-slate-600 transition-colors p-1 rounded-md hover:bg-slate-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <!-- Toggle Selector Masuk / Pulang if both or Pulang available -->
                <div v-if="selectedPhotoRecord.photoOut || (selectedPhotoRecord.photo && selectedPhotoRecord.timeOut !== '-')" class="px-5 sm:px-6 pt-3 bg-white shrink-0">
                    <div class="flex items-center gap-2 p-1 bg-slate-100 rounded-xl">
                        <button @click="selectedPhotoType = 'masuk'" 
                            class="flex-1 py-1.5 px-3 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1.5"
                            :class="selectedPhotoType === 'masuk' ? 'bg-white text-blue-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"></path></svg>
                            <span>Foto {{ getProofLabel(selectedPhotoRecord) }} ({{ selectedPhotoRecord.timeIn }})</span>
                        </button>
                        <button v-if="selectedPhotoRecord.photoOut" @click="selectedPhotoType = 'pulang'" 
                            class="flex-1 py-1.5 px-3 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1.5"
                            :class="selectedPhotoType === 'pulang' ? 'bg-white text-emerald-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                            <span>Foto Pulang ({{ selectedPhotoRecord.timeOut }})</span>
                        </button>
                    </div>
                </div>

                <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1">
                    <!-- Photo Display Container -->
                    <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-900 shadow-inner flex items-center justify-center aspect-4/3 relative">
                        <template v-if="currentModalPhoto">
                            <iframe v-if="isPdfUrl(currentModalPhoto)"
                                :src="currentModalPhoto"
                                class="w-full h-full bg-white"
                                title="Lampiran PDF"></iframe>
                            <img v-else
                                :src="currentModalPhoto"
                                :alt="`Bukti ${getProofLabel(selectedPhotoRecord)} ${selectedPhotoRecord.name}`"
                                class="w-full h-full object-contain bg-slate-950" />
                        </template>
                        <div v-else class="text-slate-400 text-xs text-center p-6 flex flex-col items-center gap-2">
                            <svg class="w-8 h-8 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            <span>Foto bukti {{ selectedPhotoType === 'pulang' ? 'pulang' : getProofLabel(selectedPhotoRecord).toLowerCase() }} tidak tersedia.</span>
                        </div>
                    </div>
                    <div v-if="currentModalPhoto && isPdfUrl(currentModalPhoto)" class="flex justify-end">
                        <a :href="currentModalPhoto" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-blue-600 hover:text-blue-800 underline">
                            Buka file PDF di tab baru
                        </a>
                    </div>

                    <!-- Details Metadata -->
                    <div class="bg-slate-50 rounded-xl p-4 border border-slate-100 space-y-2 text-xs">
                        <div class="flex justify-between items-center">
                            <span class="text-slate-500">Waktu & Tanggal:</span>
                            <span class="font-bold text-slate-800">
                                {{ currentModalTime !== '-' ? `${currentModalTime} WITA • ` : '' }}{{ formatDateIndo(selectedPhotoRecord.date) }} ({{ selectedPhotoType === 'pulang' ? 'Presensi Pulang' : (isIzinOrSakit(selectedPhotoRecord) ? getProofLabel(selectedPhotoRecord) : 'Presensi Datang') }})
                            </span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-500">Status Kehadiran:</span>
                            <span class="font-bold text-blue-600">{{ selectedPhotoRecord.status }} ({{ selectedPhotoRecord.points }} poin)</span>
                        </div>
                        <template v-if="selectedPhotoType === 'pulang' || !isIzinOrSakit(selectedPhotoRecord)">
                            <div class="flex justify-between items-center">
                                <span class="text-slate-500">Titik Koordinat:</span>
                                <div class="flex items-center gap-2">
                                    <template v-if="selectedPhotoRecord.lat && selectedPhotoRecord.lng">
                                        <span class="font-mono text-slate-700 font-semibold">{{ Number(selectedPhotoRecord.lat).toFixed(6) }}, {{ Number(selectedPhotoRecord.lng).toFixed(6) }}</span>
                                        <a :href="`https://maps.google.com/?q=${selectedPhotoRecord.lat},${selectedPhotoRecord.lng}`" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:text-blue-800 text-[11px] font-semibold underline inline-flex items-center gap-1">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                            Buka Maps
                                        </a>
                                    </template>
                                    <span v-else-if="props.factory?.latitude && props.factory?.longitude" class="font-mono text-slate-700 font-semibold">
                                        {{ Number(props.factory.latitude).toFixed(6) }}, {{ Number(props.factory.longitude).toFixed(6) }}
                                    </span>
                                    <span v-else class="text-slate-400">-</span>
                                </div>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-500">Jarak ke Pabrik:</span>
                                <span class="font-bold text-emerald-600">
                                    {{ selectedPhotoRecord.distanceMeters || selectedPhotoRecord.distance ? `${selectedPhotoRecord.distanceMeters || selectedPhotoRecord.distance} meter (Di dalam radius ${props.factory?.radius_meters ?? 100}m)` : 'Terverifikasi dalam radius pabrik' }}
                                </span>
                            </div>
                        </template>
                    </div>
                </div>
                <div class="px-5 sm:px-6 py-3.5 border-t border-slate-100 bg-slate-50 flex justify-end shrink-0">
                    <button @click="showPhotoModal = false" class="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-lg transition-colors">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
</template>
