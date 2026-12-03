<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    factory: { type: Object, default: () => null },
});

// Factory configuration state from props
const factoryName = ref(props.factory?.name || 'Pabrik Premium Es Kristal Gorontalo');

// 3 Shifts Operational Hours Configuration
const shift1Start = ref(props.factory?.shift1_start_time || '08:00');
const shift1End = ref(props.factory?.shift1_end_time || '17:00');
const shift2Start = ref(props.factory?.shift2_start_time || '16:00');
const shift2End = ref(props.factory?.shift2_end_time || '00:00');
const shift3Start = ref(props.factory?.shift3_start_time || '00:00');
const shift3End = ref(props.factory?.shift3_end_time || '08:00');

// Attendance Window Rules in Minutes (Number input)
const checkinEarlyMinutes = ref(props.factory?.checkin_early_minutes ?? 30);
const checkinLateMinutes = ref(props.factory?.checkin_late_minutes ?? 60);
const checkoutEarlyMinutes = ref(props.factory?.checkout_early_minutes ?? 30);
const checkoutLateMinutes = ref(props.factory?.checkout_late_minutes ?? 60);

// Ontime, Lateness, Penalty & Points Configuration
const ontimeToleranceMinutes = ref(props.factory?.ontime_tolerance_minutes ?? 0);
const lateTier1MaxMinutes = ref(props.factory?.late_tier1_max_minutes ?? 15);
const lateTier2MaxMinutes = ref(props.factory?.late_tier2_max_minutes ?? 30);
const lateTier3MaxMinutes = ref(props.factory?.late_tier3_max_minutes ?? 60);
const latePenaltyAmount = ref(props.factory?.late_penalty_amount ?? 25000);

const ontimePoints = ref(props.factory?.ontime_points ?? 30);
const lateTier1Points = ref(props.factory?.late_tier1_points ?? 20);
const lateTier2Points = ref(props.factory?.late_tier2_points ?? 10);
const lateTier3Points = ref(props.factory?.late_tier3_points ?? 0);
const latePenaltyPoints = ref(props.factory?.late_penalty_points ?? 0);

// Absence Penalties (Alpa, Izin & Sakit)
const alpaPenaltyAmount = ref(props.factory?.alpa_penalty_amount ?? 100000);
const izinNoAttachmentPenalty = ref(props.factory?.izin_no_attachment_penalty ?? 50000);
const sakitNoAttachmentPenalty = ref(props.factory?.sakit_no_attachment_penalty ?? 50000);
const izinSakitWithAttachmentPenalty = ref(props.factory?.izin_sakit_with_attachment_penalty ?? 0);

// Helper to add or subtract minutes from "HH:MM"
const adjustTimeMinutes = (timeStr, deltaMinutes) => {
    if (!timeStr) return '';
    const [h, m] = timeStr.split(':').map(Number);
    const totalMins = h * 60 + (m || 0) + deltaMinutes;
    const finalMins = ((totalMins % 1440) + 1440) % 1440;
    const finalH = Math.floor(finalMins / 60);
    const finalM = finalMins % 60;
    return `${String(finalH).padStart(2, '0')}:${String(finalM).padStart(2, '0')}`;
};

// Computed Live Previews for all 3 shifts
const previewShift1 = computed(() => {
    return {
        checkin: `${adjustTimeMinutes(shift1Start.value, -checkinEarlyMinutes.value)} - ${adjustTimeMinutes(shift1Start.value, checkinLateMinutes.value)} WITA`,
        checkout: `${adjustTimeMinutes(shift1End.value, -checkoutEarlyMinutes.value)} - ${adjustTimeMinutes(shift1End.value, checkoutLateMinutes.value)} WITA`,
    };
});

const previewShift2 = computed(() => {
    return {
        checkin: `${adjustTimeMinutes(shift2Start.value, -checkinEarlyMinutes.value)} - ${adjustTimeMinutes(shift2Start.value, checkinLateMinutes.value)} WITA`,
        checkout: `${adjustTimeMinutes(shift2End.value, -checkoutEarlyMinutes.value)} - ${adjustTimeMinutes(shift2End.value, checkoutLateMinutes.value)} WITA`,
    };
});

const previewShift3 = computed(() => {
    return {
        checkin: `${adjustTimeMinutes(shift3Start.value, -checkinEarlyMinutes.value)} - ${adjustTimeMinutes(shift3Start.value, checkinLateMinutes.value)} WITA`,
        checkout: `${adjustTimeMinutes(shift3End.value, -checkoutEarlyMinutes.value)} - ${adjustTimeMinutes(shift3End.value, checkoutLateMinutes.value)} WITA`,
    };
});

