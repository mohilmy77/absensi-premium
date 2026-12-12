<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { isIzinOrSakit, getProofLabel, getProofButtonClass, isPdfUrl } from '../../utils/attendanceProof';

const props = defineProps({
    factory: { type: Object, default: () => ({}) },
    records: {
        type: Object,
        default: () => ({ data: [], current_page: 1, last_page: 1, per_page: 6, total: 0, from: 0, to: 0 }),
    },
    stats: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user);
const activeEmployee = computed(() => {
    if (authUser.value) {
        return {
            id: authUser.value.nik,
            name: authUser.value.name,
            division: authUser.value.employee_profile?.division || 'Produksi',
            isActive: authUser.value.is_active,
        };
    }
    return {};
});

// Filters
const selectedPeriod = ref(props.filters?.period || 'Semua');
const selectedStatus = ref(props.filters?.status || 'Semua status');
const searchQuery = ref(props.filters?.search || '');

const periodOptions = ['Semua', '7 Hari Terakhir', '30 Hari Terakhir', 'Bulan Ini'];
const statusOptions = ['Semua status', 'Tepat waktu', 'Terlambat', 'Izin', 'Sakit', 'Alpa', 'Rotasi Shift'];

// Modal Bukti Foto (Lightbox)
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
    return selectedPhotoType.value === 'pulang' ? selectedPhotoRecord.value.photoOut : selectedPhotoRecord.value.photo;
});

const currentModalTime = computed(() => {
    if (!selectedPhotoRecord.value) return '-';
    return selectedPhotoType.value === 'pulang' ? selectedPhotoRecord.value.timeOut : selectedPhotoRecord.value.timeIn;
});

// Format Date Indo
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

// Server-paginated records & aggregate summary
const paginatedRecords = computed(() => props.records?.data || []);
const totalRecords = computed(() => props.records?.total ?? 0);
const currentPage = computed(() => props.records?.current_page ?? 1);
const totalPages = computed(() => props.records?.last_page ?? 1);
const fromItem = computed(() => props.records?.from ?? 0);
const toItem = computed(() => props.records?.to ?? 0);

const totalHadir = computed(() => props.stats?.totalHadir ?? 0);
const totalTepatWaktu = computed(() => props.stats?.totalTepatWaktu ?? 0);
const totalTerlambat = computed(() => props.stats?.totalTerlambat ?? 0);
const totalPoin = computed(() => props.stats?.totalPoin ?? 0);

const fetchHistory = (pageNum = 1) => {
    const params = { page: pageNum };
    if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
    if (selectedPeriod.value && selectedPeriod.value !== 'Semua') params.period = selectedPeriod.value;
    if (selectedStatus.value && selectedStatus.value !== 'Semua status') params.status = selectedStatus.value;

    router.get(route('employee.history'), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const visiblePages = computed(() => {
    const last = totalPages.value;
    const cur = currentPage.value;
    if (last <= 7) {
        return Array.from({ length: last }, (_, i) => i + 1);
    }
    const pages = [1];
    const start = Math.max(2, cur - 1);
    const end = Math.min(last - 1, cur + 1);
    if (start > 2) pages.push('...');
    for (let p = start; p <= end; p++) pages.push(p);
    if (end < last - 1) pages.push('...');
    pages.push(last);
    return pages;
});

const goToPage = (pageNum) => {
    if (typeof pageNum !== 'number' || pageNum < 1 || pageNum > totalPages.value || pageNum === currentPage.value) {
        return;
    }
    fetchHistory(pageNum);
};

let searchDebounce = null;
watch(searchQuery, () => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        fetchHistory(1);
    }, 300);
});
</script>

