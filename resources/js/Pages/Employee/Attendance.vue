<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue';

const calculateDistanceMeters = (lat1, lon1, lat2, lon2) => {
    const R = 6371e3;
    const phi1 = (lat1 * Math.PI) / 180;
    const phi2 = (lat2 * Math.PI) / 180;
    const deltaPhi = ((lat2 - lat1) * Math.PI) / 180;
    const deltaLambda = ((lon2 - lon1) * Math.PI) / 180;

    const a =
        Math.sin(deltaPhi / 2) * Math.sin(deltaPhi / 2) +
        Math.cos(phi1) * Math.cos(phi2) * Math.sin(deltaLambda / 2) * Math.sin(deltaLambda / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));

    return Math.round(R * c);
};

const props = defineProps({
    factory: Object,
    todaySchedule: Object,
    todayAttendance: Object,
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user);
const activeEmployee = computed(() => ({
    id: authUser.value?.nik,
    name: authUser.value?.name,
    division: authUser.value?.employee_profile?.division || 'Produksi',
    isActive: authUser.value?.is_active ?? false,
}));

// Live Clock in WITA (Gorontalo Timezone)
const currentTime = ref('');
const currentDate = ref('');
let timer = null;

const adjustTimeMinutes = (timeStr, deltaMinutes) => {
    if (!timeStr) return '00:00';
    const parts = timeStr.split(':');
    let totalMinutes = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10) + deltaMinutes;
    totalMinutes = ((totalMinutes % 1440) + 1440) % 1440;
    const h = String(Math.floor(totalMinutes / 60)).padStart(2, '0');
    const m = String(totalMinutes % 60).padStart(2, '0');
    return `${h}:${m}`;
};

const currentShiftSchedule = computed(() => {
    const shiftName = props.todaySchedule?.shift_name || 'Shift 1';
    if (shiftName === 'Libur') {
        return { name: 'Libur', start: null, end: null };
    }
    if (shiftName === 'Shift 2') {
        return {
            name: 'Shift 2',
            start: activeFactory.value.shift2_start_time,
            end: activeFactory.value.shift2_end_time,
        };
    }
    if (shiftName === 'Shift 3') {
        return {
            name: 'Shift 3',
            start: activeFactory.value.shift3_start_time,
            end: activeFactory.value.shift3_end_time,
        };
    }
    if (shiftName === 'Shift 1') {
        return {
            name: 'Shift 1',
            start: activeFactory.value.shift1_start_time,
            end: activeFactory.value.shift1_end_time,
        };
    }
    if (props.todaySchedule?.start_time && props.todaySchedule?.end_time) {
        return {
            name: shiftName,
            start: props.todaySchedule.start_time.substring(0, 5),
            end: props.todaySchedule.end_time.substring(0, 5),
        };
    }
    return {
        name: shiftName,
        start: activeFactory.value.shift1_start_time,
        end: activeFactory.value.shift1_end_time,
    };
});

const currentShift = computed(() => {
    if (props.todaySchedule) {
        const name = props.todaySchedule.shift_name;
        if (name === 'Libur') {
            return { name: 'Libur', time: 'Jadwal Libur', label: 'Hari Libur Kerja', color: 'slate' };
        }
        const timeStr = `${currentShiftSchedule.value.start} - ${currentShiftSchedule.value.end} WITA`;
        return { name, time: timeStr, label: name, color: 'blue' };
    }
    const timeStr = `${currentShiftSchedule.value.start} - ${currentShiftSchedule.value.end} WITA`;
    return { name: 'Shift 1', time: timeStr, label: 'Shift 1 (Operasional Pagi)', color: 'blue' };
});

const attendanceWindows = computed(() => {
    if (currentShiftSchedule.value.name === 'Libur' || !currentShiftSchedule.value.start || !currentShiftSchedule.value.end) {
        return {
            checkinStart: null,
            checkinEnd: null,
            checkoutStart: null,
            checkoutEnd: null,
        };
    }
    const start = currentShiftSchedule.value.start;
    const end = currentShiftSchedule.value.end;
    return {
        checkinStart: adjustTimeMinutes(start, -activeFactory.value.checkin_early_minutes),
        checkinEnd: adjustTimeMinutes(start, activeFactory.value.checkin_late_minutes),
        checkoutStart: adjustTimeMinutes(end, -activeFactory.value.checkout_early_minutes),
        checkoutEnd: adjustTimeMinutes(end, activeFactory.value.checkout_late_minutes),
    };
});

const isTimeWithinWindow = (currentTimeStr, startTimeStr, endTimeStr) => {
    if (!startTimeStr || !endTimeStr) return true;
    const current = currentTimeStr.substring(0, 5);
    const start = startTimeStr.substring(0, 5);
    const end = endTimeStr.substring(0, 5);

    if (start <= end) {
        return current >= start && current <= end;
    }
    return current >= start || current <= end;
};