const location = ref({
    lat: props.factory?.lat ?? 0.557914,
    lng: props.factory?.lng ?? 123.055948,
    radius: props.factory?.radius ?? 100,
});

onMounted(() => {
    if (props.factory) {
        factoryName.value = props.factory.name || factoryName.value;
        location.value.lat = props.factory.lat ?? location.value.lat;
        location.value.lng = props.factory.lng ?? location.value.lng;
        location.value.radius = props.factory.radius ?? location.value.radius;
        shift1Start.value = props.factory.shift1_start_time || shift1Start.value;
        shift1End.value = props.factory.shift1_end_time || shift1End.value;
        shift2Start.value = props.factory.shift2_start_time || shift2Start.value;
        shift2End.value = props.factory.shift2_end_time || shift2End.value;
        shift3Start.value = props.factory.shift3_start_time || shift3Start.value;
        shift3End.value = props.factory.shift3_end_time || shift3End.value;
        checkinEarlyMinutes.value = Number(props.factory.checkin_early_minutes ?? checkinEarlyMinutes.value);
        checkinLateMinutes.value = Number(props.factory.checkin_late_minutes ?? checkinLateMinutes.value);
        checkoutEarlyMinutes.value = Number(props.factory.checkout_early_minutes ?? checkoutEarlyMinutes.value);
        checkoutLateMinutes.value = Number(props.factory.checkout_late_minutes ?? checkoutLateMinutes.value);
        ontimeToleranceMinutes.value = Number(props.factory.ontime_tolerance_minutes ?? ontimeToleranceMinutes.value);
        lateTier1MaxMinutes.value = Number(props.factory.late_tier1_max_minutes ?? lateTier1MaxMinutes.value);
        lateTier2MaxMinutes.value = Number(props.factory.late_tier2_max_minutes ?? lateTier2MaxMinutes.value);
        lateTier3MaxMinutes.value = Number(props.factory.late_tier3_max_minutes ?? lateTier3MaxMinutes.value);
        latePenaltyAmount.value = Number(props.factory.late_penalty_amount ?? latePenaltyAmount.value);
        ontimePoints.value = Number(props.factory.ontime_points ?? ontimePoints.value);
        lateTier1Points.value = Number(props.factory.late_tier1_points ?? lateTier1Points.value);
        lateTier2Points.value = Number(props.factory.late_tier2_points ?? lateTier2Points.value);
        lateTier3Points.value = Number(props.factory.late_tier3_points ?? lateTier3Points.value);
        latePenaltyPoints.value = Number(props.factory.late_penalty_points ?? latePenaltyPoints.value);
        alpaPenaltyAmount.value = Number(props.factory.alpa_penalty_amount ?? alpaPenaltyAmount.value);
        izinNoAttachmentPenalty.value = Number(props.factory.izin_no_attachment_penalty ?? izinNoAttachmentPenalty.value);
        sakitNoAttachmentPenalty.value = Number(props.factory.sakit_no_attachment_penalty ?? sakitNoAttachmentPenalty.value);
        izinSakitWithAttachmentPenalty.value = Number(props.factory.izin_sakit_with_attachment_penalty ?? izinSakitWithAttachmentPenalty.value);
    }
});

// Toast & feedback state
const showToast = ref(false);
const toastMessage = ref('');
const isSaving = ref(false);
const isLocating = ref(false);

const triggerToast = (msg) => {
    toastMessage.value = msg;
    showToast.value = true;
    setTimeout(() => {
        showToast.value = false;
    }, 3500);
};

// Use current device location
const useCurrentLocation = () => {
    if (!navigator.geolocation) {
        triggerToast('Geolocation tidak didukung oleh browser Anda.');
        return;
    }

    isLocating.value = true;
    navigator.geolocation.getCurrentPosition(
        (position) => {
            location.value.lat = parseFloat(position.coords.latitude.toFixed(6));
            location.value.lng = parseFloat(position.coords.longitude.toFixed(6));
            isLocating.value = false;
            triggerToast('Koordinat GPS perangkat saat ini berhasil diterapkan ke form!');
        },
        (error) => {
            isLocating.value = false;
            triggerToast('Izin lokasi ditolak oleh browser. Menggunakan titik default pabrik Gorontalo.');
        },
        { enableHighAccuracy: true, timeout: 8000 }
    );
};

// Set preset radius
const setRadiusPreset = (val) => {
    location.value.radius = val;
};

