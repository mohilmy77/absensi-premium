<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { getInitials } from '../../utils/initials';

const props = defineProps({
    dates: { type: Array, default: () => [] },
    matrix: { type: Array, default: () => [] },
    currentStart: { type: String, default: '' },
    todayWeekStart: { type: String, default: '' },
    factory: { type: Object, default: () => null },
});

const searchQuery = ref('');
const selectedDivision = ref('Semua divisi');
const divisions = ['Semua divisi', 'Produksi', 'Kasir', 'Supervisor', 'Driver'];

const parseLocalDate = (dateStr) => {
    const [y, m, d] = String(dateStr).split('-').map(Number);
    return new Date(y, (m || 1) - 1, d || 1);
};

// Week navigation
const fallbackWeekOffset = ref(0); // Only used when props.currentStart is absent

const weekOffset = computed(() => {
    if (props.currentStart && props.todayWeekStart) {
        const cur = parseLocalDate(props.currentStart);
        const todayStart = parseLocalDate(props.todayWeekStart);
        const diffDays = Math.round((cur - todayStart) / (1000 * 60 * 60 * 24));
        return Math.round(diffDays / 7);
    }
    return fallbackWeekOffset.value;
});

const dayNamesMap = {
    'Mon': 'Sen', 'Tue': 'Sel', 'Wed': 'Rab', 'Thu': 'Kam', 'Fri': 'Jum', 'Sat': 'Sab', 'Sun': 'Min',
};

const weekDates = computed(() => {
    if (props.dates && props.dates.length > 0) {
        return props.dates.map(d => ({
            name: dayNamesMap[d.day] || d.day,
            date: d.formatted,
            fullDate: d.date,
        }));
    }

    const now = new Date();
    const dayOfWeek = now.getDay();
    const diffToMonday = dayOfWeek === 0 ? -6 : 1 - dayOfWeek;
    const baseDate = new Date(now.getFullYear(), now.getMonth(), now.getDate() + diffToMonday);
    baseDate.setDate(baseDate.getDate() + (weekOffset.value * 7));

    const dayNames = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    return dayNames.map((name, i) => {
        const d = new Date(baseDate);
        d.setDate(baseDate.getDate() + i);
        return {
            name,
            date: `${d.getDate()} ${monthNames[d.getMonth()]}`,
            fullDate: d.toISOString().split('T')[0],
        };
    });
});

const currentWeekLabel = computed(() => {
    if (weekDates.value.length === 0) return '';
    const first = weekDates.value[0];
    const last = weekDates.value[6] || weekDates.value[weekDates.value.length - 1];
    return `${first.date} - ${last.date}`;
});

const navigateWeek = (deltaDays) => {
    if (props.currentStart) {
        const cur = parseLocalDate(props.currentStart);
        cur.setDate(cur.getDate() + deltaDays);
        const yyyy = cur.getFullYear();
        const mm = String(cur.getMonth() + 1).padStart(2, '0');
        const dd = String(cur.getDate()).padStart(2, '0');
        const newStartDate = `${yyyy}-${mm}-${dd}`;
        router.get('/admin/schedule', { start_date: newStartDate }, { preserveState: true });
    } else {
        fallbackWeekOffset.value += (deltaDays > 0 ? 1 : -1);
    }
};

const prevWeek = () => navigateWeek(-7);
const nextWeek = () => navigateWeek(7);

const shifts = ['Shift 1', 'Shift 2', 'Shift 3', 'Libur'];

const getShiftClass = (shift) => {
    switch(shift) {
        case 'Shift 1': return 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100';
        case 'Shift 2': return 'bg-sky-50 text-sky-700 border-sky-200 hover:bg-sky-100';
        case 'Shift 3': return 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100';
        case 'Libur': return 'bg-slate-50 text-slate-500 border-slate-200 hover:bg-slate-100';
        default: return 'bg-white border-slate-200';
    }
};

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

// Local cache for optimistic updates
const localMatrix = ref({});

watch(() => props.matrix, (newMatrix) => {
    if (newMatrix && newMatrix.length > 0) {
        const map = {};
        newMatrix.forEach(emp => {
            map[emp.id] = { ...emp.schedules };
        });
        localMatrix.value = map;
    }
}, { immediate: true, deep: true });

// Merged employee schedule list
const employeeSchedules = computed(() => {
    return (props.matrix || []).map(emp => ({
        ...emp,
        displayId: emp.nik || emp.id,
    }));
});

const getEmployeeShift = (emp, day, index) => {
    if (localMatrix.value[emp.id] && localMatrix.value[emp.id][day.fullDate]) {
        return localMatrix.value[emp.id][day.fullDate];
    }
    if (emp.schedules && typeof emp.schedules === 'object' && !Array.isArray(emp.schedules)) {
        return emp.schedules[day.fullDate] || 'Shift 1';
    }
    if (Array.isArray(emp.schedule)) {
        return emp.schedule[index] || 'Shift 1';
    }
    return 'Shift 1';
};