const isWithinCheckinWindow = computed(() => {
    if (currentShift.value.name === 'Libur' || !attendanceWindows.value.checkinStart || !attendanceWindows.value.checkinEnd) {
        return false;
    }
    const now = new Date();
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const currentHM = `${hours}:${minutes}`;

    return isTimeWithinWindow(currentHM, attendanceWindows.value.checkinStart, attendanceWindows.value.checkinEnd);
});

const isWithinCheckoutWindow = computed(() => {
    if (currentShift.value.name === 'Libur' || !attendanceWindows.value.checkoutStart || !attendanceWindows.value.checkoutEnd) {
        return false;
    }
    const now = new Date();
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const currentHM = `${hours}:${minutes}`;

    return isTimeWithinWindow(currentHM, attendanceWindows.value.checkoutStart, attendanceWindows.value.checkoutEnd);
});

const isWithinShiftWindow = computed(() => {
    if (currentShift.value.name === 'Libur') return false;
    if (!hasCheckedIn.value) {
        return isWithinCheckinWindow.value;
    }
    if (!hasCheckedOut.value) {
        return isWithinCheckoutWindow.value;
    }
    return false;
});

const updateTime = () => {
    const now = new Date();
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const seconds = String(now.getSeconds()).padStart(2, '0');
    currentTime.value = `${hours}.${minutes}.${seconds}`;

    const options = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
    currentDate.value = now.toLocaleDateString('id-ID', options);
};

onMounted(() => {
    updateTime();
    timer = setInterval(updateTime, 1000);
});

onUnmounted(() => {
    if (timer) clearInterval(timer);
    stopCamera();
});

// Toast notification
const toastMessage = ref('');
const showToast = ref(false);
const triggerToast = (msg) => {
    toastMessage.value = msg;
    showToast.value = true;
    setTimeout(() => {
        showToast.value = false;
    }, 4000);
};

// --- GEOLOCATION (HTML5 & Haversine Geofencing) ---
const isCheckingLocation = ref(false);
const locationChecked = ref(false);
const inRadius = ref(false);
const isMockLocation = ref(false);
const isSubmitting = ref(false);
const currentDistance = ref(null);
const currentCoords = ref(null);
const locationMessage = ref('Lokasi belum diperiksa');
const locationSubMessage = ref('Klik tombol "Periksa Lokasi GPS" di bawah untuk memverifikasi area.');

const activeFactory = computed(() => ({
    name: props.factory?.factory_name || 'Pabrik Premium Es Kristal Gorontalo',
    address: 'Kota Gorontalo, Gorontalo (WITA)',
    lat: Number(props.factory?.latitude ?? 0.557914),
    lng: Number(props.factory?.longitude ?? 123.055948),
    radius: Number(props.factory?.radius_meters ?? 100),
    shift1_start_time: props.factory?.shift1_start_time ? props.factory.shift1_start_time.substring(0, 5) : '08:00',
    shift1_end_time: props.factory?.shift1_end_time ? props.factory.shift1_end_time.substring(0, 5) : '17:00',
    shift2_start_time: props.factory?.shift2_start_time ? props.factory.shift2_start_time.substring(0, 5) : '16:00',
    shift2_end_time: props.factory?.shift2_end_time ? props.factory.shift2_end_time.substring(0, 5) : '00:00',
    shift3_start_time: props.factory?.shift3_start_time ? props.factory.shift3_start_time.substring(0, 5) : '00:00',
    shift3_end_time: props.factory?.shift3_end_time ? props.factory.shift3_end_time.substring(0, 5) : '08:00',
    checkin_early_minutes: Number(props.factory?.checkin_early_minutes ?? 30),
    checkin_late_minutes: Number(props.factory?.checkin_late_minutes ?? 60),
    checkout_early_minutes: Number(props.factory?.checkout_early_minutes ?? 30),
    checkout_late_minutes: Number(props.factory?.checkout_late_minutes ?? 60),
}));

