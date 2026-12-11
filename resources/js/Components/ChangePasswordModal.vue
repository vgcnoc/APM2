<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import axios from 'axios';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close']);

const currentPassword = ref('');
const newPassword = ref('');
const confirmPassword = ref('');

const showCurrent = ref(false);
const showNew = ref(false);
const showConfirm = ref(false);

const submitting = ref(false);
const successMessage = ref('');
const generalError = ref('');
const fieldErrors = ref({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const resetState = () => {
    currentPassword.value = '';
    newPassword.value = '';
    confirmPassword.value = '';
    showCurrent.value = false;
    showNew.value = false;
    showConfirm.value = false;
    submitting.value = false;
    successMessage.value = '';
    generalError.value = '';
    fieldErrors.value = {
        current_password: '',
        password: '',
        password_confirmation: '',
    };
};

watch(
    () => props.show,
    (open) => {
        if (open) {
            resetState();
        }
    }
);

const closeModal = () => {
    if (submitting.value) return;
    emit('close');
};

const handleKeydown = (e) => {
    if (e.key === 'Escape' && props.show) {
        closeModal();
    }
};

onMounted(() => {
    if (typeof window !== 'undefined') {
        document.addEventListener('keydown', handleKeydown);
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        document.removeEventListener('keydown', handleKeydown);
    }
});

const passwordStrength = computed(() => {
    const val = newPassword.value || '';
    if (!val) return null;
    let score = 0;
    if (val.length >= 6) score++;
    if (val.length >= 10) score++;
    if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
    if (/\d/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;

    if (val.length < 6 || score <= 1) {
        return { label: 'Lemah', barClass: 'bg-rose-500 w-1/3', textClass: 'text-rose-600 dark:text-rose-400' };
    }
    if (score <= 3) {
        return { label: 'Sedang', barClass: 'bg-amber-500 w-2/3', textClass: 'text-amber-600 dark:text-amber-400' };
    }
    return { label: 'Kuat', barClass: 'bg-emerald-500 w-full', textClass: 'text-emerald-600 dark:text-emerald-400' };
});

const confirmMismatch = computed(() => {
    return confirmPassword.value.length > 0 && newPassword.value !== confirmPassword.value;
});

const canSubmit = computed(() => {
    if (submitting.value) return false;
    if (!currentPassword.value || newPassword.value.length < 6) return false;
    if (newPassword.value !== confirmPassword.value) return false;
    return true;
});

const submitPassword = async () => {
    if (!canSubmit.value) return;

    submitting.value = true;
    generalError.value = '';
    fieldErrors.value = { current_password: '', password: '', password_confirmation: '' };

    try {
        const res = await axios.post(
            '/profile/password',
            {
                current_password: currentPassword.value,
                password: newPassword.value,
                password_confirmation: confirmPassword.value,
            },
            {
                headers: { Accept: 'application/json' },
            }
        );

        if (res.data?.success) {
            successMessage.value = res.data.message || 'Password login akun Anda berhasil diperbarui.';
            currentPassword.value = '';
            newPassword.value = '';
            confirmPassword.value = '';
        } else {
            generalError.value = res.data?.message || 'Gagal memperbarui password.';
        }
    } catch (err) {
        const status = err?.response?.status;
        const data = err?.response?.data || {};
        if (status === 419) {
            generalError.value = 'Sesi halaman kedaluwarsa. Silakan muat ulang halaman lalu coba kembali.';
        } else if (status === 429) {
            generalError.value = 'Terlalu banyak percobaan. Silakan tunggu 1 menit lalu coba kembali.';
        } else {
            fieldErrors.value.current_password = data.errors?.current_password?.[0] || '';
            fieldErrors.value.password = data.errors?.password?.[0] || '';
            fieldErrors.value.password_confirmation = data.errors?.password_confirmation?.[0] || '';
            generalError.value = data.message || 'Gagal memperbarui password. Periksa kembali isian Anda.';
        }
    } finally {
        submitting.value = false;
    }
};
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
            @click.self="closeModal"
        >
            <div class="w-full max-w-md bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden">
                <!-- Header -->
                <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900 dark:text-slate-100">Ganti Password Login</h3>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Ubah password akses masuk portal akun Anda.</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        :disabled="submitting"
                        class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:text-slate-200 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                        aria-label="Tutup modal"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- State Sukses -->
                <div v-if="successMessage" class="p-6 text-center space-y-4">
                    <div class="w-14 h-14 mx-auto rounded-full bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center border border-emerald-200 dark:border-emerald-800">
                        <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <div>
                        <h4 class="text-base font-extrabold text-slate-900 dark:text-slate-100">Password Diperbarui!</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-400 mt-1.5 leading-relaxed">{{ successMessage }}</p>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        class="w-full py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition-colors cursor-pointer"
                    >
                        Selesai
                    </button>
                </div>

                <!-- Form Ganti Password -->
                <form v-else @submit.prevent="submitPassword" class="p-6 space-y-4">
                    <div
                        v-if="generalError"
                        class="p-3 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs font-semibold flex items-center gap-2"
                    >
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>{{ generalError }}</span>
                    </div>

                    <!-- Password Saat Ini -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Password Saat Ini</label>
                        <div class="relative">
                            <input
                                v-model="currentPassword"
                                @input="fieldErrors.current_password = ''; generalError = ''"
                                :type="showCurrent ? 'text' : 'password'"
                                autocomplete="current-password"
                                placeholder="Masukkan password Anda saat ini"
                                class="w-full pl-3.5 pr-10 py-2.5 rounded-xl border text-sm text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800 focus:outline-hidden focus:ring-2 transition-colors"
                                :class="fieldErrors.current_password
                                    ? 'border-rose-300 dark:border-rose-700 focus:ring-rose-500/20 focus:border-rose-500'
                                    : 'border-slate-300 dark:border-slate-700 focus:ring-indigo-500/20 focus:border-indigo-500'"
                                required
                            />
                            <button
                                type="button"
                                @click="showCurrent = !showCurrent"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                tabindex="-1"
                            >
                                <svg v-if="showCurrent" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </button>
                        </div>
                        <p v-if="fieldErrors.current_password" class="mt-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400">
                            {{ fieldErrors.current_password }}
                        </p>
                    </div>

                    <!-- Password Baru -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Password Baru</label>
                        <div class="relative">
                            <input
                                v-model="newPassword"
                                @input="fieldErrors.password = ''; generalError = ''"
                                :type="showNew ? 'text' : 'password'"
                                autocomplete="new-password"
                                minlength="6"
                                maxlength="128"
                                placeholder="Minimal 6 karakter"
                                class="w-full pl-3.5 pr-10 py-2.5 rounded-xl border text-sm text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800 focus:outline-hidden focus:ring-2 transition-colors"
                                :class="fieldErrors.password
                                    ? 'border-rose-300 dark:border-rose-700 focus:ring-rose-500/20 focus:border-rose-500'
                                    : 'border-slate-300 dark:border-slate-700 focus:ring-indigo-500/20 focus:border-indigo-500'"
                                required
                            />
                            <button
                                type="button"
                                @click="showNew = !showNew"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                tabindex="-1"
                            >
                                <svg v-if="showNew" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </button>
                        </div>
                        <div v-if="passwordStrength" class="mt-2 flex items-center gap-2">
                            <div class="flex-1 h-1.5 rounded-full bg-slate-200 dark:bg-slate-700 overflow-hidden">
                                <div class="h-full rounded-full transition-all duration-200" :class="passwordStrength.barClass"></div>
                            </div>
                            <span class="text-[10px] font-bold" :class="passwordStrength.textClass">{{ passwordStrength.label }}</span>
                        </div>
                        <p v-if="fieldErrors.password" class="mt-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400">
                            {{ fieldErrors.password }}
                        </p>
                    </div>

                    <!-- Konfirmasi Password Baru -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Konfirmasi Password Baru</label>
                        <div class="relative">
                            <input
                                v-model="confirmPassword"
                                @input="fieldErrors.password_confirmation = ''; generalError = ''"
                                :type="showConfirm ? 'text' : 'password'"
                                autocomplete="new-password"
                                minlength="6"
                                maxlength="128"
                                placeholder="Ketik ulang password baru"
                                class="w-full pl-3.5 pr-10 py-2.5 rounded-xl border text-sm text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800 focus:outline-hidden focus:ring-2 transition-colors"
                                :class="confirmMismatch || fieldErrors.password_confirmation
                                    ? 'border-rose-300 dark:border-rose-700 focus:ring-rose-500/20 focus:border-rose-500'
                                    : 'border-slate-300 dark:border-slate-700 focus:ring-indigo-500/20 focus:border-indigo-500'"
                                required
                            />
                            <button
                                type="button"
                                @click="showConfirm = !showConfirm"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                tabindex="-1"
                            >
                                <svg v-if="showConfirm" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </button>
                        </div>
                        <p v-if="confirmMismatch" class="mt-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400">
                            Konfirmasi password baru belum cocok.
                        </p>
                        <p v-else-if="fieldErrors.password_confirmation" class="mt-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400">
                            {{ fieldErrors.password_confirmation }}
                        </p>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            @click="closeModal"
                            :disabled="submitting"
                            class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors disabled:opacity-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="!canSubmit"
                            class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm inline-flex items-center gap-2 transition-colors disabled:opacity-45 disabled:cursor-not-allowed cursor-pointer"
                        >
                            <svg v-if="submitting" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                            <span>{{ submitting ? 'Menyimpan...' : 'Simpan Password' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