// Save settings action
const saveSettings = () => {
    isSaving.value = true;
    router.post(route('admin.geofencing.update'), {
        factory_name: factoryName.value,
        latitude: location.value.lat,
        longitude: location.value.lng,
        radius_meters: location.value.radius,
        shift1_start_time: shift1Start.value,
        shift1_end_time: shift1End.value,
        shift2_start_time: shift2Start.value,
        shift2_end_time: shift2End.value,
        shift3_start_time: shift3Start.value,
        shift3_end_time: shift3End.value,
        checkin_early_minutes: Number(checkinEarlyMinutes.value),
        checkin_late_minutes: Number(checkinLateMinutes.value),
        checkout_early_minutes: Number(checkoutEarlyMinutes.value),
        checkout_late_minutes: Number(checkoutLateMinutes.value),
        ontime_tolerance_minutes: Number(ontimeToleranceMinutes.value),
        late_tier1_max_minutes: Number(lateTier1MaxMinutes.value),
        late_tier2_max_minutes: Number(lateTier2MaxMinutes.value),
        late_tier3_max_minutes: Number(lateTier3MaxMinutes.value),
        late_penalty_amount: Number(latePenaltyAmount.value),
        ontime_points: Number(ontimePoints.value),
        late_tier1_points: Number(lateTier1Points.value),
        late_tier2_points: Number(lateTier2Points.value),
        late_tier3_points: Number(lateTier3Points.value),
        late_penalty_points: Number(latePenaltyPoints.value),
        alpa_penalty_amount: Number(alpaPenaltyAmount.value),
        izin_no_attachment_penalty: Number(izinNoAttachmentPenalty.value),
        sakit_no_attachment_penalty: Number(sakitNoAttachmentPenalty.value),
        izin_sakit_with_attachment_penalty: Number(izinSakitWithAttachmentPenalty.value),
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isSaving.value = false;
            triggerToast('Pengaturan 3 shift jam operasional & batas presensi berhasil disimpan!');
        },
        onError: (err) => {
            isSaving.value = false;
            triggerToast('Gagal menyimpan: ' + (Object.values(err)[0] || 'Periksa input Anda'));
        }
    });
};

// Circle size scaling calculation for visual preview
const circleScalePx = computed(() => {
    // Map radius (10 - 1000m) to container scale (80px - 280px)
    const minPx = 90;
    const maxPx = 280;
    const normalized = (location.value.radius - 10) / (1000 - 10);
    return Math.round(minPx + normalized * (maxPx - minPx));
});
</script>