const checkLocation = () => {
    if (!activeEmployee.value?.isActive) {
        alert('Akun Anda berstatus Nonaktif. Presensi dinonaktifkan oleh administrator.');
        return;
    }

    if (isMarkedAbsentToday.value) {
        if (todayAttendance.value?.status === 'Rotasi Shift') {
            alert('Anda tercatat Rotasi Shift untuk hari ini sehingga tidak perlu melakukan absensi pada jadwal hari ini. Silakan absen kembali saat jadwal shift berikutnya dibuka.');
        } else {
            alert(`Anda sudah tercatat ${todayAttendance.value.status} oleh admin hari ini, sehingga tidak dapat melakukan absensi hari ini. Silakan absen kembali di hari berikutnya.`);
        }
        return;
    }

    if (currentShift.value.name === 'Libur') {
        alert('Hari ini adalah jadwal Libur Anda. Anda tidak perlu melakukan absensi.');
        return;
    }

    if (!isWithinShiftWindow.value) {
        if (!hasCheckedIn.value) {
            alert(`Presensi masuk saat ini ditutup. Batas waktu absen masuk untuk ${currentShiftSchedule.value.name} (${currentShiftSchedule.value.start} WITA) adalah pukul ${attendanceWindows.value.checkinStart} s/d ${attendanceWindows.value.checkinEnd} WITA (${activeFactory.value.checkin_early_minutes} menit sebelum s/d ${activeFactory.value.checkin_late_minutes} menit setelah jam shift).`);
        } else {
            alert(`Presensi pulang saat ini ditutup. Batas waktu absen pulang untuk ${currentShiftSchedule.value.name} (jam pulang ${currentShiftSchedule.value.end} WITA) adalah pukul ${attendanceWindows.value.checkoutStart} s/d ${attendanceWindows.value.checkoutEnd} WITA (${activeFactory.value.checkout_early_minutes} menit sebelum s/d ${activeFactory.value.checkout_late_minutes} menit setelah jam kepulangan).`);
        }
        return;
    }

    if (!navigator.geolocation) {
        alert('Geolocation tidak didukung oleh browser Anda.');
        return;
    }

    isCheckingLocation.value = true;
    locationMessage.value = 'Mendeteksi titik koordinat GPS perangkat Anda...';
    locationSubMessage.value = 'Mohon izinkan akses lokasi jika browser meminta izin.';

    navigator.geolocation.getCurrentPosition(
        (position) => {
            const userLat = position.coords.latitude;
            const userLng = position.coords.longitude;
            currentCoords.value = { lat: userLat, lng: userLng };

            const distance = calculateDistanceMeters(
                userLat,
                userLng,
                activeFactory.value.lat,
                activeFactory.value.lng
            );
            currentDistance.value = distance;
            locationChecked.value = true;
            isCheckingLocation.value = false;

            if (distance <= activeFactory.value.radius) {
                inRadius.value = true;
                locationMessage.value = `Lokasi terverifikasi di dalam area pabrik (Jarak: ${distance}m / Maksimal: ${activeFactory.value.radius}m)`;
                locationSubMessage.value = `${activeFactory.value.name} • ${activeFactory.value.address}`;
                triggerToast('Lokasi GPS valid di area pabrik! Silakan ambil foto selfie.');
                
                // Jika kamera belum aktif dan belum ada foto, buka kamera otomatis
                if (!capturedPhoto.value && !cameraActive.value) {
                    startCamera();
                }
            } else {
                inRadius.value = false;
                locationMessage.value = `Di luar radius pabrik (Jarak: ${distance}m, Batas: ${activeFactory.value.radius}m)`;
                locationSubMessage.value = `Anda berada di luar koordinat pabrik. Anda belum diperbolehkan mengambil foto maupun melakukan absensi.`;
                triggerToast('Anda berada di luar radius pabrik!');
                stopCamera();
                capturedPhoto.value = null;
            }
        },
        (error) => {
            isCheckingLocation.value = false;
            locationChecked.value = true;
            inRadius.value = false;
            stopCamera();
            capturedPhoto.value = null;
            locationMessage.value = 'Gagal mengakses GPS: ' + (error.message || 'Izin lokasi tidak diberikan');
            locationSubMessage.value = 'Pastikan GPS/lokasi pada perangkat dan browser Anda aktif, lalu coba lagi.';
            triggerToast('Gagal memverifikasi lokasi GPS.');
        },
        { enableHighAccuracy: true, timeout: 10000 }
    );
};

// --- CAMERA (HTML5 MediaDevices & Canvas Snapshot) ---
const videoElement = ref(null);
const canvasElement = ref(null);
const videoStream = ref(null);
const cameraActive = ref(false);
const cameraLoading = ref(false);
const cameraError = ref(null);
const capturedPhoto = ref(null);

