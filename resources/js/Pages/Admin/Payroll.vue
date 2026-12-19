<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { getInitials } from '../../utils/initials';
import LeaderboardList from '../../Components/LeaderboardList.vue';

const props = defineProps({
    month: { type: Number, default: () => new Date().getMonth() + 1 },
    year: { type: Number, default: () => new Date().getFullYear() },
    isCurrentPeriod: { type: Boolean, default: null },
    records: { type: Array, default: () => [] },
    leaderboard: { type: Array, default: () => [] },
    summary: { type: Object, default: () => null },
});

// Month & Period states and computations
const monthNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const activeMonth = computed(() => Number(props.month) || (new Date().getMonth() + 1));
const activeYear = computed(() => Number(props.year) || new Date().getFullYear());

const activeMonthName = computed(() => {
    return monthNames[activeMonth.value - 1] || '';
});

const periodLabel = computed(() => {
    return `${activeMonthName.value} ${activeYear.value}`;
});

const lastDayOfActiveMonth = computed(() => {
    return new Date(activeYear.value, activeMonth.value, 0).getDate();
});

const periodDateRange = computed(() => {
    return `1 - ${lastDayOfActiveMonth.value} ${activeMonthName.value} ${activeYear.value}`;
});

const isCurrentPeriod = computed(() => {
    if (props.isCurrentPeriod !== null && props.isCurrentPeriod !== undefined) {
        return Boolean(props.isCurrentPeriod);
    }
    const now = new Date();
    return activeYear.value > now.getFullYear() || (activeYear.value === now.getFullYear() && activeMonth.value >= (now.getMonth() + 1));
});

const periodStatusText = computed(() => {
    return isCurrentPeriod.value ? 'Estimasi berjalan' : 'Periode lampau (Rekap selesai)';
});

// Separate Month and Year filter options
const monthOptions = monthNames.map((label, idx) => ({
    value: idx + 1,
    label,
}));

const yearOptions = computed(() => {
    const currY = new Date().getFullYear();
    const set = new Set();
    for (let y = currY - 2; y <= currY + 1; y++) {
        set.add(y);
    }
    set.add(activeYear.value);
    return Array.from(set).sort((a, b) => b - a);
});

const selectedMonth = ref(activeMonth.value);
const selectedYear = ref(activeYear.value);

watch(() => [props.month, props.year], () => {
    selectedMonth.value = activeMonth.value;
    selectedYear.value = activeYear.value;
});

