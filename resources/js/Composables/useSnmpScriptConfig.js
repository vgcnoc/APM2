import { ref, onUnmounted } from 'vue';
import axios from 'axios';

// Secrets are fetched only for an explicit script request, never in Inertia props.
export function useSnmpScriptConfig() {
    const config = ref(null);
    const readyNasId = ref(null);
    const loading = ref(false);
    const error = ref('');
    let sequence = 0;
    let controller = null;

    function clear() {
        sequence++;
        controller?.abort();
        controller = null;
        config.value = null;
        readyNasId.value = null;
        loading.value = false;
        error.value = '';
    }

    async function load(nasId) {
        clear();
        if (!nasId) {
            error.value = 'Router belum terhubung ke NAS. Simpan pengaturan router dahulu.';
            return false;
        }
        const requestSequence = sequence;
        controller = new AbortController();
        loading.value = true;
        try {
            const response = await axios.get(`/radius/nas/${encodeURIComponent(nasId)}/snmp-script`, { signal: controller.signal });
            if (requestSequence !== sequence) return false;
            if (!response.data?.snmp?.enabled) {
                error.value = 'Pengaturan SNMP berubah. Muat ulang halaman dan periksa Edit Router.';
                return false;
            }
            config.value = response.data.snmp;
            readyNasId.value = String(nasId);
            return true;
        } catch (failure) {
            if (requestSequence !== sequence) return false;
            const errors = failure.response?.data?.errors;
            error.value = failure.response?.status === 403
                ? 'Anda tidak memiliki izin edit router/NAS untuk memuat kredensial SNMP.'
                : (errors ? Object.values(errors).flat()[0] : 'Konfigurasi SNMP belum dapat dimuat. Coba lagi atau periksa Edit Router.');
            return false;
        } finally {
            if (requestSequence === sequence) {
                loading.value = false;
                controller = null;
            }
        }
    }

    onUnmounted(clear);
    return { config, readyNasId, loading, error, load, clear };
}