const startCamera = async () => {
    if (!activeEmployee.value?.isActive) {
        triggerToast('Akun Anda berstatus Nonaktif.');
        return;
    }

    if (isMarkedAbsentToday.value) {
        triggerToast(`Anda sudah tercatat ${todayAttendance.value.status} hari ini.`);
        return;
    }

    if (currentShift.value.name === 'Libur') {
        triggerToast('Hari ini adalah jadwal Libur Anda.');
        return;
    }

    if (!isWithinShiftWindow.value) {
        if (!hasCheckedIn.value) {
            triggerToast(`Presensi masuk hanya dibuka pukul ${attendanceWindows.value.checkinStart} - ${attendanceWindows.value.checkinEnd} WITA.`);
        } else {
            triggerToast(`Presensi pulang hanya dibuka pukul ${attendanceWindows.value.checkoutStart} - ${attendanceWindows.value.checkoutEnd} WITA.`);
        }
        return;
    }

    // SYARAT: Harus di dalam radius pabrik terlebih dahulu
    if (!locationChecked.value || !inRadius.value) {
        triggerToast('Pemeriksaan lokasi wajib berada di area pabrik sebelum kamera dapat digunakan.');
        return;
    }

    cameraLoading.value = true;
    cameraError.value = null;
    capturedPhoto.value = null;

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        cameraError.value = 'Peramban web tidak mendukung akses kamera HTML5 atau koneksi tidak aman (gunakan localhost atau HTTPS).';
        cameraLoading.value = false;
        return;
    }

    try {
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: 'user',
                    width: { ideal: 640 },
                    height: { ideal: 480 },
                },
                audio: false,
            });
        } catch (constraintErr) {
            // Fallback jika facingMode: 'user' tidak didukung di webcam laptop/PC
            stream = await navigator.mediaDevices.getUserMedia({
                video: true,
                audio: false,
            });
        }

        videoStream.value = stream;
        cameraActive.value = true;
        cameraLoading.value = false;

        await nextTick();
        if (videoElement.value) {
            videoElement.value.srcObject = stream;
            await videoElement.value.play().catch(e => console.warn('Autoplay error:', e));
        }
    } catch (err) {
        console.warn('Camera access error:', err);
        cameraLoading.value = false;
        cameraActive.value = false;
        if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
            cameraError.value = 'Izin kamera ditolak oleh browser. Mohon izinkan akses kamera di ikon gembok / kamera pada address bar browser Anda.';
        } else if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
            cameraError.value = 'Tidak ada perangkat kamera/webcam yang terdeteksi pada perangkat Anda.';
        } else {
            cameraError.value = 'Gagal mengakses webcam: ' + (err.message || 'Error tidak diketahui');
        }
    }
};

const stopCamera = () => {
    if (videoStream.value) {
        videoStream.value.getTracks().forEach(track => track.stop());
        videoStream.value = null;
    }
    cameraActive.value = false;
    cameraLoading.value = false;
};

const takePhoto = () => {
    if (!videoElement.value || !canvasElement.value) {
        triggerToast('Kamera belum siap.');
        return;
    }

    const video = videoElement.value;
    const canvas = canvasElement.value;
    const rawWidth = video.videoWidth || 640;
    const rawHeight = video.videoHeight || 480;

    // SOLUSI 1: Downscale resolusi ke maksimal 640px untuk menghemat penyimpanan server
    const maxDim = 640;
    let targetWidth = rawWidth;
    let targetHeight = rawHeight;
    if (rawWidth > maxDim || rawHeight > maxDim) {
        if (rawWidth > rawHeight) {
            targetWidth = maxDim;
            targetHeight = Math.round((rawHeight / rawWidth) * maxDim);
        } else {
            targetHeight = maxDim;
            targetWidth = Math.round((rawWidth / rawHeight) * maxDim);
        }
    }

    canvas.width = targetWidth;
    canvas.height = targetHeight;

    const ctx = canvas.getContext('2d');
    // Mirror image untuk kamera depan
    ctx.translate(targetWidth, 0);
    ctx.scale(-1, 1);
    ctx.drawImage(video, 0, 0, targetWidth, targetHeight);
    ctx.setTransform(1, 0, 0, 1, 0, 0);

    const typeLabel = hasCheckedIn.value ? 'Pulang' : 'Datang';

    // Kompresi JPEG kualitas 65% (hasil file hanya ~30 - 50 KB)
    capturedPhoto.value = canvas.toDataURL('image/jpeg', 0.65);
    stopCamera();
    triggerToast(`Foto selfie ${typeLabel.toLowerCase()} berhasil diambil (terkompresi ~40KB)!`);
};

const retakePhoto = () => {
    capturedPhoto.value = null;
    cameraError.value = null;
    startCamera();
};

// --- ATTENDANCE ACTIONS ---
const todayAttendance = computed(() => props.todayAttendance || null);

const hasCheckedIn = computed(() => {
    return todayAttendance.value && todayAttendance.value.timeIn && todayAttendance.value.timeIn !== '-';
});

const isMarkedAbsentToday = computed(() => {
    return ['Sakit', 'Izin', 'Alpa', 'Cuti', 'Rotasi Shift'].includes(todayAttendance.value?.status);
});

const hasCheckedOut = computed(() => {
    return todayAttendance.value && todayAttendance.value.timeOut && todayAttendance.value.timeOut !== '-';
});

const attendanceStatusBadge = computed(() => {
    if (isMarkedAbsentToday.value) return todayAttendance.value.status;
    if (hasCheckedOut.value) return 'Sudah pulang';
    if (hasCheckedIn.value) return 'Sudah masuk';
    return 'Belum masuk';
});