const onPeriodChange = () => {
    router.get(route('admin.payroll'), {
        month: selectedMonth.value,
        year: selectedYear.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const goToCurrentMonth = () => {
    const now = new Date();
    router.get(route('admin.payroll'), {
        month: now.getMonth() + 1,
        year: now.getFullYear(),
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

// Filter & Search states
const searchQuery = ref('');
const selectedDivision = ref('Semua divisi');
const divisions = ['Semua divisi', 'Produksi', 'Kasir', 'Supervisor', 'Driver'];

// Pagination (6 data per halaman)
const currentPage = ref(1);
const perPage = ref(6);

// Modal states
const showSlipModal = ref(false);
const showAdjustmentModal = ref(false);
const selectedEmployee = ref(null);
const showPrintRecapModal = ref(false);
const toastMessage = ref('');
const showToast = ref(false);

const triggerToast = (msg) => {
    toastMessage.value = msg;
    showToast.value = true;
    setTimeout(() => {
        showToast.value = false;
    }, 3500);
};

// Form for adding new adjustment (bonus or deduction)
const adjustmentForm = ref({
    type: 'tunjangan',
    title: '',
    amount: 50000,
});

const openAdjustmentModal = (emp) => {
    if (!emp.isActive) {
        alert('Karyawan ini berstatus Nonaktif. Aktifkan kembali karyawan terlebih dahulu untuk menambahkan penyesuaian gaji.');
        return;
    }
    selectedEmployee.value = emp;
    adjustmentForm.value = {
        type: 'tunjangan',
        title: '',
        amount: 50000,
    };
    showAdjustmentModal.value = true;
};

const submitAdjustment = () => {
    if (!selectedEmployee.value) return;
    if (!adjustmentForm.value.title.trim()) {
        alert('Keterangan penyesuaian wajib diisi!');
        return;
    }

    const emp = selectedEmployee.value;
    const targetUserId = emp.rawId || emp.userId || emp.id;
    const typeLabels = {
        bonus: 'Bonus',
        tunjangan: 'Tunjangan',
        kasbon: 'Kasbon',
        potongan: 'Pinjaman / Potongan',
    };
    const typeLabel = typeLabels[adjustmentForm.value.type] || 'Penyesuaian';

    router.post(route('admin.payroll.adjustment'), {
        user_id: targetUserId,
        month: activeMonth.value,
        year: activeYear.value,
        type: adjustmentForm.value.type,
        title: adjustmentForm.value.title,
        amount: adjustmentForm.value.amount,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            triggerToast(`${typeLabel} berhasil ditambahkan untuk ${emp.name}!`);
            adjustmentForm.value.title = '';
        },
        onError: (err) => alert(Object.values(err)[0] || 'Gagal menambahkan penyesuaian.'),
    });
};

const removeAdjustment = (empId, adjId) => {
    const emp = selectedEmployee.value;
    if (emp && emp.payrollId) {
        router.delete(route('admin.payroll.adjustment.destroy', { recordId: emp.payrollId, adjId }), {
            preserveScroll: true,
            onSuccess: () => {
                triggerToast('Penyesuaian gaji berhasil dihapus.');
            },
            onError: (err) => alert(Object.values(err)[0] || 'Gagal menghapus penyesuaian.'),
        });
    }
};

// Dynamic Payroll calculation based on backend records
const employees = computed(() => {
    return (props.records || []).map(rec => {
        const isActive = rec.isActive !== false;
        const adjustmentsList = rec.adjustments || [];

        const customBonus = adjustmentsList.filter(a => a.type === 'bonus').reduce((sum, a) => sum + (Number(a.amount) || 0), 0);
        const customTunjangan = adjustmentsList.filter(a => a.type === 'tunjangan').reduce((sum, a) => sum + (Number(a.amount) || 0), 0);
        const customKasbon = adjustmentsList.filter(a => a.type === 'kasbon').reduce((sum, a) => sum + (Number(a.amount) || 0), 0);
        const customPotongan = adjustmentsList.filter(a => a.type === 'potongan').reduce((sum, a) => sum + (Number(a.amount) || 0), 0);

        const attendanceDenda = Math.max(0, (rec.penaltiesTotal ?? 0) - customPotongan);
        const tierBonus = Math.max(0, (rec.rewardBonus ?? 0) - customBonus);

        const reward = tierBonus + customBonus;
        const tunjangan = customTunjangan;
        const kasbon = customKasbon;
        const deduction = attendanceDenda + customPotongan;
        const grossSalary = rec.basePay ?? 0;
        const total = isActive ? Math.max(0, grossSalary + reward + tunjangan - kasbon - deduction) : 0;

        const deductionsDetail = [
            ...(attendanceDenda > 0 ? [{ reason: 'Denda / Potongan Absensi', amount: attendanceDenda }] : []),
            ...adjustmentsList.filter(a => a.type === 'potongan').map(a => ({ reason: a.title, amount: Number(a.amount) || 0 }))
        ];
        const kasbonDetail = adjustmentsList.filter(a => a.type === 'kasbon').map(a => ({ reason: a.title, amount: Number(a.amount) || 0 }));
        const tunjanganDetail = adjustmentsList.filter(a => a.type === 'tunjangan').map(a => ({ reason: a.title, amount: Number(a.amount) || 0 }));

        return {
            id: rec.nik || String(rec.id),
            rawId: rec.id,
            payrollId: rec.payrollId,
            nik: rec.nik || String(rec.id),
            name: rec.name,
            username: rec.username,
            division: rec.division,
            initials: getInitials(rec.name),
            avatarBg: 'bg-blue-100 text-blue-700',
            isActive,
            daysPaid: rec.daysPresent ?? 0,
            daysAbsent: rec.daysAbsent ?? 0,
            dailyWage: rec.dailyWage ?? 50000,
            monthlyBaseSalary: rec.monthlyBaseSalary ?? ((rec.dailyWage ?? 50000) * lastDayOfActiveMonth.value),
            currentPoints: rec.totalPoints ?? 0,
            grossSalary,
            reward,
            tunjangan,
            kasbon,
            deduction,
            pinjamanPotongan: rec.pinjamanPotongan ?? deduction,
            absentPotongan: rec.absentPotongan ?? (isCurrentPeriod.value ? 0 : ((rec.daysAbsent ?? 0) * (rec.dailyWage ?? 50000))),
            jumlahGaji: rec.jumlahGaji,
            jumlahPotongan: rec.jumlahPotongan,
            totalGajiDiterima: isActive
                ? Number(rec.totalGajiDiterima ?? Math.max(0, (isCurrentPeriod.value ? grossSalary : (rec.monthlyBaseSalary ?? ((rec.dailyWage ?? 50000) * lastDayOfActiveMonth.value))) + tunjangan + reward - (rec.absentPotongan ?? (isCurrentPeriod.value ? 0 : ((rec.daysAbsent ?? 0) * (rec.dailyWage ?? 50000)))) - kasbon - deduction))
                : 0,
            total,
            status: rec.status ?? 'Draft',
            deductionsDetail,
            kasbonDetail,
            tunjanganDetail,
            adjustments: adjustmentsList,
            autoDeductions: rec.autoDeductions || [],
        };
    });
});

watch(() => props.records, () => {
    if (selectedEmployee.value) {
        const found = employees.value.find(e => e.rawId === selectedEmployee.value.rawId || e.id === selectedEmployee.value.id);
        if (found) {
            selectedEmployee.value = found;
        }
    }
}, { deep: true });

// Summary Calculations (Hanya menghitung karyawan aktif)
const totalGross = computed(() => {
    if (props.summary && props.summary.totalNet !== undefined) {
        return props.summary.totalNet;
    }
    return employees.value.filter(e => e.isActive).reduce((acc, curr) => acc + curr.total, 0);
});

const totalBasePay = computed(() => {
    if (props.summary && props.summary.totalBasePay !== undefined) {
        return props.summary.totalBasePay;
    }
    return employees.value.filter(e => e.isActive).reduce((acc, curr) => acc + curr.grossSalary, 0);
});

const totalReward = computed(() => {
    if (props.summary && props.summary.totalBonus !== undefined) {
        return props.summary.totalBonus;
    }
    return employees.value.filter(e => e.isActive).reduce((acc, curr) => acc + curr.reward, 0);
});

const totalDeductions = computed(() => {
    if (props.summary && props.summary.totalDenda !== undefined) {
        return props.summary.totalDenda;
    }
    return employees.value.filter(e => e.isActive).reduce((acc, curr) => acc + curr.deduction, 0);
});

const totalGajiPokokRecap = computed(() => {
    return employees.value.reduce((acc, curr) => acc + (Number(curr.monthlyBaseSalary) || 0), 0);
});

const totalTunjanganRecap = computed(() => {
    return employees.value.filter(e => e.isActive).reduce((acc, curr) => acc + (Number(curr.tunjangan) || 0), 0);
});

const totalKasbonRecap = computed(() => {
    return employees.value.filter(e => e.isActive).reduce((acc, curr) => acc + (Number(curr.kasbon) || 0), 0);
});

const totalDiterimaRecap = computed(() => {
    return employees.value.filter(e => e.isActive).reduce((acc, curr) => acc + (Number(curr.totalGajiDiterima) || 0), 0);
});

const activeReceiversCount = computed(() => {
    return employees.value.filter(e => e.isActive).length;
});

const filteredEmployees = computed(() => {
    return employees.value.filter(emp => {
        const matchName = emp.name.toLowerCase().includes(searchQuery.value.toLowerCase()) || 
                          emp.id.toLowerCase().includes(searchQuery.value.toLowerCase()) ||
                          (emp.username && emp.username.toLowerCase().includes(searchQuery.value.toLowerCase()));
        const matchDiv = selectedDivision.value === 'Semua divisi' || emp.division === selectedDivision.value;
        return matchName && matchDiv;
    });
});

const paginatedEmployees = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return filteredEmployees.value.slice(start, start + perPage.value);
});

const totalPages = computed(() => {
    return Math.ceil(filteredEmployees.value.length / perPage.value) || 1;
});

watch([searchQuery, selectedDivision], () => {
    currentPage.value = 1;
});

const formatCurrency = (val) => {
    return 'Rp ' + Number(val).toLocaleString('id-ID');
};

const formatNumber = (val) => {
    return Number(val || 0).toLocaleString('id-ID');
};

const formatShortDateIndo = (dateStr) => {
    if (!dateStr) return '-';
    const parts = String(dateStr).split('-');
    if (parts.length !== 3) return dateStr;
    const shortMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const mName = shortMonths[parseInt(parts[1], 10) - 1] || parts[1];
    return `${parts[2]} ${mName} ${parts[0]}`;
};

const slipGajiPokok = computed(() => {
    if (!selectedEmployee.value) return 0;
    if (isCurrentPeriod.value) {
        return Number(selectedEmployee.value.grossSalary) || 0;
    }
    return Number(selectedEmployee.value.monthlyBaseSalary) || 0;
});

const slipHariKerja = computed(() => {
    if (!selectedEmployee.value) return 0;
    return Number(selectedEmployee.value.daysPaid) || 0;
});

const slipTunjangan = computed(() => {
    if (!selectedEmployee.value) return 0;
    return Number(selectedEmployee.value.tunjangan) || 0;
});

const slipReward = computed(() => {
    if (!selectedEmployee.value) return 0;
    return Number(selectedEmployee.value.reward) || 0;
});

const slipPoints = computed(() => {
    if (!selectedEmployee.value) return 0;
    return Number(selectedEmployee.value.currentPoints) || 0;
});

const slipJumlahGaji = computed(() => {
    if (selectedEmployee.value && selectedEmployee.value.jumlahGaji !== undefined) {
        return Number(selectedEmployee.value.jumlahGaji) || 0;
    }
    return slipGajiPokok.value + slipTunjangan.value + slipReward.value;
});

const slipAbsenDays = computed(() => {
    if (!selectedEmployee.value) return 0;
    return Number(selectedEmployee.value.daysAbsent) || 0;
});

const slipAbsenPotongan = computed(() => {
    if (!selectedEmployee.value) return 0;
    if (selectedEmployee.value.absentPotongan !== undefined) {
        return Number(selectedEmployee.value.absentPotongan) || 0;
    }
    if (isCurrentPeriod.value) return 0;
    const dailyWage = Number(selectedEmployee.value.dailyWage) || 50000;
    return slipAbsenDays.value * dailyWage;
});

const slipKasbon = computed(() => {
    if (!selectedEmployee.value) return 0;
    return Number(selectedEmployee.value.kasbon) || 0;
});

const slipPinjaman = computed(() => {
    if (!selectedEmployee.value) return 0;
    if (selectedEmployee.value.pinjamanPotongan !== undefined) {
        return Number(selectedEmployee.value.pinjamanPotongan) || 0;
    }
    return Number(selectedEmployee.value.deduction) || 0;
});

const slipJumlahPotongan = computed(() => {
    if (selectedEmployee.value && selectedEmployee.value.jumlahPotongan !== undefined) {
        return Number(selectedEmployee.value.jumlahPotongan) || 0;
    }
    return slipAbsenPotongan.value + slipKasbon.value + slipPinjaman.value;
});

const slipTotalGajiDiterima = computed(() => {
    if (selectedEmployee.value && selectedEmployee.value.totalGajiDiterima !== undefined) {
        return Number(selectedEmployee.value.totalGajiDiterima) || 0;
    }
    return Math.max(0, slipJumlahGaji.value - slipJumlahPotongan.value);
});

const slipSignatureDate = computed(() => {
    let m = activeMonth.value + 1;
    let y = activeYear.value;
    if (m > 12) {
        m = 1;
        y += 1;
    }
    const mName = monthNames[m - 1] || 'Oktober';
    return `05 ${mName} ${y}`;
});

const openSlip = (emp) => {
    selectedEmployee.value = emp;
    showSlipModal.value = true;
};

const printSlip = () => {
    window.print();
};

const exportCSV = () => {
    try {
        window.location.href = route('admin.payroll.export', {
            month: activeMonth.value,
            year: activeYear.value,
        });
        triggerToast(`Mengunduh rekap payroll ${activeMonthName.value} ${activeYear.value} Excel (.xlsx) dari database...`);
    } catch (e) {
        console.error('Export error:', e);
        triggerToast('Gagal mengunduh rekap gaji.');
    }
};
</script>

<template>
    <Head title="Payroll & Reward" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-[1600px] mx-auto w-full space-y-6">

            <!-- Toast Notification -->
            <div v-if="showToast" class="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-5 py-3 rounded-xl shadow-xl border border-slate-700 flex items-center gap-3 transition-all">
                <div class="w-6 h-6 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <span class="text-sm font-medium">{{ toastMessage }}</span>
            </div>
            
            <!-- Page Header -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Daftar Gaji & Reward</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">Estimasi gaji dan rekapitulasi berdasarkan kehadiran, perolehan poin, serta penyesuaian.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 sm:gap-3 w-full sm:w-auto">

                    <button @click="showPrintRecapModal = true" class="flex-1 sm:flex-initial justify-center bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold flex items-center gap-2 transition-colors shadow-sm">
                        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                        </svg>
                        Preview rekap
                    </button>
                    <button @click="exportCSV" class="flex-1 sm:flex-initial justify-center bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl text-xs sm:text-sm font-semibold flex items-center gap-2 transition-colors shadow-sm">
                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                        </svg>
                        Ekspor Rekap Gaji
                    </button>
                </div>
            </div>

            <!-- 4 Metrics Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                
                <!-- Card 1: Total Gaji Berjalan -->
                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between mb-4">
                        <p class="text-[13px] font-semibold text-slate-600">Total gaji berjalan</p>
                        <div class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center text-emerald-600">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path>
                            </svg>
                        </div>
                    </div>
                    <div>
                        <span class="text-3xl font-extrabold text-slate-900 block mb-1">{{ formatCurrency(totalGross) }}</span>
                        <span class="text-[11px] font-medium text-slate-500">{{ isCurrentPeriod ? 'Estimasi gaji aktif berjalan' : 'Total gaji bersih karyawan aktif' }}</span>
                    </div>
                </div>

                <!-- Card 2: Total Reward -->
                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between mb-4">
                        <p class="text-[13px] font-semibold text-slate-600">Total reward</p>
                        <div class="w-8 h-8 rounded-lg bg-amber-50 flex items-center justify-center text-amber-500">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path>
                            </svg>
                        </div>
                    </div>
                    <div>
                        <span class="text-3xl font-extrabold text-slate-900 block mb-1">{{ formatCurrency(totalReward) }}</span>
                        <span class="text-[11px] font-medium text-slate-500">Reward poin karyawan aktif</span>
                    </div>
                </div>

                <!-- Card 3: Total Potongan -->
                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between mb-4">
                        <p class="text-[13px] font-semibold text-slate-600">Total potongan</p>
                        <div class="w-8 h-8 rounded-lg bg-rose-50 flex items-center justify-center text-rose-500">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                    </div>
                    <div>
                        <span class="text-3xl font-extrabold text-slate-900 block mb-1">{{ formatCurrency(totalDeductions) }}</span>
                        <span class="text-[11px] font-medium text-slate-500">Denda kehadiran & potongan</span>
                    </div>
                </div>

                <!-- Card 4: Penerima Payroll -->
                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between mb-4">
                        <p class="text-[13px] font-semibold text-slate-600">Penerima Gaji</p>
                        <div class="w-8 h-8 rounded-lg bg-sky-50 flex items-center justify-center text-sky-600">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                    </div>
                    <div>
                        <span class="text-3xl font-extrabold text-slate-900 block mb-1">
                            {{ activeReceiversCount }} <span class="text-sm font-normal text-slate-500 ml-1">karyawan aktif</span>
                        </span>
                        <span class="text-[11px] font-medium text-slate-500">{{ employees.length }} total • Periode {{ periodLabel }}</span>
                    </div>
                </div>
            </div>

            <!-- Info Bar / Period Banner -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 px-1">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex items-center gap-2 bg-blue-50/70 border border-blue-100 text-blue-700 px-3 py-1.5 rounded-lg text-xs font-semibold">
                        <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        Periode {{ periodDateRange }} • {{ periodStatusText }}
                    </div>
                    <button v-if="!isCurrentPeriod" @click="goToCurrentMonth" class="text-[11px] font-semibold text-blue-600 hover:text-blue-800 underline transition-colors">
                        Kembali ke Bulan Ini
                    </button>
                </div>
            </div>

            <!-- Table Card: Rekap payroll karyawan -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
                
                <!-- Table Header Controls -->
                <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Rekap gaji karyawan</h3>
                        <p class="text-xs text-slate-500 mt-0.5">{{ isCurrentPeriod ? 'Gaji belum final • Periode masih berjalan' : `Rekapitulasi data gaji periode ${activeMonthName} ${activeYear}` }}</p>
                    </div>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 sm:gap-3 w-full md:w-auto">
                        <!-- Filter Bulan -->
                        <div class="relative inline-block w-full sm:w-auto">
                            <select v-model="selectedMonth" @change="onPeriodChange"
                                class="w-full sm:w-auto appearance-none pl-9 pr-9 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
                                <option v-for="m in monthOptions" :key="m.value" :value="m.value">
                                    {{ m.label }}
                                </option>
                            </select>
                            <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-blue-600">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            </div>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </div>
                        </div>

                        <!-- Filter Tahun -->
                        <div class="relative inline-block w-full sm:w-auto">
                            <select v-model="selectedYear" @change="onPeriodChange"
                                class="w-full sm:w-auto appearance-none pl-3.5 pr-9 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
                                <option v-for="y in yearOptions" :key="y" :value="y">
                                    {{ y }}
                                </option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </div>
                        </div>

                        <!-- Search Box -->
                        <div class="relative flex-1 sm:flex-initial">
                            <input v-model="searchQuery" type="text" placeholder="Cari nama karyawan..." 
                                class="w-full sm:w-56 pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 bg-slate-50/70 hover:bg-white focus:bg-white text-slate-800 transition-all">
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>

                        <!-- Division Filter -->
                        <div class="relative inline-block w-full sm:w-auto">
                            <select v-model="selectedDivision" class="w-full sm:w-auto appearance-none pl-3.5 pr-10 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-slate-50/70 hover:bg-white focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 cursor-pointer transition-all">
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

                <!-- Table Content -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50/70 text-slate-500 border-b border-slate-100 font-semibold">
                            <tr>
                                <th class="px-6 py-4">Karyawan (ID / Username)</th>
                                <th class="px-6 py-4">Hari dibayar</th>
                                <th class="px-6 py-4">Absen</th>
                                <th class="px-6 py-4">Gaji berjalan</th>
                                <th class="px-6 py-4">Tunjangan</th>
                                <th class="px-6 py-4">Reward</th>
                                <th class="px-6 py-4">Kasbon</th>
                                <th class="px-6 py-4">Pinjaman/Potongan</th>
                                <th class="px-6 py-4">Total diterima</th>
                                <th class="px-6 py-4">Total poin</th>
                                <th class="px-6 py-4 text-center">Slip</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600">
                            <tr v-for="emp in paginatedEmployees" :key="emp.id" 
                                class="hover:bg-slate-50/60 transition-colors"
                                :class="!emp.isActive ? 'bg-slate-50/30' : ''">
                                
                                <!-- Employee Info -->
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full flex items-center justify-center font-bold text-xs shrink-0" 
                                            :class="emp.isActive ? emp.avatarBg : 'bg-slate-200 text-slate-500'">
                                            {{ emp.initials }}
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-900 text-sm leading-tight flex items-center gap-1.5">
                                                <span>{{ emp.name }}</span>
                                                <span v-if="!emp.isActive" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-500 border border-slate-200">
                                                    Nonaktif
                                                </span>
                                            </p>
                                            <p class="text-[11px] text-slate-400 mt-0.5">{{ emp.division }}</p>
                                        </div>
                                    </div>
                                </td>

                                <!-- Hari Dibayar -->
                                <td class="px-6 py-4 font-medium" :class="emp.isActive ? 'text-slate-600' : 'text-slate-400 italic'">
                                    {{ emp.isActive ? `${emp.daysPaid} hari` : '0 hari (Nonaktif)' }}
                                </td>

                                <!-- Absen -->
                                <td class="px-6 py-4 font-medium" :class="!emp.isActive ? 'text-slate-400 italic' : (emp.daysAbsent > 0 ? 'text-rose-600 font-semibold' : 'text-slate-600')">
                                    {{ emp.isActive ? `${emp.daysAbsent} hari` : '0 hari' }}
                                </td>

                                <!-- Gaji Berjalan -->
                                <td class="px-6 py-4 font-semibold" :class="emp.isActive ? 'text-slate-700' : 'text-slate-400'">
                                    {{ emp.isActive ? formatCurrency(emp.grossSalary) : 'Rp 0' }}
                                </td>

                                <!-- Tunjangan -->
                                <td class="px-6 py-4 font-semibold" :class="emp.isActive && emp.tunjangan > 0 ? 'text-emerald-600' : 'text-slate-400'">
                                    {{ emp.isActive ? formatCurrency(emp.tunjangan) : 'Rp 0' }}
                                </td>

                                <!-- Reward -->
                                <td class="px-6 py-4 font-semibold" :class="emp.isActive ? 'text-slate-700' : 'text-slate-400'">
                                    {{ emp.isActive ? formatCurrency(emp.reward) : 'Rp 0' }}
                                </td>

                                <!-- Kasbon -->
                                <td class="px-6 py-4 font-semibold" :class="emp.isActive && emp.kasbon > 0 ? 'text-amber-600' : 'text-slate-400'">
                                    <span v-if="emp.isActive && emp.kasbon > 0">- {{ formatCurrency(emp.kasbon) }}</span>
                                    <span v-else-if="emp.isActive">{{ formatCurrency(0) }}</span>
                                    <span v-else>Rp 0</span>
                                </td>

                                <!-- Pinjaman/Potongan -->
                                <td class="px-6 py-4 font-semibold" :class="emp.isActive && emp.deduction > 0 ? 'text-rose-600' : 'text-slate-400'">
                                    <span v-if="emp.isActive && emp.deduction > 0">- {{ formatCurrency(emp.deduction) }}</span>
                                    <span v-else-if="emp.isActive">{{ formatCurrency(0) }}</span>
                                    <span v-else>Rp 0</span>
                                </td>

                                <!-- Total Diterima -->
                                <td class="px-6 py-4 font-bold text-sm" :class="emp.isActive ? 'text-slate-900' : 'text-slate-400 italic'">
                                    {{ emp.isActive ? formatCurrency(emp.totalGajiDiterima) : 'Rp 0 (Ditangguhkan)' }}
                                </td>

                                <!-- Total Poin -->
                                <td class="px-6 py-4 font-semibold text-slate-700">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-200/80 font-bold text-xs">
                                        <svg class="w-3.5 h-3.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"></path></svg>
                                        {{ emp.currentPoints }} poin
                                    </span>
                                </td>

                                <!-- Action Icons: Sesuaikan & Slip -->
                                <td class="px-6 py-4 text-center space-x-1">
                                    <button @click="openAdjustmentModal(emp)" 
                                        :title="emp.isActive ? 'Sesuaikan Bonus & Potongan' : 'Karyawan nonaktif - penyesuaian ditangguhkan'"
                                        :disabled="!emp.isActive"
                                        class="w-8 h-8 rounded-lg inline-flex items-center justify-center transition-colors"
                                        :class="emp.isActive ? 'text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 cursor-pointer' : 'text-slate-300 cursor-not-allowed'">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"></path>
                                        </svg>
                                    </button>
                                    <button @click="openSlip(emp)" title="Lihat Slip Gaji"
                                        class="w-8 h-8 rounded-lg inline-flex items-center justify-center text-slate-400 hover:text-blue-600 hover:bg-blue-50 transition-colors">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                        </svg>
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="filteredEmployees.length === 0">
                                <td colspan="11" class="px-6 py-12 text-center text-slate-400">
                                    Tidak ada data karyawan yang sesuai dengan kriteria pencarian.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Table Footer (Pagination 6 data per halaman) -->
                <div class="px-6 py-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
                    <div>
                        Menampilkan 
                        <span class="font-semibold text-slate-700">{{ filteredEmployees.length === 0 ? 0 : ((currentPage - 1) * perPage) + 1 }}</span> - 
                        <span class="font-semibold text-slate-700">{{ Math.min(currentPage * perPage, filteredEmployees.length) }}</span> 
                        dari <span class="font-semibold text-slate-700">{{ filteredEmployees.length }}</span> karyawan
                    </div>

                    <div class="flex items-center gap-2">
                        <button @click="currentPage--" :disabled="currentPage === 1"
                            class="px-3 py-1.5 border border-slate-200 rounded-lg text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition-colors">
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
                        <button @click="currentPage++" :disabled="currentPage >= totalPages"
                            class="px-3 py-1.5 border border-slate-200 rounded-lg text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition-colors">
                            Selanjutnya
                        </button>
                    </div>
                </div>

            </div>

            <!-- Reward Kehadiran Bulanan Section -->
            <div class="pt-2">
                <h3 class="text-sm font-bold text-slate-900 mb-3">Reward kehadiran bulanan</h3>
                <div class="flex flex-wrap items-center gap-2.5">
                    
                    <!-- Tier 1 -->
                    <div class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200/80">
                        0-499 poin - Rp0
                    </div>

                    <!-- Tier 2 -->
                    <div class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-sky-50 text-sky-700 border border-sky-200">
                        500-749 poin - Rp100.000
                    </div>

                    <!-- Tier 3 -->
                    <div class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        750-899 poin - Rp150.000
                    </div>

                    <!-- Tier 4 -->
                    <div class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                        900+ poin - Rp250.000
                    </div>

                </div>
            </div>

            <!-- Leaderboard Karyawan Terbaik (Semua Karyawan Aktif) -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path></svg>
                        <div>
                            <h3 class="text-sm sm:text-base font-bold text-slate-900">Leaderboard karyawan terbaik</h3>
                            <p class="text-xs text-slate-500">Peringkat perolehan poin seluruh karyawan aktif periode {{ activeMonthName }} {{ activeYear }}.</p>
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200 self-start sm:self-auto shrink-0">
                        {{ leaderboard.length }} karyawan aktif
                    </span>
                </div>
                <div class="p-6">
                    <LeaderboardList
                        :entries="leaderboard"
                        layout="grid"
                        :show-tier-bonus="true"
                        :show-nik="true"
                        empty-text="Belum ada karyawan aktif pada periode ini." />
                </div>
            </div>

        </div>

        <!-- MODAL SLIP GAJI -->
        <div v-if="showSlipModal && selectedEmployee" class="fixed inset-0 z-50 overflow-y-auto p-3 sm:p-4 md:p-6 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center min-h-full">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 sm:p-8 shadow-2xl border border-slate-200/90 my-auto overflow-hidden animate-in fade-in zoom-in-95 duration-150 relative">
                
                <!-- Close Button in modal (top-right corner, hidden when printed) -->
                <button @click="showSlipModal = false" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 p-1 rounded-lg print:hidden transition-colors" title="Tutup">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>

                <!-- PRINTABLE SLIP CONTENT -->
                <div id="printable-slip-card" class="bg-white">
                    <!-- Slip Header -->
                    <div class="flex items-start justify-between pb-3.5 border-b border-slate-200">
                        <div class="flex items-center gap-2 pt-1">
                            <img src="/images/logo-premium.png" alt="Premium Kristal" class="w-8 h-8 object-contain">
                            <span class="font-extrabold text-xs sm:text-sm text-sky-700 tracking-wider">PREMIUM KRISTAL</span>
                        </div>
                        <div class="text-right">
                            <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight leading-none">
                                {{ isCurrentPeriod ? 'SLIP GAJI SEMENTARA' : 'SLIP GAJI' }}
                            </h2>
                            <div class="inline-block mt-1.5 px-2.5 py-0.5 rounded-md bg-blue-50 border border-blue-200/80 text-blue-700 text-[10px] sm:text-[11px] font-bold uppercase tracking-tight">
                                BULAN {{ activeMonthName.toUpperCase() }} {{ activeYear }}
                            </div>
                        </div>
                    </div>

                    <!-- Employee Details -->
                    <div class="py-3.5 border-b border-slate-200 text-xs space-y-1.5">
                        <div class="grid grid-cols-[100px_16px_1fr]">
                            <span class="text-slate-600 font-medium">Nama</span>
                            <span class="text-slate-600">:</span>
                            <span class="font-bold text-slate-900 uppercase">{{ selectedEmployee.name }}</span>
                        </div>
                        <div class="grid grid-cols-[100px_16px_1fr]">
                            <span class="text-slate-600 font-medium">ID Karyawan</span>
                            <span class="text-slate-600">:</span>
                            <span class="font-medium text-slate-800">{{ selectedEmployee.id }}</span>
                        </div>
                        <div class="grid grid-cols-[100px_16px_1fr]">
                            <span class="text-slate-600 font-medium">Divisi</span>
                            <span class="text-slate-600">:</span>
                            <span class="font-medium text-slate-800">{{ selectedEmployee.division }}</span>
                        </div>
                    </div>

                    <!-- Income Section -->
                    <div class="py-3.5 border-b border-slate-200 text-xs space-y-2">
                        <div class="flex justify-between items-center text-slate-700">
                            <div class="grid grid-cols-[100px_16px] items-center">
                                <span class="font-medium text-slate-600">Gaji Pokok</span>
                                <span class="text-slate-600">:</span>
                            </div>
                            <span v-if="isCurrentPeriod" class="text-slate-400 font-normal text-[11px] ml-auto mr-12">{{ slipHariKerja }} HARI</span>
                            <span class="font-medium text-slate-900">{{ formatNumber(slipGajiPokok) }}</span>
                        </div>
                        <div v-if="slipTunjangan > 0" class="flex justify-between items-center text-slate-700">
                            <div class="grid grid-cols-[100px_16px] items-center">
                                <span class="font-medium text-slate-600">Tunjangan</span>
                                <span class="text-slate-600">:</span>
                            </div>
                            <span class="font-medium text-slate-900">{{ formatNumber(slipTunjangan) }}</span>
                        </div>
                        <div class="flex justify-between items-center text-slate-700">
                            <div class="grid grid-cols-[100px_16px] items-center">
                                <span class="font-medium text-slate-600">Reward</span>
                                <span class="text-slate-600">:</span>
                            </div>
                            <span v-if="slipPoints > 0" class="text-slate-400 font-normal text-[11px] ml-auto mr-12">{{ slipPoints }} POIN</span>
                            <span :class="slipReward > 0 ? 'text-emerald-600 font-medium' : 'text-slate-900'">
                                {{ slipReward > 0 ? formatNumber(slipReward) : '-' }}
                            </span>
                        </div>
                        <div class="flex justify-between items-center font-bold text-slate-900 pt-2.5">
                            <span>Jumlah Gaji</span>
                            <span>{{ formatNumber(slipJumlahGaji) }}</span>
                        </div>
                    </div>

                    <!-- Deductions Section -->
                    <div class="py-3.5 text-xs space-y-2">
                        <div class="font-semibold text-slate-800">Potongan Gaji :</div>
                        
                        <div class="flex justify-between items-center text-slate-700">
                            <span class="font-medium text-slate-600">Absen</span>
                            <span v-if="!isCurrentPeriod && slipAbsenDays > 0" class="text-slate-400 font-normal text-[11px] ml-auto mr-12">{{ slipAbsenDays }} HARI</span>
                            <span :class="slipAbsenPotongan > 0 ? 'text-rose-600 font-medium' : 'text-slate-900'">
                                {{ slipAbsenPotongan > 0 ? formatNumber(slipAbsenPotongan) : '-' }}
                            </span>
                        </div>

                        <div class="flex justify-between items-center text-slate-700">
                            <span class="font-medium text-slate-600">Kasbon</span>
                            <span :class="slipKasbon > 0 ? 'text-rose-600 font-medium' : 'text-slate-900'">
                                {{ slipKasbon > 0 ? formatNumber(slipKasbon) : '-' }}
                            </span>
                        </div>

                        <div class="flex justify-between items-center text-slate-700">
                            <span class="font-medium text-slate-600">Pinjaman/Potongan</span>
                            <span :class="slipPinjaman > 0 ? 'text-rose-600 font-medium' : 'text-slate-900'">
                                {{ slipPinjaman > 0 ? formatNumber(slipPinjaman) : '-' }}
                            </span>
                        </div>

                        <div class="flex justify-between items-center font-bold text-slate-900 pt-2.5">
                            <span>Jumlah Potongan</span>
                            <span :class="slipJumlahPotongan > 0 ? 'text-rose-600 font-bold' : 'text-slate-900'">
                                {{ slipJumlahPotongan > 0 ? formatNumber(slipJumlahPotongan) : '-' }}
                            </span>
                        </div>
                    </div>

                    <!-- Total Net Gaji Box -->
                    <div class="my-3.5 bg-blue-50/80 border border-blue-200/70 rounded-xl px-4 py-3 flex justify-between items-center">
                        <span class="font-bold text-xs sm:text-sm text-[#1e5fa8]">Total Gaji Diterima</span>
                        <span class="font-extrabold text-base sm:text-lg text-[#1e5fa8]">{{ formatNumber(slipTotalGajiDiterima) }}</span>
                    </div>

                    <!-- Signatures -->
                    <div class="flex justify-end text-xs text-slate-700 mt-5 pt-1">
                        <div class="text-left w-52 space-y-1">
                            <p class="text-slate-600">Gorontalo, {{ slipSignatureDate }}</p>
                            <p class="text-slate-600">Yang Menerima,</p>
                            <div class="h-14"></div>
                            <p class="font-bold uppercase text-slate-900 underline underline-offset-4 tracking-wide">{{ selectedEmployee.name }}</p>
                        </div>
                    </div>
                </div>

                <!-- Modal Actions (Hidden in Print) -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 mt-4 print:hidden">
                    <button @click="showSlipModal = false" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                        Tutup
                    </button>
                    <button @click="printSlip" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold flex items-center gap-2 transition-colors shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        Cetak Slip
                    </button>
                </div>

            </div>
        </div>

        <!-- MODAL PREVIEW CETAK REKAP LENGKAP -->
        <div v-if="showPrintRecapModal" class="fixed inset-0 z-50 overflow-y-auto p-3 sm:p-4 md:p-6 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center min-h-full print:static print:bg-white print:p-0 print:block">
            <div class="bg-white rounded-2xl max-w-5xl w-full p-5 sm:p-6 shadow-2xl border border-slate-100 my-auto max-h-[calc(100vh-2rem)] sm:max-h-[calc(100vh-3.5rem)] flex flex-col overflow-hidden print:max-w-none print:max-h-none print:shadow-none print:border-0 print:p-0 print:overflow-visible">
                <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-4 shrink-0 print:hidden">
                    <div>
                        <h3 class="text-base sm:text-lg font-bold text-slate-900">Preview Rekapitulasi Gaji Karyawan</h3>
                        <p class="text-xs text-slate-500">Premium Es Kristal • Periode {{ periodDateRange }}</p>
                    </div>
                    <button @click="showPrintRecapModal = false" class="text-slate-400 hover:text-slate-600 p-1">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <div id="printable-recap-card" class="overflow-y-auto flex-1 mb-4 border border-slate-100 rounded-xl print:overflow-visible print:border-0 print:mb-0">
                    <!-- Print-only header -->
                    <div class="hidden print:block mb-4 pb-2 border-b border-slate-300">
                        <h2 class="text-base font-extrabold text-slate-900 uppercase">REKAPITULASI DAFTAR GAJI KARYAWAN</h2>
                        <p class="text-xs font-semibold text-slate-700">PREMIUM ES KRISTAL GORONTALO • Periode {{ periodDateRange }}</p>
                    </div>
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                            <tr>
                                <th class="p-3">No</th>
                                <th class="p-3">Nama Karyawan</th>
                                <th class="p-3">Divisi</th>
                                <th class="p-3 text-center">Hari Kerja</th>
                                <th class="p-3 text-center">Absen</th>
                                <th class="p-3 text-right">Gaji Berjalan</th>
                                <th class="p-3 text-right">Tunjangan</th>
                                <th class="p-3 text-right">Reward</th>
                                <th class="p-3 text-right">Kasbon</th>
                                <th class="p-3 text-right">Potongan</th>
                                <th class="p-3 text-right">Total Diterima</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(emp, idx) in employees" :key="emp.id" class="text-slate-700" :class="!emp.isActive ? 'bg-slate-50/50 text-slate-400' : ''">
                                <td class="p-3 font-mono">{{ idx + 1 }}</td>
                                <td class="p-3 font-bold" :class="emp.isActive ? 'text-slate-900' : 'text-slate-500'">
                                    {{ emp.name }}
                                    <span v-if="!emp.isActive" class="ml-1 text-[10px] font-semibold text-slate-400">(Nonaktif)</span>
                                </td>
                                <td class="p-3">{{ emp.division }}</td>
                                <td class="p-3 text-center">{{ emp.isActive ? emp.daysPaid : 0 }} Hari</td>
                                <td class="p-3 text-center">{{ emp.isActive ? emp.daysAbsent : 0 }} Hari</td>
                                <td class="p-3 text-right font-medium">{{ formatCurrency(emp.isActive ? emp.grossSalary : 0) }}</td>
                                <td class="p-3 text-right font-medium" :class="emp.isActive && emp.tunjangan > 0 ? 'text-emerald-700' : ''">{{ formatCurrency(emp.isActive ? emp.tunjangan : 0) }}</td>
                                <td class="p-3 text-right font-medium">{{ formatCurrency(emp.isActive ? emp.reward : 0) }}</td>
                                <td class="p-3 text-right" :class="emp.isActive && emp.kasbon > 0 ? 'text-amber-600 font-medium' : 'text-slate-500'">
                                    {{ emp.isActive && emp.kasbon > 0 ? '- ' + formatCurrency(emp.kasbon) : 'Rp 0' }}
                                </td>
                                <td class="p-3 text-right" :class="emp.isActive && emp.deduction > 0 ? 'text-rose-600 font-medium' : 'text-slate-500'">
                                    {{ emp.isActive && emp.deduction > 0 ? '- ' + formatCurrency(emp.deduction) : 'Rp 0' }}
                                </td>
                                <td class="p-3 text-right font-bold" :class="emp.isActive ? 'text-slate-900' : 'text-slate-400'">{{ formatCurrency(emp.isActive ? emp.totalGajiDiterima : 0) }}</td>
                            </tr>
                        </tbody>
                        <tfoot class="bg-slate-50/80 font-bold border-t border-slate-200 text-slate-900">
                            <tr>
                                <td colspan="5" class="p-3 text-right">Grand Total (Karyawan Aktif):</td>
                                <td class="p-3 text-right">{{ formatCurrency(totalBasePay) }}</td>
                                <td class="p-3 text-right text-emerald-700">{{ formatCurrency(totalTunjanganRecap) }}</td>
                                <td class="p-3 text-right">{{ formatCurrency(totalReward) }}</td>
                                <td class="p-3 text-right text-amber-600">{{ totalKasbonRecap > 0 ? '- ' + formatCurrency(totalKasbonRecap) : 'Rp 0' }}</td>
                                <td class="p-3 text-right text-rose-600 font-bold">{{ totalDeductions > 0 ? '- ' + formatCurrency(totalDeductions) : 'Rp 0' }}</td>
                                <td class="p-3 text-right text-blue-600 font-extrabold">{{ formatCurrency(totalDiterimaRecap) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 shrink-0 print:hidden">
                    <button @click="showPrintRecapModal = false" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                        Tutup
                    </button>
                    <button @click="printSlip" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold flex items-center gap-2 transition-colors shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        Cetak Laporan Rekap
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL SESUAIKAN BONUS & POTONGAN -->
        <div v-if="showAdjustmentModal && selectedEmployee" class="fixed inset-0 z-50 overflow-y-auto p-3 sm:p-4 md:p-6 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center min-h-full">
            <div class="bg-white rounded-2xl max-w-lg w-full p-5 sm:p-6 shadow-2xl border border-slate-100 my-auto max-h-[calc(100vh-2rem)] sm:max-h-[calc(100vh-3.5rem)] flex flex-col overflow-hidden space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 shrink-0">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Sesuaikan Bonus & Potongan</h3>
                        <p class="text-xs text-slate-500">{{ selectedEmployee.name }} ({{ selectedEmployee.id }}<span v-if="selectedEmployee.username"> • @{{ selectedEmployee.username }}</span>)</p>
                    </div>
                    <button @click="showAdjustmentModal = false" class="text-slate-400 hover:text-slate-600 p-1">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <div class="overflow-y-auto flex-1 space-y-4 pr-1">
                    <!-- Automatic Attendance Deductions Section -->
                    <div class="space-y-2">
                        <p class="text-xs font-semibold text-slate-700">Potongan:</p>
                        <div v-if="selectedEmployee.autoDeductions && selectedEmployee.autoDeductions.length > 0" class="space-y-2 max-h-40 overflow-y-auto pr-1">
                            <div v-for="ded in selectedEmployee.autoDeductions" :key="`auto-${ded.id}`" class="flex items-center justify-between p-2.5 rounded-lg border border-rose-200 bg-rose-50/60 text-xs text-rose-800">
                                <div>
                                    <span class="font-bold">{{ ded.title }}</span>
                                    <span class="text-[10px] ml-1.5 opacity-80">(- Rp {{ Number(ded.amount || 0).toLocaleString('id-ID') }})</span>
                                    <p class="text-[10px] text-rose-600/90 mt-0.5">Tanggal: {{ formatShortDateIndo(ded.date) }}</p>
                                </div>
                            </div>
                        </div>
                        <div v-else class="p-2.5 rounded-lg border border-slate-100 bg-slate-50 text-[11px] text-slate-400 italic">
                            Tidak ada potongan otomatis pada periode ini.
                        </div>
                    </div>

                    <!-- Existing Adjustments List -->
                    <div v-if="selectedEmployee.adjustments && selectedEmployee.adjustments.length > 0" class="space-y-2 max-h-40 overflow-y-auto pr-1">
                        <p class="text-xs font-semibold text-slate-700">Penyesuaian Aktif:</p>
                        <div v-for="adj in selectedEmployee.adjustments" :key="adj.id" class="flex items-center justify-between p-2.5 rounded-lg border text-xs" :class="['bonus', 'tunjangan'].includes(adj.type) ? 'bg-emerald-50/70 border-emerald-200 text-emerald-800' : (adj.type === 'kasbon' ? 'bg-amber-50/70 border-amber-200 text-amber-800' : 'bg-rose-50/70 border-rose-200 text-rose-800')">
                            <div>
                                <span class="font-bold">{{ adj.title }}</span>
                                <span class="text-[10px] ml-1.5 opacity-70">({{ ['bonus', 'tunjangan'].includes(adj.type) ? '+' : '-' }} Rp {{ (Number(adj.amount) || 0).toLocaleString('id-ID') }})</span>
                                <p class="text-[10px] opacity-75 mt-0.5">Diinput: {{ formatShortDateIndo(adj.date) }}</p>
                            </div>
                            <button @click="removeAdjustment(selectedEmployee.id, adj.id)" class="text-slate-400 hover:text-rose-600 p-1" title="Hapus Penyesuaian">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Form Add Adjustment -->
                    <form @submit.prevent="submitAdjustment" class="bg-slate-50 p-4 rounded-xl border border-slate-100 space-y-3">
                        <p class="text-xs font-bold text-slate-800">Tambah Penyesuaian Baru:</p>
                        
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="text-[11px] font-semibold text-slate-600 block mb-1">Jenis</label>
                                <select v-model="adjustmentForm.type" class="w-full bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-800 focus:ring-1 focus:ring-blue-500 outline-none">
                                    <option value="tunjangan">+ Tunjangan</option>
                                    <option value="kasbon">- Kasbon</option>
                                    <option value="potongan">- Pinjaman / Potongan</option>
                                </select>
                            </div>
                            <div>
                                <label class="text-[11px] font-semibold text-slate-600 block mb-1">Jumlah (Rp)</label>
                                <input v-model="adjustmentForm.amount" type="number" min="1" step="1" class="w-full bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-800 focus:ring-1 focus:ring-blue-500 outline-none" placeholder="50000" />
                            </div>
                        </div>

                        <div>
                            <label class="text-[11px] font-semibold text-slate-600 block mb-1">Keterangan / Alasan</label>
                            <input v-model="adjustmentForm.title" type="text" class="w-full bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-800 focus:ring-1 focus:ring-blue-500 outline-none" placeholder="Contoh: Kasbon / Tunjangan / Pinjaman..." />
                        </div>

                        <button type="submit" class="w-full py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-bold shadow-xs transition-colors">
                            Tambahkan Penyesuaian
                        </button>
                    </form>
                </div>

                <div class="flex justify-end pt-2 border-t border-slate-100 shrink-0">
                    <button @click="showAdjustmentModal = false" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                        Selesai
                    </button>
                </div>
            </div>
        </div>

</template>

<style scoped>
@media print {
    body * {
        visibility: hidden;
    }
    #printable-slip-card,
    #printable-slip-card *,
    #printable-recap-card,
    #printable-recap-card * {
        visibility: visible;
    }
    #printable-slip-card {
        position: fixed;
        left: 50%;
        top: 20px;
        transform: translateX(-50%);
        width: 100%;
        max-width: 440px;
        margin: 0 auto;
        padding: 0;
        box-shadow: none !important;
        border: none !important;
    }
    #printable-recap-card {
        position: fixed;
        left: 0;
        top: 0;
        width: 100%;
        padding: 16px;
        background: #ffffff;
        overflow: visible !important;
        border: none !important;
    }
}
</style>
