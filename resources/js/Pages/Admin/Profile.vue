<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { adminProfile, updateAdminProfile } from '@/stores/appState.js';

const props = defineProps({
    profile: Object,
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user);

const currentAdmin = computed(() => {
    const name = props.profile?.name || authUser.value?.name || adminProfile.value.name;
    const email = props.profile?.email || authUser.value?.email || adminProfile.value.email;
    const avatar = props.profile?.avatar || authUser.value?.avatar || (name ? name.substring(0, 2).toUpperCase() : 'AD');
    const role = authUser.value?.role === 'admin' ? 'Super Administrator' : 'Administrator';
    return { name, email, avatar, role };
});

// Profile Form State
const profileForm = useForm({
    name: props.profile?.name || authUser.value?.name || adminProfile.value.name,
    email: props.profile?.email || authUser.value?.email || adminProfile.value.email,
});

// Password Form State
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

// Password Visibility Toggles
const showCurrentPassword = ref(false);
const showNewPassword = ref(false);
const showConfirmPassword = ref(false);

// Toast & Feedback
const showToast = ref(false);
const toastMessage = ref('');
const profileError = ref('');
const passwordError = ref('');

const triggerToast = (msg) => {
    toastMessage.value = msg;
    showToast.value = true;
    setTimeout(() => {
        showToast.value = false;
    }, 4000);
};

// Validation for Password
const isPasswordMinLength = computed(() => passwordForm.password.length >= 8);
const isPasswordMatching = computed(() => passwordForm.password && passwordForm.password_confirmation && passwordForm.password === passwordForm.password_confirmation);
const isPasswordFormValid = computed(() => {
    return passwordForm.current_password && isPasswordMinLength.value && isPasswordMatching.value;
});

// Submit Profile Changes
const saveProfile = () => {
    profileError.value = '';
    if (!profileForm.name.trim()) {
        profileError.value = 'Nama administrator tidak boleh kosong.';
        return;
    }
    if (!profileForm.email.trim() || !profileForm.email.includes('@')) {
        profileError.value = 'Format email administrator tidak valid.';
        return;
    }

    profileForm.put(route('admin.profile.update'), {
        preserveScroll: true,
        onSuccess: () => {
            updateAdminProfile({
                name: profileForm.name.trim(),
                email: profileForm.email.trim(),
            });
            triggerToast('Informasi profil administrator berhasil diperbarui!');
        },
        onError: (errors) => {
            profileError.value = Object.values(errors)[0] || 'Gagal memperbarui profil.';
        },
    });
};

// Submit Password Change
const savePassword = () => {
    passwordError.value = '';

    if (!passwordForm.current_password) {
        passwordError.value = 'Mohon masukkan kata sandi saat ini.';
        return;
    }
    if (!isPasswordMinLength.value) {
        passwordError.value = 'Kata sandi baru minimal 8 karakter.';
        return;
    }
    if (!isPasswordMatching.value) {
        passwordError.value = 'Konfirmasi kata sandi baru tidak sesuai.';
        return;
    }

    passwordForm.put(route('admin.password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            triggerToast('Kata sandi administrator berhasil diperbarui!');
        },
        onError: (errors) => {
            if (errors.current_password) {
                passwordError.value = errors.current_password;
            } else if (errors.password) {
                passwordError.value = errors.password;
            } else {
                passwordError.value = Object.values(errors)[0] || 'Gagal memperbarui kata sandi.';
            }
        },
    });
};
</script>

