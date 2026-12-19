<script setup>
import { getInitials } from '../utils/initials';

defineProps({
    entries: {
        type: Array,
        default: () => [],
    },
    layout: {
        type: String,
        default: 'list', // 'list' | 'grid'
    },
    showTierBonus: {
        type: Boolean,
        default: false,
    },
    showNik: {
        type: Boolean,
        default: false,
    },
    maxHeightClass: {
        type: String,
        default: '',
    },
    emptyText: {
        type: String,
        default: 'Belum ada data peringkat karyawan untuk periode ini.',
    },
});

const formatCurrency = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');
</script>

<template>
    <div v-if="entries && entries.length > 0"
        :class="[
            layout === 'grid'
                ? 'grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3'
                : 'space-y-2.5',
            maxHeightClass,
        ]">
        <div v-for="emp in entries" :key="emp.id || emp.rank"
            class="flex items-center justify-between gap-3 p-3 rounded-xl border transition-all"
            :class="emp.isCurrentUser
                ? 'bg-blue-50/90 border-blue-300 ring-1 ring-blue-200 shadow-xs'
                : (emp.rank === 1
                    ? 'bg-amber-50/60 border-amber-200/80 shadow-xs'
                    : (emp.rank <= 3 ? 'bg-slate-50/80 border-slate-200/80' : 'bg-white border-slate-100 hover:bg-slate-50/70'))">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-7 h-7 rounded-full flex items-center justify-center font-extrabold text-xs shrink-0"
                    :class="{
                        'bg-amber-400 text-amber-950 shadow-xs': emp.rank === 1,
                        'bg-slate-300 text-slate-800': emp.rank === 2,
                        'bg-amber-700/20 text-amber-900': emp.rank === 3,
                        'bg-blue-600 text-white shadow-xs': emp.rank > 3 && emp.isCurrentUser,
                        'bg-slate-100 text-slate-600': emp.rank > 3 && !emp.isCurrentUser,
                    }">
                    #{{ emp.rank }}
                </div>
                <div class="w-9 h-9 rounded-full flex items-center justify-center font-bold text-xs shrink-0"
                    :class="emp.isCurrentUser ? 'bg-blue-600 text-white' : 'bg-blue-100 text-blue-700'">
                    {{ getInitials(emp.name, emp.avatar || 'EM') }}
                </div>
                <div class="min-w-0">
                    <p class="text-xs leading-tight flex items-center gap-1.5 flex-wrap"
                        :class="emp.isCurrentUser ? 'text-blue-950 font-extrabold' : 'text-slate-900 font-bold'">
                        <span class="truncate">{{ emp.name }}</span>
                        <span v-if="emp.isCurrentUser"
                            class="px-1.5 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold leading-none shrink-0">
                            Anda
                        </span>
                    </p>
                    <p class="text-[11px] text-slate-500 mt-0.5 truncate">
                        {{ emp.division }}<template v-if="showNik && emp.nik"> • <span class="font-mono text-slate-600">{{ emp.nik }}</span></template>
                    </p>
                </div>
            </div>

            <div class="text-right shrink-0">
                <p class="text-base sm:text-lg font-extrabold leading-none"
                    :class="emp.isCurrentUser ? 'text-blue-700' : 'text-blue-600'">
                    {{ emp.points }}
                </p>
                <p class="text-[10px] text-slate-400 font-medium mt-0.5">poin</p>
                <span v-if="showTierBonus"
                    class="mt-1 inline-block px-1.5 py-0.5 rounded text-[10px] font-bold"
                    :class="Number(emp.tierBonus) > 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500'">
                    {{ Number(emp.tierBonus) > 0 ? formatCurrency(emp.tierBonus) : 'Rp 0' }}
                </span>
            </div>
        </div>
    </div>
    <div v-else class="py-6 text-center text-slate-400 text-xs">
        {{ emptyText }}
    </div>
</template>
