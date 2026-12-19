<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { isIzinOrSakit, getProofLabel, getProofButtonClass, isPdfUrl } from '../../utils/attendanceProof';
import { getInitials } from '../../utils/initials';

const props = defineProps({
    employees: Array,
    records: {
        type: Object,
        default: () => ({ data: [], current_page: 1, last_page: 1, per_page: 6, total: 0, from: 0, to: 0 }),
    },
    stats: {
        type: Object,
        default: () => ({ hadir: 0, terlambat: 0, izinSakit: 0, alpa: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    checkDate: {
        type: String,
        default: '',
    },
    recordedUserIds: {
        type: Array,
        default: () => [],
    },
    factory: { type: Object, default: () => null },
});

const currentEmployeesList = computed(() => props.employees || []);
const paginatedRecords = computed(() => props.records?.data || []);
const totalRecords = computed(() => props.records?.total ?? 0);
const currentPage = computed(() => props.records?.current_page ?? 1);
const totalPages = computed(() => props.records?.last_page ?? 1);
const fromItem = computed(() => props.records?.from ?? 0);
const toItem = computed(() => props.records?.to ?? 0);

const searchQuery = ref(props.filters?.search || '');
const selectedDivision = ref(props.filters?.division || 'Semua divisi');
const selectedShift = ref(props.filters?.shift || 'Semua shift');
const selectedPeriod = ref(props.filters?.period || 'Hari Ini');
const customStartDate = ref(props.filters?.start_date || '');
const customEndDate = ref(props.filters?.end_date || '');

const divisions = ['Semua divisi', 'Produksi', 'Kasir', 'Supervisor', 'Driver'];
const shiftsList = ['Semua shift', 'Shift 1', 'Shift 2', 'Shift 3'];

const periodOptions = [
    { label: 'Hari Ini', value: 'Hari Ini' },
    { label: 'Semua Riwayat', value: 'Semua' },
    { label: 'Kemarin', value: 'Kemarin' },
    { label: '7 Hari Terakhir', value: '7 Hari Terakhir' },
    { label: 'Bulan Ini', value: 'Bulan Ini' },
    { label: 'Pilih Rentang Tanggal', value: 'Kustom' },
];

// Helper Date Functions
const getTodayStr = () => new Date().toISOString().split('T')[0];

const getYesterdayStr = () => {
    const d = new Date();
    d.setDate(d.getDate() - 1);
    return d.toISOString().split('T')[0];
};

const getDaysAgoStr = (days) => {
    const d = new Date();
    d.setDate(d.getDate() - days);
    return d.toISOString().split('T')[0];
};

const getCurrentMonthPrefix = () => {
    const d = new Date();
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    return `${year}-${month}`;
};

const formatDateIndo = (dateStr) => {
    if (!dateStr || dateStr === '-') return '-';
    try {
        const parts = dateStr.split('-');
        if (parts.length !== 3) return dateStr;
        const [y, m, d] = parts;
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const monthName = months[parseInt(m, 10) - 1] || m;
        return `${parseInt(d, 10)} ${monthName} ${y}`;
    } catch {
        return dateStr;
    }
};

const activePeriodDescription = computed(() => {
    const todayStr = getTodayStr();
    const yesterdayStr = getYesterdayStr();
    switch (selectedPeriod.value) {
        case 'Hari Ini':
            return `Hari Ini (${formatDateIndo(todayStr)})`;
        case 'Kemarin':
            return `Kemarin (${formatDateIndo(yesterdayStr)})`;
        case '7 Hari Terakhir':
            return `7 Hari Terakhir (${formatDateIndo(getDaysAgoStr(7))} - ${formatDateIndo(todayStr)})`;
        case 'Bulan Ini': {
            const d = new Date();
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            return `Bulan ${months[d.getMonth()]} ${d.getFullYear()}`;
        }
        case 'Kustom':
            if (customStartDate.value && customEndDate.value) {
                return `${formatDateIndo(customStartDate.value)} s/d ${formatDateIndo(customEndDate.value)}`;
            } else if (customStartDate.value) {
                return `Mulai ${formatDateIndo(customStartDate.value)}`;
            } else if (customEndDate.value) {
                return `Sampai ${formatDateIndo(customEndDate.value)}`;
            }
            return 'Rentang Tanggal Kustom';
        default:
            return 'Seluruh Riwayat Absensi';
    }
});

const tableHeaderTitle = computed(() => {
    if (selectedPeriod.value === 'Hari Ini') return 'Absensi hari ini';
    if (selectedPeriod.value === 'Kemarin') return 'Absensi kemarin';
    if (selectedPeriod.value === 'Semua') return 'Seluruh riwayat absensi';
    return 'Riwayat absensi';
});

// Modals
const showModal = ref(false);
const showDeleteModal = ref(false);
const showPhotoModal = ref(false);
const selectedPhotoRecord = ref(null);
const recordToDelete = ref(null);

// Toast notification
const toastMessage = ref('');
const showToast = ref(false);
const triggerToast = (msg) => {
    toastMessage.value = msg;
    showToast.value = true;
    setTimeout(() => {
        showToast.value = false;
    }, 3500);
};

const statuses = ['Tepat waktu', 'Terlambat', 'Sakit', 'Izin disetujui', 'Cuti', 'Alpa', 'Rotasi Shift'];
const manualStatuses = ['Masuk', 'Izin', 'Sakit', 'Alpa', 'Rotasi Shift'];

const getCurrentTimeStr = () => {
    const now = new Date();
    return `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
};

const form = ref({
    employeeId: '',
    date: new Date().toISOString().split('T')[0],
    status: 'Izin',
    timeIn: getCurrentTimeStr(),
    notes: '',
    attachmentFile: null,
    attachmentUrl: null,
});

const buildFilterParams = (pageNum = 1) => {
    const params = { page: pageNum };
    if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
    if (selectedDivision.value && selectedDivision.value !== 'Semua divisi') params.division = selectedDivision.value;
    if (selectedShift.value && selectedShift.value !== 'Semua shift') params.shift = selectedShift.value;
    if (selectedPeriod.value && selectedPeriod.value !== 'Hari Ini') params.period = selectedPeriod.value;
    if (selectedPeriod.value === 'Kustom') {
        if (customStartDate.value) params.start_date = customStartDate.value;
        if (customEndDate.value) params.end_date = customEndDate.value;
    }
    return params;
};

const fetchRecords = (pageNum = 1) => {
    router.get(route('admin.manual'), buildFilterParams(pageNum), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// Only show employees who have NOT yet recorded attendance on form.date
const availableEmployees = computed(() => {
    const recordedSet = new Set((props.recordedUserIds || []).map(id => String(id)));
    return currentEmployeesList.value.filter(emp => !recordedSet.has(String(emp.id)));
});

const syncModalRecordedUsers = (targetDate) => {
    if (!targetDate || targetDate === props.checkDate) return;
    router.reload({
        data: { ...buildFilterParams(currentPage.value), check_date: targetDate },
        only: ['recordedUserIds', 'checkDate'],
        preserveState: true,
        preserveScroll: true,
    });
};

watch(() => props.recordedUserIds, () => {
    const exists = availableEmployees.value.some(e => e.id === form.value.employeeId);
    if (!exists) {
        form.value.employeeId = availableEmployees.value[0]?.id || '';
    }
});

watch(() => form.value.date, (newDate) => {
    if (showModal.value && newDate) {
        syncModalRecordedUsers(newDate);
    }
});

const openAddModal = () => {
    const today = props.checkDate || getTodayStr();
    form.value = {
        employeeId: '',
        date: today,
        status: 'Izin',
        timeIn: getCurrentTimeStr(),
        notes: '',
        attachmentFile: null,
        attachmentUrl: null,
    };
    if (availableEmployees.value.length > 0) {
        form.value.employeeId = availableEmployees.value[0].id;
    }
    showModal.value = true;
};

const selectedPhotoType = ref('masuk'); // 'masuk' or 'pulang'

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
    return selectedPhotoRecord.value.photo || selectedPhotoRecord.value.attachment || null;
});

const currentModalTime = computed(() => {
    if (!selectedPhotoRecord.value) return '-';
    if (selectedPhotoType.value === 'pulang') {
        return selectedPhotoRecord.value.timeOut || '-';
    }
    return selectedPhotoRecord.value.timeIn || '-';
});

const formatDateSlash = (dateStr) => {
    if (!dateStr || dateStr === '-') return '-';
    if (dateStr.includes('-')) {
        const parts = dateStr.split('-');
        if (parts.length === 3) return `${parts[2]}/${parts[1]}/${parts[0]}`;
    }
    return dateStr;
};

const compressImageFile = (file, maxDim = 1024, quality = 0.75) => {
    return new Promise((resolve) => {
        if (!file || !file.type.startsWith('image/')) {
            resolve(file);
            return;
        }
        const img = new Image();
        const objectUrl = URL.createObjectURL(file);
        img.onload = () => {
            URL.revokeObjectURL(objectUrl);
            let { width, height } = img;
            if (width > maxDim || height > maxDim) {
                if (width >= height) {
                    height = Math.round(height * (maxDim / width));
                    width = maxDim;
                } else {
                    width = Math.round(width * (maxDim / height));
                    height = maxDim;
                }
            }
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                resolve(file);
                return;
            }
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, width, height);
            ctx.drawImage(img, 0, 0, width, height);
            canvas.toBlob((blob) => {
                if (!blob) {
                    resolve(file);
                    return;
                }
                const baseName = file.name.replace(/\.[^/.]+$/, '');
                resolve(new File([blob], `${baseName}.jpg`, { type: 'image/jpeg' }));
            }, 'image/jpeg', quality);
        };
        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            resolve(file);
        };
        img.src = objectUrl;
    });
};

const handleFileUpload = async (e) => {
    const file = e.target.files[0];
    if (file) {
        const processedFile = await compressImageFile(file);
        form.value.attachmentFile = processedFile;
        const reader = new FileReader();
        reader.onload = (event) => {
            form.value.attachmentUrl = event.target.result;
        };
        reader.readAsDataURL(processedFile);
    } else {
        form.value.attachmentFile = null;
        form.value.attachmentUrl = null;
    }
};

const submitRecord = () => {
    if (!form.value.employeeId) {
        alert('Pilih karyawan yang belum absen terlebih dahulu!');
        return;
    }
    if (form.value.status === 'Masuk' && !form.value.timeIn) {
        alert('Masukkan jam masuk karyawan terlebih dahulu!');
        return;
    }

    const emp = currentEmployeesList.value.find(e => e.id === form.value.employeeId || e.nik === form.value.employeeId);
    const targetUserId = typeof emp?.id === 'number' ? emp.id : (emp?.userId || form.value.employeeId);

    const formData = new FormData();
    formData.append('user_id', targetUserId);
    formData.append('status', form.value.status);
    formData.append('date', form.value.date);
    if (form.value.status === 'Masuk' && form.value.timeIn) {
        formData.append('time_in', form.value.timeIn);
    }
    if (form.value.notes) {
        formData.append('notes', form.value.notes);
    }
    if (form.value.attachmentFile) {
        formData.append('attachment', form.value.attachmentFile);
    }

    router.post(route('admin.manual.store'), formData, {
        preserveScroll: true,
        onSuccess: () => {
            triggerToast(`Catatan absensi ${form.value.status} untuk ${emp?.name || 'karyawan'} berhasil disimpan!`);
            showModal.value = false;
        },
        onError: (errors) => alert(Object.values(errors)[0] || 'Gagal menyimpan absensi manual.'),
    });
};

const confirmDelete = (rec) => {
    recordToDelete.value = rec;
    showDeleteModal.value = true;
};

const executeDelete = () => {
    if (recordToDelete.value) {
        const name = recordToDelete.value.name;
        router.delete(route('admin.manual.destroy', recordToDelete.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                triggerToast(`Catatan absensi ${name} berhasil dihapus. Karyawan kini dapat melakukan absensi ulang.`);
                showDeleteModal.value = false;
                recordToDelete.value = null;
            },
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal menghapus absensi.'),
        });
    }
};

// Dynamic metrics computed on the server for all filtered records
const countHadir = computed(() => props.stats?.hadir ?? 0);
const countTerlambat = computed(() => props.stats?.terlambat ?? 0);
const countIzinSakit = computed(() => props.stats?.izinSakit ?? 0);
const countAlpa = computed(() => props.stats?.alpa ?? 0);

const metrics = computed(() => [
    { title: 'Karyawan hadir', value: countHadir.value, sub: activePeriodDescription.value, icon: 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', bg: 'bg-blue-50', text: 'text-blue-600' },
    { title: 'Terlambat', value: countTerlambat.value, sub: activePeriodDescription.value, icon: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z', bg: 'bg-amber-50', text: 'text-amber-500' },
    { title: 'Izin / sakit', value: countIzinSakit.value, sub: 'Surat / izin disetujui', icon: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2', bg: 'bg-sky-50', text: 'text-sky-500' },
    { title: 'Alpa', value: countAlpa.value, sub: `Upah hangus - denda Rp${Number(props.factory?.alpa_penalty_amount ?? 100000).toLocaleString('id-ID')}`, icon: 'M13 7a4 4 0 11-8 0 4 4 0 018 0zM9 14a6 6 0 00-6 6h12a6 6 0 00-6-6zM21 12h-6', bg: 'bg-rose-50', text: 'text-rose-500' },
]);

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
    fetchRecords(pageNum);
};

// Reset filter state helpers
let isResetting = false;
const resetAllFilters = () => {
    isResetting = true;
    searchQuery.value = '';
    selectedDivision.value = 'Semua divisi';
    selectedShift.value = 'Semua shift';
    selectedPeriod.value = 'Hari Ini';
    customStartDate.value = '';
    customEndDate.value = '';
    fetchRecords(1);
    setTimeout(() => { isResetting = false; }, 50);
};

const isAnyFilterActive = computed(() => {
    return searchQuery.value !== '' || 
        selectedDivision.value !== 'Semua divisi' || 
        selectedShift.value !== 'Semua shift' || 
        selectedPeriod.value !== 'Hari Ini' || 
        customStartDate.value !== '' || 
        customEndDate.value !== '';
});

let searchDebounce = null;
watch(searchQuery, () => {
    if (isResetting) return;
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        fetchRecords(1);
    }, 300);
});

const exportAttendanceExcel = () => {
    try {
        let startDate = '';
        let endDate = '';
        if (selectedPeriod.value === 'Hari Ini') {
            startDate = getTodayStr();
            endDate = getTodayStr();
        } else if (selectedPeriod.value === 'Kemarin') {
            startDate = getYesterdayStr();
            endDate = getYesterdayStr();
        } else if (selectedPeriod.value === '7 Hari Terakhir') {
            startDate = getDaysAgoStr(7);
            endDate = getTodayStr();
        } else if (selectedPeriod.value === 'Bulan Ini') {
            const prefix = getCurrentMonthPrefix();
            startDate = `${prefix}-01`;
            const now = new Date();
            const lastDay = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();
            endDate = `${prefix}-${String(lastDay).padStart(2, '0')}`;
        } else if (selectedPeriod.value === 'Kustom') {
            startDate = customStartDate.value;
            endDate = customEndDate.value;
        }

        const params = {};
        if (searchQuery.value) params.search = searchQuery.value;
        if (selectedDivision.value && selectedDivision.value !== 'Semua divisi') params.division = selectedDivision.value;
        if (selectedShift.value && selectedShift.value !== 'Semua shift') params.shift = selectedShift.value;
        if (selectedPeriod.value) params.period = selectedPeriod.value;
        if (startDate) params.start_date = startDate;
        if (endDate) params.end_date = endDate;

        window.location.href = route('admin.manual.export', params);
        triggerToast('Mengunduh rekap absensi Excel (.xlsx)...');
    } catch (e) {
        console.error('Export error:', e);
        triggerToast('Gagal mengunduh rekap absensi.');
    }
};
</script>

<template>
    <Head title="Rekap Absensi" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-[1600px] mx-auto w-full space-y-6">
            
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Rekap absensi</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">Pantau kehadiran real-time, verifikasi bukti foto selfie, dan kelola status absensi karyawan.</p>
                </div>
                <div class="flex items-center gap-3 w-full sm:w-auto">
                    <button @click="openAddModal" class="w-full sm:w-auto justify-center bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold flex items-center gap-2 transition-colors shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path></svg>
                        Catat absensi manual
                    </button>
                </div>
            </div>

            <!-- Metrics Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div v-for="metric in metrics" :key="metric.title" class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between mb-4">
                        <p class="text-[13px] font-semibold text-slate-600">{{ metric.title }}</p>
                        <div class="w-8 h-8 rounded-lg flex items-center justify-center" :class="metric.bg">
                            <svg class="w-4 h-4" :class="metric.text" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="metric.icon"></path>
                            </svg>
                        </div>
                    </div>
                    <div>
                        <span class="text-4xl font-extrabold text-slate-900 block mb-1">{{ metric.value }}</span>
                        <span class="text-[11px] font-medium text-slate-500">{{ metric.sub }}</span>
                    </div>
                </div>
            </div>

            <!-- Table Card -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
                <div class="p-6 border-b border-slate-100 flex flex-col gap-4 bg-white">
                    <!-- Top row: Title and Controls -->
                    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-2.5">
                                <h3 class="text-lg font-bold text-slate-900">{{ tableHeaderTitle }}</h3>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                                    {{ activePeriodDescription }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-500 mt-1">
                                {{ totalRecords }} catatan absensi ditemukan dalam sistem
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 sm:gap-2.5 w-full xl:w-auto">
                            <!-- Search -->
                            <div class="relative flex-1 sm:flex-initial min-w-[160px]">
                                <input v-model="searchQuery" type="text" placeholder="Cari nama / ID..." 
                                    class="w-full sm:w-52 pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-800 transition-all">
                                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                            </div>

                            <!-- Periode / Tanggal Dropdown -->
                            <div class="relative inline-block flex-1 sm:flex-initial">
                                <select v-model="selectedPeriod" @change="fetchRecords(1)"
                                    class="w-full sm:w-auto appearance-none pl-3.5 pr-10 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
                                    <option v-for="opt in periodOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                                </select>
                                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </div>
                            </div>

                            <!-- Division Dropdown -->
                            <div class="relative inline-block flex-1 sm:flex-initial">
                                <select v-model="selectedDivision" @change="fetchRecords(1)"
                                    class="w-full sm:w-auto appearance-none pl-3.5 pr-10 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
                                    <option v-for="div in divisions" :key="div" :value="div">{{ div }}</option>
                                </select>
                                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </div>
                            </div>

                            <!-- Shift Dropdown -->
                            <div class="relative inline-block flex-1 sm:flex-initial">
                                <select v-model="selectedShift" @change="fetchRecords(1)"
                                    class="w-full sm:w-auto appearance-none pl-3.5 pr-10 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
                                    <option v-for="sh in shiftsList" :key="sh" :value="sh">{{ sh }}</option>
                                </select>
                                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </div>
                            </div>

                            <!-- Reset Filter Button (active if any filter selected) -->
                            <button v-if="isAnyFilterActive" @click="resetAllFilters" title="Reset filter" class="h-[34px] px-3 flex items-center gap-1.5 border border-rose-200 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-semibold transition-colors shadow-2xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                <span>Reset</span>
                            </button>

                            <!-- Export Excel -->
                            <button @click="exportAttendanceExcel" title="Ekspor data hasil filter ke Excel" class="h-[34px] px-3.5 flex items-center gap-1.5 border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white text-slate-700 text-xs font-semibold transition-colors shadow-xs ml-auto sm:ml-0">
                                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                <span>Ekspor Excel</span>
                            </button>
                        </div>
                    </div>

                    <!-- Custom Date Range Bar (shown when 'Kustom' is selected) -->
                    <div v-if="selectedPeriod === 'Kustom'" class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-3 bg-slate-50/60 p-3 rounded-xl border border-dashed border-slate-200">
                        <span class="text-xs font-bold text-slate-700 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            Pilih Rentang Tanggal:
                        </span>
                        <div class="flex items-center gap-2">
                            <label class="text-[11px] font-semibold text-slate-500">Dari:</label>
                            <input type="date" v-model="customStartDate" @change="fetchRecords(1)" class="px-2.5 py-1.5 text-xs border border-slate-200 rounded-lg bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700">
                        </div>
                        <div class="flex items-center gap-2">
                            <label class="text-[11px] font-semibold text-slate-500">Sampai:</label>
                            <input type="date" v-model="customEndDate" @change="fetchRecords(1)" class="px-2.5 py-1.5 text-xs border border-slate-200 rounded-lg bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700">
                        </div>
                        <span class="text-[11px] text-slate-400 italic">
                            (Pilih tanggal awal dan/atau akhir untuk menyaring catatan absensi)
                        </span>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 border-b border-slate-100 text-xs text-slate-500">
                            <tr>
                                <th class="px-6 py-4 font-semibold">Karyawan (ID / Username)</th>
                                <th class="px-6 py-4 font-semibold">Divisi</th>
                                <th class="px-6 py-4 font-semibold">Shift</th>
                                <th class="px-6 py-4 font-semibold">Tanggal</th>
                                <th class="px-6 py-4 font-semibold">Jam masuk</th>
                                <th class="px-6 py-4 font-semibold">Jam pulang</th>
                                <th class="px-6 py-4 font-semibold text-center">Status</th>
                                <th class="px-6 py-4 font-semibold text-center">Bukti foto</th>
                                <th class="px-6 py-4 font-semibold text-right">Poin</th>
                                <th class="px-6 py-4 font-semibold">Keterangan</th>
                                <th class="px-6 py-4 font-semibold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="att in paginatedRecords" :key="att.id" class="hover:bg-slate-50 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-[11px] shrink-0">
                                            {{ getInitials(att.name) }}
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-900 text-sm">{{ att.name }}</p>
                                            <p class="text-[11px] text-slate-400 mt-0.5 font-mono">
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-[13px] text-slate-600">{{ att.division }}</td>
                                <td class="px-6 py-4">
                                    <span class="text-xs font-semibold text-slate-700">{{ att.shift }}</span>
                                </td>
                                <td class="px-6 py-4 text-[13px] text-slate-700 font-medium">
                                    {{ formatDateIndo(att.date) }}
                                </td>
                                <td class="px-6 py-4 text-[13px] text-slate-600 font-medium">
                                    {{ att.timeIn }} <span v-if="att.timeIn && att.timeIn !== '-'" class="text-[10px] text-slate-400 font-normal">WITA</span>
                                </td>
                                <td class="px-6 py-4 text-[13px] text-slate-600 font-medium">
                                    {{ att.timeOut || '-' }} <span v-if="att.timeOut && att.timeOut !== '-'" class="text-[10px] text-slate-400 font-normal">WITA</span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold border"
                                        :class="{
                                            'bg-emerald-50 text-emerald-600 border-emerald-100': (att.status || '').includes('Tepat waktu'),
                                            'bg-amber-50 text-amber-600 border-amber-100': (att.status || '').includes('Terlambat'),
                                            'bg-sky-50 text-sky-600 border-sky-100': (att.status || '').includes('Izin'),
                                            'bg-indigo-50 text-indigo-600 border-indigo-100': (att.status || '').includes('Sakit') || att.status === 'Cuti',
                                            'bg-violet-50 text-violet-700 border-violet-200': att.status === 'Rotasi Shift',
                                            'bg-rose-50 text-rose-600 border-rose-100': att.status === 'Alpa',
                                        }">
                                        <svg v-if="(att.status || '').includes('Tepat waktu')" class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                                        <svg v-if="(att.status || '').includes('Terlambat')" class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        <svg v-if="(att.status || '').includes('Izin') || (att.status || '').includes('Sakit')" class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"></path></svg>
                                        <svg v-if="att.status === 'Rotasi Shift'" class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                                        {{ att.status || 'Belum presensi' }}
                                    </span>
                                </td>
                                <!-- Bukti Foto Column (Masuk & Pulang) -->
                                <td class="px-6 py-4 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <!-- Foto Masuk / Izin / Sakit Button -->
                                        <button v-if="att.photo || att.attachment" @click="openPhotoModal(att, 'masuk')" 
                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold border rounded-lg transition-colors shadow-2xs"
                                            :class="getProofButtonClass(att)"
                                            :title="`Lihat Bukti Foto ${getProofLabel(att)}`">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path></svg>
                                            <span>{{ getProofLabel(att) }}</span>
                                        </button>
                                        <span v-else class="text-xs text-slate-300">-</span>

                                        <!-- Foto Pulang Button -->
                                        <button v-if="att.photoOut" @click="openPhotoModal(att, 'pulang')" 
                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-700 hover:text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/90 rounded-lg transition-colors shadow-2xs"
                                            title="Lihat Bukti Foto Absen Pulang">
                                            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path></svg>
                                            <span>Pulang</span>
                                        </button>
                                        <span v-else-if="att.timeOut && att.timeOut !== '-'" class="text-[11px] text-slate-400 italic" title="Foto pulang tidak ada">-</span>
                                        <span v-else class="text-xs text-slate-300" title="Belum absen pulang">-</span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-[13px] font-bold text-slate-700 text-right">{{ att.points }}</td>
                                <td class="px-6 py-4 text-xs">
                                    <span v-if="Number(att.penalty) > 0" class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200/80">
                                        Potongan Rp {{ Number(att.penalty).toLocaleString('id-ID') }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <button @click="confirmDelete(att)" class="p-1.5 text-slate-400 hover:text-rose-600 transition-colors rounded-lg hover:bg-rose-50" title="Hapus Catatan (Karyawan dapat absen ulang)">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="paginatedRecords.length === 0">
                                <td colspan="11" class="px-6 py-12 text-center text-slate-400 text-xs">
                                    Tidak ada data absensi yang sesuai dengan kriteria filter dan pencarian.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Table Footer (Server Pagination 6 data per halaman) -->
                <div class="p-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center gap-3 bg-white">
                    <span class="text-xs text-slate-500">
                        Menampilkan 
                        <span class="font-semibold text-slate-700">{{ fromItem }}</span> - 
                        <span class="font-semibold text-slate-700">{{ toItem }}</span> 
                        dari <span class="font-semibold text-slate-700">{{ totalRecords }}</span> absensi tercatat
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
            
        </div>

        <!-- Toast Notification -->
        <div v-if="showToast" class="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-5 py-3 rounded-xl shadow-xl border border-slate-700 flex items-center gap-3 transition-all animate-bounce-subtle">
            <div class="w-6 h-6 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <span class="text-sm font-medium">{{ toastMessage }}</span>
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
                    <!-- Photo / Attachment Display Container -->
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

                    <!-- Details Metadata (Tanpa Catatan) -->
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

        <!-- Add Manual Attendance Modal -->
        <div v-if="showModal" class="fixed inset-0 z-50 overflow-y-auto p-3 sm:p-4 md:p-6 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center min-h-full">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg my-auto max-h-[calc(100vh-2rem)] sm:max-h-[calc(100vh-3.5rem)] flex flex-col overflow-hidden transform transition-all">
                <div class="px-5 sm:px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50/70 shrink-0">
                    <div>
                        <h3 class="text-base sm:text-lg font-bold text-slate-900">Catat Absensi Manual</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Input kehadiran, sakit, izin, atau alpa oleh admin.</p>
                    </div>
                    <button @click="showModal = false" class="text-slate-400 hover:text-slate-600 transition-colors p-1 rounded-md hover:bg-slate-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                <div class="p-5 sm:p-6 overflow-y-auto flex-1">
                    <form @submit.prevent="submitRecord" class="space-y-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-slate-600 flex items-center justify-between">
                                <span>Pilih Karyawan <span class="text-rose-500">*</span></span>
                                <span class="text-[10px] text-blue-600 font-semibold bg-blue-50 px-1.5 py-0.5 rounded">Hanya yang belum absen</span>
                            </label>
                            <div class="relative" v-if="availableEmployees.length > 0">
                                <select v-model="form.employeeId" class="w-full appearance-none bg-slate-50 border border-slate-200 rounded-lg pl-3.5 pr-10 py-2 text-sm text-slate-900 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all cursor-pointer">
                                    <option v-for="emp in availableEmployees" :key="emp.id" :value="emp.id">
                                        {{ emp.name }} ({{ emp.division }} • {{ emp.nik || emp.id }})
                                    </option>
                                </select>
                                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                </div>
                            </div>
                            <div v-else class="p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-700">
                                Semua karyawan sudah memiliki catatan absensi pada tanggal ini.
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-slate-600">Tanggal <span class="text-rose-500">*</span></label>
                                <input v-model="form.date" type="date" class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-900 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-slate-600">Status Kehadiran <span class="text-rose-500">*</span></label>
                                <div class="relative">
                                    <select v-model="form.status" class="w-full appearance-none bg-slate-50 border border-slate-200 rounded-lg pl-3.5 pr-10 py-2 text-sm text-slate-900 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all cursor-pointer">
                                        <option v-for="stat in manualStatuses" :key="stat" :value="stat">{{ stat === 'Masuk' ? 'Masuk (Hadir)' : (stat === 'Rotasi Shift' ? 'Rotasi Shift (Transisi Shift)' : stat) }}</option>
                                    </select>
                                    <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-1.5" v-if="form.status === 'Masuk'">
                            <label class="text-xs font-semibold text-slate-600 flex items-center justify-between">
                                <span>Jam Masuk (WITA) <span class="text-rose-500">*</span></span>
                                <span class="text-[10px] text-slate-400">Untuk karyawan yang lupa absen masuk</span>
                            </label>
                            <input v-model="form.timeIn" type="time" required class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-900 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all">
                            <p class="text-[11px] text-blue-700 bg-blue-50 border border-blue-100 rounded-lg px-3 py-2 mt-1">
                                Status (Tepat waktu / Terlambat), poin, dan denda otomatis dihitung berdasarkan jadwal shift karyawan pada tanggal tersebut.
                            </p>
                        </div>

                        <div class="space-y-1.5" v-if="form.status === 'Izin' || form.status === 'Sakit'">
                            <label class="text-xs font-semibold text-slate-600 flex items-center justify-between">
                                <span>Lampiran Surat (Surat Izin / Keterangan Dokter)</span>
                                <span class="text-[10px] text-slate-400">Opsional</span>
                            </label>
                            <input type="file" accept="image/*,.pdf" @change="handleFileUpload" class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-500 file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer">
                            <p class="text-[11px] text-emerald-600 mt-1" v-if="form.attachmentFile">
                                ✓ File terlampir: <span class="font-semibold">{{ form.attachmentFile.name }}</span>
                                <template v-if="form.status === 'Izin'">
                                    (Gaji dihitung penuh, tanpa potongan).
                                </template>
                                <template v-else>
                                    ({{ Number(props.factory?.izin_sakit_with_attachment_penalty ?? 0) > 0 ? 'Dikenakan potongan Rp ' + Number(props.factory?.izin_sakit_with_attachment_penalty ?? 0).toLocaleString('id-ID') : 'Gaji dihitung penuh, tanpa potongan' }}).
                                </template>
                            </p>
                            <p class="text-[11px] text-amber-600 mt-1" v-else-if="form.status === 'Izin'">
                                * Tanpa lampiran: <strong>Gaji hari ini tidak dihitung</strong>, dan dikenakan <strong>potongan denda Izin Rp {{ Number(props.factory?.izin_no_attachment_penalty ?? 50000).toLocaleString('id-ID') }}</strong>.
                            </p>
                            <p class="text-[11px] text-amber-600 mt-1" v-else>
                                * Tanpa lampiran: Gaji hari ini tetap dihitung, namun dikenakan <strong>potongan denda Sakit Rp {{ Number(props.factory?.sakit_no_attachment_penalty ?? 50000).toLocaleString('id-ID') }}</strong>.
                            </p>
                        </div>

                        <div class="p-3 bg-rose-50 border border-rose-100 rounded-lg text-xs text-rose-700 space-y-1" v-if="form.status === 'Alpa'">
                            <p class="font-semibold">Ketentuan Alpa:</p>
                            <p>Gaji hari itu tidak dihitung (upah hangus) dan dikenakan <strong>potongan denda Rp {{ Number(props.factory?.alpa_penalty_amount ?? 100000).toLocaleString('id-ID') }}</strong>. Poin: 0.</p>
                        </div>

                        <div class="p-3 bg-violet-50 border border-violet-200 rounded-lg text-xs text-violet-800 space-y-1" v-if="form.status === 'Rotasi Shift'">
                            <p class="font-semibold">Ketentuan Rotasi Shift:</p>
                            <p>Digunakan saat karyawan diberi waktu istirahat transisi sebelum masuk ke shift berikutnya (misalnya besok masuk Shift 3 pukul 00:00). <strong>Gaji hari ini tetap dihitung penuh</strong> tanpa potongan, <strong>poin 0</strong>, dan karyawan tetap dapat melakukan absen masuk Shift 3 mulai malam ini.</p>
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-slate-600">Catatan / Keterangan</label>
                            <textarea v-model="form.notes" rows="2" class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-900 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all placeholder-slate-400" placeholder="Keterangan tambahan dari admin..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="px-5 sm:px-6 py-3.5 sm:py-4 border-t border-slate-100 bg-slate-50/70 flex justify-end gap-3 shrink-0">
                    <button @click="showModal = false" class="px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-200 bg-slate-100 rounded-lg transition-colors">Batal</button>
                    <button @click="submitRecord" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-all active:scale-95 flex items-center gap-2">
                        Simpan Catatan
                    </button>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <div v-if="showDeleteModal && recordToDelete" class="fixed inset-0 z-50 overflow-y-auto p-3 sm:p-4 md:p-6 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center min-h-full">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md my-auto max-h-[calc(100vh-2rem)] flex flex-col overflow-hidden transform transition-all">
                <div class="p-5 sm:p-6 text-center overflow-y-auto">
                    <div class="w-12 h-12 rounded-full bg-rose-50 text-rose-600 flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900 mb-1">Hapus Catatan Absensi?</h3>
                    <p class="text-xs text-slate-500 mb-4">
                        Apakah Anda yakin ingin menghapus catatan absensi untuk <strong class="text-slate-800">{{ recordToDelete.name }}</strong> ({{ recordToDelete.timeIn }} WITA)?
                    </p>
                    <div class="flex items-center justify-center gap-3">
                        <button @click="showDeleteModal = false" class="px-4 py-2 text-sm font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                            Batal
                        </button>
                        <button @click="executeDelete" class="px-5 py-2 text-sm font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-lg shadow-sm transition-colors">
                            Ya, Hapus
                        </button>
                    </div>
                </div>
            </div>
        </div>
</template>