<template>
    <Head title="Profil Admin" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-[1200px] mx-auto w-full space-y-6 font-sans">
        
        <!-- Toast Notification -->
        <div v-if="showToast" class="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-5 py-3 rounded-xl shadow-xl border border-slate-700 flex items-center gap-3 transition-all animate-bounce-subtle">
            <div class="w-6 h-6 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <span class="text-sm font-medium">{{ toastMessage }}</span>
        </div>

        <!-- Header Section -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Profil Administrator</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Kelola informasi profil akun Anda, ubah nama, email, dan perbarui kata sandi admin sistem.
                </p>
            </div>
            <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                <span class="w-2 h-2 rounded-full bg-blue-600 animate-pulse"></span>
                <span>Super Administrator</span>
            </span>
        </div>

        <!-- Admin Overview Identity Card -->
        <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6 shadow-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-5">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-gradient-to-tr from-blue-700 to-sky-500 text-white flex items-center justify-center font-extrabold text-lg sm:text-xl shadow-md shrink-0">
                    {{ currentAdmin.avatar || 'AD' }}
                </div>
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-slate-900 leading-tight">{{ currentAdmin.name }}</h2>
                    <p class="text-xs text-slate-500 mt-1 flex flex-wrap items-center gap-1.5 sm:gap-2">
                        <span>{{ currentAdmin.email }}</span>
                        <span>•</span>
                        <span class="font-semibold text-blue-600">{{ currentAdmin.role }}</span>
                    </p>
                </div>
            </div>
        </div>

        <!-- Grid 2 Columns: Edit Profile & Change Password -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            
            <!-- SECTION 1: GANTI NAMA & EMAIL -->
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6 sm:p-7 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center gap-2.5 pb-4 border-b border-slate-100 mb-5">
                        <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                        </div>
                        <div>
                            <h3 class="font-bold text-base text-slate-900 leading-tight">Informasi Profil</h3>
                            <p class="text-[11px] text-slate-400">Ubah nama dan alamat email akun admin Anda.</p>
                        </div>
                    </div>

                    <!-- Error Alert -->
                    <div v-if="profileError" class="mb-4 p-3 bg-rose-50 text-rose-800 border border-rose-200 text-xs rounded-xl font-medium">
                        {{ profileError }}
                    </div>

                    <form @submit.prevent="saveProfile" class="space-y-4">
                        <div>
                            <label for="admin_name" class="block text-xs font-bold text-slate-700 mb-1.5">
                                Nama Lengkap Administrator <span class="text-rose-500">*</span>
                            </label>
                            <input id="admin_name" v-model="profileForm.name" type="text" required
                                placeholder="Contoh: Admin Pabrik"
                                class="w-full px-3.5 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600 transition-all font-medium text-slate-800">
                        </div>

                        <div>
                            <label for="admin_email" class="block text-xs font-bold text-slate-700 mb-1.5">
                                Alamat Email Administrator <span class="text-rose-500">*</span>
                            </label>
                            <input id="admin_email" v-model="profileForm.email" type="email" required
                                placeholder="admin@eskristal.com"
                                class="w-full px-3.5 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600 transition-all font-medium text-slate-800">
                            <p class="text-[11px] text-slate-400 mt-1">Email ini digunakan untuk masuk ke portal admin dan menerima link pemulihan kata sandi.</p>
                        </div>

                        <div class="pt-3">
                            <button type="submit" :disabled="profileForm.processing"
                                class="w-full sm:w-auto justify-center px-5 py-2.5 bg-blue-600 hover:bg-blue-700 active:scale-95 text-white font-bold text-xs sm:text-sm rounded-xl shadow-md transition-all flex items-center gap-2 cursor-pointer disabled:opacity-50">
                                <svg v-if="profileForm.processing" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                <span>{{ profileForm.processing ? 'Menyimpan...' : 'Simpan Perubahan Profil' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- SECTION 2: GANTI PASSWORD ADMIN -->
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-6 sm:p-7 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center gap-2.5 pb-4 border-b border-slate-100 mb-5">
                        <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                        </div>
                        <div>
                            <h3 class="font-bold text-base text-slate-900 leading-tight">Perbarui Password</h3>
                            <p class="text-[11px] text-slate-400">Pastikan menggunakan kata sandi yang aman dan tidak mudah ditebak.</p>
                        </div>
                    </div>

                    <!-- Error Alert -->
                    <div v-if="passwordError" class="mb-4 p-3 bg-rose-50 text-rose-800 border border-rose-200 text-xs rounded-xl font-medium">
                        {{ passwordError }}
                    </div>

                    <form @submit.prevent="savePassword" class="space-y-4">
                        <!-- Password Saat Ini -->
                        <div>
                            <label for="admin_current_password" class="block text-xs font-bold text-slate-700 mb-1.5">
                                Kata Sandi Saat Ini <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input id="admin_current_password" v-model="passwordForm.current_password" 
                                    :type="showCurrentPassword ? 'text' : 'password'" required
                                    placeholder="Masukkan kata sandi saat ini"
                                    class="w-full pl-3.5 pr-10 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600 transition-all font-medium text-slate-800">
                                <button type="button" @click="showCurrentPassword = !showCurrentPassword"
                                    class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer">
                                    <svg v-if="!showCurrentPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.452 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                    <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"></path></svg>
                                </button>
                            </div>
                        </div>

                        <!-- Password Baru -->
                        <div>
                            <label for="admin_new_password" class="block text-xs font-bold text-slate-700 mb-1.5">
                                Kata Sandi Baru <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input id="admin_new_password" v-model="passwordForm.password" 
                                    :type="showNewPassword ? 'text' : 'password'" required
                                    placeholder="Minimal 8 karakter baru"
                                    class="w-full pl-3.5 pr-10 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600 transition-all font-medium text-slate-800">
                                <button type="button" @click="showNewPassword = !showNewPassword"
                                    class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer">
                                    <svg v-if="!showNewPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.452 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                    <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"></path></svg>
                                </button>
                            </div>
                        </div>

                        <!-- Konfirmasi Password Baru -->
                        <div>
                            <label for="admin_confirm_password" class="block text-xs font-bold text-slate-700 mb-1.5">
                                Konfirmasi Kata Sandi Baru <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input id="admin_confirm_password" v-model="passwordForm.password_confirmation" 
                                    :type="showConfirmPassword ? 'text' : 'password'" required
                                    placeholder="Ulangi kata sandi baru"
                                    class="w-full pl-3.5 pr-10 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600 transition-all font-medium text-slate-800">
                                <button type="button" @click="showConfirmPassword = !showConfirmPassword"
                                    class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer">
                                    <svg v-if="!showConfirmPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.452 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                    <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"></path></svg>
                                </button>
                            </div>
                        </div>

                        <!-- Password Rule Checklist -->
                        <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-1.5 text-[11px]">
                            <div class="flex items-center gap-2" :class="isPasswordMinLength ? 'text-emerald-700 font-semibold' : 'text-slate-400'">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" :d="isPasswordMinLength ? 'M5 13l4 4L19 7' : 'M12 8v4m0 4h.01'"></path></svg>
                                <span>Minimal 8 karakter</span>
                            </div>
                            <div class="flex items-center gap-2" :class="isPasswordMatching ? 'text-emerald-700 font-semibold' : 'text-slate-400'">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" :d="isPasswordMatching ? 'M5 13l4 4L19 7' : 'M12 8v4m0 4h.01'"></path></svg>
                                <span>Konfirmasi kata sandi cocok</span>
                            </div>
                        </div>

                        <div class="pt-2">
                            <button type="submit" :disabled="!isPasswordFormValid || passwordForm.processing"
                                class="w-full sm:w-auto justify-center px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white font-bold text-xs sm:text-sm rounded-xl shadow-md transition-all flex items-center gap-2 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                <svg v-if="passwordForm.processing" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                <span>{{ passwordForm.processing ? 'Menyimpan...' : 'Perbarui Password Admin' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>

    </div>
</template>