<template>
    <Head title="Riwayat Absensi" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-7xl mx-auto w-full space-y-6">

        <!-- Inactive Employee Alert Banner (Konsistensi Semua Halaman Karyawan) -->
        <div v-if="!activeEmployee?.isActive" class="p-4 sm:p-5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 flex items-start gap-3.5 shadow-xs">
            <div class="w-10 h-10 rounded-xl bg-rose-100 flex items-center justify-center shrink-0 text-rose-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
            <div>
                <h4 class="font-bold text-sm text-rose-900">Status Akun: Nonaktif</h4>
                <p class="text-xs text-rose-700 mt-1 leading-relaxed">
                    Akun Anda saat ini dinonaktifkan oleh administrator. Akses presensi mandiri, kamera, dan perolehan poin kehadiran ditangguhkan. Silakan hubungi bagian HRD atau Admin untuk informasi pengaktifan kembali.
                </p>
            </div>
        </div>
        
        <!-- Header -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <h1 class="text-2xl sm:text-[28px] font-extrabold text-slate-900 leading-tight">Riwayat Absensi</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Arsip lengkap catatan absensi masuk, pulang, dan perolehan poin Anda.
                </p>
            </div>
        </div>

        <!-- 4 Summary Metric Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
                <span class="text-xs text-slate-500 font-medium">Total Kehadiran</span>
                <div class="flex items-baseline gap-1 mt-2">
                    <span class="text-2xl sm:text-3xl font-black text-slate-900">{{ totalHadir }}</span>
                    <span class="text-xs text-slate-400">hari</span>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
                <span class="text-xs text-slate-500 font-medium">Tepat Waktu</span>
                <div class="flex items-baseline gap-1 mt-2">
                    <span class="text-2xl sm:text-3xl font-black text-emerald-600">{{ totalTepatWaktu }}</span>
                    <span class="text-xs text-slate-400">kali</span>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
                <span class="text-xs text-slate-500 font-medium">Terlambat</span>
                <div class="flex items-baseline gap-1 mt-2">
                    <span class="text-2xl sm:text-3xl font-black text-amber-500">{{ totalTerlambat }}</span>
                    <span class="text-xs text-slate-400">kali</span>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
                <span class="text-xs text-slate-500 font-medium">Akumulasi Poin</span>
                <div class="flex items-baseline gap-1 mt-2">
                    <span class="text-2xl sm:text-3xl font-black text-blue-600">+{{ totalPoin }}</span>
                    <span class="text-xs text-slate-400">poin</span>
                </div>
            </div>
        </div>

        <!-- Main Content Table Card -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden flex flex-col">
            
            <!-- Filter Bar -->
            <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Daftar Rekap Kehadiran</h3>
                    <p class="text-xs text-slate-500 mt-0.5">{{ totalRecords }} catatan ditemukan</p>
                </div>
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 w-full md:w-auto">
                    
                    <!-- Search Input -->
                    <div class="relative w-full sm:w-52">
                        <input v-model="searchQuery" type="text" placeholder="Cari tanggal / shift..." 
                            class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-800 transition-all">
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                    </div>

                    <!-- Periode Dropdown -->
                    <div class="relative inline-block w-full sm:w-auto">
                        <select v-model="selectedPeriod" @change="fetchHistory(1)"
                            class="w-full appearance-none pl-3.5 pr-10 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
                            <option v-for="p in periodOptions" :key="p" :value="p">{{ p }}</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </div>
                    </div>

                    <!-- Status Dropdown -->
                    <div class="relative inline-block w-full sm:w-auto">
                        <select v-model="selectedStatus" @change="fetchHistory(1)"
                            class="w-full appearance-none pl-3.5 pr-10 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
                            <option v-for="s in statusOptions" :key="s" :value="s">{{ s }}</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 font-semibold">
                        <tr>
                            <th class="px-6 py-4">Tanggal</th>
                            <th class="px-6 py-4">Shift</th>
                            <th class="px-6 py-4">Jam Masuk</th>
                            <th class="px-6 py-4">Jam Pulang</th>
                            <th class="px-6 py-4">Status Kehadiran</th>
                            <th class="px-6 py-4 text-center">Bukti Foto</th>
                            <th class="px-6 py-4 text-right">Perolehan Poin</th>
                            <th class="px-6 py-4">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="rec in paginatedRecords" :key="rec.id" class="hover:bg-slate-50/80 transition-colors">
                            <td class="px-6 py-4 font-semibold text-slate-800">
                                {{ formatDateIndo(rec.date) }}
                            </td>
                            <td class="px-6 py-4 text-slate-600 font-medium">
                                <span class="px-2.5 py-1 bg-slate-100 rounded-md font-semibold text-[11px]">{{ rec.shift || 'Shift 1' }}</span>
                            </td>
                            <td class="px-6 py-4 text-slate-700 font-mono font-medium">
                                {{ rec.timeIn && rec.timeIn !== '-' ? `${rec.timeIn} WITA` : '-' }}
                            </td>
                            <td class="px-6 py-4 text-slate-700 font-mono font-medium">
                                {{ rec.timeOut && rec.timeOut !== '-' ? `${rec.timeOut} WITA` : '-' }}
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold border"
                                    :class="{
                                        'bg-emerald-50 text-emerald-600 border-emerald-100': (rec.status || '').includes('Tepat waktu'),
                                        'bg-amber-50 text-amber-600 border-amber-100': (rec.status || '').includes('Terlambat'),
                                        'bg-sky-50 text-sky-600 border-sky-100': (rec.status || '').includes('Izin') || (rec.status || '').includes('Sakit'),
                                        'bg-violet-50 text-violet-700 border-violet-200': rec.status === 'Rotasi Shift',
                                        'bg-rose-50 text-rose-600 border-rose-100': rec.status === 'Alpa',
                                    }">
                                    <svg v-if="(rec.status || '').includes('Tepat waktu')" class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                                    <svg v-if="(rec.status || '').includes('Terlambat')" class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    <svg v-if="rec.status === 'Rotasi Shift'" class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                                    {{ rec.status || 'Belum presensi' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button v-if="rec.photo" @click="openPhotoModal(rec, 'masuk')" 
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold border rounded-lg transition-colors shadow-2xs"
                                        :class="getProofButtonClass(rec)"
                                        :title="`Lihat foto bukti ${getProofLabel(rec).toLowerCase()}`">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path></svg>
                                        <span>{{ getProofLabel(rec) }}</span>
                                    </button>
                                    <button v-if="rec.photoOut" @click="openPhotoModal(rec, 'pulang')" 
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-600 hover:text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/80 rounded-lg transition-colors shadow-2xs"
                                        title="Lihat foto bukti pulang">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                                        <span>Pulang</span>
                                    </button>
                                    <span v-if="!rec.photo && !rec.photoOut" class="text-slate-400 italic">-</span>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-right font-black text-slate-800 text-sm">
                                <span :class="Number(rec.points) > 0 ? 'text-blue-600' : 'text-slate-400'">
                                    {{ rec.points !== null && rec.points !== undefined ? (Number(rec.points) > 0 ? `+${rec.points}` : rec.points) : '-' }}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <span v-if="Number(rec.penalty) > 0" class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200/80">
                                    Potongan Rp {{ Number(rec.penalty).toLocaleString('id-ID') }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="paginatedRecords.length === 0">
                            <td colspan="8" class="px-6 py-12 text-center text-slate-400">
                                Tidak ada catatan riwayat absensi yang cocok dengan kriteria filter.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Table Footer Server Pagination (6 items per page) -->
            <div class="p-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center gap-3 bg-white">
                <span class="text-xs text-slate-500">
                    Menampilkan 
                    <span class="font-semibold text-slate-700">{{ fromItem }}</span> - 
                    <span class="font-semibold text-slate-700">{{ toItem }}</span> 
                    dari <span class="font-semibold text-slate-700">{{ totalRecords }}</span> catatan
                </span>
                <div class="flex items-center gap-2">
                    <button 
                        @click="goToPage(currentPage - 1)" 
                        :disabled="currentPage <= 1"
                        class="px-3 py-1.5 text-xs font-semibold rounded-lg border transition-all"
                        :class="currentPage <= 1 ? 'text-slate-300 bg-slate-50 border-slate-100 cursor-not-allowed' : 'text-slate-600 bg-white border-slate-200 hover:bg-slate-50 active:scale-95'">
                        Sebelumnya
                    </button>
                    <div class="flex items-center gap-1">
                        <template v-for="(p, i) in visiblePages" :key="`p-${i}-${p}`">
                            <span v-if="p === '...'" class="px-1.5 text-xs text-slate-400 select-none">...</span>
                            <button v-else
                                @click="goToPage(p)"
                                class="w-7 h-7 text-xs rounded-lg transition-colors flex items-center justify-center"
                                :class="p === currentPage ? 'bg-blue-600 text-white font-bold shadow-xs' : 'text-slate-600 hover:bg-slate-100 font-medium'">
                                {{ p }}
                            </button>
                        </template>
                    </div>
                    <button 
                        @click="goToPage(currentPage + 1)" 
                        :disabled="currentPage >= totalPages"
                        class="px-3 py-1.5 text-xs font-semibold rounded-lg border transition-all"
                        :class="currentPage >= totalPages ? 'text-slate-300 bg-slate-50 border-slate-100 cursor-not-allowed' : 'text-slate-600 bg-white border-slate-200 hover:bg-slate-50 active:scale-95'">
                        Berikutnya
                    </button>
                </div>
            </div>

        </div>

        <!-- Lightbox Modal Bukti Foto Selfie Karyawan -->
        <div v-if="showPhotoModal && selectedPhotoRecord" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-950/70 backdrop-blur-sm overflow-y-auto">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg overflow-hidden transform transition-all my-auto max-h-[calc(100vh-2rem)] sm:max-h-[calc(100vh-3.5rem)] flex flex-col">
                <div class="px-5 sm:px-6 py-3.5 sm:py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50 shrink-0">
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900 flex items-center gap-2">
                            <span>{{ selectedPhotoType !== 'pulang' && isIzinOrSakit(selectedPhotoRecord) ? `Bukti Lampiran ${getProofLabel(selectedPhotoRecord)}` : `Bukti Foto Presensi ${selectedPhotoType === 'pulang' ? 'Pulang' : 'Masuk'}` }}</span>
                            <span v-if="selectedPhotoType === 'pulang' || !isIzinOrSakit(selectedPhotoRecord)" class="bg-emerald-100 text-emerald-700 text-[10px] font-bold px-2 py-0.5 rounded-full">GPS Valid</span>
                            <span v-else class="bg-sky-100 text-sky-700 text-[10px] font-bold px-2 py-0.5 rounded-full">Lampiran {{ getProofLabel(selectedPhotoRecord) }}</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">{{ selectedPhotoRecord.name || activeEmployee?.name }} • {{ formatDateIndo(selectedPhotoRecord.date) }}</p>
                    </div>
                    <button @click="showPhotoModal = false" class="text-slate-400 hover:text-slate-600 transition-colors p-1 rounded-md hover:bg-slate-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <div v-if="selectedPhotoRecord.photoOut || (selectedPhotoRecord.photo && selectedPhotoRecord.timeOut !== '-')" class="px-4 sm:px-6 pt-3 bg-white shrink-0">
                    <div class="flex items-center gap-2 p-1 bg-slate-100 rounded-xl">
                        <button @click="selectedPhotoType = 'masuk'" 
                            class="flex-1 py-1.5 px-3 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1.5"
                            :class="selectedPhotoType === 'masuk' ? 'bg-white text-blue-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'">
                            <span>Foto {{ getProofLabel(selectedPhotoRecord) }} ({{ selectedPhotoRecord.timeIn }})</span>
                        </button>
                        <button v-if="selectedPhotoRecord.photoOut" @click="selectedPhotoType = 'pulang'" 
                            class="flex-1 py-1.5 px-3 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1.5"
                            :class="selectedPhotoType === 'pulang' ? 'bg-white text-emerald-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'">
                            <span>Foto Pulang ({{ selectedPhotoRecord.timeOut }})</span>
                        </button>
                    </div>
                </div>

                <div class="p-4 sm:p-6 space-y-4 overflow-y-auto flex-1">
                    <!-- Photo Display Container -->
                    <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-900 shadow-inner flex items-center justify-center aspect-4/3 relative max-h-[300px]">
                        <template v-if="currentModalPhoto">
                            <iframe v-if="isPdfUrl(currentModalPhoto)"
                                :src="currentModalPhoto"
                                class="w-full h-full bg-white"
                                title="Lampiran PDF"></iframe>
                            <img v-else
                                :src="currentModalPhoto"
                                :alt="`Bukti ${getProofLabel(selectedPhotoRecord)}`"
                                class="w-full h-full object-contain bg-slate-950" />
                        </template>
                        <div v-else class="text-slate-400 text-xs text-center p-6">
                            Foto bukti tidak tersedia.
                        </div>
                    </div>
                    <div v-if="currentModalPhoto && isPdfUrl(currentModalPhoto)" class="flex justify-end">
                        <a :href="currentModalPhoto" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-blue-600 hover:text-blue-800 underline">
                            Buka file PDF di tab baru
                        </a>
                    </div>

                    <!-- Details Metadata -->
                    <div class="bg-slate-50 rounded-xl p-3 sm:p-4 border border-slate-100 space-y-2 text-xs">
                        <div class="flex justify-between items-center">
                            <span class="text-slate-500">Waktu & Tanggal:</span>
                            <span class="font-bold text-slate-800 text-right">
                                {{ currentModalTime !== '-' ? `${currentModalTime} WITA • ` : '' }}{{ formatDateIndo(selectedPhotoRecord.date) }}
                            </span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-500">Status & Poin:</span>
                            <span class="font-bold text-blue-600">
                                {{ selectedPhotoRecord.status || '-' }}
                                <span v-if="selectedPhotoRecord.points !== null && selectedPhotoRecord.points !== undefined">
                                    ({{ Number(selectedPhotoRecord.points) > 0 ? `+${selectedPhotoRecord.points}` : selectedPhotoRecord.points }} poin)
                                </span>
                            </span>
                        </div>
                        <template v-if="selectedPhotoType === 'pulang' || !isIzinOrSakit(selectedPhotoRecord)">
                            <div class="flex justify-between items-center">
                                <span class="text-slate-500">Titik Koordinat:</span>
                                <div class="flex items-center gap-2">
                                    <template v-if="selectedPhotoRecord.lat && selectedPhotoRecord.lng">
                                        <span class="font-mono text-slate-700 font-semibold text-[11px] sm:text-xs">{{ Number(selectedPhotoRecord.lat).toFixed(6) }}, {{ Number(selectedPhotoRecord.lng).toFixed(6) }}</span>
                                        <a :href="`https://maps.google.com/?q=${selectedPhotoRecord.lat},${selectedPhotoRecord.lng}`" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:text-blue-800 text-[11px] font-semibold underline inline-flex items-center gap-1">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                            Buka Maps
                                        </a>
                                    </template>
                                    <span v-else-if="props.factory?.latitude && props.factory?.longitude" class="font-mono text-slate-700 font-semibold text-[11px] sm:text-xs">
                                        {{ Number(props.factory.latitude).toFixed(6) }}, {{ Number(props.factory.longitude).toFixed(6) }}
                                    </span>
                                    <span v-else class="text-slate-400">-</span>
                                </div>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-500">Jarak ke Pabrik:</span>
                                <span class="font-bold text-emerald-600 text-right">
                                    {{ selectedPhotoRecord.distance ? `${selectedPhotoRecord.distance} meter` : (selectedPhotoRecord.distanceMeters ? `${selectedPhotoRecord.distanceMeters} meter` : 'Terverifikasi dalam radius pabrik') }}
                                </span>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="px-5 sm:px-6 py-3 border-t border-slate-100 bg-slate-50 flex justify-end shrink-0">
                    <button @click="showPhotoModal = false" class="w-full sm:w-auto px-4 py-2 text-xs sm:text-sm font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-lg transition-colors">
                        Tutup
                    </button>
                </div>
            </div>
        </div>

    </div>
</template>
