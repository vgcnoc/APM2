<script setup>
import { ref, computed } from 'vue';
import { router, usePage, Head } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { compressImage, formatBytes } from '@/Utils/imageCompressor';

const page = usePage();

const props = defineProps({
    maintenanceList: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({ total: 0, done: 0, in_progress: 0, pending: 0, rescheduled: 0, my_tasks: 0 }) },
    areas: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    availableTechnicians: { type: Array, default: () => [] },
    availableOdps: { type: Array, default: () => [] },
    availableOdcs: { type: Array, default: () => [] },
    indonesianDate: { type: String, default: '' },
    canCreate: { type: Boolean, default: true },
    canDelete: { type: Boolean, default: false },
    canViewAllAreas: { type: Boolean, default: true },
    isAreaScoped: { type: Boolean, default: false },
    materials: { type: Array, default: () => [] },
    materialTransactions: { type: Array, default: () => [] },
});

// Helper Tanggal Lokal (WIB / Browser timezone)
function getLocalDateString(offsetDays = 0) {
    const d = new Date();
    d.setDate(d.getDate() + offsetDays);
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getCurrentTimeStr() {
    const now = new Date();
    const h = String(now.getHours()).padStart(2, '0');
    const m = String(now.getMinutes()).padStart(2, '0');
    return `${h}:${m}`;
}

// Filter States
const filterDate = ref(props.filters?.date || getLocalDateString(0));
const filterArea = ref(props.filters?.area_id || (!props.canViewAllAreas && props.areas?.[0]?.id ? props.areas[0].id : ''));
const filterStatus = ref(props.filters?.status || 'all');
const filterCategory = ref(props.filters?.category || 'all');
const searchQuery = ref(props.filters?.search || '');
const filterOnlyMyTasks = ref(props.filters?.my_tasks || false);
const isLoading = ref(false);

// Filter trigger
function applyFilters() {
    isLoading.value = true;
    router.get('/operational/network-maintenance', {
        date: filterDate.value,
        area_id: filterArea.value || '',
        status: filterStatus.value,
        category: filterCategory.value,
        search: searchQuery.value,
        my_tasks: filterOnlyMyTasks.value ? 1 : 0,
    }, {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => { isLoading.value = false; }
    });
}

function setQuickDate(offsetDays) {
    filterDate.value = getLocalDateString(offsetDays);
    applyFilters();
}

function toggleMyTasks(val) {
    filterOnlyMyTasks.value = val;
    applyFilters();
}

function filterByStatusCard(statusKey) {
    filterStatus.value = filterStatus.value === statusKey ? 'all' : statusKey;
    applyFilters();
}

// Filtered Maintenance List (Instant client-side filter if search text changed quickly)
const currentUserId = computed(() => page.props.auth?.user?.id);
const currentUserName = computed(() => (page.props.auth?.user?.name || '').toLowerCase());

const displayedList = computed(() => {
    return props.maintenanceList || [];
});

// ══════════════════════════════════════════════════════════════════
// MODAL: UPDATE STATUS & LAPORAN KERJA CEPAT
// ══════════════════════════════════════════════════════════════════
const showUpdateModal = ref(false);
const activeMaintenanceItem = ref(null);
const updatePhotoAfterFile = ref(null);
const isSubmitting = ref(false);

const updateForm = ref({
    status: 'completed',
    start_time: '',
    end_time: '',
    optical_power_after: '',
    action_taken: '',
    scheduled_date: '',
});

const isCompressingPhotoAfter = ref(false);
const isUpdateModalMaximized = ref(false);
const updatePhotosAfterFiles = ref([]);
const existingPhotosAfter = ref([]);

function openQuickUpdateModal(item) {
    activeMaintenanceItem.value = item;
    isUpdateModalMaximized.value = false;
    updatePhotosAfterFiles.value = [];
    existingPhotosAfter.value = Array.isArray(item.photo_after_urls)
        ? [...item.photo_after_urls]
        : (item.photo_after ? [item.photo_after] : []);

    updateForm.value = {
        status: item.is_done ? 'completed' : (item.is_in_progress ? 'in_progress' : (item.start_time ? 'in_progress' : (item.status || 'scheduled'))),
        start_time: item.start_time || '',
        end_time: item.end_time || '',
        optical_power_after: item.optical_power_after || '',
        action_taken: item.action_taken || '',
        scheduled_date: item.scheduled_date || filterDate.value,
        replaced_materials: Array.isArray(item.replaced_materials)
            ? item.replaced_materials.map(r => ({
                material_id: r.material_id || '',
                name: r.name || r.material_name || '',
                quantity: parseFloat(r.quantity) || 1,
                unit: r.unit || 'pcs',
                condition: r.condition || 'Rusak',
                notes: r.notes || '',
                is_manual: !r.material_id,
            }))
            : [],
        materials: (item.materials || []).map(m => {
            const prep = parseFloat(m.quantity_prepared) || 0;
            const used = parseFloat(m.quantity_used) || 0;
            const rawRet = (typeof m.quantity_returned !== 'undefined' && m.quantity_returned !== null) ? parseFloat(m.quantity_returned) : null;
            // Cerdas: Jika tiket baru dibuka (used == 0 dan ret == 0), maka sisa otomatis adalah prep (utuh), bukan 0!
            const ret = (rawRet !== null && (used > 0 || rawRet > 0 || prep === 0))
                ? rawRet
                : Math.max(0, parseFloat((prep - used).toFixed(2)));
            const foundMat = (props.materials || []).find(x => x.id == m.material_id);
            return {
                id: m.id,
                material_id: m.material_id,
                name: m.material_name || m.material?.name || m.name || foundMat?.name || 'Material',
                category: m.category || m.material?.category || foundMat?.category || '',
                quantity_prepared: prep,
                quantity_used: used,
                quantity_returned: ret,
                unit: m.unit || m.material?.unit || foundMat?.unit || 'pcs',
                notes: m.notes || '',
            };
        }),
    };
    showUpdateModal.value = true;
}

function addReplacedMaterial() {
    if (!updateForm.value.replaced_materials) {
        updateForm.value.replaced_materials = [];
    }
    updateForm.value.replaced_materials.push({
        material_id: '',
        name: '',
        quantity: 1,
        unit: 'pcs',
        condition: 'Rusak',
        notes: '',
        is_manual: true,
    });
}

function removeReplacedMaterial(idx) {
    if (updateForm.value.replaced_materials) {
        updateForm.value.replaced_materials.splice(idx, 1);
    }
}

function onReplacedMaterialSelect(rep) {
    if (rep.material_id) {
        const mat = (props.materials || []).find(m => m.id == rep.material_id);
        if (mat) {
            rep.name = mat.name;
            rep.unit = mat.unit || 'pcs';
        }
    }
}

function setStartTimeNow() {
    updateForm.value.start_time = getCurrentTimeStr();
}

function setEndTimeNow() {
    const nowStr = getCurrentTimeStr();
    updateForm.value.end_time = nowStr;
    if (!updateForm.value.start_time) {
        updateForm.value.start_time = nowStr;
    }
}

async function handlePhotosAfterUpload(e) {
    const files = Array.from(e.target.files || []);
    if (!files.length) return;

    isCompressingPhotoAfter.value = true;
    try {
        for (const file of files) {
            const res = await compressImage(file, { maxWidth: 1920, maxHeight: 1920, quality: 0.82 });
            updatePhotosAfterFiles.value.push({
                file: res.file,
                preview: res.previewUrl || URL.createObjectURL(res.file),
                size: res.compressedFormatted || formatBytes(res.file.size),
                origSize: res.originalFormatted,
                ratio: res.ratio,
            });
        }
    } catch (err) {
        console.warn('Gagal kompres foto:', err);
        for (const file of files) {
            updatePhotosAfterFiles.value.push({
                file,
                preview: URL.createObjectURL(file),
                size: formatBytes(file.size),
                origSize: formatBytes(file.size),
                ratio: '0%',
            });
        }
    } finally {
        isCompressingPhotoAfter.value = false;
        e.target.value = '';
    }
}

function removeNewPhoto(idx) {
    updatePhotosAfterFiles.value.splice(idx, 1);
}

function removeExistingPhoto(idx) {
    existingPhotosAfter.value.splice(idx, 1);
}

async function submitUpdateMaintenance() {
    if (!activeMaintenanceItem.value) return;
    isSubmitting.value = true;
    try {
        // Tentukan status secara otomatis & cerdas berdasarkan jam pengerjaan
        let resolvedStatus = 'scheduled';
        if (updateForm.value.end_time) {
            resolvedStatus = 'completed';
            if (!updateForm.value.start_time) {
                updateForm.value.start_time = updateForm.value.end_time;
            }
        } else if (updateForm.value.start_time) {
            resolvedStatus = 'in_progress';
        } else if (updateForm.value.scheduled_date && activeMaintenanceItem.value.scheduled_date && updateForm.value.scheduled_date !== activeMaintenanceItem.value.scheduled_date) {
            resolvedStatus = 'rescheduled';
        } else if (activeMaintenanceItem.value.is_done) {
            resolvedStatus = 'completed';
        } else if (activeMaintenanceItem.value.is_in_progress) {
            resolvedStatus = 'in_progress';
        } else {
            resolvedStatus = activeMaintenanceItem.value.status || 'scheduled';
        }
        updateForm.value.status = resolvedStatus;

        const payload = new FormData();
        payload.append('status', updateForm.value.status);
        if (updateForm.value.action_taken) payload.append('action_taken', updateForm.value.action_taken);
        if (updateForm.value.optical_power_after) payload.append('optical_power_after', updateForm.value.optical_power_after);
        if (updateForm.value.start_time) payload.append('start_time', updateForm.value.start_time);
        if (updateForm.value.end_time) payload.append('end_time', updateForm.value.end_time);
        if (updateForm.value.scheduled_date) payload.append('scheduled_date', updateForm.value.scheduled_date);
        
        // Multi photos upload
        updatePhotosAfterFiles.value.forEach((item, idx) => {
            payload.append(`photos_after[${idx}]`, item.file);
        });

        // List foto lama yang dipertahankan
        payload.append('existing_photos_after', JSON.stringify(existingPhotosAfter.value));

        // Update laporan material
        if (updateForm.value.materials && updateForm.value.materials.length > 0) {
            payload.append('materials', JSON.stringify(updateForm.value.materials));
        }

        // Material yang diganti / dicabut di lapangan
        if (updateForm.value.replaced_materials && updateForm.value.replaced_materials.length > 0) {
            const validReplaced = updateForm.value.replaced_materials
                .filter(r => (r.name && r.name.trim()) || r.material_id)
                .map(r => ({
                    material_id: r.material_id || null,
                    name: (r.name || '').trim(),
                    quantity: parseFloat(r.quantity) || 1,
                    unit: r.unit || 'pcs',
                    condition: r.condition || 'Rusak',
                    notes: r.notes || '',
                }));
            payload.append('replaced_materials', JSON.stringify(validReplaced));
        } else {
            payload.append('replaced_materials', JSON.stringify([]));
        }

        const res = await axios.post(`/operational/network-maintenance/${activeMaintenanceItem.value.id}/quick-update`, payload);
        if (res.data && res.data.success) {
            alert('✓ ' + (res.data.message || 'Status berhasil diperbarui!'));
            showUpdateModal.value = false;
            applyFilters();
        } else {
            alert('⚠️ ' + (res.data?.message || 'Gagal memperbarui status.'));
        }
    } catch (err) {
        const msg = err.response?.data?.message || err.message || 'Terjadi kesalahan saat update status.';
        alert('❌ Error: ' + msg);
    } finally {
        isSubmitting.value = false;
    }
}

// ══════════════════════════════════════════════════════════════════
// MODAL: BUAT JADWAL PEMELIHARAAN BARU
// ══════════════════════════════════════════════════════════════════
const showCreateModal = ref(false);
const isCreateModalMaximized = ref(false);
const createPhotoBeforeFile = ref(null);
const showAllAreaTechs = ref(false);

const createForm = ref({
    category: 'perapihan_jalur',
    title: '',
    area_id: '',
    asset_type: 'manual',
    odp_id: '',
    odc_id: '',
    location_name: '',
    scheduled_date: getLocalDateString(0),
    scheduled_time: '09:00',
    priority: 'normal',
    description: '',
    technician_ids: [],
    materials: [],
});

function isGenericTitle(str) {
    if (!str) return true;
    const generics = [
        'Pengecekan & Kebersihan Box ODP',
        'Pengecekan Kabinet & Splitter ODC',
        'Pemeliharaan Jalur Utama (Backbone FO)',
        'Perapihan Jalur & Kabel Kendur',
        'Pemeliharaan Berkala & Rutin',
    ];
    return generics.includes(str) || str.startsWith('Pengecekan & Pemeliharaan ODP') || str.startsWith('Pengecekan Kabinet ODC');
}

function onCategoryChange() {
    if (createForm.value.category === 'pengecekan_odp') {
        createForm.value.asset_type = 'odp';
        if (!createForm.value.title || isGenericTitle(createForm.value.title)) {
            createForm.value.title = 'Pengecekan & Kebersihan Box ODP';
        }
    } else if (createForm.value.category === 'pengecekan_odc') {
        createForm.value.asset_type = 'odc';
        if (!createForm.value.title || isGenericTitle(createForm.value.title)) {
            createForm.value.title = 'Pengecekan Kabinet & Splitter ODC';
        }
    } else if (createForm.value.category === 'pengecekan_jalur_utama') {
        createForm.value.asset_type = 'manual';
        if (!createForm.value.title || isGenericTitle(createForm.value.title)) {
            createForm.value.title = 'Pemeliharaan Jalur Utama (Backbone FO)';
        }
    } else if (createForm.value.category === 'perapihan_jalur') {
        createForm.value.asset_type = 'manual';
        if (!createForm.value.title || isGenericTitle(createForm.value.title)) {
            createForm.value.title = 'Perapihan Jalur & Kabel Kendur';
        }
    } else if (createForm.value.category === 'pemeliharaan_rutin') {
        if (!createForm.value.title || isGenericTitle(createForm.value.title)) {
            createForm.value.title = 'Pemeliharaan Berkala & Rutin';
        }
    }
}

function onOdpChange() {
    if (createForm.value.odp_id) {
        const found = (props.availableOdps || []).find(o => o.id == createForm.value.odp_id);
        if (found) {
            if (!createForm.value.title || isGenericTitle(createForm.value.title)) {
                createForm.value.title = `Pengecekan & Pemeliharaan ODP ${found.name}`;
            }
        }
    }
}

function onOdcChange() {
    if (createForm.value.odc_id) {
        const found = (props.availableOdcs || []).find(c => c.id == createForm.value.odc_id);
        if (found) {
            if (!createForm.value.title || isGenericTitle(createForm.value.title)) {
                createForm.value.title = `Pengecekan Kabinet ODC ${found.name}`;
            }
        }
    }
}

const filteredOdps = computed(() => {
    if (!createForm.value.area_id) return props.availableOdps;
    return props.availableOdps.filter(o => String(o.area_id) === String(createForm.value.area_id));
});

const filteredOdcs = computed(() => {
    if (!createForm.value.area_id) return props.availableOdcs;
    return props.availableOdcs.filter(c => String(c.area_id) === String(createForm.value.area_id));
});

const filteredTechnicians = computed(() => {
    if (!createForm.value.area_id || showAllAreaTechs.value) {
        return props.availableTechnicians;
    }
    return props.availableTechnicians.filter(
        t => String(t.area_id) === String(createForm.value.area_id) || createForm.value.technician_ids.includes(t.id)
    );
});

// Daftar Material Persiapan Gudang (Bekal Petugas)
const availableMaterialItems = computed(() => {
    let items = [];
    const areaId = createForm.value?.area_id || filterArea.value || '';
    const handledMaterialIds = new Set();

    // 1. Ambil dari Order Toko / Restock Area jika ada
    const trxs = props.materialTransactions || [];
    trxs.forEach(trx => {
        if (areaId && trx.area_id && trx.area_id != areaId) return;
        if (trx.items && trx.items.length > 0) {
            trx.items.forEach(item => {
                if (!item.material) return;
                const name = (item.material.name || '').toLowerCase();
                const category = (item.material.category || '').toLowerCase();
                const isRegistered = item.is_registered_to_ont === 1 || item.is_registered_to_ont === true;

                if (!isRegistered && !name.includes('modem') && !category.includes('modem') && !name.includes('ont') && !category.includes('ont')) {
                    let remainingInOrder = typeof item.remaining_quantity !== 'undefined'
                        ? parseFloat(item.remaining_quantity)
                        : parseFloat(item.quantity);

                    let areaStock = null;
                    if (item.material.stocks && areaId) {
                        const stockObj = item.material.stocks.find(s => s.area_id == areaId);
                        if (stockObj) {
                            areaStock = parseFloat(stockObj.stock) || 0;
                        }
                    }

                    let availableQty = remainingInOrder;
                    if (areaStock !== null && areaStock < availableQty) {
                        availableQty = areaStock;
                    }

                    if (availableQty > 0) {
                        handledMaterialIds.add(item.material_id);
                        items.push({
                            unique_key: 'ord-' + item.id,
                            id: item.id,
                            material_id: item.material_id,
                            trx_number: trx.transaction_number,
                            trx_date: trx.date,
                            purpose: trx.purpose,
                            area_name: trx.area_model?.name || trx.area || 'Order Toko Area',
                            name: item.material.name,
                            category: item.material.category,
                            area_stock: availableQty,
                            unit: item.unit || item.material.unit || 'pcs',
                            material: item.material,
                        });
                    }
                }
            });
        }
    });

    // 2. Material dari Inventory Gudang yang sudah di-order per area dan masih ada stok
    const allMaterials = props.materials || [];
    allMaterials.forEach(m => {
        const name = (m.name || '').toLowerCase();
        const category = (m.category || '').toLowerCase();
        if (name.includes('modem') || category.includes('modem') || name.includes('ont') || category.includes('ont')) {
            return;
        }

        let areaStock = 0;
        let hasAreaStock = false;
        if (m.stocks && areaId) {
            const stockObj = m.stocks.find(s => s.area_id == areaId);
            if (stockObj) {
                hasAreaStock = true;
                areaStock = parseFloat(stockObj.stock) || 0;
            }
        }

        if (areaId) {
            if (!hasAreaStock || areaStock <= 0) return;
        } else {
            areaStock = parseFloat(m.stock) || 0;
            if (areaStock <= 0) return;
        }

        if (!handledMaterialIds.has(m.id) && areaStock > 0) {
            items.push({
                unique_key: 'mat-' + m.id,
                id: 'mat-' + m.id,
                material_id: m.id,
                trx_number: '',
                area_name: 'Stok Area Gudang',
                name: m.name,
                category: m.category,
                area_stock: areaStock,
                unit: m.unit || 'pcs',
                material: m,
            });
        }
    });

    return items.filter(item => (parseFloat(item.area_stock) || 0) > 0);
});

const addMaterialRow = () => {
    if (!createForm.value.materials) {
        createForm.value.materials = [];
    }
    createForm.value.materials.push({
        selected_key: '',
        material_transaction_item_id: null,
        material_id: '',
        trx_number: '',
        name: '',
        quantity: 1,
        unit: 'pcs',
        max_stock: null,
        notes: '',
    });
};

const removeMaterialRow = (index) => {
    createForm.value.materials.splice(index, 1);
};

const onMaterialItemChange = (item) => {
    const selectedKey = item.selected_key;
    const selectedOrder = availableMaterialItems.value.find(i => i.unique_key === selectedKey || i.id === selectedKey || i.material_id === selectedKey);
    if (selectedOrder) {
        item.material_id = selectedOrder.material_id;
        item.trx_number = selectedOrder.trx_number || '';
        item.name = selectedOrder.name;
        item.unit = selectedOrder.unit;
        item.max_stock = selectedOrder.area_stock;
        item.material_transaction_item_id = selectedOrder.unique_key?.startsWith('ord-') ? (selectedOrder.id || null) : null;
        
        if (item.quantity && item.quantity > selectedOrder.area_stock) {
            item.quantity = selectedOrder.area_stock;
        } else if (!item.quantity || item.quantity <= 0) {
            item.quantity = 1;
        }
    }
};

const validateMaterialQty = (item) => {
    if (item.max_stock !== undefined && item.max_stock !== null) {
        if (item.quantity > item.max_stock) {
            item.quantity = item.max_stock;
            alert(`Stok tidak mencukupi! Maksimal stok tersedia adalah ${item.max_stock} ${item.unit}`);
        }
    }
};

const onUsedQtyChange = (mat) => {
    const prep = parseFloat(mat.quantity_prepared) || 0;
    const used = parseFloat(mat.quantity_used) || 0;
    mat.quantity_returned = Math.max(0, parseFloat((prep - used).toFixed(2)));
};

const onReturnedQtyChange = (mat) => {
    const prep = parseFloat(mat.quantity_prepared) || 0;
    const ret = parseFloat(mat.quantity_returned) || 0;
    mat.quantity_used = Math.max(0, parseFloat((prep - ret).toFixed(2)));
};

const setMaterialQuick = (mat, mode) => {
    const prep = parseFloat(mat.quantity_prepared) || 0;
    if (mode === 'habis') {
        mat.quantity_used = prep;
        mat.quantity_returned = 0;
    } else if (mode === 'utuh') {
        mat.quantity_used = 0;
        mat.quantity_returned = prep;
    }
};

const isCompressingPhotoBefore = ref(false);
const photoBeforeCompressionInfo = ref(null);

function openCreateModal() {
    createPhotoBeforeFile.value = null;
    photoBeforeCompressionInfo.value = null;
    showAllAreaTechs.value = false;
    isCreateModalMaximized.value = false;
    createForm.value = {
        category: 'perapihan_jalur',
        title: 'Perapihan Jalur & Kabel Kendur',
        area_id: filterArea.value || props.areas?.[0]?.id || '',
        asset_type: 'manual',
        odp_id: '',
        odc_id: '',
        location_name: '',
        scheduled_date: filterDate.value || getLocalDateString(0),
        scheduled_time: getCurrentTimeStr(),
        priority: 'normal',
        description: '',
        technician_ids: [],
        materials: [],
    };
    showCreateModal.value = true;
}

async function handlePhotoBeforeUpload(e) {
    const file = e.target.files?.[0];
    if (!file) {
        createPhotoBeforeFile.value = null;
        photoBeforeCompressionInfo.value = null;
        return;
    }

    isCompressingPhotoBefore.value = true;
    try {
        const res = await compressImage(file, { maxWidth: 1920, maxHeight: 1920, quality: 0.82 });
        createPhotoBeforeFile.value = res.file;
        photoBeforeCompressionInfo.value = res;
    } catch (err) {
        console.warn('Gagal kompres foto sebelum:', err);
        createPhotoBeforeFile.value = file;
    } finally {
        isCompressingPhotoBefore.value = false;
    }
}

function removePhotoBefore() {
    createPhotoBeforeFile.value = null;
    photoBeforeCompressionInfo.value = null;
}

async function submitCreateMaintenance() {
    if (!createForm.value.title) {
        alert('Harap isi judul kegiatan pemeliharaan!');
        return;
    }
    isSubmitting.value = true;
    try {
        const payload = new FormData();
        payload.append('category', createForm.value.category);
        payload.append('title', createForm.value.title);
        payload.append('scheduled_date', createForm.value.scheduled_date);
        if (createForm.value.scheduled_time) payload.append('scheduled_time', createForm.value.scheduled_time);
        if (createForm.value.priority) payload.append('priority', createForm.value.priority);
        if (createForm.value.area_id) payload.append('area_id', createForm.value.area_id);
        if (createForm.value.description) payload.append('description', createForm.value.description);
        
        if (createForm.value.asset_type === 'odp' && createForm.value.odp_id) {
            payload.append('odp_id', createForm.value.odp_id);
        } else if (createForm.value.asset_type === 'odc' && createForm.value.odc_id) {
            payload.append('odc_id', createForm.value.odc_id);
        } else if (createForm.value.location_name) {
            payload.append('location_name', createForm.value.location_name);
        }

        if (createForm.value.technician_ids && createForm.value.technician_ids.length > 0) {
            createForm.value.technician_ids.forEach((id) => {
                payload.append('technician_ids[]', id);
            });
        }

        if (createPhotoBeforeFile.value) {
            payload.append('photo_before', createPhotoBeforeFile.value);
        }

        if (createForm.value.materials && createForm.value.materials.length > 0) {
            payload.append('materials', JSON.stringify(createForm.value.materials));
        }

        const res = await axios.post('/operational/network-maintenance', payload);
        if (res.data && res.data.success) {
            alert('✓ ' + (res.data.message || 'Kegiatan pemeliharaan berhasil ditambahkan!'));
            showCreateModal.value = false;
            applyFilters();
        } else {
            alert('⚠️ ' + (res.data?.message || 'Gagal menambahkan kegiatan.'));
        }
    } catch (err) {
        const msg = err.response?.data?.message || err.message || 'Terjadi kesalahan saat simpan data.';
        alert('❌ Error: ' + msg);
    } finally {
        isSubmitting.value = false;
    }
}

async function deleteMaintenance(item) {
    if (!confirm(`Hapus kegiatan "${item.title}" (${item.maintenance_number})?`)) return;
    try {
        const res = await axios.delete(`/operational/network-maintenance/${item.id}`);
        if (res.data && res.data.success) {
            alert('✓ ' + (res.data.message || 'Kegiatan berhasil dihapus!'));
            applyFilters();
        } else {
            alert('⚠️ ' + (res.data?.message || 'Gagal menghapus kegiatan.'));
        }
    } catch (err) {
        alert('❌ Error: ' + (err.response?.data?.message || err.message));
    }
}

// Category Badge Helper
function getCategoryBadgeClass(category) {
    switch (category) {
        case 'perapihan_jalur':
            return 'bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border-amber-300 dark:border-amber-800';
        case 'pengecekan_odp':
            return 'bg-teal-50 dark:bg-teal-950/60 text-teal-800 dark:text-teal-300 border-teal-300 dark:border-teal-800';
        case 'pengecekan_odc':
            return 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-800 dark:text-indigo-300 border-indigo-300 dark:border-indigo-800';
        case 'pengecekan_jalur_utama':
            return 'bg-rose-50 dark:bg-rose-950/60 text-rose-800 dark:text-rose-300 border-rose-300 dark:border-rose-800';
        default:
            return 'bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-300 border-slate-300 dark:border-slate-700';
    }
}
</script>

<template>
    <AppLayout 
        title="Pemeliharaan Jalur (ODP/ODC)" 
        subtitle="Pusat Pengerjaan & Laporan Perapihan Jalur, ODP, ODC & Kabel FO Lapangan"
    >
        <div class="space-y-3.5 max-w-7xl mx-auto pb-10">
            
            <!-- ═══════════════════════════════════════════════════════════ -->
            <!-- 1. TOP HEADER & PENGATUR TANGGAL / WILAYAH                 -->
            <!-- ═══════════════════════════════════════════════════════════ -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl px-4 py-2.5 border border-slate-200/85 dark:border-slate-800 shadow-2xs transition-all">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                    
                    <!-- Header Info -->
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-slate-800 to-slate-950 dark:from-slate-800 dark:to-slate-900 text-teal-400 flex items-center justify-center shadow-xs ring-1 ring-slate-200/60 dark:ring-slate-700 shrink-0 text-base">
                            🔧
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h1 class="text-sm sm:text-[15px] font-black text-slate-900 dark:text-white tracking-tight truncate">
                                    Pemeliharaan & Perapihan Jalur
                                </h1>
                                <span class="px-2 py-0.5 rounded-full text-[9.5px] font-bold uppercase tracking-wider bg-teal-50 dark:bg-teal-950/70 text-teal-700 dark:text-teal-400 border border-teal-200/80 dark:border-teal-900/50 flex items-center gap-1">
                                    <span class="w-1.5 h-1.5 rounded-full bg-teal-500 animate-ping"></span>
                                    Teknisi Lapangan
                                </span>
                            </div>
                            <p class="text-[11px] font-medium text-slate-500 dark:text-slate-400 truncate">
                                {{ indonesianDate }} · <strong class="text-slate-700 dark:text-slate-200 font-semibold">{{ areas.find(a => a.id === filterArea)?.name || 'Semua Wilayah' }}</strong>
                            </p>
                        </div>
                    </div>

                    <!-- Date & Area Controls -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <!-- Quick Dates -->
                        <div class="inline-flex rounded-xl bg-slate-100 dark:bg-slate-800 p-0.5 text-[11px] font-bold text-slate-600 dark:text-slate-300">
                            <button 
                                @click="setQuickDate(-1)"
                                class="px-2.5 py-1 rounded-lg hover:bg-white dark:hover:bg-slate-700 transition-all cursor-pointer"
                            >
                                Kemarin
                            </button>
                            <button 
                                @click="setQuickDate(0)"
                                class="px-2.5 py-1 rounded-lg transition-all cursor-pointer"
                                :class="filterDate === getLocalDateString(0) ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-2xs' : 'hover:bg-white dark:hover:bg-slate-700'"
                            >
                                Hari Ini
                            </button>
                            <button 
                                @click="setQuickDate(1)"
                                class="px-2.5 py-1 rounded-lg hover:bg-white dark:hover:bg-slate-700 transition-all cursor-pointer"
                            >
                                Besok
                            </button>
                        </div>

                        <!-- Date Picker -->
                        <input 
                            type="date" 
                            v-model="filterDate"
                            @change="applyFilters"
                            class="px-2.5 py-1.5 text-[11px] font-semibold rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 focus:ring-2 focus:ring-teal-500 focus:outline-none"
                        />

                        <!-- Area Selector -->
                        <select 
                            v-model="filterArea"
                            @change="applyFilters"
                            class="px-2.5 py-1.5 text-[11px] font-semibold rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 focus:ring-2 focus:ring-teal-500 focus:outline-none"
                        >
                            <option v-if="canViewAllAreas !== false" value="">🌐 Semua Wilayah / Area</option>
                            <option v-for="area in areas" :key="area.id" :value="area.id">
                                {{ area.name }}
                            </option>
                        </select>

                        <!-- Tombol Tambah Jadwal -->
                        <button
                            v-if="canCreate"
                            type="button"
                            @click="openCreateModal"
                            class="px-3 py-1.5 text-[11px] font-bold rounded-xl bg-slate-900 hover:bg-slate-800 dark:bg-teal-600 dark:hover:bg-teal-500 text-white shadow-xs transition-all cursor-pointer inline-flex items-center gap-1.5 shrink-0"
                        >
                            <span>+</span>
                            <span>Jadwal Jalur Baru</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════════════════ -->
            <!-- 2. STATISTIK CARDS (HORIZONTAL SPLIT-RAIL TELEMETRY)       -->
            <!-- ═══════════════════════════════════════════════════════════ -->
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2">
                
                <!-- Card 1: Total Tugas -->
                <div 
                    @click="filterByStatusCard('all')"
                    class="rounded-xl px-2.5 py-2 border shadow-2xs hover:shadow-sm transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2 min-w-0"
                    :class="filterStatus === 'all' 
                        ? 'bg-slate-900 dark:bg-slate-800 text-white border-slate-800 dark:border-slate-600 ring-1 ring-slate-400/50' 
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-800 hover:border-slate-400'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-slate-500 to-slate-800 dark:from-slate-300 dark:to-slate-500 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 text-sm" :class="filterStatus === 'all' ? 'bg-white/10 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'">📦</div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider leading-none truncate" :class="filterStatus === 'all' ? 'text-slate-300' : 'text-slate-400'">Total Tugas</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black tabular-nums leading-none" :class="filterStatus === 'all' ? 'text-white' : 'text-slate-900 dark:text-white'">{{ summary.total || 0 }}</span>
                            <span class="text-[10px] truncate" :class="filterStatus === 'all' ? 'text-slate-300' : 'text-slate-400'">target hari ini</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-slate-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 2: Sedang Dikerjakan -->
                <div 
                    @click="filterByStatusCard('in_progress')"
                    class="rounded-xl px-2.5 py-2 border shadow-2xs hover:shadow-sm transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2 min-w-0"
                    :class="filterStatus === 'in_progress' 
                        ? 'bg-blue-50/90 dark:bg-blue-950/60 border-blue-500 ring-1 ring-blue-300 text-blue-900 dark:text-blue-100' 
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-800 hover:border-blue-400 text-slate-800 dark:text-white'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-blue-400 to-indigo-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-blue-50 dark:bg-blue-950/70 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0 text-sm relative">
                        🛠️
                        <span class="absolute top-1 right-1 w-1.5 h-1.5 rounded-full bg-blue-500 animate-pulse"></span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Dikerjakan</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black tabular-nums leading-none text-blue-600 dark:text-blue-400">{{ summary.in_progress || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">di lapangan</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-blue-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 3: Selesai -->
                <div 
                    @click="filterByStatusCard('completed')"
                    class="rounded-xl px-2.5 py-2 border shadow-2xs hover:shadow-sm transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2 min-w-0"
                    :class="filterStatus === 'completed' 
                        ? 'bg-emerald-50/90 dark:bg-emerald-950/60 border-emerald-500 ring-1 ring-emerald-300 text-emerald-900 dark:text-emerald-100' 
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-800 hover:border-emerald-400 text-slate-800 dark:text-white'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-emerald-400 to-teal-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/70 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 text-sm">✅</div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Selesai</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black tabular-nums leading-none text-emerald-600 dark:text-emerald-400">{{ summary.done || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">redaman OK</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 4: Pending / Jadwal -->
                <div 
                    @click="filterByStatusCard('scheduled')"
                    class="rounded-xl px-2.5 py-2 border shadow-2xs hover:shadow-sm transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2 min-w-0"
                    :class="filterStatus === 'scheduled' 
                        ? 'bg-amber-50/90 dark:bg-amber-950/60 border-amber-500 ring-1 ring-amber-300 text-amber-900 dark:text-amber-100' 
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-800 hover:border-amber-400 text-slate-800 dark:text-white'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-amber-50 dark:bg-amber-950/70 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 text-sm">⏳</div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Pending / Jadwal</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black tabular-nums leading-none text-amber-600 dark:text-amber-400">{{ summary.pending || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">menunggu</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 5: Tugas Saya -->
                <div 
                    @click="toggleMyTasks(!filterOnlyMyTasks)"
                    class="rounded-xl px-2.5 py-2 border shadow-2xs hover:shadow-sm transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2 min-w-0 col-span-2 sm:col-span-1"
                    :class="filterOnlyMyTasks 
                        ? 'bg-teal-600 text-white border-teal-600 ring-1 ring-teal-300' 
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-800 hover:border-teal-400 text-slate-800 dark:text-white'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full shrink-0 transition-all" :class="filterOnlyMyTasks ? 'bg-white' : 'bg-gradient-to-b from-teal-400 to-cyan-600'"></span>
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 text-sm" :class="filterOnlyMyTasks ? 'bg-white/15 text-white' : 'bg-teal-50 dark:bg-teal-950/70 text-teal-600 dark:text-teal-400'">👤</div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider leading-none truncate" :class="filterOnlyMyTasks ? 'text-teal-100' : 'text-slate-400'">Tugas Saya</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black tabular-nums leading-none" :class="filterOnlyMyTasks ? 'text-white' : 'text-teal-600 dark:text-teal-400'">{{ summary.my_tasks || 0 }}</span>
                            <span class="text-[10px] truncate" :class="filterOnlyMyTasks ? 'text-teal-100' : 'text-slate-400'">{{ filterOnlyMyTasks ? 'difilter' : 'klik filter' }}</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-teal-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

            </div>

            <!-- ═══════════════════════════════════════════════════════════ -->
            <!-- 3. BAR FILTER & PENCARIAN TUGAS                           -->
            <!-- ═══════════════════════════════════════════════════════════ -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl px-3 py-2 border border-slate-200/85 dark:border-slate-800 shadow-2xs flex flex-col md:flex-row items-center justify-between gap-2">
                
                <!-- Tab Mode: Semua vs Tugas Saya -->
                <div class="flex items-center gap-1 p-0.5 bg-slate-100 dark:bg-slate-800 rounded-xl text-[11px] font-bold w-full md:w-auto">
                    <button
                        type="button"
                        @click="toggleMyTasks(false)"
                        class="flex-1 md:flex-none px-3 py-1.5 rounded-lg transition-all cursor-pointer flex items-center justify-center gap-1.5"
                        :class="!filterOnlyMyTasks ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-2xs' : 'text-slate-500 hover:text-slate-800 dark:hover:text-white'"
                    >
                        <span>👥 Semua Tugas</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-200 dark:bg-slate-700 tabular-nums">
                            {{ summary.total || 0 }}
                        </span>
                    </button>
                    <button
                        type="button"
                        @click="toggleMyTasks(true)"
                        class="flex-1 md:flex-none px-3 py-1.5 rounded-lg transition-all cursor-pointer flex items-center justify-center gap-1.5"
                        :class="filterOnlyMyTasks ? 'bg-slate-900 dark:bg-teal-600 text-white shadow-2xs' : 'text-slate-500 hover:text-slate-800 dark:hover:text-white'"
                    >
                        <span>👤 Tugas Saya</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] tabular-nums" :class="filterOnlyMyTasks ? 'bg-white/20' : 'bg-slate-200 dark:bg-slate-700'">
                            {{ summary.my_tasks || 0 }}
                        </span>
                    </button>
                </div>

                <!-- Dropdown Filters & Search Input -->
                <div class="flex flex-wrap items-center gap-1.5 w-full md:w-auto justify-end">
                    <!-- Filter Status -->
                    <select
                        v-model="filterStatus"
                        @change="applyFilters"
                        class="px-2.5 py-1.5 text-[11px] font-semibold rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300"
                    >
                        <option value="all">Status: Semua</option>
                        <option value="active">⚡ Belum Selesai (Aktif)</option>
                        <option value="scheduled">⏳ Pending / Jadwal</option>
                        <option value="in_progress">🛠️ Sedang Dikerjakan</option>
                        <option value="completed">✅ Selesai Dikerjakan</option>
                        <option value="rescheduled">🗓️ Reschedule</option>
                    </select>

                    <!-- Filter Kategori -->
                    <select
                        v-model="filterCategory"
                        @change="applyFilters"
                        class="px-2.5 py-1.5 text-[11px] font-semibold rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300"
                    >
                        <option value="all">Kategori: Semua</option>
                        <option value="perapihan_jalur">🧹 Perapihan Jalur & Kabel</option>
                        <option value="pengecekan_odp">📦 Pengecekan ODP</option>
                        <option value="pengecekan_odc">🗄️ Pengecekan ODC</option>
                        <option value="pengecekan_jalur_utama">⚡ Jalur Utama (Backbone)</option>
                        <option value="pemeliharaan_rutin">🔧 Pemeliharaan Rutin</option>
                    </select>

                    <!-- Search Input -->
                    <div class="relative flex-1 md:w-56">
                        <input
                            type="text"
                            v-model="searchQuery"
                            @keyup.enter="applyFilters"
                            placeholder="Cari MNT, rute, teknisi..."
                            class="w-full pl-8 pr-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-white focus:ring-2 focus:ring-teal-500 focus:outline-none"
                        />
                        <span class="absolute left-2.5 top-2.5 text-xs text-slate-400">🔍</span>
                    </div>
                </div>

            </div>

            <!-- ═══════════════════════════════════════════════════════════ -->
            <!-- 4. LIST CARD PENGERJAAN JALUR (SESUAI DESAIN USER)        -->
            <!-- ═══════════════════════════════════════════════════════════ -->
            <div class="space-y-4">
                
                <!-- State Kosong / Nihil -->
                <div 
                    v-if="displayedList.length === 0" 
                    class="bg-white dark:bg-slate-900 rounded-3xl p-12 text-center border border-slate-200/80 dark:border-slate-800"
                >
                    <div class="w-16 h-16 mx-auto rounded-3xl bg-teal-50 dark:bg-teal-950/50 text-teal-600 dark:text-teal-400 flex items-center justify-center text-3xl mb-3 shadow-inner">
                        🛠️
                    </div>
                    <h3 class="text-base font-bold text-slate-800 dark:text-slate-200">
                        {{ filterOnlyMyTasks ? 'Tidak Ada Tugas Pemeliharaan yang Ditugaskan ke Anda' : 'Nihil Pemeliharaan & Perapihan Jalur' }}
                    </h3>
                    <p class="text-xs text-slate-400 mt-1 max-w-md mx-auto">
                        {{ filterOnlyMyTasks 
                            ? 'Tidak ada pekerjaan ODP, ODC, atau jalur utama yang tercatat untuk Anda pada tanggal dan filter yang dipilih.' 
                            : 'Belum ada jadwal perapihan kabel kendur atau pemeliharaan jalur yang dibuat untuk tanggal ini.' }}
                    </p>
                    <div class="mt-5" v-if="canCreate && !filterOnlyMyTasks">
                        <button
                            type="button"
                            @click="openCreateModal"
                            class="px-5 py-2.5 text-xs font-bold rounded-2xl bg-teal-600 hover:bg-teal-700 text-white shadow-md shadow-teal-600/20 transition-all cursor-pointer inline-flex items-center gap-1.5"
                        >
                            <span>+ Buat Jadwal Jalur Sekarang</span>
                        </button>
                    </div>
                </div>

                <!-- Loop Kartu Tugas Lapangan -->
                <div 
                    v-for="(item, idx) in displayedList" 
                    :key="'mnt-' + item.id"
                    class="bg-white dark:bg-slate-900 rounded-3xl p-5 border border-slate-200/80 dark:border-slate-800 hover:shadow-lg hover:border-teal-300 dark:hover:border-teal-700 transition-all space-y-3.5"
                >
                    <!-- Header Baris Atas: Nomor, Judul, Kategori & Status Badge -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <!-- Nomor Urut Bulat -->
                            <div class="w-7 h-7 rounded-xl bg-teal-100 dark:bg-teal-950/70 text-teal-800 dark:text-teal-300 text-xs font-black flex items-center justify-center shrink-0 mt-0.5">
                                {{ idx + 1 }}
                            </div>

                            <!-- Judul & Kategori -->
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="text-sm md:text-base font-bold text-slate-900 dark:text-white">
                                        {{ item.title }}
                                    </h3>
                                    <!-- Badge Kategori -->
                                    <span 
                                        class="px-2.5 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider border shadow-2xs"
                                        :class="getCategoryBadgeClass(item.category)"
                                    >
                                        {{ item.category_icon || '🛠️' }} {{ item.category_label || item.category }}
                                    </span>
                                    <!-- Badge Prioritas Mendesak -->
                                    <span 
                                        v-if="item.priority === 'urgent' || item.priority === 'high'"
                                        class="px-2 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider bg-rose-50 text-rose-700 border border-rose-200 flex items-center gap-1"
                                    >
                                        🔥 Mendesak
                                    </span>
                                </div>

                                <!-- Nomor MNT & Petugas Bertugas -->
                                <div class="text-xs text-slate-500 dark:text-slate-400 flex items-center gap-2 mt-1 flex-wrap">
                                    <span class="font-mono font-bold text-teal-700 dark:text-teal-400 bg-teal-50 dark:bg-teal-950/50 px-2 py-0.5 rounded-md">
                                        {{ item.maintenance_number }}
                                    </span>
                                    <span>·</span>
                                    <span class="flex items-center gap-1 font-medium text-slate-700 dark:text-slate-300">
                                        <span>👷</span>
                                        <span>{{ item.technicians }}</span>
                                    </span>
                                    <span v-if="item.is_my_task" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-teal-600 text-white">
                                        Tugas Anda
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Status Badge (Kanan Atas) -->
                        <div class="shrink-0">
                            <span 
                                v-if="item.is_done"
                                class="px-3 py-1 rounded-xl text-xs font-bold bg-emerald-50 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-400 border border-emerald-300 dark:border-emerald-800 flex items-center gap-1.5 shadow-2xs"
                            >
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                Selesai
                            </span>
                            <span 
                                v-else-if="item.is_in_progress"
                                class="px-3 py-1 rounded-xl text-xs font-bold bg-blue-50 dark:bg-blue-950/70 text-blue-700 dark:text-blue-400 border border-blue-300 dark:border-blue-800 flex items-center gap-1.5 shadow-2xs animate-pulse"
                            >
                                <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                                Sedang Dikerjakan
                            </span>
                            <span 
                                v-else-if="item.is_rescheduled"
                                class="px-3 py-1 rounded-xl text-xs font-bold bg-purple-50 dark:bg-purple-950/70 text-purple-700 dark:text-purple-400 border border-purple-300 dark:border-purple-800 flex items-center gap-1.5 shadow-2xs"
                            >
                                <span>🗓️</span>
                                Reschedule
                            </span>
                            <span 
                                v-else
                                class="px-3 py-1 rounded-xl text-xs font-bold bg-amber-50 dark:bg-amber-950/70 text-amber-700 dark:text-amber-400 border border-amber-300 dark:border-amber-800 flex items-center gap-1.5 shadow-2xs"
                            >
                                <span>⏳</span>
                                Pending
                            </span>
                        </div>
                    </div>

                    <!-- Kotak Tengah: Wilayah / Lokasi Rute & Waktu Pengerjaan (Identik dengan Screenshot) -->
                    <div class="bg-slate-50/90 dark:bg-slate-800/60 rounded-2xl p-4 border border-slate-100 dark:border-slate-800/80 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        
                        <!-- Kolom Kiri: Wilayah & Lokasi Rute -->
                        <div>
                            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1">
                                WILAYAH / LOKASI RUTE
                            </div>
                            <div class="text-sm font-bold text-slate-800 dark:text-slate-100">
                                {{ item.location }}
                            </div>
                            <div class="text-slate-500 dark:text-slate-400 text-[11px] mt-0.5">
                                ({{ item.area_name }})
                                <span v-if="item.odp && item.odp !== '-'" class="ml-1 text-teal-600 font-mono">ODP: {{ item.odp }}</span>
                                <span v-if="item.odc && item.odc !== '-'" class="ml-1 text-indigo-600 font-mono">ODC: {{ item.odc }}</span>
                            </div>
                        </div>

                        <!-- Kolom Kanan: Waktu / Jadwal Pengerjaan -->
                        <div>
                            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1">
                                WAKTU / JADWAL PENGERJAAN
                            </div>
                            <div class="text-sm font-mono font-bold text-slate-800 dark:text-slate-100">
                                {{ item.duration }}
                            </div>
                            <!-- Hasil Redaman jika ada -->
                            <div v-if="item.optical_power_after" class="mt-1 flex items-center gap-1 text-[11px] font-mono text-emerald-600 dark:text-emerald-400 font-bold">
                                <span>📊 OPM:</span>
                                <span>{{ item.optical_power_after }}</span>
                            </div>
                        </div>

                        <!-- Jika ada Tindakan Lapangan yang dilaporkan -->
                        <div v-if="item.action_taken" class="md:col-span-2 pt-2 border-t border-slate-200/50 dark:border-slate-700/50">
                            <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 block mb-0.5">
                                HASIL TINDAKAN LAPANGAN:
                            </span>
                            <p class="text-xs text-slate-700 dark:text-slate-300 leading-relaxed font-normal">
                                {{ item.action_taken }}
                            </p>
                        </div>

                        <!-- Foto Dokumentasi jika ada -->
                        <div v-if="item.photo_before || item.photo_after" class="md:col-span-2 flex items-center gap-3 pt-2">
                            <div v-if="item.photo_before" class="space-y-1">
                                <span class="text-[10px] font-bold text-slate-400 block">Foto Sebelum:</span>
                                <a :href="item.photo_before" target="_blank" class="block">
                                    <img :src="item.photo_before" class="w-16 h-16 object-cover rounded-xl border border-slate-200 shadow-2xs hover:opacity-90" />
                                </a>
                            </div>
                            <div v-if="item.photo_after" class="space-y-1">
                                <span class="text-[10px] font-bold text-teal-600 block">Foto Sesudah:</span>
                                <a :href="item.photo_after" target="_blank" class="block">
                                    <img :src="item.photo_after" class="w-16 h-16 object-cover rounded-xl border border-teal-300 shadow-2xs hover:opacity-90" />
                                </a>
                            </div>
                        </div>

                        <!-- Persiapan Bekal & Pemakaian Material Petugas -->
                                                <!-- Material yang Diganti / Dicabut (Retur Gudang) -->
                        <div v-if="item.replaced_materials && item.replaced_materials.length > 0" class="md:col-span-2 p-2.5 rounded-xl bg-rose-50/60 dark:bg-rose-950/30 border border-rose-200/80 dark:border-rose-900/50 space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="text-[10px] font-black uppercase tracking-wider text-rose-800 dark:text-rose-300 flex items-center gap-1">
                                    🔄 Material Diganti / Dicabut (Retur Gudang)
                                </span>
                                <span class="text-[10px] font-medium text-rose-700 dark:text-rose-400">
                                    {{ item.replaced_materials.length }} Item
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-1.5 pt-0.5">
                                <div v-for="(rm, rmIdx) in item.replaced_materials" :key="'rep-card-' + rmIdx" class="inline-flex items-center gap-1 text-[11px] bg-white dark:bg-slate-900 px-2 py-0.5 rounded-md border border-rose-200 dark:border-slate-700 text-slate-800 dark:text-slate-200 shadow-2xs">
                                    <span class="font-bold text-rose-600 dark:text-rose-400">{{ rm.name || rm.material_name }}:</span>
                                    <span class="font-mono font-semibold">{{ rm.quantity }} {{ rm.unit }}</span>
                                    <span class="text-[9px] px-1.5 py-0.5 rounded font-bold" :class="rm.condition === 'Layak Pakai' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'">
                                        {{ rm.condition || 'Rusak' }}
                                    </span>
                                    <span v-if="rm.notes" class="text-[10px] text-slate-500 italic">({{ rm.notes }})</span>
                                </div>
                            </div>
                        </div>

                        <div v-if="item.materials && item.materials.length > 0" class="md:col-span-2 p-2.5 rounded-xl bg-amber-50/60 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-900/50 space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="text-[10px] font-black uppercase tracking-wider text-amber-800 dark:text-amber-300 flex items-center gap-1">
                                    📦 Bekal & Pemakaian Material Petugas
                                </span>
                                <span class="text-[10px] font-medium text-amber-700 dark:text-amber-400">
                                    {{ item.materials.length }} Item
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-1.5 pt-0.5">
                                <div v-for="mat in item.materials" :key="mat.id" class="inline-flex items-center gap-1 text-[11px] bg-white dark:bg-slate-900 px-2 py-0.5 rounded-md border border-amber-200 dark:border-slate-700 text-slate-800 dark:text-slate-200 shadow-2xs">
                                    <span class="font-bold text-amber-600 dark:text-amber-400">{{ mat.material?.name || mat.name || 'Material' }}:</span>
                                    <span class="font-mono font-semibold">{{ mat.quantity_prepared }} {{ mat.unit }}</span>
                                    <span v-if="parseFloat(mat.quantity_used) > 0" class="text-[10px] text-emerald-600 dark:text-emerald-400 font-semibold">(Pakai: {{ mat.quantity_used }})</span>
                                    <span v-if="parseFloat(mat.quantity_returned) > 0" class="text-[10px] text-blue-600 dark:text-blue-400 font-semibold">(Kembali: {{ mat.quantity_returned }})</span>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Baris Bawah: Tombol Aksi Update & Hapus -->
                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            @click="openQuickUpdateModal(item)"
                            class="px-4 py-2 text-xs font-bold rounded-xl bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300 hover:bg-teal-600 hover:text-white border border-teal-200 dark:border-teal-800 transition-all flex items-center gap-1.5 cursor-pointer shadow-2xs"
                        >
                            <span>📝</span>
                            <span>Update Status / Laporan</span>
                        </button>
                        
                        <button
                            v-if="canDelete"
                            type="button"
                            @click="deleteMaintenance(item)"
                            title="Hapus Kegiatan"
                            class="p-2 text-xs font-bold rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-all cursor-pointer"
                        >
                            🗑️
                        </button>
                    </div>

                </div>

            </div>

        </div>

        <!-- ═══════════════════════════════════════════════════════════ -->
        <!-- MODAL: UPDATE STATUS & LAPORAN KERJA CEPAT                -->
        <!-- ═══════════════════════════════════════════════════════════ -->
        <div 
            v-if="showUpdateModal && activeMaintenanceItem" 
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 overflow-y-auto"
            @click.self="showUpdateModal = false"
        >
            <div 
                :class="isUpdateModalMaximized ? 'max-w-4xl sm:max-w-5xl w-full h-[95vh]' : 'max-w-lg w-full max-h-[92vh]'"
                class="bg-white dark:bg-slate-900 rounded-3xl flex flex-col shadow-2xl border border-slate-200 dark:border-slate-800 my-auto animate-in fade-in zoom-in-95 duration-200 overflow-hidden transition-all"
            >
                
                <!-- Modal Header (Pinned) -->
                <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800 shrink-0">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-2xl bg-teal-500 text-white flex items-center justify-center font-bold text-lg shadow-sm">
                            📝
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Update Status & Laporan Hasil Kerja</h3>
                            <p class="text-[11px] text-slate-400 font-mono">{{ activeMaintenanceItem.maintenance_number }} · {{ activeMaintenanceItem.title }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <!-- Tombol Perbesar / Perkecil Form -->
                        <button 
                            type="button"
                            @click="isUpdateModalMaximized = !isUpdateModalMaximized"
                            class="p-2 rounded-xl text-slate-400 hover:text-teal-600 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                            :title="isUpdateModalMaximized ? 'Perkecil Ukuran Form' : 'Perbesar Ukuran Form'"
                        >
                            <svg v-if="!isUpdateModalMaximized" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-5h-4m4 0v4m0-4l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                            </svg>
                            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9L4 4m0 0v4m0-4h4m6 5l5-5m0 0v4m0-4h-4M9 15l-5 5m0 0v-4m0 4h4m6-5l5 5m0 0v-4m0 4h-4" />
                            </svg>
                        </button>
                        <button 
                            type="button"
                            @click="showUpdateModal = false"
                            class="p-2 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                            title="Tutup Form"
                        >
                            ✕
                        </button>
                    </div>
                </div>

                <form @submit.prevent="submitUpdateMaintenance" class="flex flex-col min-h-0 flex-1 overflow-hidden">
                    <div class="p-6 space-y-4 overflow-y-auto flex-1 overscroll-contain">

                        <!-- Info Target & Petugas -->
                        <div class="p-3 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-100 dark:border-slate-800 text-xs space-y-1.5">
                            <div class="flex items-center justify-between">
                                <span class="text-slate-400">Target & Wilayah:</span>
                                <span class="font-bold text-teal-600 dark:text-teal-400 font-mono">
                                    {{ activeMaintenanceItem.category_icon || '🛠️' }} {{ activeMaintenanceItem.location }} ({{ activeMaintenanceItem.area_name }})
                                </span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-400">Petugas Ditugaskan:</span>
                                <span class="font-semibold text-slate-700 dark:text-slate-200">👷 {{ activeMaintenanceItem.technicians }}</span>
                            </div>
                        </div>
                    
                    <!-- Jam Mulai Pengerjaan -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-xs font-bold text-slate-700 dark:text-slate-300 flex items-center gap-1">
                                <span>⏱️</span>
                                <span>Jam Mulai Pengerjaan:</span>
                            </label>
                            <button 
                                type="button" 
                                @click="setStartTimeNow" 
                                class="text-[10px] text-teal-600 dark:text-teal-400 hover:underline font-semibold flex items-center gap-0.5 cursor-pointer"
                            >
                                ⏱️ Sekarang
                            </button>
                        </div>
                        <input
                            type="time"
                            v-model="updateForm.start_time"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white font-mono"
                        />
                        <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-1 italic">
                            * Status otomatis menjadi <b>Sedang Dikerjakan</b> saat jam mulai terisi.
                        </p>
                    </div>

                    <!-- Opsi Pindahkan Jadwal / Reschedule (Opsional) -->
                    <details class="text-xs group">
                        <summary class="cursor-pointer text-[11px] text-purple-600 dark:text-purple-400 hover:underline font-semibold select-none flex items-center gap-1 list-none">
                            <span>🗓️</span>
                            <span>Pindahkan Tanggal Jadwal / Reschedule (Opsional)</span>
                        </summary>
                        <div class="pt-2 pl-3 border-l-2 border-purple-300 dark:border-purple-700 mt-1">
                            <label class="block text-[10px] font-bold text-purple-700 dark:text-purple-300 mb-1">
                                Tanggal Pelaksanaan Baru:
                            </label>
                            <input
                                type="date"
                                v-model="updateForm.scheduled_date"
                                class="w-full px-2.5 py-1.5 text-xs rounded-xl bg-purple-50/50 dark:bg-slate-800 border border-purple-300 dark:border-purple-700 text-slate-900 dark:text-white"
                            />
                        </div>
                    </details>

                    <!-- 3. Redaman Optik (OPM dBm) -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Pengukuran Redaman Optik (OPM dBm) (Opsional):
                        </label>
                        <input
                            type="text"
                            v-model="updateForm.optical_power_after"
                            placeholder="Contoh: -18.4 dBm (Normal)"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white font-mono"
                        />
                    </div>

                    <!-- 4. Tindakan & Hasil Pengerjaan -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Tindakan Lapangan / Hasil Pekerjaan:
                        </label>
                        <textarea
                            v-model="updateForm.action_taken"
                            rows="3"
                            placeholder="Kabel kendur telah dirapikan dan diikat slack di tiang 14. ODP telah dibersihkan dan konektor dipastikan kencang."
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white focus:ring-2 focus:ring-teal-500 focus:outline-none"
                        ></textarea>
                    </div>

                    <!-- Laporan Pemakaian Material Lapangan (Cerdas & Sempurna) -->
                    <div v-if="updateForm.materials && updateForm.materials.length > 0" class="space-y-2 p-3.5 rounded-2xl bg-amber-50/50 dark:bg-amber-950/20 border border-amber-200/80 dark:border-amber-900/50">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-bold text-amber-800 dark:text-amber-300 uppercase flex items-center gap-1.5">
                                <span>📦</span>
                                <span>Laporan Pemakaian Material Lapangan</span>
                            </label>
                            <span class="text-[10px] text-amber-600 dark:text-amber-400 font-medium">Sisa otomatis dikembalikan ke gudang</span>
                        </div>

                        <div class="space-y-3 pt-1">
                            <div v-for="(mat, idx) in updateForm.materials" :key="idx" class="p-3 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 space-y-2 text-xs shadow-2xs">
                                <div class="flex items-center justify-between flex-wrap gap-2 pb-1.5 border-b border-slate-100 dark:border-slate-800">
                                    <div class="flex items-center gap-2">
                                        <span class="font-black text-slate-900 dark:text-slate-100 text-xs sm:text-sm">
                                            {{ mat.name || mat.material_name || 'Material' }}
                                        </span>
                                        <span v-if="mat.category" class="text-[10px] px-2 py-0.5 rounded-md bg-amber-100 dark:bg-amber-950/80 text-amber-800 dark:text-amber-300 font-bold uppercase border border-amber-200 dark:border-amber-800">
                                            {{ mat.category }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-600 dark:text-slate-400 bg-amber-50 dark:bg-amber-950/40 px-2.5 py-1 rounded-lg border border-amber-200/80 dark:border-amber-800 font-medium">
                                        Bekal Awal: <strong class="text-amber-800 dark:text-amber-400 font-mono font-black">{{ mat.quantity_prepared }} {{ mat.unit }}</strong>
                                    </div>
                                </div>

                                <!-- Tombol Pintar Cepat -->
                                <div class="flex items-center gap-2 pt-0.5">
                                    <button 
                                        type="button" 
                                        @click="setMaterialQuick(mat, 'habis')" 
                                        class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 cursor-pointer transition shadow-2xs"
                                        title="Semua bekal terpakai di lapangan"
                                    >
                                        ⚡ Habis Terpakai
                                    </button>
                                    <button 
                                        type="button" 
                                        @click="setMaterialQuick(mat, 'utuh')" 
                                        class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-blue-50 hover:bg-blue-100 dark:bg-blue-950/40 dark:hover:bg-blue-900/60 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800 cursor-pointer transition shadow-2xs"
                                        title="Material tidak jadi terpakai dan kembali utuh ke gudang"
                                    >
                                        🔄 Tidak Terpakai (Utuh)
                                    </button>
                                </div>

                                <div class="grid grid-cols-2 gap-2 pt-1">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-0.5">Jumlah Terpakai:</label>
                                        <div class="flex items-center gap-1">
                                            <input 
                                                type="number" 
                                                step="0.01" 
                                                min="0" 
                                                v-model.number="mat.quantity_used" 
                                                @input="onUsedQtyChange(mat)"
                                                class="w-full px-2.5 py-1.5 text-xs font-black rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-emerald-700 dark:text-emerald-400"
                                            />
                                            <span class="text-[11px] font-bold text-slate-400 shrink-0">{{ mat.unit }}</span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-0.5">Sisa Kembali ke Gudang:</label>
                                        <div class="flex items-center gap-1">
                                            <input 
                                                type="number" 
                                                step="0.01" 
                                                min="0" 
                                                v-model.number="mat.quantity_returned" 
                                                @input="onReturnedQtyChange(mat)"
                                                class="w-full px-2.5 py-1.5 text-xs font-black rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-blue-700 dark:text-blue-400"
                                            />
                                            <span class="text-[11px] font-bold text-slate-400 shrink-0">{{ mat.unit }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                                        <!-- Material Yang Diganti / Dicabut di Lapangan (Ketik Manual / Katalog -> Serah Terima & Retur) -->
                    <div class="space-y-3 p-3.5 rounded-2xl bg-rose-50/40 dark:bg-rose-950/20 border border-rose-200/80 dark:border-rose-900/50">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div>
                                <label class="block text-xs font-bold text-rose-800 dark:text-rose-300 uppercase flex items-center gap-1.5">
                                    <span>🔄</span>
                                    <span>Material Yang Diganti / Dicabut di Lapangan</span>
                                </label>
                                <p class="text-[10px] text-rose-600 dark:text-rose-400 font-medium mt-0.5">
                                    Ketik manual atau pilih katalog. Otomatis masuk ke Serah Terima &amp; Retur Gudang.
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="addReplacedMaterial"
                                class="px-2.5 py-1 rounded-lg text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white flex items-center gap-1 shadow-sm transition cursor-pointer"
                            >
                                <span>+</span>
                                <span>Tambah Material Diganti</span>
                            </button>
                        </div>

                        <!-- Empty state -->
                        <div v-if="!updateForm.replaced_materials || updateForm.replaced_materials.length === 0" class="p-3 text-center border border-dashed border-rose-200 dark:border-rose-900/60 rounded-xl bg-white/60 dark:bg-slate-900/40 text-[11px] text-slate-500 dark:text-slate-400">
                            Tidak ada material yang diganti/dicabut di lapangan. Klik tombol di atas jika ada kabel putus, modem rusak, atau perangkat yang ditarik.
                        </div>

                        <!-- List Material Diganti -->
                        <div v-else class="space-y-2.5">
                            <div
                                v-for="(rep, rIdx) in updateForm.replaced_materials"
                                :key="'rep-' + rIdx"
                                class="p-3 rounded-xl bg-white dark:bg-slate-900 border border-rose-200/90 dark:border-rose-900/60 space-y-2 text-xs shadow-2xs"
                            >
                                <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-100 dark:border-slate-800">
                                    <div class="flex items-center gap-2">
                                        <span class="w-5 h-5 rounded-full bg-rose-100 dark:bg-rose-950/80 text-rose-700 dark:text-rose-300 font-black text-[10px] flex items-center justify-center">
                                            #{{ rIdx + 1 }}
                                        </span>
                                        <span class="font-bold text-slate-800 dark:text-slate-200 text-xs">
                                            Barang Tarikan / Penggantian Lapangan
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <!-- Switch Ketik Manual vs Pilih Katalog -->
                                        <button
                                            type="button"
                                            @click="rep.is_manual = !rep.is_manual; if (rep.is_manual) { rep.material_id = ''; } else { rep.name = ''; }"
                                            class="px-2 py-0.5 rounded text-[10px] font-bold transition cursor-pointer border"
                                            :class="rep.is_manual 
                                                ? 'bg-amber-50 border-amber-300 text-amber-800 dark:bg-amber-950/50 dark:border-amber-700 dark:text-amber-300' 
                                                : 'bg-indigo-50 border-indigo-300 text-indigo-800 dark:bg-indigo-950/50 dark:border-indigo-700 dark:text-indigo-300'"
                                        >
                                            {{ rep.is_manual ? '✍️ Mode: Ketik Manual' : '📦 Mode: Pilih Katalog' }}
                                        </button>
                                        <!-- Hapus Baris -->
                                        <button
                                            type="button"
                                            @click="removeReplacedMaterial(rIdx)"
                                            class="p-1 rounded text-rose-600 hover:text-rose-800 hover:bg-rose-50 dark:hover:bg-rose-950/50 cursor-pointer"
                                            title="Hapus baris ini"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>

                                <!-- Input Nama Barang -->
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                                    <div class="sm:col-span-7">
                                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-0.5">
                                            Nama Material / Barang Diganti:
                                        </label>
                                        <div v-if="rep.is_manual">
                                            <input
                                                type="text"
                                                v-model="rep.name"
                                                placeholder="Ketik manual: Contoh Kabel Dropcore Bekas, Modem Rusak..."
                                                class="w-full px-2.5 py-1.5 rounded-lg border border-rose-300 dark:border-rose-700 bg-rose-50/30 dark:bg-slate-800 text-slate-800 dark:text-white font-medium text-xs focus:ring-1 focus:ring-rose-500"
                                            />
                                        </div>
                                        <div v-else>
                                            <select
                                                v-model="rep.material_id"
                                                @change="onReplacedMaterialSelect(rep)"
                                                class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-white text-xs focus:ring-1 focus:ring-rose-500"
                                            >
                                                <option value="">-- Pilih dari Katalog Material --</option>
                                                <option v-for="mat in (props.materials || [])" :key="mat.id" :value="mat.id">
                                                    {{ mat.name }} ({{ mat.unit || 'pcs' }})
                                                </option>
                                            </select>
                                        </div>
                                    </div>

                                    <!-- Jumlah & Satuan -->
                                    <div class="sm:col-span-5 grid grid-cols-2 gap-1.5">
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-0.5">
                                                Jumlah:
                                            </label>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                v-model.number="rep.quantity"
                                                class="w-full px-2 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-white font-bold text-xs"
                                            />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-0.5">
                                                Satuan:
                                            </label>
                                            <input
                                                type="text"
                                                v-model="rep.unit"
                                                placeholder="pcs / meter"
                                                class="w-full px-2 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-white text-xs font-semibold"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <!-- Kondisi Barang & Keterangan / Catatan -->
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 pt-1 border-t border-slate-100 dark:border-slate-800/80">
                                    <div class="sm:col-span-4">
                                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-0.5">
                                            Kondisi Fisik:
                                        </label>
                                        <select
                                            v-model="rep.condition"
                                            class="w-full px-2 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs font-bold"
                                            :class="{
                                                'text-rose-600 dark:text-rose-400': rep.condition === 'Rusak',
                                                'text-amber-600 dark:text-amber-400': rep.condition === 'Tidak Layak',
                                                'text-emerald-600 dark:text-emerald-400': rep.condition === 'Layak Pakai',
                                            }"
                                        >
                                            <option value="Rusak">❌ Rusak (Default)</option>
                                            <option value="Tidak Layak">⚠️ Tidak Layak Pakai</option>
                                            <option value="Layak Pakai">✅ Layak Pakai (Bisa Re-use)</option>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-8">
                                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-0.5">
                                            Keterangan Lapangan / Penyebab Diganti:
                                        </label>
                                        <input
                                            type="text"
                                            v-model="rep.notes"
                                            placeholder="Contoh: Putus terlindas truk / Meleleh / Rusak sambaran petir"
                                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-white text-xs"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 5. Upload Foto Sesudah / Dokumentasi (Bisa Lebih Dari 1 & Auto Kompres Cerdas) -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
                                <span>📸</span>
                                <span>Upload Foto Dokumentasi Lapangan (Opsional):</span>
                            </label>
                            <span class="text-[10px] font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded-full border border-emerald-300 dark:border-emerald-700">
                                ⚡ Multi-Foto & Auto-Kompres Aktif
                            </span>
                        </div>

                        <!-- Indikator Sedang Mengompres -->
                        <div v-if="isCompressingPhotoAfter" class="p-3 rounded-xl bg-teal-50 dark:bg-teal-950/40 border border-teal-200 dark:border-teal-800 text-xs text-teal-800 dark:text-teal-300 flex items-center gap-2">
                            <svg class="w-4 h-4 animate-spin shrink-0 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span class="font-medium">Mengompres ukuran dan resolusi foto secara otomatis...</span>
                        </div>

                        <!-- Daftar Foto Terpilih / Preview Grid -->
                        <div v-if="existingPhotosAfter.length > 0 || updatePhotosAfterFiles.length > 0" class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                            <!-- Foto Lama dari Server -->
                            <div 
                                v-for="(pUrl, pIdx) in existingPhotosAfter" 
                                :key="'exist-photo-' + pIdx" 
                                class="relative group rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 aspect-video bg-slate-100 dark:bg-slate-800"
                            >
                                <img :src="pUrl" class="w-full h-full object-cover" />
                                <span class="absolute top-1 left-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-900/70 text-white">
                                    Foto {{ pIdx + 1 }}
                                </span>
                                <button 
                                    type="button" 
                                    @click="removeExistingPhoto(pIdx)" 
                                    class="absolute top-1 right-1 w-6 h-6 rounded-full bg-rose-600 text-white flex items-center justify-center text-xs font-bold shadow-md hover:bg-rose-700 cursor-pointer"
                                    title="Hapus foto ini"
                                >
                                    ✕
                                </button>
                            </div>

                            <!-- Foto Baru yang Diunggah -->
                            <div 
                                v-for="(nPhoto, nIdx) in updatePhotosAfterFiles" 
                                :key="'new-photo-' + nIdx" 
                                class="relative group rounded-xl overflow-hidden border-2 border-emerald-400 dark:border-emerald-600 aspect-video bg-slate-100 dark:bg-slate-800"
                            >
                                <img :src="nPhoto.preview" class="w-full h-full object-cover" />
                                <div class="absolute bottom-0 inset-x-0 bg-slate-900/80 px-1.5 py-0.5 flex items-center justify-between text-[9px] text-white">
                                    <span class="truncate font-semibold">{{ nPhoto.file.name }}</span>
                                    <span class="font-bold text-emerald-400">{{ nPhoto.size }}</span>
                                </div>
                                <button 
                                    type="button" 
                                    @click="removeNewPhoto(nIdx)" 
                                    class="absolute top-1 right-1 w-6 h-6 rounded-full bg-rose-600 text-white flex items-center justify-center text-xs font-bold shadow-md hover:bg-rose-700 cursor-pointer"
                                    title="Batalkan foto ini"
                                >
                                    ✕
                                </button>
                            </div>
                        </div>

                        <!-- Input File Multi (Bisa Pilih Banyak Foto Sekaligus atau Bertahap) -->
                        <div>
                            <label class="flex items-center justify-center gap-2 p-3 rounded-2xl border-2 border-dashed border-teal-300 dark:border-teal-700 hover:border-teal-500 bg-teal-50/30 dark:bg-teal-950/20 hover:bg-teal-50/60 transition cursor-pointer">
                                <input
                                    type="file"
                                    multiple
                                    accept="image/*"
                                    @change="handlePhotosAfterUpload"
                                    class="sr-only"
                                />
                                <span class="text-teal-600 dark:text-teal-400 font-bold text-lg">📷</span>
                                <span class="text-xs font-bold text-teal-800 dark:text-teal-300">
                                    + Tambah Foto Dokumentasi Lapangan (Bisa Lebih Dari 1)
                                </span>
                            </label>
                            <p class="text-[10px] text-slate-400 mt-1">
                                Mendukung multi-foto sekaligus. Tiap foto kamera HP otomatis dikompres ke ~200-350KB agar upload instan tanpa menguras kuota.
                            </p>
                        </div>
                    </div>

                    <!-- Jam Selesai Pengerjaan (Pindah di Bawah Sesuai Permintaan) -->
                    <div class="p-3.5 bg-teal-50/50 dark:bg-teal-950/20 border border-teal-200/80 dark:border-teal-900/50 rounded-2xl">
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="text-xs font-bold text-teal-900 dark:text-teal-300 flex items-center gap-1.5 uppercase">
                                <span>🏁</span>
                                <span>Jam Selesai Pengerjaan:</span>
                            </label>
                            <button 
                                type="button" 
                                @click="setEndTimeNow" 
                                class="text-xs text-teal-700 dark:text-teal-300 hover:underline font-bold flex items-center gap-1 cursor-pointer bg-white dark:bg-slate-800 px-2.5 py-1 rounded-lg border border-teal-200 dark:border-teal-700 shadow-2xs"
                            >
                                ⏱️ Set Jam Sekarang
                            </button>
                        </div>
                        <input
                            type="time"
                            v-model="updateForm.end_time"
                            class="w-full px-3 py-2 text-sm font-black rounded-xl bg-white dark:bg-slate-800 border border-teal-300 dark:border-teal-700 text-teal-950 dark:text-white font-mono"
                        />
                        <p class="text-[10px] text-teal-700 dark:text-teal-400 mt-1 italic">
                            * Isi jam selesai untuk menyelesaikan kegiatan (Status otomatis menjadi <b>Selesai Dikerjakan</b>).
                        </p>
                    </div>

                    </div>

                    <!-- Modal Actions (Pinned) -->
                    <div class="flex items-center justify-end gap-2 px-6 py-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-900/90 shrink-0">
                        <button
                            type="button"
                            @click="showUpdateModal = false"
                            class="px-4 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition-all cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="px-5 py-2 text-xs font-bold text-white bg-teal-600 hover:bg-teal-700 disabled:opacity-50 rounded-xl transition-all flex items-center gap-2 shadow-md shadow-teal-600/20 cursor-pointer"
                        >
                            <svg v-if="isSubmitting" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <span>{{ isSubmitting ? 'Menyimpan...' : (updateForm.end_time ? 'Simpan & Selesai ✅' : (updateForm.start_time ? 'Simpan Progres Lapangan 🛠️' : 'Simpan Update 🚀')) }}</span>
                        </button>
                    </div>

                </form>

            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════════ -->
        <!-- MODAL: BUAT JADWAL PEMELIHARAAN BARU                      -->
        <!-- ═══════════════════════════════════════════════════════════ -->
        <div 
            v-if="showCreateModal" 
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 overflow-y-auto"
            @click.self="showCreateModal = false"
        >
            <div 
                class="bg-white dark:bg-slate-900 rounded-3xl w-full flex flex-col shadow-2xl border border-slate-200 dark:border-slate-800 my-auto animate-in fade-in zoom-in-95 duration-200 overflow-hidden transition-all"
                :class="isCreateModalMaximized ? 'max-w-5xl h-[95vh]' : 'max-w-2xl max-h-[92vh]'"
            >
                
                <!-- Fixed Header (Pinned at Top) -->
                <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800 shrink-0">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-2xl bg-teal-600 text-white flex items-center justify-center font-bold text-lg shadow-sm">
                            🔧
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white !text-slate-900 dark:!text-white">Jadwal Pemeliharaan & Jalur Baru</h3>
                            <p class="text-[11px] text-slate-400">Mandiri tanpa harus lewat tiket PGS/PGK/PGJ</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1">
                        <button 
                            type="button"
                            @click="isCreateModalMaximized = !isCreateModalMaximized"
                            class="p-2 rounded-xl text-slate-400 hover:text-teal-600 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                            :title="isCreateModalMaximized ? 'Perkecil Ukuran Form' : 'Perbesar Ukuran Form'"
                        >
                            <svg v-if="!isCreateModalMaximized" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-5h-4m4 0v4m0-4l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                            </svg>
                            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9L4 4m0 0v4m0-4h4m6 5l5-5m0 0v4m0-4h-4M9 15l-5 5m0 0v-4m0 4h4m6-5l5 5m0 0v-4m0 4h-4" />
                            </svg>
                        </button>
                        <button 
                            type="button"
                            @click="showCreateModal = false"
                            class="p-2 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                            title="Tutup Form"
                        >
                            ✕
                        </button>
                    </div>
                </div>

                <form @submit.prevent="submitCreateMaintenance" class="flex flex-col min-h-0 flex-1 overflow-hidden">
                    <div class="p-6 space-y-3.5 overflow-y-auto flex-1 overscroll-contain">
                    
                    <!-- Kategori -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Kategori Pemeliharaan:
                        </label>
                        <select
                            v-model="createForm.category"
                            @change="onCategoryChange"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                        >
                            <option value="perapihan_jalur">🧹 Perapihan Jalur & Kabel Kendur</option>
                            <option value="pengecekan_odp">📦 Pengecekan & Kebersihan Box ODP</option>
                            <option value="pengecekan_odc">🗄️ Pengecekan Kabinet & Splitter ODC</option>
                            <option value="pengecekan_jalur_utama">⚡ Pemeliharaan Jalur Utama (Backbone FO)</option>
                            <option value="pemeliharaan_rutin">🔧 Pemeliharaan Berkala & Rutin</option>
                        </select>
                    </div>

                    <!-- Judul Kegiatan -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Judul / Nama Pekerjaan: *
                        </label>
                        <input
                            type="text"
                            v-model="createForm.title"
                            required
                            placeholder="Contoh: Perapihan Kabel Kendur Jl. Raya Sukabumi"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                        />
                    </div>

                    <!-- Wilayah -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Wilayah / Area:
                        </label>
                        <select
                            v-model="createForm.area_id"
                            @change="createForm.odp_id = ''; createForm.odc_id = '';"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                        >
                            <option value="">Pilih Wilayah</option>
                            <option v-for="area in areas" :key="area.id" :value="area.id">
                                {{ area.name }}
                            </option>
                        </select>
                    </div>

                    <!-- Target Aset / Lokasi -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Target Aset / Lokasi:
                        </label>
                        <div class="grid grid-cols-3 gap-2 mb-2">
                            <button
                                type="button"
                                @click="createForm.asset_type = 'manual'"
                                class="p-2 text-xs font-bold rounded-xl border text-center transition-all cursor-pointer"
                                :class="createForm.asset_type === 'manual' ? 'bg-teal-50 dark:bg-teal-950/50 border-teal-500 text-teal-800 dark:text-teal-300' : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800'"
                            >
                                📍 Rute Jalan
                            </button>
                            <button
                                type="button"
                                @click="createForm.asset_type = 'odp'"
                                class="p-2 text-xs font-bold rounded-xl border text-center transition-all cursor-pointer"
                                :class="createForm.asset_type === 'odp' ? 'bg-teal-50 dark:bg-teal-950/50 border-teal-500 text-teal-800 dark:text-teal-300' : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800'"
                            >
                                📦 Box ODP
                            </button>
                            <button
                                type="button"
                                @click="createForm.asset_type = 'odc'"
                                class="p-2 text-xs font-bold rounded-xl border text-center transition-all cursor-pointer"
                                :class="createForm.asset_type === 'odc' ? 'bg-teal-50 dark:bg-teal-950/50 border-teal-500 text-teal-800 dark:text-teal-300' : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800'"
                            >
                                🗄️ Kabinet ODC
                            </button>
                        </div>

                        <!-- Manual Location Name -->
                        <div v-if="createForm.asset_type === 'manual'">
                            <input
                                type="text"
                                v-model="createForm.location_name"
                                placeholder="Ketik nama jalan / patokan rute (contoh: Depan Ruko Blok C)"
                                class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                            />
                        </div>

                        <!-- Select ODP -->
                        <div v-if="createForm.asset_type === 'odp'">
                            <select
                                v-model="createForm.odp_id"
                                @change="onOdpChange"
                                class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                            >
                                <option value="">Pilih Box ODP Target</option>
                                <option v-for="odp in filteredOdps" :key="odp.id" :value="odp.id">
                                    {{ odp.name }}
                                </option>
                            </select>
                        </div>

                        <!-- Select ODC -->
                        <div v-if="createForm.asset_type === 'odc'">
                            <select
                                v-model="createForm.odc_id"
                                @change="onOdcChange"
                                class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                            >
                                <option value="">Pilih Kabinet ODC Target</option>
                                <option v-for="odc in filteredOdcs" :key="odc.id" :value="odc.id">
                                    {{ odc.name }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Tanggal, Jam & Prioritas -->
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">Tanggal: *</label>
                            <input
                                type="date"
                                v-model="createForm.scheduled_date"
                                required
                                class="w-full px-2.5 py-1.5 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">Jam Mulai:</label>
                            <input
                                type="time"
                                v-model="createForm.scheduled_time"
                                class="w-full px-2.5 py-1.5 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">Prioritas:</label>
                            <select
                                v-model="createForm.priority"
                                class="w-full px-2.5 py-1.5 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white"
                            >
                                <option value="normal">Normal</option>
                                <option value="urgent">🔥 Mendesak</option>
                            </select>
                        </div>
                    </div>

                    <!-- Teknisi Bertugas (Multi Checkbox) -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300">
                                Pilih Teknisi / Tim Maintenance Bertugas:
                            </label>
                            <button
                                v-if="createForm.area_id"
                                type="button"
                                @click="showAllAreaTechs = !showAllAreaTechs"
                                class="text-[11px] font-semibold text-teal-600 dark:text-teal-400 hover:underline cursor-pointer"
                            >
                                {{ showAllAreaTechs ? 'Filter Sesuai Area' : 'Tampilkan Semua Area' }}
                            </button>
                        </div>
                        <div class="max-h-36 overflow-y-auto p-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50 space-y-1 text-xs">
                            <template v-if="filteredTechnicians.length">
                                <label
                                    v-for="t in filteredTechnicians"
                                    :key="t.id"
                                    class="flex items-center justify-between gap-2 cursor-pointer hover:bg-slate-200/50 dark:hover:bg-slate-700/50 px-2 py-1.5 rounded-lg transition-colors"
                                >
                                    <div class="flex items-center gap-2 min-w-0">
                                        <input
                                            type="checkbox"
                                            :value="t.id"
                                            v-model="createForm.technician_ids"
                                            class="rounded text-teal-600 focus:ring-teal-500"
                                        />
                                        <span class="text-slate-800 dark:text-slate-200 font-medium truncate">{{ t.name }}</span>
                                    </div>
                                    <span 
                                        class="text-[10px] font-bold px-1.5 py-0.5 rounded-md shrink-0 uppercase"
                                        :class="t.is_maintenance ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300 border border-amber-300 dark:border-amber-700' : 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-300 border border-blue-300 dark:border-blue-700'"
                                    >
                                        {{ t.role_label || (t.is_maintenance ? 'Maintenance' : 'Teknisi') }}
                                    </span>
                                </label>
                            </template>
                            <p v-else class="text-xs text-slate-400 italic py-1 text-center">Belum ada petugas terdaftar pada area ini.</p>
                        </div>
                    </div>

                    <!-- Persiapan Material Petugas Lapangan (Bekal Kerja) -->
                    <div class="space-y-2 p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                        <div class="flex items-center justify-between">
                            <div>
                                <label class="block text-xs font-bold text-slate-800 dark:text-slate-200 uppercase flex items-center gap-1.5">
                                    <span>📦</span>
                                    <span>Persiapan Bekal Material Petugas</span>
                                </label>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Siapkan kabel dropcore, span clamp, fast connector, splitter, atau closure dari gudang</p>
                            </div>
                            <button 
                                type="button" 
                                @click="addMaterialRow" 
                                class="text-xs font-bold text-amber-600 dark:text-amber-400 hover:text-amber-700 bg-amber-50 dark:bg-amber-950/60 hover:bg-amber-100 px-2.5 py-1.5 rounded-xl border border-amber-200 dark:border-amber-800 flex items-center gap-1 transition-colors cursor-pointer"
                            >
                                <span>+ Tambah Material</span>
                            </button>
                        </div>

                        <div v-if="createForm.materials && createForm.materials.length > 0" class="space-y-2 pt-1">
                            <div v-for="(item, idx) in createForm.materials" :key="idx" class="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 space-y-1.5 shadow-2xs">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 min-w-0">
                                        <select 
                                            v-model="item.selected_key" 
                                            @change="onMaterialItemChange(item)"
                                            class="w-full rounded-xl border border-slate-300 dark:border-slate-700 text-xs py-1.5 px-2.5 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white focus:border-amber-500 truncate" 
                                            required
                                        >
                                            <option value="">-- Pilih Material dari Inventory Gudang --</option>
                                            <!-- Fallback jika record alokasi saat ini tidak ada di daftar stok tersedia -->
                                            <option v-if="item.selected_key && !availableMaterialItems.some(ord => ord.unique_key === item.selected_key)" :value="item.selected_key">
                                                {{ item.name || 'Material' }} — Alokasi: {{ item.quantity }} {{ item.unit }} {{ item.trx_number ? '(PO: ' + item.trx_number + ')' : '' }}
                                            </option>
                                            <option v-for="ord in availableMaterialItems" :key="ord.unique_key" :value="ord.unique_key">
                                                {{ ord.name }} — Stok: {{ ord.area_stock }} {{ ord.unit }} {{ ord.trx_number ? '(PO: ' + ord.trx_number + ')' : '' }} [{{ ord.area_name }}]
                                            </option>
                                        </select>
                                    </div>

                                    <div class="w-20 shrink-0">
                                        <input 
                                            type="number" 
                                            step="0.01" 
                                            min="0.01" 
                                            :max="item.max_stock || undefined"
                                            v-model.number="item.quantity" 
                                            @input="validateMaterialQty(item)"
                                            placeholder="Qty" 
                                            class="w-full rounded-xl border border-slate-300 dark:border-slate-700 text-xs py-1.5 text-center font-bold text-amber-700 dark:text-amber-400 bg-amber-50/50 dark:bg-amber-950/40 focus:border-amber-500" 
                                            required
                                        />
                                    </div>

                                    <span class="text-xs font-semibold text-slate-500 w-10 text-center truncate shrink-0">{{ item.unit || '-' }}</span>

                                    <button type="button" @click="removeMaterialRow(idx)" class="p-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/50 rounded-lg transition-colors shrink-0 cursor-pointer" title="Hapus Item">
                                        ✕
                                    </button>
                                </div>
                                <div v-if="item.trx_number || item.max_stock" class="flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400 px-1">
                                    <span class="truncate">
                                        <span>Sumber:</span> 
                                        <b class="font-mono text-amber-700 dark:text-amber-400 ml-1">{{ item.trx_number ? 'PO ' + item.trx_number : 'Gudang' }}</b>
                                    </span>
                                    <span v-if="item.max_stock" class="shrink-0 text-emerald-600 dark:text-emerald-400 font-medium">
                                        Stok Gudang: {{ item.max_stock }} {{ item.unit }}
                                    </span>
                                </div>
                            </div>
                            <p class="text-[10px] text-slate-400 dark:text-slate-500 italic">* Stok akan otomatis terpotong saat kegiatan disimpan. Sisa material yang tidak terpakai dapat dilaporkan kembali ke gudang saat pekerjaan selesai.</p>
                        </div>
                        <div v-else class="p-3 rounded-xl bg-amber-50/50 dark:bg-amber-950/30 border border-dashed border-amber-200 dark:border-amber-900/50 text-center text-xs text-amber-700 dark:text-amber-400">
                            Belum ada bekal material yang disiapkan. Klik <b>+ Tambah Material</b> jika petugas memerlukan perlengkapan kabel, clamp, atau perangkat pasif.
                        </div>
                    </div>

                    <!-- Keterangan -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Instruksi / Catatan Tambahan (Opsional):
                        </label>
                        <textarea
                            v-model="createForm.description"
                            rows="2"
                            placeholder="Contoh: Kabel kendur melintang di atas jalan raya, perlu dinaikkan dan pasang span clamp baru."
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-white focus:ring-2 focus:ring-teal-500"
                        ></textarea>
                    </div>

                    <!-- Upload Foto Sebelum (Auto Kompres Cerdas) -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300">
                                Upload Foto Kondisi Sebelum / Temuan (Opsional):
                            </label>
                            <span v-if="photoBeforeCompressionInfo?.isCompressed" class="text-[10px] font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded-full border border-emerald-300 dark:border-emerald-700">
                                ⚡ Auto-Kompres Aktif (Hemat {{ photoBeforeCompressionInfo.ratio }})
                            </span>
                        </div>

                        <!-- Indikator Sedang Mengompres -->
                        <div v-if="isCompressingPhotoBefore" class="p-3 rounded-xl bg-teal-50 dark:bg-teal-950/40 border border-teal-200 dark:border-teal-800 text-xs text-teal-800 dark:text-teal-300 flex items-center gap-2">
                            <svg class="w-4 h-4 animate-spin shrink-0 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span class="font-medium">Mengompres ukuran dan resolusi foto secara otomatis...</span>
                        </div>

                        <!-- Input File (Jika Belum Ada File Terpilih) -->
                        <div v-else-if="!createPhotoBeforeFile">
                            <input
                                type="file"
                                accept="image/*"
                                @change="handlePhotoBeforeUpload"
                                class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-teal-50 file:text-teal-700 hover:file:bg-teal-100 dark:file:bg-slate-800 dark:file:text-teal-400 cursor-pointer"
                            />
                            <p class="text-[10px] text-slate-400 mt-1">Ukuran foto kamera HP (mis. 5-15MB) akan otomatis dikompres ke ~200-350KB agar upload instan tanpa menguras kuota.</p>
                        </div>

                        <!-- Preview Thumbnail & Info Kompresi -->
                        <div v-else class="p-2.5 rounded-2xl bg-slate-50 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <img 
                                    v-if="photoBeforeCompressionInfo?.previewUrl" 
                                    :src="photoBeforeCompressionInfo.previewUrl" 
                                    class="w-12 h-12 object-cover rounded-xl border border-slate-300 dark:border-slate-600 shrink-0 shadow-2xs" 
                                />
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-800 dark:text-slate-200 truncate">{{ createPhotoBeforeFile.name }}</p>
                                    <div class="flex items-center gap-1.5 text-[10px] text-slate-500 mt-0.5">
                                        <span class="line-through text-slate-400" v-if="photoBeforeCompressionInfo?.isCompressed">{{ photoBeforeCompressionInfo.originalFormatted }}</span>
                                        <span class="font-bold text-emerald-600 dark:text-emerald-400">{{ photoBeforeCompressionInfo?.compressedFormatted || formatBytes(createPhotoBeforeFile.size) }}</span>
                                        <span v-if="photoBeforeCompressionInfo?.isCompressed" class="px-1.5 py-0.2 rounded font-extrabold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-300">
                                            -{{ photoBeforeCompressionInfo.ratio }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="removePhotoBefore"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors cursor-pointer"
                                title="Hapus / Ganti Foto"
                            >
                                ✕
                            </button>
                        </div>
                    </div>

                    </div>

                    <!-- Modal Actions (Pinned at Bottom) -->
                    <div class="flex items-center justify-end gap-2 px-6 py-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-900/90 shrink-0">
                        <button
                            type="button"
                            @click="showCreateModal = false"
                            class="px-4 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition-all cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="px-5 py-2 text-xs font-bold text-white bg-teal-600 hover:bg-teal-700 disabled:opacity-50 rounded-xl transition-all flex items-center gap-2 shadow-md shadow-teal-600/20 cursor-pointer"
                        >
                            <svg v-if="isSubmitting" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <span>Simpan Jadwal 🚀</span>
                        </button>
                    </div>

                </form>

            </div>
        </div>

    </AppLayout>
</template>