<template>
    <Head title="Pengaturan Pabrik" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-[1600px] mx-auto w-full space-y-6">

            <!-- Toast Notification -->
            <div v-if="showToast" class="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-5 py-3 rounded-xl shadow-xl border border-slate-700 flex items-center gap-3 transition-all animate-in fade-in slide-in-from-bottom-3">
                <div class="w-6 h-6 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <span class="text-sm font-medium">{{ toastMessage }}</span>
            </div>

            <!-- Page Header -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Pengaturan pabrik</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">Tentukan area presensi yang valid untuk seluruh karyawan.</p>
                </div>
                <div class="flex items-center gap-3 w-full sm:w-auto">
                    <button @click="saveSettings" :disabled="isSaving"
                        class="w-full sm:w-auto justify-center bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl text-sm font-semibold flex items-center gap-2 transition-colors shadow-sm disabled:opacity-60">
                        <svg v-if="!isSaving" class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path>
                        </svg>
                        <svg v-else class="w-4 h-4 text-white animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span>{{ isSaving ? 'Menyimpan...' : 'Simpan pengaturan' }}</span>
                    </button>
                </div>
            </div>

            <!-- Main Settings Container (2 Columns) -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 sm:gap-8 items-start">
                
                <!-- Left Column: Form Settings -->
                <div class="lg:col-span-6 space-y-6">
                    <div class="bg-white p-5 sm:p-7 rounded-2xl border border-slate-200 shadow-sm space-y-6">
                        
                        <div>
                            <h2 class="text-base sm:text-lg font-bold text-slate-900 leading-tight">Lokasi & geofencing</h2>
                            <p class="text-xs text-slate-500 mt-0.5">{{ factoryName }}</p>
                        </div>

                        <!-- Latitude & Longitude Inputs -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Latitude</label>
                                <input v-model="location.lat" type="text"
                                    class="w-full px-3.5 py-2.5 text-xs font-mono border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-800">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Longitude</label>
                                <input v-model="location.lng" type="text"
                                    class="w-full px-3.5 py-2.5 text-xs font-mono border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-800">
                            </div>
                        </div>

                        <!-- Use Current Location Button -->
                        <div>
                            <button @click="useCurrentLocation" :disabled="isLocating"
                                class="w-full sm:w-auto justify-center bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 px-4 py-2.5 rounded-xl text-xs font-semibold inline-flex items-center gap-2 shadow-sm transition-colors disabled:opacity-60">
                                <svg class="w-4 h-4 text-slate-500" :class="{'animate-spin': isLocating}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4-1.79-4-4-4zm8.94 3A8.994 8.994 0 0013 3.06V1h-2v2.06A8.994 8.994 0 003.06 11H1v2h2.06A8.994 8.994 0 0011 20.94V23h2v-2.06A8.994 8.994 0 0020.94 13H23v-2h-2.06zM12 19c-3.87 0-7-3.13-7-7s3.13-7 7-7 7 3.13 7 7-3.13 7-7 7z"></path>
                                </svg>
                                <span>{{ isLocating ? 'Mendeteksi GPS...' : 'Gunakan lokasi saat ini' }}</span>
                            </button>
                        </div>

                        <!-- Radius Section -->
                        <div class="pt-2 border-t border-slate-100">
                            <label class="block text-xs font-semibold text-slate-700 mb-2">Radius toleransi presensi</label>
                            
                            <div class="flex flex-wrap items-center gap-3 mb-3">
                                <div class="flex items-center gap-2">
                                    <div class="relative w-28">
                                        <input v-model.number="location.radius" type="number" min="10" max="1000"
                                            class="w-full pl-3 pr-2 py-2 text-sm font-bold font-mono border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-800">
                                    </div>
                                    <span class="text-xs text-slate-500 font-medium">meter</span>
                                </div>

                                <!-- Quick Presets -->
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <button v-for="preset in [50, 100, 200, 500]" :key="preset" @click="setRadiusPreset(preset)"
                                        class="px-2.5 py-1 text-[11px] rounded-lg border font-medium transition-colors"
                                        :class="location.radius === preset ? 'bg-blue-50/70 text-blue-600 border-blue-300 font-bold' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'">
                                        {{ preset }}m
                                    </button>
                                </div>
                            </div>

                            <!-- Range Slider -->
                            <div class="space-y-1">
                                <input v-model.number="location.radius" type="range" min="1" max="1000" step="5"
                                    class="w-full h-2 bg-slate-200 rounded-lg appearance-none cursor-pointer accent-blue-600">
                                <div class="flex justify-between text-[11px] text-slate-400 font-medium px-0.5">
                                    <span>1 m</span>
                                    <span>1.000 m</span>
                                </div>
                            </div>
                        </div>

                        <!-- Initial Info Banner -->
                        <div class="p-3 bg-blue-50/70 border border-blue-300 rounded-xl flex items-start gap-2.5 text-xs text-blue-800">
                            <svg class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <span>Titik koordinat pabrik aktif ({{ factoryName }}): {{ Number(location.lat).toFixed(6) }}, {{ Number(location.lng).toFixed(6) }} (Radius {{ location.radius }}m).</span>
                        </div>

                    </div>
                </div>

                <!-- Right Column: Interactive Map & Geofence Canvas -->
                <div class="lg:col-span-6 space-y-4">
                    <div class="bg-white p-4 sm:p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col">
                        
                        <!-- Canvas Header Tag -->
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Visualisasi Geofence</span>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50/70 text-blue-800 border border-blue-300">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-600 animate-pulse"></span>
                                Toleransi {{ location.radius }}m Aktif
                            </span>
                        </div>

                        <!-- Radar Map Container -->
                        <div class="relative w-full h-[300px] sm:h-[360px] rounded-2xl bg-[#f2f7fb] border border-blue-100 overflow-hidden flex items-center justify-center select-none shadow-inner">
                            
                            <!-- Subtle Grid Background -->
                            <div class="absolute inset-0 opacity-40 bg-[linear-gradient(to_right,#05966915_1px,transparent_1px),linear-gradient(to_bottom,#05966915_1px,transparent_1px)] bg-[size:32px_32px]"></div>
                            
                            <!-- Static Center Grid Lines -->
                            <div class="absolute w-full h-[1px] bg-blue-500/10"></div>
                            <div class="absolute h-full w-[1px] bg-blue-500/10"></div>

                            <!-- Animated Radar Ring Effect -->
                            <div class="absolute w-48 h-48 sm:w-64 sm:h-64 rounded-full border border-blue-500/20 pointer-events-none"></div>
                            <div class="absolute w-64 h-64 sm:w-80 sm:h-80 rounded-full border border-blue-500/10 pointer-events-none"></div>

                            <!-- Interactive Dynamic Geofence Area -->
                            <div class="absolute max-w-[90%] max-h-[90%] rounded-full border-2 border-dashed border-blue-600 bg-blue-500/10 flex flex-col items-center justify-center transition-all duration-300 pointer-events-none shadow-sm"
                                :style="{ width: `${circleScalePx}px`, height: `${circleScalePx}px` }">
                                
                                <!-- Factory Center Pin -->
                                <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-white border border-blue-200 shadow-sm flex items-center justify-center text-blue-700 mb-1 shrink-0">
                                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                </div>

                                <!-- Text Inside Circle -->
                                <p class="text-[11px] sm:text-xs font-bold text-slate-800 text-center leading-tight px-2">{{ factoryName }}</p>
                                <p class="text-[9px] sm:text-[10px] font-semibold text-blue-700 text-center mt-0.5">Radius {{ location.radius }} meter</p>
                            </div>

                            <!-- Coordinates Pill Badge at Bottom Center -->
                            <div class="absolute bottom-4 px-3 py-1 bg-white/95 backdrop-blur-xs rounded-full border border-slate-200 shadow-xs text-[11px] font-mono font-medium text-slate-600 flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                {{ location.lat }}, {{ location.lng }}
                            </div>

                        </div>

                        <!-- Map Footnote -->
                        <div class="flex items-center gap-2 mt-4 text-xs text-slate-600">
                            <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <span>Presensi hanya dapat dilakukan di dalam radius yang ditentukan, dengan foto selfie langsung dari kamera.</span>
                        </div>

                    </div>
                </div>

            </div>

            <!-- Section Atur Jam Operasional & Batas Presensi -->
            <div class="bg-white p-5 sm:p-7 rounded-2xl border border-slate-200 shadow-sm space-y-6">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 pb-4 border-b border-slate-100">
                    <div>
                        <h2 class="text-base sm:text-lg font-bold text-slate-900">Atur Jam Operasional 3 Shift & Batas Waktu Presensi</h2>
                    </div>
                </div>

                <!-- Bagian 1: Pengaturan Jam Operasional 3 Shift -->
                <div class="space-y-3">
                    <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        1. Jam Operasional (Dibagi 3 Shift)
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <!-- Shift 1 -->
                        <div class="p-4 rounded-xl bg-emerald-50/40 border border-emerald-200/80 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-emerald-800">Shift 1 (Pagi)</span>
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Jam Mulai</label>
                                    <input v-model="shift1Start" type="time"
                                        class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-emerald-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 text-slate-900">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Jam Selesai</label>
                                    <input v-model="shift1End" type="time"
                                        class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-emerald-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 text-slate-900">
                                </div>
                            </div>
                            <p class="text-[10px] text-emerald-700 font-medium">Jam Kerja: {{ shift1Start }} - {{ shift1End }} WITA</p>
                        </div>

                        <!-- Shift 2 -->
                        <div class="p-4 rounded-xl bg-sky-50/40 border border-sky-200/80 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-sky-800">Shift 2 (Sore)</span>
                                <span class="w-2 h-2 rounded-full bg-sky-500"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Jam Mulai</label>
                                    <input v-model="shift2Start" type="time"
                                        class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-sky-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-sky-500/20 text-slate-900">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Jam Selesai</label>
                                    <input v-model="shift2End" type="time"
                                        class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-sky-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-sky-500/20 text-slate-900">
                                </div>
                            </div>
                            <p class="text-[10px] text-sky-700 font-medium">Jam Kerja: {{ shift2Start }} - {{ shift2End }} WITA</p>
                        </div>

                        <!-- Shift 3 -->
                        <div class="p-4 rounded-xl bg-indigo-50/40 border border-indigo-200/80 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-indigo-800">Shift 3 (Malam)</span>
                                <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Jam Mulai</label>
                                    <input v-model="shift3Start" type="time"
                                        class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-indigo-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 text-slate-900">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Jam Selesai</label>
                                    <input v-model="shift3End" type="time"
                                        class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-indigo-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 text-slate-900">
                                </div>
                            </div>
                            <p class="text-[10px] text-indigo-700 font-medium">Jam Kerja: {{ shift3Start }} - {{ shift3End }} WITA</p>
                        </div>
                    </div>
                </div>

                <!-- Bagian 2: Pengaturan Batas Awal & Akhir Presensi (Input Angka Menit) -->
                <div class="space-y-3 pt-2 border-t border-slate-100">
                    <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        2. Pengaturan Batas Presensi (Dihitung dalam Menit)
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Batas Absen Masuk -->
                        <div class="p-4 sm:p-5 rounded-2xl bg-emerald-50/50 border border-emerald-200 space-y-4">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-emerald-900 flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"></path></svg>
                                    Batas Waktu Absen Masuk
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Batas Awal Masuk</label>
                                    <div class="relative flex items-center">
                                        <input v-model.number="checkinEarlyMinutes" type="number" min="0" max="360"
                                            class="w-full pr-14 pl-3 py-2 text-sm font-bold font-mono border border-emerald-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 text-slate-900">
                                        <span class="absolute right-3 text-xs text-slate-400 font-medium">menit</span>
                                    </div>
                                    <p class="text-[10px] text-slate-500 mt-1">Sebelum jam masuk shift</p>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Batas Akhir Masuk</label>
                                    <div class="relative flex items-center">
                                        <input v-model.number="checkinLateMinutes" type="number" min="0" max="360"
                                            class="w-full pr-14 pl-3 py-2 text-sm font-bold font-mono border border-emerald-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 text-slate-900">
                                        <span class="absolute right-3 text-xs text-slate-400 font-medium">menit</span>
                                    </div>
                                    <p class="text-[10px] text-slate-500 mt-1">Setelah jam masuk shift</p>
                                </div>
                            </div>
                        </div>

                        <!-- Batas Absen Pulang -->
                        <div class="p-4 sm:p-5 rounded-2xl bg-amber-50/50 border border-amber-200 space-y-4">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-amber-900 flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                                    Batas Waktu Absen Pulang
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Batas Awal Pulang</label>
                                    <div class="relative flex items-center">
                                        <input v-model.number="checkoutEarlyMinutes" type="number" min="0" max="360"
                                            class="w-full pr-14 pl-3 py-2 text-sm font-bold font-mono border border-amber-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 text-slate-900">
                                        <span class="absolute right-3 text-xs text-slate-400 font-medium">menit</span>
                                    </div>
                                    <p class="text-[10px] text-slate-500 mt-1">Sebelum jam pulang shift</p>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Batas Akhir Pulang</label>
                                    <div class="relative flex items-center">
                                        <input v-model.number="checkoutLateMinutes" type="number" min="0" max="360"
                                            class="w-full pr-14 pl-3 py-2 text-sm font-bold font-mono border border-amber-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 text-slate-900">
                                        <span class="absolute right-3 text-xs text-slate-400 font-medium">menit</span>
                                    </div>
                                    <p class="text-[10px] text-slate-500 mt-1">Setelah jam pulang shift</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bagian 3: Pratinjau Jadwal Waktu Presensi Setiap Shift -->
                <div class="space-y-3 pt-2 border-t border-slate-100">
                    <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
                        3. Pratinjau Waktu Buka Presensi per Shift (Terhitung Otomatis)
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                        <!-- Preview Shift 1 -->
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
                            <div class="flex items-center justify-between font-bold text-slate-900">
                                <span>Shift 1 ({{ shift1Start }} - {{ shift1End }})</span>
                            </div>
                            <div class="space-y-1 text-[11px]">
                                <div class="flex justify-between text-slate-600">
                                    <span>Absen Masuk:</span>
                                    <strong class="text-emerald-700">{{ previewShift1.checkin }}</strong>
                                </div>
                                <div class="flex justify-between text-slate-600">
                                    <span>Absen Pulang:</span>
                                    <strong class="text-amber-700">{{ previewShift1.checkout }}</strong>
                                </div>
                            </div>
                        </div>

                        <!-- Preview Shift 2 -->
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
                            <div class="flex items-center justify-between font-bold text-slate-900">
                                <span>Shift 2 ({{ shift2Start }} - {{ shift2End }})</span>
                            </div>
                            <div class="space-y-1 text-[11px]">
                                <div class="flex justify-between text-slate-600">
                                    <span>Absen Masuk:</span>
                                    <strong class="text-emerald-700">{{ previewShift2.checkin }}</strong>
                                </div>
                                <div class="flex justify-between text-slate-600">
                                    <span>Absen Pulang:</span>
                                    <strong class="text-amber-700">{{ previewShift2.checkout }}</strong>
                                </div>
                            </div>
                        </div>

                        <!-- Preview Shift 3 -->
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
                            <div class="flex items-center justify-between font-bold text-slate-900">
                                <span>Shift 3 ({{ shift3Start }} - {{ shift3End }})</span>
                            </div>
                            <div class="space-y-1 text-[11px]">
                                <div class="flex justify-between text-slate-600">
                                    <span>Absen Masuk:</span>
                                    <strong class="text-emerald-700">{{ previewShift3.checkin }}</strong>
                                </div>
                                <div class="flex justify-between text-slate-600">
                                    <span>Absen Pulang:</span>
                                    <strong class="text-amber-700">{{ previewShift3.checkout }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Panel Atur Waktu Tepat Waktu, Terlambat & Poin -->
            <div class="bg-white p-5 sm:p-7 rounded-2xl border border-slate-200 shadow-sm space-y-6">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 pb-4 border-b border-slate-100">
                    <div>
                        <h2 class="text-base sm:text-lg font-bold text-slate-900">Atur Waktu Tepat Waktu, Terlambat & Poin</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Tentukan batas toleransi keterlambatan (menit), perolehan poin kehadiran, dan nominal denda keterlambatan berat.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <!-- Tepat Waktu -->
                    <div class="p-4 rounded-xl bg-emerald-50/50 border border-emerald-200 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-emerald-900">Tepat Waktu</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700">+{{ ontimePoints }} Poin</span>
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Toleransi (mnt)</label>
                                <input v-model.number="ontimeToleranceMinutes" type="number" min="0" max="120"
                                    class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-emerald-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Poin Didapat</label>
                                <input v-model.number="ontimePoints" type="number" min="0" max="1000"
                                    class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-emerald-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
                            </div>
                        </div>
                        <p class="text-[10px] text-emerald-700">Absen ≤ {{ ontimeToleranceMinutes }} menit dari jam masuk (Shift 1 maks. {{ adjustTimeMinutes(shift1Start, ontimeToleranceMinutes) }} WITA).</p>
                    </div>

                    <!-- Terlambat Tingkat 1 -->
                    <div class="p-4 rounded-xl bg-sky-50/50 border border-sky-200 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-sky-900">Terlambat Tingkat 1</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-700">+{{ lateTier1Points }} Poin</span>
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Batas Maks (mnt)</label>
                                <input v-model.number="lateTier1MaxMinutes" type="number" min="1" max="240"
                                    class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-sky-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Poin Didapat</label>
                                <input v-model.number="lateTier1Points" type="number" min="0" max="1000"
                                    class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-sky-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20">
                            </div>
                        </div>
                        <p class="text-[10px] text-sky-700">Terlambat {{ Number(ontimeToleranceMinutes) + 1 }}–{{ lateTier1MaxMinutes }} menit (Shift 1 s/d {{ adjustTimeMinutes(shift1Start, lateTier1MaxMinutes) }} WITA).</p>
                    </div>

                    <!-- Terlambat Tingkat 2 -->
                    <div class="p-4 rounded-xl bg-amber-50/50 border border-amber-200 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-amber-900">Terlambat Tingkat 2</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-700">+{{ lateTier2Points }} Poin</span>
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Batas Maks (mnt)</label>
                                <input v-model.number="lateTier2MaxMinutes" type="number" min="1" max="360"
                                    class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-amber-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-amber-500/20">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Poin Didapat</label>
                                <input v-model.number="lateTier2Points" type="number" min="0" max="1000"
                                    class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-amber-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-amber-500/20">
                            </div>
                        </div>
                        <p class="text-[10px] text-amber-700">Terlambat {{ Number(lateTier1MaxMinutes) + 1 }}–{{ lateTier2MaxMinutes }} menit (Shift 1 s/d {{ adjustTimeMinutes(shift1Start, lateTier2MaxMinutes) }} WITA).</p>
                    </div>

                    <!-- Terlambat Tingkat 3 (Tanpa Denda) -->
                    <div class="p-4 rounded-xl bg-orange-50/50 border border-orange-200 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-orange-900">Terlambat (&gt;{{ lateTier2MaxMinutes }} mnt)</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-orange-100 text-orange-700">+{{ lateTier3Points }} Poin</span>
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Batas Denda (mnt)</label>
                                <input v-model.number="lateTier3MaxMinutes" type="number" min="1" max="480"
                                    class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-orange-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-orange-500/20">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Poin Didapat</label>
                                <input v-model.number="lateTier3Points" type="number" min="0" max="1000"
                                    class="w-full px-2.5 py-1.5 text-xs font-bold font-mono border border-orange-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-orange-500/20">
                            </div>
                        </div>
                        <p class="text-[10px] text-orange-700">Terlambat s/d {{ lateTier3MaxMinutes }} menit belum kena denda (Shift 1 s/d {{ adjustTimeMinutes(shift1Start, lateTier3MaxMinutes) }} WITA).</p>
                    </div>

                    <!-- Terlambat Berat (Kena Denda) -->
                    <div class="p-4 rounded-xl bg-rose-50/50 border border-rose-200 space-y-3 md:col-span-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-rose-900">Terlambat Berat (&gt;{{ lateTier3MaxMinutes }} menit • Denda)</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-700">+{{ latePenaltyPoints }} Poin • Denda Rp {{ Number(latePenaltyAmount || 0).toLocaleString('id-ID') }}</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nominal Denda Terlambat (Rp)</label>
                                <input v-model.number="latePenaltyAmount" type="number" min="0" step="5000"
                                    class="w-full px-3 py-1.5 text-xs font-bold font-mono border border-rose-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-rose-500/20">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Poin Didapat</label>
                                <input v-model.number="latePenaltyPoints" type="number" min="0" max="1000"
                                    class="w-full px-3 py-1.5 text-xs font-bold font-mono border border-rose-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-rose-500/20">
                            </div>
                        </div>
                        <p class="text-[10px] text-rose-700">Jika karyawan absen lebih dari {{ lateTier3MaxMinutes }} menit setelah jam masuk shift (Shift 1 &gt; {{ adjustTimeMinutes(shift1Start, lateTier3MaxMinutes) }} WITA), otomatis tercatat denda Rp {{ Number(latePenaltyAmount || 0).toLocaleString('id-ID') }} yang masuk ke Pinjaman/Potongan.</p>
                    </div>
                </div>

                <!-- Pengaturan Potongan Ketidakhadiran (Alpa, Izin & Sakit) -->
                <div class="pt-4 border-t border-slate-100 space-y-3">
                    <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Pengaturan Potongan Alpa, Izin &amp; Sakit</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <!-- Potongan Alpa -->
                        <div class="p-4 rounded-xl bg-rose-50/50 border border-rose-200 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-rose-900">Potongan Alpa</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-700">Rp {{ Number(alpaPenaltyAmount || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nominal Potongan (Rp)</label>
                                <input v-model.number="alpaPenaltyAmount" type="number" min="0" step="5000"
                                    class="w-full px-3 py-1.5 text-xs font-bold font-mono border border-rose-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-rose-500/20">
                            </div>
                            <p class="text-[10px] text-rose-700">Potongan ketika admin mencatat status Alpa untuk karyawan.</p>
                        </div>

                        <!-- Potongan Izin Tanpa Lampiran -->
                        <div class="p-4 rounded-xl bg-amber-50/50 border border-amber-200 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-amber-900">Izin Tanpa Lampiran</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-700">Rp {{ Number(izinNoAttachmentPenalty || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nominal Potongan (Rp)</label>
                                <input v-model.number="izinNoAttachmentPenalty" type="number" min="0" step="5000"
                                    class="w-full px-3 py-1.5 text-xs font-bold font-mono border border-amber-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-amber-500/20">
                            </div>
                            <p class="text-[10px] text-amber-700">Gaji hari itu tidak dihitung dan dikenakan potongan ketika status Izin dicatat tanpa lampiran.</p>
                        </div>

                        <!-- Potongan Sakit Tanpa Lampiran -->
                        <div class="p-4 rounded-xl bg-orange-50/50 border border-orange-200 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-orange-900">Sakit Tanpa Lampiran</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-orange-100 text-orange-700">Rp {{ Number(sakitNoAttachmentPenalty || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nominal Potongan (Rp)</label>
                                <input v-model.number="sakitNoAttachmentPenalty" type="number" min="0" step="5000"
                                    class="w-full px-3 py-1.5 text-xs font-bold font-mono border border-orange-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-orange-500/20">
                            </div>
                            <p class="text-[10px] text-orange-700">Potongan ketika status Sakit dicatat tanpa melampirkan surat dokter atau foto.</p>
                        </div>

                        <!-- Potongan Izin / Sakit Dengan Lampiran -->
                        <div class="p-4 rounded-xl bg-emerald-50/50 border border-emerald-200 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-emerald-900">Sakit Ada Lampiran</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700">Rp {{ Number(izinSakitWithAttachmentPenalty || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nominal Potongan (Rp)</label>
                                <input v-model.number="izinSakitWithAttachmentPenalty" type="number" min="0" step="5000"
                                    class="w-full px-3 py-1.5 text-xs font-bold font-mono border border-emerald-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
                            </div>
                            <p class="text-[10px] text-emerald-700">Potongan ketika Sakit disertai lampiran surat dokter (Izin ada lampiran bebas potongan &amp; gaji dihitung).</p>
                        </div>
                    </div>
                </div>
            </div>

        </div>
</template>