const doClockIn = () => {
    if (!activeEmployee.value?.isActive) {
        alert('Akun Anda dinonaktifkan oleh administrator. Anda tidak dapat melakukan absensi.');
        return;
    }
    if (isMarkedAbsentToday.value) {
        if (todayAttendance.value?.status === 'Rotasi Shift') {
            alert('Anda tercatat Rotasi Shift untuk hari ini sehingga tidak perlu melakukan absensi pada jadwal hari ini. Silakan absen kembali saat jadwal shift berikutnya dibuka.');
        } else {
            alert(`Anda sudah tercatat ${todayAttendance.value.status} oleh admin hari ini, sehingga tidak dapat melakukan absensi hari ini. Silakan absen kembali di hari berikutnya.`);
        }
        return;
    }
    if (hasCheckedIn.value) {
        alert('Anda sudah melakukan absensi masuk hari ini!');
        return;
    }
    if (!isWithinCheckinWindow.value) {
        alert(`Presensi masuk saat ini ditutup. Batas waktu absen masuk untuk ${currentShiftSchedule.value.name} (${currentShiftSchedule.value.start} WITA) adalah pukul ${attendanceWindows.value.checkinStart} s/d ${attendanceWindows.value.checkinEnd} WITA (${activeFactory.value.checkin_early_minutes} menit sebelum s/d ${activeFactory.value.checkin_late_minutes} menit setelah jam shift).`);
        return;
    }
    if (!locationChecked.value || !inRadius.value) {
        alert('Anda belum berada di dalam radius pabrik! Absensi hanya dapat dilakukan jika lokasi Anda sesuai dengan radius pabrik.');
        return;
    }
    if (!capturedPhoto.value) {
        alert('Wajib mengambil foto selfie dari kamera sebelum melakukan presensi masuk!');
        return;
    }

    isSubmitting.value = true;

    router.post(route('employee.attendance.store'), {
        latitude: currentCoords.value?.lat || activeFactory.value.lat,
        longitude: currentCoords.value?.lng || activeFactory.value.lng,
        photo: capturedPhoto.value,
        is_mock: isMockLocation.value,
    }, {
        preserveScroll: true,
        onSuccess: (page) => {
            isSubmitting.value = false;
            capturedPhoto.value = null;
            triggerToast(page.props.flash?.success || 'Presensi masuk berhasil dicatat!');
        },
        onError: (errors) => {
            isSubmitting.value = false;
            alert(errors.message || Object.values(errors)[0] || 'Gagal menyimpan absensi masuk.');
        },
    });
};

const doClockOut = () => {
    if (!activeEmployee.value?.isActive) {
        alert('Akun Anda dinonaktifkan oleh administrator. Anda tidak dapat melakukan absensi.');
        return;
    }
    if (!isWithinCheckoutWindow.value) {
        alert(`Presensi pulang saat ini ditutup. Batas waktu absen pulang untuk ${currentShiftSchedule.value.name} (jam pulang ${currentShiftSchedule.value.end} WITA) adalah pukul ${attendanceWindows.value.checkoutStart} s/d ${attendanceWindows.value.checkoutEnd} WITA (${activeFactory.value.checkout_early_minutes} menit sebelum s/d ${activeFactory.value.checkout_late_minutes} menit setelah jam kepulangan).`);
        return;
    }
    if (!locationChecked.value || !inRadius.value) {
        alert('Anda belum berada di dalam radius pabrik! Absen pulang hanya dapat dilakukan jika lokasi Anda berada di dalam radius pabrik.');
        return;
    }
    if (!capturedPhoto.value) {
        alert('Wajib mengambil foto selfie bukti kepulangan dari kamera sebelum melakukan presensi pulang!');
        return;
    }

    isSubmitting.value = true;

    router.post(route('employee.attendance.checkout'), {
        latitude: currentCoords.value?.lat || activeFactory.value.lat,
        longitude: currentCoords.value?.lng || activeFactory.value.lng,
        photo: capturedPhoto.value,
        is_mock: isMockLocation.value,
    }, {
        preserveScroll: true,
        onSuccess: (page) => {
            isSubmitting.value = false;
            capturedPhoto.value = null;
            triggerToast(page.props.flash?.success || 'Presensi pulang berhasil dicatat!');
        },
        onError: (errors) => {
            isSubmitting.value = false;
            alert(errors.message || Object.values(errors)[0] || 'Gagal menyimpan absensi pulang.');
        },
    });
};

// --- RIWAYAT PRESENSI MANDIRI KARYAWAN ---
// Riwayat presensi telah dipindahkan ke menu tersendiri: /employee/history
</script>

