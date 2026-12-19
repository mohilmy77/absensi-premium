<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LeaderboardList from '../../Components/LeaderboardList.vue';

const props = defineProps({
    payroll: { type: Object, default: () => null },
    leaderboard: { type: Array, default: () => [] },
});

const page = usePage();
const currentUser = computed(() => {
    const authUser = page.props.auth?.user;
    return {
        id: authUser?.nik || authUser?.id || '-',
        name: authUser?.name || 'Karyawan',
        division: authUser?.employee_profile?.division || 'Produksi',
        isActive: authUser ? authUser.is_active !== false : true,
        points: authUser?.employee_profile?.points_balance || 0,
    };
});

const pointsData = computed(() => {
    const isActive = currentUser.value.isActive !== false;
    const pts = isActive ? (props.payroll?.totalPoints ?? (currentUser.value.points || 0)) : 0;
    const max = 900;
    const progressPercentage = Math.min(100, Math.round((pts / max) * 100));

    let currentReward = 'Rp 0';
    let pointsNeeded = 500 - pts;
    let nextTargetReward = 'Rp100.000';

    if (!isActive) {
        currentReward = 'Rp 0 (Nonaktif)';
        pointsNeeded = 0;
        nextTargetReward = 'Ditangguhkan';
    } else if (pts >= 900) {
        currentReward = 'Rp250.000';
        pointsNeeded = 0;
        nextTargetReward = 'Maksimal';
    } else if (pts >= 750) {
        currentReward = 'Rp150.000';
        pointsNeeded = 900 - pts;
        nextTargetReward = 'Rp250.000';
    } else if (pts >= 500) {
        currentReward = 'Rp100.000';
        pointsNeeded = 750 - pts;
        nextTargetReward = 'Rp150.000';
    } else {
        pointsNeeded = Math.max(0, 500 - pts);
        nextTargetReward = 'Rp100.000';
    }

    return {
        isActive,
        current: pts,
        max,
        progressPercentage,
        currentReward,
        pointsNeeded,
        nextTargetReward,
        tiers: [
            { label: '≥ 900 poin', reward: 'Rp250.000' },
            { label: '750–899 poin', reward: 'Rp150.000' },
            { label: '500–749 poin', reward: 'Rp100.000' },
            { label: '< 500 poin', reward: 'Belum ada reward' },
        ],
    };
});

const monthNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const periodLabel = computed(() => {
    const m = Number(props.payroll?.month) || (new Date().getMonth() + 1);
    const y = Number(props.payroll?.year) || new Date().getFullYear();
    return `${monthNames[m - 1] || ''} ${y}`.trim();
});

const myLeaderboardEntry = computed(() => {
    return (props.leaderboard || []).find(entry => entry.isCurrentUser) || null;
});
</script>

<template>
    <Head title="Poin Saya" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-7xl mx-auto w-full space-y-6">
            
            <!-- Inactive Employee Alert Banner -->
            <div v-if="!currentUser.isActive" class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 flex items-center gap-3 shadow-xs">
                <div class="w-8 h-8 rounded-lg bg-rose-100 flex items-center justify-center shrink-0 text-rose-600 font-bold">!</div>
                <div class="text-xs">
                    <strong class="font-bold">Status Akun: Nonaktif.</strong> Seluruh perolehan poin kehadiran dan reward ditangguhkan oleh administrator.
                </div>
            </div>

            <!-- Page Header -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <h1 class="text-2xl sm:text-[28px] font-extrabold text-slate-900 leading-tight">Poin Kehadiran saya</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">
                        Rincian poin kehadiran real-time • {{ currentUser.name }}.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span v-if="!currentUser.isActive" class="px-2.5 py-1 bg-rose-100 text-rose-700 text-xs font-bold rounded-md border border-rose-200">
                        Nonaktif
                    </span>
                </div>
            </div>

            <!-- 2 Columns Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 max-w-6xl">
                
                <!-- Left Card: Poin kehadiran -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-7 shadow-xs flex flex-col justify-between">
                    <div>
                        <!-- Header -->
                        <div class="flex items-center gap-2 text-base font-bold text-slate-900">
                            <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path></svg>
                            <span>Poin kehadiran</span>
                        </div>

                        <!-- Large Stat -->
                        <div class="flex items-baseline gap-1.5 mb-3">
                            <span class="text-3xl sm:text-[40px] font-black text-slate-900 leading-none">{{ pointsData.current }}</span>
                            <span class="text-sm font-medium text-slate-500">/ {{ pointsData.max }} poin</span>
                        </div>

                        <!-- Progress Bar -->
                        <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden mb-2">
                            <div class="bg-blue-600 h-full rounded-full transition-all duration-500" :style="{ width: `${pointsData.progressPercentage}%` }"></div>
                        </div>

                        <!-- Sub-bar text -->
                        <div class="flex items-center justify-between text-xs text-slate-500">
                            <span>Reward saat ini {{ pointsData.currentReward }}</span>
                            <span v-if="pointsData.pointsNeeded > 0">{{ pointsData.pointsNeeded }} poin menuju {{ pointsData.nextTargetReward }}</span>
                            <span v-else class="text-emerald-600 font-bold">Reward Maksimal Tercapai!</span>
                        </div>

                        <!-- Tier list -->
                        <div class="mt-8">
                            <h3 class="text-xs font-semibold text-slate-500 mb-2">Tingkat reward bulanan</h3>
                            <div class="divide-y divide-slate-100 text-sm">
                                <div v-for="tier in pointsData.tiers" :key="tier.label" class="py-2.5 flex items-center justify-between text-slate-700">
                                    <span>{{ tier.label }}</span>
                                    <span class="font-medium text-slate-900">{{ tier.reward }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Card: Leaderboard Seluruh Karyawan -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-7 shadow-xs flex flex-col">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <div class="flex items-center gap-2 text-base font-bold text-slate-900">
                            <svg class="w-5 h-5 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"></path></svg>
                            <span>Leaderboard karyawan terbaik</span>
                        </div>
                        <span class="text-xs text-slate-400 font-medium shrink-0">{{ periodLabel }}</span>
                    </div>

                    <!-- Highlighted Current User Rank Summary -->
                    <div v-if="myLeaderboardEntry"
                        class="mb-3.5 px-3.5 py-2.5 rounded-xl bg-blue-50 border border-blue-200 flex items-center justify-between gap-2 text-xs">
                        <span class="text-blue-900 font-medium">
                            Peringkat Anda: <strong class="font-extrabold text-blue-700">#{{ myLeaderboardEntry.rank }}</strong> dari {{ leaderboard.length }} karyawan
                        </span>
                        <span class="font-extrabold text-blue-700 shrink-0">{{ myLeaderboardEntry.points }} poin</span>
                    </div>

                    <LeaderboardList
                        :entries="leaderboard"
                        max-height-class="max-h-[380px] overflow-y-auto pr-1"
                        empty-text="Belum ada perolehan poin karyawan bulan ini." />
                </div>
            </div>

        </div>
</template>