const filteredEmployees = computed(() => {
    return employeeSchedules.value.filter(emp => {
        const matchName = emp.name.toLowerCase().includes(searchQuery.value.toLowerCase()) ||
                          String(emp.displayId || emp.nik || emp.id).toLowerCase().includes(searchQuery.value.toLowerCase()) ||
                          String(emp.username || '').toLowerCase().includes(searchQuery.value.toLowerCase());
        const matchDiv = selectedDivision.value === 'Semua divisi' || emp.division === selectedDivision.value;
        return matchName && matchDiv;
    });
});

// Pagination: 6 data per halaman
const currentPage = ref(1);
const pageSize = 6;
const totalPages = computed(() => Math.ceil(filteredEmployees.value.length / pageSize) || 1);
const paginatedEmployees = computed(() => {
    const start = (currentPage.value - 1) * pageSize;
    return filteredEmployees.value.slice(start, start + pageSize);
});

watch([searchQuery, selectedDivision], () => {
    currentPage.value = 1;
});

const onShiftChange = (empId, dateStr, newShift) => {
    if (!localMatrix.value[empId]) localMatrix.value[empId] = {};
    localMatrix.value[empId][dateStr] = newShift;

    router.post('/admin/schedule', {
        user_id: empId,
        date: dateStr,
        shift_name: newShift,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            triggerToast(`Jadwal shift berhasil diubah menjadi ${newShift}`);
        },
        onError: (err) => {
            triggerToast('Gagal mengubah jadwal: ' + (Object.values(err)[0] || 'Terjadi kesalahan'));
        }
    });
};

const saveSchedule = () => {
    triggerToast('Semua perubahan shift tersimpan otomatis ke database.');
};

const activeWeekStart = computed(() => props.currentStart || weekDates.value[0]?.fullDate || '');
const showCopyConfirmModal = ref(false);
const isBulkProcessing = ref(false);

const onBulkEmployeeShift = (emp, event) => {
    const newShift = event.target.value;
    event.target.value = '';
    if (!newShift || !activeWeekStart.value) return;

    if (!localMatrix.value[emp.id]) localMatrix.value[emp.id] = {};
    weekDates.value.forEach((day) => {
        if (day.fullDate) {
            localMatrix.value[emp.id][day.fullDate] = newShift;
        }
    });

    router.post(route('admin.schedule.bulk-employee'), {
        user_id: emp.id,
        week_start: activeWeekStart.value,
        shift_name: newShift,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            triggerToast(`Jadwal ${emp.name} selama seminggu berhasil diatur ke ${newShift}`);
        },
        onError: (err) => {
            triggerToast('Gagal mengatur jadwal seminggu: ' + (Object.values(err)[0] || 'Terjadi kesalahan'));
        },
    });
};

const executeCopyPreviousWeek = () => {
    if (!activeWeekStart.value || isBulkProcessing.value) return;
    isBulkProcessing.value = true;

    router.post(route('admin.schedule.copy-previous'), {
        week_start: activeWeekStart.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            showCopyConfirmModal.value = false;
            triggerToast('Jadwal minggu ini berhasil disamakan dengan minggu sebelumnya!');
        },
        onError: (err) => {
            triggerToast('Gagal menyamakan jadwal: ' + (Object.values(err)[0] || 'Terjadi kesalahan'));
        },
        onFinish: () => {
            isBulkProcessing.value = false;
        },
    });
};

const exportScheduleExcel = () => {
    try {
        const start = props.currentStart || (weekDates.value[0] ? weekDates.value[0].date : '');
        window.location.href = route('admin.schedule.export', {
            start_date: start,
        });
        triggerToast('Mengunduh jadwal shift Excel (.xlsx) dari database...');
    } catch (e) {
        triggerToast('Gagal mengunduh jadwal shift.');
    }
};
</script>