<template>
    <Head title="Catat Absensi" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-7xl mx-auto w-full space-y-6">
            
            <!-- Toast Notification -->
            <div v-if="showToast" class="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-5 py-3 rounded-xl shadow-xl border border-slate-700 flex items-center gap-3 transition-all animate-bounce-subtle">
                <div class="w-6 h-6 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <span class="text-sm font-medium">{{ toastMessage }}</span>
            </div>

            <!-- Inactive Employee Alert Banner -->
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

            <!-- Marked Absent / Rotasi Shift by Admin Banner -->
            <div v-else-if="isMarkedAbsentToday" class="p-4 sm:p-5 rounded-2xl border flex items-start gap-3.5 shadow-xs"
                :class="todayAttendance.status === 'Rotasi Shift' ? 'bg-violet-50 border-violet-200 text-violet-900' : 'bg-amber-50 border-amber-200 text-amber-900'">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 font-bold text-base"
                    :class="todayAttendance.status === 'Rotasi Shift' ? 'bg-violet-100 text-violet-700' : 'bg-amber-100 text-amber-700'">
                    {{ todayAttendance.status === 'Rotasi Shift' ? '↻' : '!' }}
                </div>
                <div>
                    <h4 class="font-bold text-sm" :class="todayAttendance.status === 'Rotasi Shift' ? 'text-violet-900' : 'text-amber-900'">
                        Status Kehadiran Hari Ini: {{ todayAttendance.status }}
                    </h4>
                    <p v-if="todayAttendance.status === 'Rotasi Shift'" class="text-xs text-violet-800 mt-1 leading-relaxed">
                        Admin telah mencatat status <strong>Rotasi Shift</strong> untuk hari ini sebagai penyesuaian transisi jadwal shift Anda. Gaji hari ini tetap dihitung, Anda tidak perlu absen pada jadwal hari ini, dan silakan absen kembali saat jadwal shift berikutnya dibuka (termasuk Shift 3 pukul 00:00 mulai malam ini).
                    </p>
                    <p v-else class="text-xs text-amber-800 mt-1 leading-relaxed">
                        Admin telah mencatat status ketidakhadiran Anda ({{ todayAttendance.status }}) untuk hari ini. Anda tidak dapat melakukan absensi hari ini dan dapat kembali melakukan presensi di hari berikutnya.
                    </p>
                </div>
            </div>

            <!-- Page Header -->
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl sm:text-[28px] font-extrabold text-slate-900 leading-tight">Catat absensi</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">
                        Presensi mandiri karyawan dengan verifikasi radius lokasi pabrik dan foto selfie kamera live.
                    </p>
                </div>
            </div>

            <!-- Main Attendance Card -->
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6 md:p-8 max-w-4xl shadow-xs"
                :class="(!activeEmployee?.isActive || isMarkedAbsentToday) ? 'opacity-70 pointer-events-none select-none' : ''">
                
                <!-- Card Header -->
                <div class="flex items-start justify-between mb-4">
                    <div>
                        <h2 class="text-base sm:text-lg font-bold text-slate-900 flex items-center gap-2">
                            <span>Presensi hari ini</span>
                            <span v-if="!activeEmployee?.isActive" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-700">
                                Nonaktif
                            </span>
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">{{ activeEmployee?.name }} • Divisi {{ activeEmployee?.division }} ({{ activeEmployee?.id }})</p>
                    </div>
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-md border"
                        :class="{
                            'bg-rose-50 text-rose-700 border-rose-200': isMarkedAbsentToday,
                            'bg-emerald-50 text-emerald-700 border-emerald-200': !isMarkedAbsentToday && hasCheckedOut,
                            'bg-sky-50 text-sky-700 border-sky-200': !isMarkedAbsentToday && hasCheckedIn && !hasCheckedOut,
                            'bg-amber-50 text-amber-700 border-amber-200': !isMarkedAbsentToday && !hasCheckedIn,
                        }">
                        {{ attendanceStatusBadge }}
                    </span>
                </div>

                <!-- Clock Display -->
                <div class="mt-2 mb-6">
                    <div class="flex items-baseline gap-2">
                        <span class="text-4xl sm:text-[44px] font-black text-slate-900 leading-none tracking-tight">{{ currentTime }}</span>
                        <span class="text-sm font-bold text-slate-500">WITA</span>
                    </div>
                    <p class="text-sm text-slate-500 mt-1.5">{{ currentDate }}</p>
                </div>

                <!-- Shift & Operational Time Banner -->
                <div class="rounded-xl p-3.5 mb-4 border transition-all space-y-2 bg-blue-50/70 border-blue-100 text-blue-900">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2 font-semibold text-xs sm:text-sm">
                            <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span>Jadwal Anda: <strong>{{ currentShift.label }}</strong></span>
                            <span v-if="currentShiftSchedule.start && currentShiftSchedule.end" class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded-md font-bold">
                                {{ currentShiftSchedule.start }} - {{ currentShiftSchedule.end }} WITA
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Camera Viewfinder Box -->
                <div class="aspect-[3/4] sm:aspect-[4/3] md:aspect-video min-h-[380px] sm:min-h-[440px] max-h-[520px] w-full bg-slate-900 rounded-2xl border border-slate-300 flex flex-col items-center justify-center mb-6 relative overflow-hidden group shadow-inner">
                    
                    <!-- Hidden Canvas for Snapshot Capture -->
                    <canvas ref="canvasElement" class="hidden"></canvas>

                    <!-- VIEW STATE 1: Foto berhasil diambil -->
                    <div v-if="capturedPhoto" class="relative w-full h-full flex items-center justify-center bg-black">
                        <img :src="capturedPhoto" alt="Selfie Absensi" class="w-full h-full object-cover" />
                        <div class="absolute top-3 right-3 flex items-center gap-2 z-10">
                            <button @click="retakePhoto" class="px-3.5 py-2 bg-slate-900/80 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl backdrop-blur-md flex items-center gap-1.5 transition-colors border border-white/10 shadow-md">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                                <span>Ambil Ulang</span>
                            </button>
                        </div>
                        <div class="absolute bottom-3 inset-x-3 sm:inset-x-auto sm:left-3 bg-emerald-600/90 backdrop-blur-md text-white text-xs font-bold px-3.5 py-2 rounded-xl flex items-center justify-center sm:justify-start gap-1.5 shadow-md">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                            <span>Foto Siap untuk Absen {{ hasCheckedIn ? 'Pulang' : 'Masuk' }}</span>
                        </div>
                    </div>

                    <!-- VIEW STATE 2: Kamera Live Aktif (Hanya bisa dibuka jika inRadius == true) -->
                    <div v-else-if="cameraActive" class="relative w-full h-full flex items-center justify-center bg-black">
                        <video ref="videoElement" autoplay playsinline muted class="w-full h-full object-cover transform -scale-x-100"></video>

                        <!-- Camera Action Bar Overlay -->
                        <div class="absolute bottom-3 sm:bottom-4 inset-x-0 flex flex-col-reverse sm:flex-row items-center justify-center gap-2 sm:gap-4 px-4 z-20">
                            <button @click="stopCamera" class="w-full sm:w-auto px-4 py-2.5 sm:py-2 bg-slate-900/80 hover:bg-slate-800 text-white text-xs font-semibold rounded-xl backdrop-blur-md transition-colors border border-white/10">
                                Tutup Kamera
                            </button>
                            <button @click="takePhoto" class="w-full sm:w-auto px-6 py-3 sm:py-2.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl shadow-lg flex items-center justify-center gap-2 transition-all active:scale-95 border border-blue-400/30">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path></svg>
                                <span>Ambil Foto Selfie {{ hasCheckedIn ? 'Pulang' : 'Masuk' }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- VIEW STATE 3: Lokasi belum diperiksa (Kamera Terkunci) -->
                    <div v-else-if="!locationChecked" class="text-center p-6 sm:p-8 flex flex-col items-center justify-center space-y-3">
                        <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full bg-slate-800/90 border border-slate-700 flex items-center justify-center text-sky-400">
                            <svg class="w-7 h-7 sm:w-8 sm:h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm sm:text-base font-bold text-white">Langkah 1: Periksa Lokasi Terlebih Dahulu</p>
                            <p class="text-xs text-slate-400 max-w-sm mt-1 leading-relaxed">
                                Kamera selfie akan otomatis terbuka setelah sistem memverifikasi bahwa koordinat GPS Anda berada di dalam radius pabrik.
                            </p>
                        </div>
                    </div>

                    <!-- VIEW STATE 4: Lokasi Di Luar Radius (Kamera Ditolak / Dilarang) -->
                    <div v-else-if="locationChecked && !inRadius" class="text-center p-6 sm:p-8 flex flex-col items-center justify-center space-y-3 bg-rose-950/40 w-full h-full">
                        <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full bg-rose-900/60 border border-rose-700/80 flex items-center justify-center text-rose-400 animate-pulse">
                            <svg class="w-7 h-7 sm:w-8 sm:h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm sm:text-base font-bold text-rose-200">Di Luar Radius Pabrik</p>
                            <p class="text-xs text-rose-300/90 max-w-md mt-1.5 leading-relaxed">
                                Anda terdeteksi berjarak <strong class="text-white">{{ currentDistance !== null ? currentDistance + ' meter' : 'jauh' }}</strong> dari pabrik (Batas toleransi: {{ activeFactory.radius }} meter). 
                                Sesuai SOP, absensi wajib dilakukan di dalam radius pabrik.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center justify-center gap-2.5 pt-2">
                            <button @click="checkLocation" :disabled="isCheckingLocation || !isWithinShiftWindow" 
                                class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold rounded-xl border border-slate-700 flex items-center gap-1.5 transition-colors">
                                <svg class="w-3.5 h-3.5 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                                <span>Periksa Ulang GPS</span>
                            </button>
                        </div>
                    </div>

                    <!-- VIEW STATE 5: Lokasi Dalam Radius & Siap Buka Kamera -->
                    <div v-else class="text-center p-6 sm:p-8 flex flex-col items-center justify-center space-y-3">
                        <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full bg-emerald-900/40 border border-emerald-600/50 flex items-center justify-center text-emerald-400">
                            <svg class="w-7 h-7 sm:w-8 sm:h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path></svg>
                        </div>
                        <div>
                            <p class="text-sm sm:text-base font-bold text-white">Lokasi Valid di Area Pabrik</p>
                            <p class="text-xs text-slate-300 mt-1">Jarak Anda {{ currentDistance !== null ? currentDistance + ' meter' : 'terverifikasi' }}. Silakan buka kamera untuk mengambil foto selfie.</p>
                        </div>
                        <div v-if="cameraError" class="max-w-md bg-rose-500/20 text-rose-300 text-xs px-3 py-2 rounded-lg border border-rose-500/30">
                            {{ cameraError }}
                        </div>
                        <div class="pt-2">
                            <button @click="startCamera(false)" :disabled="cameraLoading" 
                                class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold rounded-xl shadow-md flex items-center gap-2 transition-all active:scale-95 disabled:opacity-50">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                                <span>{{ cameraLoading ? 'Membuka Kamera...' : 'Buka Kamera Selfie' }}</span>
                            </button>
                        </div>
                    </div>

                </div>

                <!-- Action Bar & Geolocation Status -->
                <div class="space-y-4 mb-6">
                    <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5 sm:gap-3">
                        <!-- Periksa Lokasi Button -->
                        <button @click="checkLocation" :disabled="isCheckingLocation" 
                            class="w-full sm:w-auto justify-center bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold px-4 py-2.5 rounded-lg transition-colors flex items-center gap-2 text-sm shadow-xs disabled:opacity-50">
                            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                            <span>{{ isCheckingLocation ? 'Memeriksa GPS...' : 'Periksa Lokasi GPS' }}</span>
                        </button>
                        
                        <!-- Absen Masuk Button (Active only when inRadius AND capturedPhoto exists AND within check-in window) -->
                        <button v-if="!hasCheckedIn" @click="doClockIn" 
                            :disabled="!inRadius || !capturedPhoto || !isWithinCheckinWindow"
                            class="w-full sm:w-auto justify-center font-semibold px-6 py-2.5 rounded-lg transition-all flex items-center gap-2 text-sm shadow-xs"
                            :class="inRadius && capturedPhoto && isWithinCheckinWindow ? 'bg-blue-600 hover:bg-blue-700 text-white cursor-pointer active:scale-95' : 'bg-slate-200 text-slate-400 cursor-not-allowed'">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"></path></svg>
                            <span>Absen Masuk</span>
                        </button>

                        <!-- Absen Pulang Button (Active only when inRadius AND capturedPhoto exists AND within check-out window) -->
                        <button v-else-if="!hasCheckedOut" @click="doClockOut" 
                            :disabled="!inRadius || !capturedPhoto || !isWithinCheckoutWindow"
                            class="w-full sm:w-auto justify-center font-semibold px-6 py-2.5 rounded-lg transition-all flex items-center gap-2 text-sm shadow-xs"
                            :class="inRadius && capturedPhoto && isWithinCheckoutWindow ? 'bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer active:scale-95' : 'bg-slate-200 text-slate-400 cursor-not-allowed'">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                            <span>Absen Pulang</span>
                        </button>

                        <!-- Completed Badge -->
                        <div v-else class="w-full sm:w-auto justify-center bg-emerald-50 text-emerald-700 border border-emerald-200 px-4 py-2.5 rounded-lg text-sm font-bold flex items-center gap-2">
                            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                            <span>Presensi Lengkap (Hari Ini Selesai)</span>
                        </div>
                    </div>

                    <!-- Location Status Indicator Details -->
                    <div class="p-3.5 rounded-xl border text-xs flex items-start gap-2.5 transition-colors"
                        :class="inRadius ? 'bg-emerald-50/70 border-emerald-200 text-emerald-800' : (locationChecked ? 'bg-rose-50/80 border-rose-200 text-rose-800' : 'bg-slate-50 border-slate-200 text-slate-600')">
                        <svg class="w-4 h-4 mt-0.5 shrink-0" :class="inRadius ? 'text-emerald-600' : (locationChecked ? 'text-rose-600' : 'text-slate-400')" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        <div class="space-y-0.5">
                            <p class="font-bold">{{ locationMessage }}</p>
                            <p v-if="locationSubMessage" class="opacity-80">{{ locationSubMessage }}</p>
                        </div>
                    </div>
                </div>

                <!-- History Footer Inside Card -->
                <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center gap-6 sm:gap-8 text-sm">
                    <div class="text-slate-500">
                        Masuk: <span class="text-slate-900 font-bold ml-1.5">{{ todayAttendance?.timeIn || '—' }}</span>
                        <span v-if="todayAttendance?.status" class="ml-1.5 text-xs font-semibold px-2 py-0.5 rounded"
                            :class="todayAttendance.status === 'Tepat waktu' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'">
                            {{ todayAttendance.status }}
                        </span>
                    </div>
                    <div class="text-slate-500">
                        Pulang: <span class="text-slate-900 font-bold ml-1.5">{{ todayAttendance?.timeOut || '—' }}</span>
                    </div>
                    <div v-if="todayAttendance?.points" class="text-slate-500 sm:ml-auto">
                        Poin didapat: <span class="font-bold text-blue-600">{{ todayAttendance.points }}</span>
                    </div>
                </div>

            </div>
    </div>
</template>
