<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { 
    currentEmployee, 
    todayEmployeeAttendance, 
    payrollAdjustments 
} from '@/stores/appState.js';

const props = defineProps({
    todaySchedule: Object,
    attendanceStatus: Object,
    pointsSummary: Object,
    leaderboard: Array,
    topEmployee: Object,
    payrollSummary: Object,
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user);

const employee = computed(() => {
    const user = authUser.value;
    const emp = currentEmployee.value || {};
    const isActive = user ? user.is_active : emp.isActive !== false;

    // Use backend props if provided, otherwise compute from local state
    const pts = props.pointsSummary?.totalPoints ?? (isActive ? (emp.points || 270) : 0);
    const targetRewardPoints = props.pointsSummary?.targetPoints ?? 900;
    const remainingPoints = Math.max(0, targetRewardPoints - pts);

    const totalSalary = props.payrollSummary?.netSalary ?? (isActive ? 540000 : 0);

    const name = user ? user.name : emp.name || 'Karyawan';
    const division = user ? (user.employee_profile?.division || 'Produksi') : emp.division || 'Produksi';
    const id = user ? user.nik : emp.id || 'PRD-001';

    const clockIn = props.attendanceStatus?.timeIn ?? (todayEmployeeAttendance.value?.timeIn || '—');
    const todayStatus = props.attendanceStatus?.status ?? (todayEmployeeAttendance.value?.status || 'Belum presensi');

    return {
        isActive,
        id,
        name: name.split(' ')[0],
        fullName: name,
        division,
        points: pts,
        targetRewardPoints,
        remainingPoints,
        rewardAmount: 'Rp250.000',
        runningSalary: isActive ? `Rp ${Number(totalSalary).toLocaleString('id-ID')}` : 'Rp 0 (Ditangguhkan)',
        todayClockIn: isActive ? clockIn : '—',
        todayStatus: isActive ? todayStatus : 'Akun Nonaktif',
        period: new Date().toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }),
        initials: user ? (user.avatar || name.substring(0, 2).toUpperCase()) : (emp.initials || 'EM'),
    };
});

const topEmployees = computed(() => {
    if (props.leaderboard && props.leaderboard.length > 0) {
        return props.leaderboard.slice(0, 3);
    }
    return [];
});
</script>

<template>
    <Head title="Dashboard Karyawan - Premium Es Kristal" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-7xl mx-auto w-full space-y-6">
            
            <!-- Inactive Employee Alert Banner -->
            <div v-if="!employee.isActive" class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 flex items-center gap-3 shadow-xs">
                <div class="w-8 h-8 rounded-lg bg-rose-100 flex items-center justify-center shrink-0 text-rose-600 font-bold">!</div>
                <div class="text-xs">
                    <strong class="font-bold">Akun Anda saat ini berstatus Nonaktif.</strong> Perhitungan upah berjalan dan presensi kehadiran ditangguhkan oleh administrator.
                </div>
            </div>

            <!-- Greeting & Division Header -->
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl sm:text-[28px] font-extrabold text-slate-900 leading-tight">Halo, {{ employee.name }}</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">Semangat bekerja! Setiap kehadiranmu menjaga kualitas es kristal kita.</p>
                </div>
                <div class="flex items-center gap-2">
                    <span v-if="!employee.isActive" class="px-2.5 py-1 bg-rose-100 text-rose-700 text-xs font-bold rounded-md border border-rose-200">
                        Nonaktif
                    </span>
                    <span class="px-3 py-1 bg-blue-50 text-blue-700 text-xs font-semibold rounded-md border border-blue-200/80">
                        {{ employee.division }} ({{ employee.id }})
                    </span>
                </div>
            </div>

            <!-- Row 2: 3 Navigation Action Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6">
                
                <!-- Card 1: Absen sekarang (Action Card) -->
                <div class="bg-blue-700 rounded-2xl p-5 sm:p-6 shadow-sm flex flex-col justify-between hover:bg-blue-600 hover:shadow-md transition-all group">
                    <div>
                        <div class="flex items-center gap-2 mb-1.5 text-white">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                            <h3 class="text-sm font-bold text-white">Absensi saya</h3>
                        </div>
                        <p class="text-xs text-blue-100">Presensi masuk & pulang dengan selfie dan GPS.</p>
                    </div>
                    <Link href="/employee/attendance" class="mt-5 w-fit px-4 py-2 bg-white hover:bg-blue-50 text-xs font-bold text-blue-600 hover:text-blue-700 rounded-xl shadow-xs flex items-center gap-1.5 transition-all">
                        <span>Absen Sekarang</span>
                    </Link>
                </div>

                <!-- Card 2: Jadwal minggu ini -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col justify-between hover:border-blue-300 hover:shadow-sm transition-all group">
                    <div>
                        <div class="flex items-center gap-2 mb-1.5 text-slate-900">
                            <svg class="w-5 h-5 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            <h3 class="text-sm font-bold text-slate-900">Jadwal minggu ini</h3>
                        </div>
                        <p class="text-xs text-slate-500">Shift kerja operasional mingguan Anda.</p>
                    </div>
                    <Link href="/employee/schedule" class="mt-5 text-xs font-semibold text-blue-600 hover:text-blue-800 flex items-center gap-1 group-hover:translate-x-0.5 transition-transform">
                        <span>Lihat Roster Shift</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </Link>
                </div>

                <!-- Card 3: Poin & gaji saya -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col justify-between hover:border-blue-300 hover:shadow-sm transition-all group">
                    <div>
                        <div class="flex items-center gap-2 mb-1.5 text-slate-900">
                            <svg class="w-5 h-5 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                            <h3 class="text-sm font-bold text-slate-900">Poin & gaji saya</h3>
                        </div>
                        <p class="text-xs text-slate-500">Rincian reward poin dan estimasi slip gaji.</p>
                    </div>
                    <Link href="/employee/payroll" class="mt-5 text-xs font-semibold text-blue-600 hover:text-blue-800 flex items-center gap-1 group-hover:translate-x-0.5 transition-transform">
                        <span>Lihat Rincian Gaji</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </Link>
                </div>

            </div>

            <!-- Row 3: Karyawan terbaik bulan ini (Top 3 Leaderboard) -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs">
                <div class="flex justify-between items-center mb-4 sm:mb-5">
                    <div class="flex items-center gap-2 font-bold text-slate-900 text-sm">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path></svg>
                        <span>Karyawan terbaik bulan ini (Top 3)</span>
                    </div>
                    <span class="text-xs text-slate-400 font-medium">{{ employee.period }}</span>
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
                                {{ emp.avatar || emp.name.split(' ').map(n => n[0]).join('') }}
                            </div>
                            <div>
                                <p class="text-xs font-bold text-slate-900 leading-tight">{{ emp.name }}</p>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    {{ emp.division }}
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

        </div>
</template>
