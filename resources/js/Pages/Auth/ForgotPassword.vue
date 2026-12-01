<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <Head title="Lupa Kata Sandi Admin - Premium Es Kristal" />

    <div class="min-h-screen bg-slate-100 sm:bg-slate-50 text-slate-800 font-sans flex flex-col items-center justify-center p-4 sm:p-6 relative overflow-hidden">
        <div class="absolute -top-40 -left-40 w-96 h-96 bg-blue-100/60 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-40 -right-40 w-96 h-96 bg-sky-100/60 rounded-full blur-3xl pointer-events-none"></div>

        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-200/90 shadow-2xl shadow-blue-500/5 p-6 sm:p-8 relative z-10 space-y-6">
            <div class="flex items-center gap-3">
                <img src="/images/logo-premium.png" alt="Logo Premium Es Kristal" class="w-11 h-11 object-contain rounded-xl shrink-0" />
                <div>
                    <h1 class="text-base font-extrabold text-slate-900 leading-tight">Premium Es Kristal</h1>
                    <p class="text-[10px] text-blue-600 font-bold tracking-wider uppercase">Pemulihan Akun Admin</p>
                </div>
            </div>

            <div>
                <h2 class="text-xl font-extrabold text-slate-900 tracking-tight">Lupa Kata Sandi?</h2>
                <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
                    Masukkan alamat email akun <strong>Administrator</strong> Anda. Kami akan mengirimkan tautan untuk mengatur ulang kata sandi melalui email.
                </p>
            </div>

            <div v-if="status" class="p-3.5 bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs rounded-xl font-medium">
                {{ status }}
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label for="email" class="block text-xs font-semibold text-slate-700 mb-1.5">Email Administrator</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                            </svg>
                        </div>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="admin@espremium.id"
                            class="w-full pl-10 pr-4 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-600 transition-all font-medium text-slate-800"
                        />
                    </div>
                    <p v-if="form.errors.email" class="text-rose-600 text-[11px] mt-1.5 font-medium">{{ form.errors.email }}</p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-3 bg-blue-600 hover:bg-blue-700 active:scale-[0.99] text-white text-xs sm:text-sm font-bold rounded-xl shadow-lg shadow-blue-500/20 transition-all flex items-center justify-center gap-2 disabled:opacity-60 cursor-pointer"
                >
                    <span>{{ form.processing ? 'Mengirim...' : 'Kirim Link Reset Kata Sandi' }}</span>
                </button>
            </form>

            <div class="pt-2 border-t border-slate-100 text-center">
                <Link :href="route('login')" class="text-xs font-semibold text-blue-600 hover:text-blue-700 hover:underline">
                    ← Kembali ke Halaman Masuk
                </Link>
            </div>
        </div>

        <p class="text-[11px] text-slate-400 text-center mt-5 relative z-10">
            © 2026 Premium Es Kristal | All Rights Reserved
        </p>
    </div>
</template>