<template>
    <Head title="Jadwal Shift" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-[1600px] mx-auto w-full space-y-6">
            
            <!-- Toast Notification -->
            <div v-if="showToast" class="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-5 py-3 rounded-xl shadow-xl border border-slate-700 flex items-center gap-3 transition-all animate-bounce-subtle">
                <div class="w-6 h-6 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <span class="text-sm font-medium">{{ toastMessage }}</span>
            </div>

            <!-- Header Section -->
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Jadwal shift</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">Roster mingguan untuk menjaga kelancaran operasional pabrik 24 jam non-stop.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 sm:gap-3 w-full sm:w-auto">
                    <button @click="exportScheduleExcel" class="flex-1 sm:flex-initial justify-center bg-white border border-slate-200 text-slate-700 px-4 py-2.5 rounded-lg text-sm font-semibold flex items-center gap-2 hover:bg-slate-50 transition-colors shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        Ekspor Excel
                    </button>
                    <button @click="saveSchedule" class="flex-1 sm:flex-initial justify-center bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold flex items-center gap-2 transition-colors shadow-sm active:scale-95">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
                        Simpan jadwal
                    </button>
                </div>
            </div>

            <!-- Controls Row -->
            <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
                <div class="flex flex-wrap items-center gap-2.5 sm:gap-3">
                    <div class="flex items-center bg-white border border-slate-200 rounded-lg shadow-sm">
                        <button @click="prevWeek" class="px-3 py-2 text-slate-500 hover:text-slate-800 hover:bg-slate-50 rounded-l-lg transition-colors" title="Minggu Sebelumnya">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"></path></svg>
                        </button>
                        <div class="px-3 sm:px-4 py-2 border-x border-slate-200 text-xs sm:text-sm font-bold text-slate-700">
                            {{ currentWeekLabel }}
                        </div>
                        <button @click="nextWeek" class="px-3 py-2 text-slate-500 hover:text-slate-800 hover:bg-slate-50 rounded-r-lg transition-colors" title="Minggu Berikutnya">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"></path></svg>
                        </button>
                    </div>
                    <span class="text-xs font-semibold px-2.5 py-1 bg-blue-50 text-blue-700 rounded-md">
                        {{ weekOffset === 0 ? 'Minggu ini' : (weekOffset > 0 ? `+${weekOffset} minggu` : `${weekOffset} minggu`) }}
                    </span>
                    <button @click="showCopyConfirmModal = true"
                        class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors shadow-2xs active:scale-95"
                        title="Salin semua jadwal karyawan dari minggu sebelumnya ke minggu yang sedang tampil">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                        <span>Samakan Minggu Lalu</span>
                    </button>
                </div>
                
                <div class="flex flex-wrap items-center gap-2">
                    <span class="bg-emerald-50 text-emerald-700 border border-emerald-100 text-[10px] font-bold px-2 py-1 rounded-md">
                        Shift 1 • {{ (factory?.shift1_start_time || '08:00').replace(':', '.') }} - {{ (factory?.shift1_end_time || '17:00').replace(':', '.') }}
                    </span>
                    <span class="bg-sky-50 text-sky-700 border border-sky-100 text-[10px] font-bold px-2 py-1 rounded-md">
                        Shift 2 • {{ (factory?.shift2_start_time || '16:00').replace(':', '.') }} - {{ (factory?.shift2_end_time || '00:00').replace(':', '.') }}
                    </span>
                    <span class="bg-indigo-50 text-indigo-700 border border-indigo-100 text-[10px] font-bold px-2 py-1 rounded-md">
                        Shift 3 • {{ (factory?.shift3_start_time || '00:00').replace(':', '.') }} - {{ (factory?.shift3_end_time || '08:00').replace(':', '.') }}
                    </span>
                    <span class="bg-slate-50 text-slate-500 border border-slate-200 text-[10px] font-bold px-2 py-1 rounded-md">Libur</span>
                </div>
            </div>

            <!-- Table Card -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
                <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white">
                    <div>
                        <h3 class="text-base sm:text-lg font-bold text-slate-900">Penugasan karyawan</h3>
                        <p class="text-xs text-slate-500 mt-1">{{ filteredEmployees.length }} karyawan aktif • Waktu Indonesia Tengah (WITA)</p>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 sm:gap-3 w-full md:w-auto">
                        <div class="relative w-full sm:w-60">
                            <input v-model="searchQuery" type="text" placeholder="Cari nama karyawan..." 
                                class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-800 transition-all">
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>
                        <div class="relative inline-block w-full sm:w-auto">
                            <select v-model="selectedDivision" 
                                class="w-full appearance-none bg-none pl-3.5 pr-10 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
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
                    <table class="w-full text-left text-sm whitespace-nowrap min-w-[980px]">
                        <thead class="bg-slate-50 border-b border-slate-100 text-[11px] text-slate-500">
                            <tr>
                                <th class="px-6 py-4 font-semibold w-64 min-w-[220px]">Karyawan (ID / Username)</th>
                                <th class="px-3 py-4 font-semibold text-center w-36 min-w-[130px]">Atur Seminggu</th>
                                <th v-for="day in weekDates" :key="day.date" class="px-2 py-4 font-semibold text-center w-28 min-w-[105px]">
                                    <div class="flex flex-col items-center">
                                        <span>{{ day.name }}</span>
                                        <span class="text-slate-900 font-bold text-xs mt-0.5">{{ day.date }}</span>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="emp in paginatedEmployees" :key="emp.id" class="hover:bg-slate-50/50 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-[11px] shrink-0">
                                            {{ getInitials(emp.name) }}
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-900 text-sm">{{ emp.name }}</p>
                                            <p class="text-[11px] text-slate-400 mt-0.5">{{ emp.division }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-4 text-center">
                                    <select value="" @change="onBulkEmployeeShift(emp, $event)"
                                        class="w-full min-w-[115px] border border-slate-200 bg-slate-50 hover:bg-white text-slate-700 rounded-lg pl-2.5 pr-7 py-1.5 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 cursor-pointer transition-colors shadow-2xs"
                                        :title="`Atur shift ${emp.name} untuk seluruh minggu ini`">
                                        <option value="" disabled>Set semua...</option>
                                        <option v-for="s in shifts" :key="s" :value="s">{{ s }}</option>
                                    </select>
                                </td>
                                <td v-for="(day, index) in weekDates" :key="day.fullDate || index" class="px-2 py-4">
                                    <select :value="getEmployeeShift(emp, day, index)" 
                                        @change="onShiftChange(emp.id, day.fullDate, $event.target.value, index)"
                                        class="w-full min-w-[95px] border rounded-lg pl-2.5 pr-7 py-1.5 text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500/20 cursor-pointer transition-colors shadow-2xs"
                                        :class="getShiftClass(getEmployeeShift(emp, day, index))">
                                        <option v-for="s in shifts" :key="s" :value="s">{{ s }}</option>
                                    </select>
                                </td>
                            </tr>
                            <tr v-if="filteredEmployees.length === 0">
                                <td :colspan="weekDates.length + 2" class="px-6 py-12 text-center text-slate-400 text-xs">
                                    Tidak ada data penugasan karyawan yang sesuai dengan kriteria pencarian.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Table Footer (Pagination 6 data per halaman) -->
                <div class="p-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center gap-3 text-xs text-slate-500 bg-white">
                    <span>
                        Menampilkan 
                        <span class="font-semibold text-slate-700">{{ filteredEmployees.length === 0 ? 0 : (currentPage - 1) * pageSize + 1 }}</span> - 
                        <span class="font-semibold text-slate-700">{{ Math.min(currentPage * pageSize, filteredEmployees.length) }}</span> 
                        dari <span class="font-semibold text-slate-700">{{ filteredEmployees.length }}</span> karyawan
                    </span>
                    <div class="flex items-center gap-2">
                        <button 
                            @click="currentPage > 1 && currentPage--" 
                            :disabled="currentPage <= 1"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg border transition-all"
                            :class="currentPage <= 1 ? 'text-slate-300 bg-slate-50 border-slate-100 cursor-not-allowed' : 'text-slate-600 bg-white border-slate-200 hover:bg-slate-50 active:scale-95'">
                            Sebelumnya
                        </button>
                        <div class="flex items-center gap-1">
                            <button 
                                v-for="p in totalPages" 
                                :key="p" 
                                @click="currentPage = p"
                                class="w-7 h-7 text-xs rounded-lg transition-colors flex items-center justify-center"
                                :class="p === currentPage ? 'bg-blue-600 text-white font-bold shadow-xs' : 'text-slate-600 hover:bg-slate-100 font-medium'">
                                {{ p }}
                            </button>
                        </div>
                        <button 
                            @click="currentPage < totalPages && currentPage++" 
                            :disabled="currentPage >= totalPages"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg border transition-all"
                            :class="currentPage >= totalPages ? 'text-slate-300 bg-slate-50 border-slate-100 cursor-not-allowed' : 'text-slate-600 bg-white border-slate-200 hover:bg-slate-50 active:scale-95'">
                            Berikutnya
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Copy Previous Week Confirmation Modal -->
            <div v-if="showCopyConfirmModal" class="fixed inset-0 z-50 overflow-y-auto p-3 sm:p-4 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center min-h-full">
                <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md my-auto p-5 sm:p-6 text-center">
                    <div class="w-12 h-12 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900 mb-1">Samakan dengan Minggu Lalu?</h3>
                    <p class="text-xs text-slate-500 mb-5">
                        Seluruh jadwal shift karyawan pada minggu <strong class="text-slate-800">{{ currentWeekLabel }}</strong> akan ditimpa sesuai jadwal pada minggu sebelumnya.
                    </p>
                    <div class="flex items-center justify-center gap-3">
                        <button @click="showCopyConfirmModal = false" :disabled="isBulkProcessing" class="px-4 py-2 text-sm font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                            Batal
                        </button>
                        <button @click="executeCopyPreviousWeek" :disabled="isBulkProcessing" class="px-5 py-2 text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 rounded-lg shadow-sm transition-colors">
                            {{ isBulkProcessing ? 'Menyalin...' : 'Ya, Samakan' }}
                        </button>
                    </div>
                </div>
            </div>

        </div>
</template>
